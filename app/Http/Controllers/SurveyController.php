<?php

namespace App\Http\Controllers;

use App\Http\Requests\SurveyRequest;
use App\Models\AiConversation;
use App\Models\Survey;
use App\Models\SurveySubmission;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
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
        $this->attachAiConversation($request, $survey);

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

        $survey->update([
            'data' => $request->input('data'),
            'access_mode' => $request->string('access_mode'),
            'single_use' => $request->boolean('single_use'),
        ]);
        $this->attachAiConversation($request, $survey);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Survey updated.')]);

        return to_route('surveys.show', $survey);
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

    private function attachAiConversation(SurveyRequest $request, Survey $survey): void
    {
        $conversationId = $request->string('ai_conversation_id')->toString();
        if ($conversationId === '') {
            return;
        }

        $conversation = AiConversation::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($conversationId);
        if ($conversation->survey_id !== null && $conversation->survey_id !== $survey->id) {
            throw ValidationException::withMessages([
                'ai_conversation_id' => __('Cette conversation est déjà associée à un autre survey.'),
            ]);
        }

        $conversation->update([
            'survey_id' => $survey->id,
            'draft_data' => $survey->data,
            'draft_revision' => $conversation->draft_revision + 1,
        ]);
        $conversation->versions()->whereNull('survey_id')->update(['survey_id' => $survey->id]);
    }
}
