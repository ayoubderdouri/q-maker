<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSurveyParticipantRequest;
use App\Http\Requests\UpdateSurveyParticipantRequest;
use App\Models\Survey;
use App\Models\SurveyParticipant;
use App\Support\SurveyAccessCodes;
use App\Mail\SurveyParticipantInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

class SurveyParticipantController extends Controller
{
    public function store(StoreSurveyParticipantRequest $request, Survey $survey): RedirectResponse
    {
        Gate::authorize('update', $survey);
        $now = now();
        $hashes = [];
        $participants = [];

        foreach ($request->safe()->array('participants') as $participant) {
            if (! is_array($participant)) {
                throw new \UnexpectedValueException('Invalid participant payload.');
            }

            do {
                $code = SurveyAccessCodes::generate();
                $hash = SurveyAccessCodes::hash($survey, $code);
            } while (in_array($hash, $hashes, true));

            $hashes[] = $hash;
            $participants[] = [
                'id' => (string) Str::uuid(),
                'survey_id' => $survey->id,
                'name' => $participant['name'],
                'email' => $participant['email'],
                'access_code' => Crypt::encryptString($code),
                'access_code_hash' => $hash,
                'expires_at' => $participant['expires_at'] ?? null,
                'used_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(fn () => DB::table('survey_participants')->insert($participants));

        $count = count($participants);
        $this->success(trans_choice(':count participant added.|:count participants added.', $count, [
            'count' => $count,
        ]));

        return back();
    }


    public function sendInvitations(Request $request, Survey $survey): RedirectResponse
    {
        Gate::authorize('update', $survey);

        if (! $survey->is_published) {
            throw ValidationException::withMessages([
                'survey' => 'Publiez le survey avant d’envoyer les invitations.',
            ]);
        }

        $validated = $request->validate([
            'participant_ids' => ['required', 'array', 'min:1', 'max:100'],
            'participant_ids.*' => [
                'required',
                'uuid',
                'distinct',
                Rule::exists('survey_participants', 'id')->where('survey_id', $survey->id),
            ],
        ]);

        $participants = $survey->participants()
            ->whereIn('id', $validated['participant_ids'])
            ->get();

        $title = data_get($survey->data, 'title', 'Questionnaire');
        $title = is_string($title) ? $title : 'Questionnaire';

        foreach ($participants as $participant) {
            Mail::to($participant->email)->send(new SurveyParticipantInvitation(
                surveyTitle: $title,
                participantName: $participant->name,
                shareUrl: route('surveys.public.show', $survey),
                accessCode: $participant->access_code,
                accessMode: $survey->access_mode,
            ));
        }

        $count = $participants->count();
        $this->success(trans_choice(':count invitation envoyée.|:count invitations envoyées.', $count, [
            'count' => $count,
        ]));

        return back();
    }

    public function update(
        UpdateSurveyParticipantRequest $request,
        Survey $survey,
        SurveyParticipant $participant,
    ): RedirectResponse {
        Gate::authorize('update', $survey);
        $this->ensureParticipantBelongsToSurvey($survey, $participant);

        $participant->update([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'expires_at' => $request->validated('expires_at'),
        ]);

        $this->success(__('Participant updated.'));

        return back();
    }

    public function destroy(Survey $survey, SurveyParticipant $participant): RedirectResponse
    {
        Gate::authorize('update', $survey);
        $this->ensureParticipantBelongsToSurvey($survey, $participant);

        $participant->delete();

        if ($survey->access_mode === Survey::ACCESS_PROTECTED && ! $survey->participants()->exists()) {
            $survey->update(['is_published' => false]);
        }

        $this->success(__('Participant removed.'));

        return back();
    }

    public function regenerateCode(Survey $survey, SurveyParticipant $participant): RedirectResponse
    {
        Gate::authorize('update', $survey);
        $this->ensureParticipantBelongsToSurvey($survey, $participant);
        $code = $this->generateUniqueCode($survey);

        $participant->update([
            'access_code' => $code,
            'access_code_hash' => SurveyAccessCodes::hash($survey, $code),
            'used_at' => null,
        ]);

        $this->success(__('Access code regenerated. The previous code no longer works.'));

        return back();
    }

    private function generateUniqueCode(Survey $survey): string
    {
        do {
            $code = SurveyAccessCodes::generate();
            $exists = SurveyParticipant::query()
                ->where('access_code_hash', SurveyAccessCodes::hash($survey, $code))
                ->exists();
        } while ($exists);

        return $code;
    }

    private function ensureParticipantBelongsToSurvey(
        Survey $survey,
        SurveyParticipant $participant,
    ): void {
        abort_unless($participant->survey_id === $survey->id, 404);
    }

    private function success(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
