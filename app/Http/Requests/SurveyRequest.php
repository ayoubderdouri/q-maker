<?php

namespace App\Http\Requests;

use App\Models\Survey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SurveyRequest extends FormRequest
{
    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'data' => ['required', 'array'],
            'data.pages' => ['nullable', 'array', 'max:100'],
            'data.pages.*.name' => ['required', 'string', 'max:100'],
            'data.pages.*.elements' => ['nullable', 'array', 'max:500'],
            'data.elements' => ['nullable', 'array', 'max:500'],
            'access_mode' => ['required', 'string', Rule::in(Survey::ACCESS_MODES)],
            'single_use' => ['required', 'boolean'],
            'ai_conversation_id' => [
                'nullable',
                'uuid',
                Rule::exists('ai_conversations', 'id')->where(
                    fn ($query) => $query->where('user_id', $this->user()?->id),
                ),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $data = $this->input('data');

            if (! \is_array($data)) {
                return;
            }

            $hasElements = $this->containsElement($data['elements'] ?? []);
            $pages = $data['pages'] ?? [];

            if (\is_array($pages)) {
                foreach ($pages as $page) {
                    $hasElements = $hasElements || (
                        \is_array($page) && $this->containsElement($page['elements'] ?? [])
                    );
                }
            }

            if (! $hasElements) {
                $validator->errors()->add(
                    'data',
                    'Le survey doit contenir au moins une question.',
                );
            }
        });
    }

    private function containsElement(mixed $elements): bool
    {
        if (! \is_array($elements)) {
            return false;
        }

        foreach ($elements as $element) {
            if (! \is_array($element)) {
                continue;
            }

            if ($this->containsElement($element['elements'] ?? [])) {
                return true;
            }

            if (\is_string($element['type'] ?? null) && \is_string($element['name'] ?? null)) {
                return true;
            }
        }

        return false;
    }
}
