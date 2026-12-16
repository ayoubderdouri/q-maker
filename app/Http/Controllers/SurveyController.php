<?php

namespace App\Http\Controllers;

use App\Http\Requests\SurveyRequest;
use App\Models\Survey;
use App\Models\SurveySubmission;
use App\Models\SurveyVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Parser;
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

    public function designer(Survey $survey): Response
    {
        Gate::authorize('update', $survey);

        return Inertia::render('surveys/designer', [
            'survey' => $survey->only(['id', 'data', 'access_mode', 'is_published', 'single_use']),
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(SurveyRequest $request, Survey $survey): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $survey);

        if ($request->has('access_mode')) {
            $this->ensureCanProtect($survey, $request->string('access_mode')->toString());
        }

        $survey->update(array_merge([
            'data' => $request->input('data'),
        ], $request->only(['access_mode', 'single_use'])));

        if ($request->expectsJson()) {
            return response()->json(['saved' => true]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey updated.')]);

        return to_route('surveys.show', $survey);
    }

    public function generateAiSurvey(Request $request, Survey $survey): JsonResponse
    {
        Gate::authorize('update', $survey);

        $validated = $request->validate([
            'prompt' => ['nullable', 'string', 'max:8000'],
            'document' => ['nullable', 'file', 'max:10240', 'mimetypes:text/plain,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        ]);

        $prompt = trim((string) ($validated['prompt'] ?? ''));
        $documentText = '';
        $sourceType = 'prompt';

        if ($request->hasFile('document')) {
            $documentText = $this->extractDocumentText($request->file('document'));
            $sourceType = $prompt !== '' ? 'prompt_document' : 'document';
        }

        if ($prompt === '' && $documentText === '') {
            throw ValidationException::withMessages([
                'prompt' => 'Indiquez un prompt ou ajoutez un document.',
            ]);
        }

        $apiKey = (string) config('services.openai.key');
        if ($apiKey === '') {
            return response()->json([
                'message' => 'OPENAI_API_KEY n’est pas configurée.',
            ], 503);
        }

        $systemPrompt = <<<'PROMPT'
You are a SurveyJS questionnaire generator. Return ONLY a valid JSON object using SurveyJS JSON format.
Use a "title", "description", "pages" array, and SurveyJS question elements. Each question must have a unique "name",
a "title", and a supported "type" such as text, radiogroup, checkbox, dropdown, rating, boolean, comment or matrix.
Do not wrap JSON in Markdown. Do not include explanations outside the JSON.
PROMPT;

        $input = "Prompt utilisateur:\n".$prompt;
        if ($documentText !== '') {
            $input .= "\n\nContenu du document:\n".$documentText;
        }

        $response = Http::acceptJson()
            ->withToken($apiKey)
            ->timeout(90)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => config('services.openai.model'),
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $input],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.2,
            ]);

        if (! $response->successful()) {
            return response()->json([
                'message' => 'La génération IA a échoué.',
                'details' => $response->json('error.message'),
            ], 502);
        }

        $content = (string) $response->json('choices.0.message.content', '');
        $content = trim(preg_replace('/^```(?:json)?\s*/i', '', $content));
        $content = trim(preg_replace('/\s*```$/', '', $content));
        $json = json_decode($content, true);

        if (! is_array($json)) {
            return response()->json([
                'message' => 'La réponse IA ne contient pas de JSON valide.',
            ], 422);
        }

        $this->validateGeneratedSurvey($json);

        return response()->json([
            'data' => $json,
            'prompt' => $prompt !== '' ? $prompt : null,
            'source_type' => $sourceType,
        ]);
    }

    public function applyAiSurvey(Request $request, Survey $survey): JsonResponse
    {
        Gate::authorize('update', $survey);

        $validated = $request->validate([
            'data' => ['required', 'array'],
            'prompt' => ['nullable', 'string', 'max:8000'],
            'source_type' => ['required', 'string', Rule::in(['prompt', 'document', 'prompt_document'])],
        ]);

        $this->validateGeneratedSurvey($validated['data']);

        $nextVersion = ((int) $survey->versions()->max('version')) + 1;
        $survey->versions()->create([
            'user_id' => $request->user()->id,
            'version' => $nextVersion,
            'data' => $validated['data'],
            'prompt' => $validated['prompt'] ?? null,
            'source_type' => $validated['source_type'],
        ]);
        $survey->update(['data' => $validated['data']]);

        return response()->json([
            'saved' => true,
            'version' => $nextVersion,
            'data' => $survey->data,
        ]);
    }

    public function surveyVersions(Survey $survey): JsonResponse
    {
        Gate::authorize('update', $survey);

        return response()->json([
            'versions' => $survey->versions()
                ->latest('version')
                ->get()
                ->map(fn (SurveyVersion $version): array => [
                    'id' => $version->id,
                    'version' => $version->version,
                    'data' => $version->data,
                    'prompt' => $version->prompt,
                    'source_type' => $version->source_type,
                    'created_at' => $version->created_at?->toISOString(),
                ]),
        ]);
    }

    public function restoreSurveyVersion(Request $request, Survey $survey, SurveyVersion $version): JsonResponse
    {
        Gate::authorize('update', $survey);

        if ($version->survey_id !== $survey->id) {
            abort(404);
        }

        $restoredData = $version->data;
        $this->validateGeneratedSurvey($restoredData);

        $nextVersion = ((int) $survey->versions()->max('version')) + 1;
        $survey->versions()->create([
            'user_id' => $request->user()->id,
            'version' => $nextVersion,
            'data' => $restoredData,
            'prompt' => 'Restauration de la version '.$version->version,
            'source_type' => 'restore',
        ]);
        $survey->update(['data' => $restoredData]);

        return response()->json([
            'saved' => true,
            'version' => $nextVersion,
            'data' => $restoredData,
        ]);
    }

    public function updateAccessSettings(Request $request, Survey $survey): RedirectResponse
    {
        Gate::authorize('update', $survey);

        $validated = $request->validate([
            'access_mode' => ['required', 'string', Rule::in(Survey::ACCESS_MODES)],
            'single_use' => ['required', 'boolean'],
        ]);

        $this->ensureCanProtect($survey, $validated['access_mode']);
        $survey->update($validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey updated.')]);

        return to_route('surveys.show', ['survey' => $survey, 'tab' => 'participants']);
    }

    private function extractDocumentText(\Illuminate\Http\UploadedFile $file): string
    {
        $extension = strtolower($file->getClientOriginalExtension());

        if ($extension === 'pdf') {
            $text = (new Parser)->parseFile($file->getRealPath())->getText();
        } elseif ($extension === 'docx') {
            $zip = new \ZipArchive;
            $text = '';
            if ($zip->open($file->getRealPath()) === true) {
                $xml = $zip->getFromName('word/document.xml');
                $zip->close();
                if (is_string($xml)) {
                    $text = strip_tags(str_replace(
                        ['</w:p>', '</w:tr>', '</w:tc>'],
                        ["\n", "\n", "\t"],
                        $xml,
                    ));
                }
            }
        } else {
            $text = (string) file_get_contents($file->getRealPath());
        }

        $text = preg_replace('/\s+/', ' ', trim($text)) ?? '';

        return mb_substr($text, 0, 40000);
    }

    private function validateGeneratedSurvey(array $data): void
    {
        $hasQuestion = $this->containsSurveyElement($data['elements'] ?? []);
        foreach (($data['pages'] ?? []) as $page) {
            if (is_array($page)) {
                $hasQuestion = $hasQuestion || $this->containsSurveyElement($page['elements'] ?? []);
            }
        }

        if (! $hasQuestion) {
            throw ValidationException::withMessages([
                'data' => 'Le survey généré doit contenir au moins une question.',
            ]);
        }
    }

    private function containsSurveyElement(mixed $elements): bool
    {
        if (! is_array($elements)) {
            return false;
        }

        foreach ($elements as $element) {
            if (! is_array($element)) {
                continue;
            }

            if ($this->containsSurveyElement($element['elements'] ?? [])) {
                return true;
            }

            if (is_string($element['type'] ?? null) && is_string($element['name'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    private function ensureCanProtect(Survey $survey, string $accessMode): void
    {
        if (
            $survey->is_published
            && $accessMode === Survey::ACCESS_PROTECTED
            && ! $survey->participants()->exists()
        ) {
            throw ValidationException::withMessages([
                'access_mode' => __('Add at least one participant before protecting a published survey.'),
            ]);
        }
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
