<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSurveySubmissionRequest;
use App\Http\Requests\VerifySurveyAccessRequest;
use App\Models\Survey;
use App\Models\SurveyParticipant;
use App\Support\SurveyAccessCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PublicSurveyController extends Controller
{
    public function show(Request $request, Survey $survey): Response
    {
        $this->ensurePublished($survey);

        if ($survey->access_mode === Survey::ACCESS_PROTECTED) {
            $participant = $this->authorizedParticipant($request, $survey);

            if ($participant === null) {
                return Inertia::render('surveys/public/access', [
                    'survey' => [
                        'id' => $survey->id,
                        'title' => $this->surveyTitle($survey),
                    ],
                ]);
            }
        }

        return Inertia::render('surveys/public/show', [
            'survey' => [
                'id' => $survey->id,
                'data' => $survey->data,
            ],
        ]);
    }

    public function verifyAccess(
        VerifySurveyAccessRequest $request,
        Survey $survey,
    ): RedirectResponse {
        $this->ensurePublished($survey);
        abort_unless($survey->access_mode === Survey::ACCESS_PROTECTED, 404);

        $codeHash = SurveyAccessCodes::hash($survey, $request->string('access_code'));
        $participant = $survey->participants()
            ->where('access_code_hash', $codeHash)
            ->first();

        if ($participant === null) {
            throw ValidationException::withMessages([
                'access_code' => __('This access code is invalid for this survey.'),
            ]);
        }

        if ($participant->expires_at?->isPast()) {
            throw ValidationException::withMessages([
                'access_code' => __('This access code has expired.'),
            ]);
        }

        if ($survey->single_use && $participant->used_at !== null) {
            throw ValidationException::withMessages([
                'access_code' => __('This access code has already been used.'),
            ]);
        }

        $request->session()->put($this->accessSessionKey($survey), [
            'participant_id' => $participant->id,
            'code_hash' => $codeHash,
        ]);

        return to_route('surveys.public.show', $survey);
    }

    public function submit(
        StoreSurveySubmissionRequest $request,
        Survey $survey,
    ): RedirectResponse {
        $this->ensurePublished($survey);

        DB::transaction(function () use ($request, $survey): void {
            $participant = null;
            $sessionHash = null;

            $survey->newQuery()->lockForUpdate()->findOrFail($survey->id);

            if ($survey->access_mode === Survey::ACCESS_PROTECTED) {
                $participant = $this->authorizedParticipant($request, $survey, true);

                if ($participant === null) {
                    throw ValidationException::withMessages([
                        'access' => __('Verify your access code before submitting this survey.'),
                    ]);
                }

                if ($survey->single_use && $participant->submissions()->exists()) {
                    throw ValidationException::withMessages([
                        'answers' => __('A submission has already been recorded for this access code.'),
                    ]);
                }
            } else {
                $sessionHash = hash('sha256', $request->session()->getId());

                if (
                    $survey->single_use
                    && $survey->submissions()
                        ->where('session_id_hash', $sessionHash)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'answers' => __('A submission has already been recorded in this session.'),
                    ]);
                }
            }

            $survey->submissions()->create([
                'survey_participant_id' => $participant?->id,
                'answers' => $request->validated('answers'),
                'session_id_hash' => $sessionHash,
            ]);

            if ($participant !== null && $survey->single_use) {
                $participant->update(['used_at' => now()]);
                $request->session()->forget($this->accessSessionKey($survey));
            }
        });

        $request->session()->put("survey_completed.{$survey->id}", true);

        return to_route('surveys.public.complete', $survey);
    }

    public function complete(Request $request, Survey $survey): Response
    {
        $this->ensurePublished($survey);
        abort_unless(
            $request->session()->has("survey_completed.{$survey->id}"),
            404,
        );

        return Inertia::render('surveys/public/complete', [
            'survey' => [
                'id' => $survey->id,
                'title' => $this->surveyTitle($survey),
            ],
        ]);
    }

    private function ensurePublished(Survey $survey): void
    {
        abort_unless($survey->is_published, 404);
    }

    private function authorizedParticipant(
        Request $request,
        Survey $survey,
        bool $lock = false,
    ): ?SurveyParticipant {
        $access = $request->session()->get($this->accessSessionKey($survey));

        if (! is_array($access) || ! isset($access['participant_id'], $access['code_hash'])) {
            return null;
        }

        $query = $survey->participants()
            ->whereKey($access['participant_id'])
            ->where('access_code_hash', $access['code_hash']);

        if ($lock) {
            $query->lockForUpdate();
        }

        $participant = $query->first();

        if (
            $participant === null
            || $participant->expires_at?->isPast()
            || ($survey->single_use && $participant->used_at !== null)
        ) {
            $request->session()->forget($this->accessSessionKey($survey));

            return null;
        }

        return $participant;
    }

    private function accessSessionKey(Survey $survey): string
    {
        return "survey_access.{$survey->id}";
    }

    private function surveyTitle(Survey $survey): string
    {
        $data = $survey->data;
        $title = $data['title'] ?? null;

        if (is_string($title) && $title !== '') {
            return $title;
        }

        if (is_array($title)) {
            $firstTitle = reset($title);

            if (is_string($firstTitle) && $firstTitle !== '') {
                return $firstTitle;
            }
        }

        return __('Survey');
    }
}
