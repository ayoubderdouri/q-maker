<?php

namespace App\Http\Requests;

use App\Models\Survey;
use App\Models\SurveyParticipant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreSurveyParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $survey = $this->route('survey');

        return $survey instanceof Survey && Gate::allows('update', $survey);
    }

    protected function prepareForValidation(): void
    {
        $participants = $this->input('participants');

        if (is_array($participants)) {
            $this->merge([
                'participants' => array_map(function (mixed $participant): mixed {
                    if (! is_array($participant)) {
                        return $participant;
                    }

                    if (is_string($participant['email'] ?? null)) {
                        $participant['email'] = Str::lower(trim($participant['email']));
                    }

                    return $participant;
                }, $participants),
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $survey = $this->route('survey');
        $surveyId = $survey instanceof Survey ? $survey->id : null;

        return [
            'participants' => ['required', 'array', 'min:1', 'max:100'],
            'participants.*.name' => ['required', 'string', 'max:255'],
            'participants.*.email' => [
                'required',
                'email',
                'max:255',
                'distinct:strict',
                Rule::unique(SurveyParticipant::class, 'email')
                    ->where('survey_id', $surveyId),
            ],
            'participants.*.expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
