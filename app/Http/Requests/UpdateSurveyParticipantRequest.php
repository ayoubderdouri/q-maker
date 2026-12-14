<?php

namespace App\Http\Requests;

use App\Models\Survey;
use App\Models\SurveyParticipant;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UpdateSurveyParticipantRequest extends FormRequest
{
    public function authorize(): bool
    {
        $survey = $this->route('survey');

        return $survey instanceof Survey && Gate::allows('update', $survey);
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var SurveyParticipant $participant */
        $participant = $this->route('participant');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique(SurveyParticipant::class, 'email')
                    ->where('survey_id', $participant->survey_id)
                    ->ignore($participant->id),
            ],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
