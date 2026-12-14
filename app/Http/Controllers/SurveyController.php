<?php

namespace App\Http\Controllers;

use App\Http\Requests\SurveyRequest;
use App\Models\Survey;
use App\Models\SurveySubmission;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SurveyController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Survey::class);

        $surveys = $request->user()->hasRole(User::ROLE_ADMIN)
            ? Survey::query()
            : $request->user()->surveys();

        return Inertia::render('surveys/index', [
            'surveys' => $surveys
                ->withCount(['participants', 'submissions'])
                ->latest()
                ->get()
                ->map(fn (Survey $survey): array => [
                    'id' => $survey->id,
                    'data' => $survey->data,
                    'access_mode' => $survey->access_mode,
                    'is_published' => $survey->is_published,
                    'single_use' => $survey->single_use,
                    'participants_count' => $survey->participants_count,
                    'submissions_count' => $survey->submissions_count,
                    'created_at' => $survey->created_at?->toISOString(),
                    'updated_at' => $survey->updated_at?->toISOString(),
                ]),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): Response
    {
        Gate::authorize('create', Survey::class);

        return Inertia::render('surveys/form');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(SurveyRequest $request): RedirectResponse
    {
        Gate::authorize('create', Survey::class);

        $survey = $request->user()->surveys()->create([
            'data' => $request->input('data'),
            'access_mode' => $request->string('access_mode'),
            'single_use' => $request->boolean('single_use'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey created.')]);

        return to_route('surveys.show', $survey);
    }

    /**
     * Display the specified resource.
     */
    public function show(Survey $survey, Request $request): Response
    {
        Gate::authorize('view', $survey);
        $survey->load('participants');
        $activeTab = (string) $request->string('tab', 'responses');
        if (! in_array($activeTab, ['responses', 'participants', 'preview'], true)) {
            $activeTab = 'responses';
        }

        $responseSearch = trim((string) $request->string('response_search'));
        $responses = $survey->submissions()
            ->with('participant')
            ->when($responseSearch !== '', function ($query) use ($responseSearch) {
                $query->whereHas('participant', function ($query) use ($responseSearch) {
                    $query->whereLike('name', "%{$responseSearch}%")
                        ->orWhereLike('email', "%{$responseSearch}%");
                });
            })
            ->latest()
            ->paginate(10, ['*'], 'responses_page')
            ->withQueryString()
            ->through(fn (SurveySubmission $submission): array => [
                'id' => $submission->id,
                'answers' => $submission->answers,
                'participant' => $submission->participant?->only(['name', 'email']),
                'created_at' => $submission->created_at?->toISOString(),
            ]);

        return Inertia::render('surveys/show', [
            'activeTab' => $activeTab,
            'responseSearch' => $responseSearch,
            'responses' => $responses,
            'survey' => [
                'id' => $survey->id,
                'data' => $survey->data,
                'access_mode' => $survey->access_mode,
                'is_published' => $survey->is_published,
                'single_use' => $survey->single_use,
                'share_url' => route('surveys.public.show', $survey),
                'participants' => $survey->participants->map(fn ($participant): array => [
                    'id' => $participant->id,
                    'name' => $participant->name,
                    'email' => $participant->email,
                    'access_code' => $participant->access_code,
                    'expires_at' => $participant->expires_at?->toISOString(),
                    'used_at' => $participant->used_at?->toISOString(),
                    'created_at' => $participant->created_at?->toISOString(),
                ])->values(),
                'created_at' => $survey->created_at?->toISOString(),
                'updated_at' => $survey->updated_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Survey $survey): Response
    {
        Gate::authorize('update', $survey);

        return Inertia::render('surveys/form', [
            'survey' => [
                'id' => $survey->id,
                'data' => $survey->data,
                'access_mode' => $survey->access_mode,
                'is_published' => $survey->is_published,
                'single_use' => $survey->single_use,
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(SurveyRequest $request, Survey $survey): RedirectResponse
    {
        Gate::authorize('update', $survey);

        if (
            $survey->is_published
            && $request->string('access_mode')->toString() === Survey::ACCESS_PROTECTED
            && ! $survey->participants()->exists()
        ) {
            throw ValidationException::withMessages([
                'access_mode' => __('Add at least one participant before protecting a published survey.'),
            ]);
        }

        $newData = $request->input('data');

        DB::transaction(function () use ($survey, $newData, $request): void {
            if (json_encode($survey->data) !== json_encode($newData)) {
                $nextVersion = ((int) DB::table('survey_versions')
                    ->where('survey_id', $survey->id)
                    ->max('version')) + 1;

                DB::table('survey_versions')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'survey_id' => $survey->id,
                    'version' => $nextVersion,
                    'data' => json_encode($newData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => now(),
                ]);
            }

            $survey->update([
                'data' => $newData,
                'access_mode' => $request->string('access_mode'),
                'single_use' => $request->boolean('single_use'),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey updated.')]);

        return to_route('surveys.show', $survey);
    }


    /**
     * Continue an AI conversation and apply its SurveyJS changes.
     */
    public function ai(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'survey_id' => ['nullable', 'uuid'],
            'message' => ['required', 'string', 'max:10000'],
            'access_mode' => ['nullable', 'string', 'in:public,protected'],
            'single_use' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        $survey = isset($validated['survey_id'])
            ? Survey::query()->findOrFail($validated['survey_id'])
            : null;

        if ($survey) {
            Gate::authorize('update', $survey);
        } else {
            Gate::authorize('create', Survey::class);
            $survey = $user->surveys()->create([
                'data' => [
                    'title' => 'Nouveau survey',
                    'description' => '',
                    'pages' => [[
                        'name' => 'page1',
                        'elements' => [[
                            'type' => 'text',
                            'name' => 'question1',
                            'title' => 'Votre question',
                        ]],
                    ]],
                ],
                'access_mode' => $validated['access_mode'] ?? 'public',
                'single_use' => $validated['single_use'] ?? false,
            ]);
        }

        $apiKey = config('services.openai.api_key');
        if (! $apiKey) {
            return response()->json(['message' => 'OPENAI_API_KEY is not configured.'], 503);
        }

        $conversationId = $survey->openai_conversation_id;
        if (! $conversationId) {
            $conversationResponse = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(30)
                ->post('https://api.openai.com/v1/conversations');

            if ($conversationResponse->failed()) {
                return response()->json(['message' => 'Unable to start the OpenAI conversation.'], 502);
            }

            $conversationId = $conversationResponse->json('id');
            $survey->update(['openai_conversation_id' => $conversationId]);
        }

        $instructions = <<<'PROMPT'
You are an assistant that creates and edits SurveyJS survey JSON.
The current survey JSON is provided with each request.
Understand the user's message in the context of the ongoing conversation.
Return ONLY a JSON object with exactly these top-level fields:
- "message": a concise response to the user
- "survey": the complete valid SurveyJS JSON object after the requested change
Keep all existing survey content unless the user asks to change it.
When the user asks a question or discusses something without requesting a survey change, return the current survey unchanged.
Do not return markdown or code fences. Preserve SurveyJS structure and use valid question types, unique question names, pages and elements.
PROMPT;

        $response = Http::withToken($apiKey)
            ->acceptJson()
            ->timeout(90)
            ->post('https://api.openai.com/v1/responses', [
                'model' => config('services.openai.model', 'gpt-5.5'),
                'conversation' => $conversationId,
                'instructions' => $instructions,
                'input' => "Current survey JSON:\n".json_encode($survey->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\nUser message:\n".$validated['message'],
                'text' => ['format' => ['type' => 'json_object']],
            ]);

        if ($response->failed()) {
            return response()->json(['message' => 'OpenAI could not process this message.'], 502);
        }

        $outputText = $response->json('output_text');
        if (! is_string($outputText)) {
            foreach ($response->json('output', []) as $item) {
                foreach ($item['content'] ?? [] as $content) {
                    if (($content['type'] ?? null) === 'output_text') {
                        $outputText = $content['text'] ?? null;
                        break 2;
                    }
                }
            }
        }

        $result = is_string($outputText) ? json_decode($outputText, true) : null;
        $newData = $result['survey'] ?? null;

        if (! is_array($newData) || ! is_array($newData['pages'] ?? null)) {
            return response()->json(['message' => 'The AI response did not contain valid SurveyJS data.'], 502);
        }

        DB::table('survey_ai_messages')->insert([
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'survey_id' => $survey->id,
                'role' => 'user',
                'content' => $validated['message'],
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'survey_id' => $survey->id,
                'role' => 'assistant',
                'content' => (string) ($result['message'] ?? 'Survey updated.'),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $version = null;
        if (json_encode($survey->data) !== json_encode($newData)) {
            $version = DB::transaction(function () use ($survey, $newData): int {
                $survey->update(['data' => $newData]);

                $nextVersion = ((int) DB::table('survey_versions')
                    ->where('survey_id', $survey->id)
                    ->max('version')) + 1;

                DB::table('survey_versions')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'survey_id' => $survey->id,
                    'version' => $nextVersion,
                    'data' => json_encode($newData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'created_at' => now(),
                ]);

                return $nextVersion;
            });
        }

        return response()->json([
            'survey_id' => $survey->id,
            'message' => $result['message'] ?? 'Survey updated.',
            'survey' => $survey->fresh()->data,
            'version' => $version,
        ]);
    }

    /**
     * Return the locally stored conversation and available survey versions.
     */
    public function aiMessages(Survey $survey): JsonResponse
    {
        Gate::authorize('update', $survey);

        return response()->json([
            'messages' => DB::table('survey_ai_messages')
                ->where('survey_id', $survey->id)
                ->orderBy('created_at')
                ->get(['role', 'content', 'created_at']),
            'versions' => DB::table('survey_versions')
                ->where('survey_id', $survey->id)
                ->orderByDesc('version')
                ->get(['version', 'created_at']),
        ]);
    }

    /**
     * Restore a previous SurveyJS version.
     */
    public function restoreAiVersion(Survey $survey, int $version): JsonResponse
    {
        Gate::authorize('update', $survey);

        $snapshot = DB::table('survey_versions')
            ->where('survey_id', $survey->id)
            ->where('version', $version)
            ->first();

        abort_unless($snapshot, 404);

        $data = json_decode($snapshot->data, true);
        abort_unless(is_array($data) && is_array($data['pages'] ?? null), 422);

        DB::transaction(function () use ($survey, $data): void {
            $survey->update(['data' => $data]);

            $nextVersion = ((int) DB::table('survey_versions')
                ->where('survey_id', $survey->id)
                ->max('version')) + 1;

            DB::table('survey_versions')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'survey_id' => $survey->id,
                'version' => $nextVersion,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ]);
        });

        return response()->json(['survey' => $survey->fresh()->data]);
    }

    public function publish(Request $request, Survey $survey): RedirectResponse
    {
        Gate::authorize('update', $survey);

        $validated = $request->validate([
            'is_published' => ['required', 'boolean'],
        ]);

        if (
            $request->boolean('is_published')
            && $survey->access_mode === Survey::ACCESS_PROTECTED
            && ! $survey->participants()->exists()
        ) {
            throw ValidationException::withMessages([
                'participants' => __('Add at least one participant before publishing a protected survey.'),
            ]);
        }

        $survey->update(['is_published' => $validated['is_published']]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $survey->is_published ? __('Survey published.') : __('Survey unpublished.'),
        ]);

        return back();
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Survey $survey): RedirectResponse
    {
        Gate::authorize('delete', $survey);

        $survey->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey deleted.')]);

        return to_route('surveys.index');
    }
}
