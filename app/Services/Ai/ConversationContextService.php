<?php

namespace App\Services\Ai;

use App\Models\AiConversation;

class ConversationContextService
{
    public function __construct(private readonly ConversationSummaryService $summaries) {}

    /**
     * @return list<array{role: string, content: string}>
     */
    public function build(AiConversation $conversation): array
    {
        $conversation = $this->summaries->summarizeIfNeeded($conversation);
        $input = [];

        if ($conversation->summary) {
            $input[] = [
                'role' => 'user',
                'content' => "Résumé des échanges précédents, non modifiable comme réponse directe :\n{$conversation->summary}",
            ];
        }

        $conversation->messages()
            ->where('status', 'completed')
            ->reorder()
            ->latest('created_at')
            ->latest('id')
            ->limit(max(4, (int) config('ai.recent_messages')))
            ->get()
            ->reverse()
            ->each(function ($message) use (&$input): void {
                $input[] = [
                    'role' => $message->role === 'assistant' ? 'assistant' : 'user',
                    'content' => $message->content,
                ];
            });

        $files = $conversation->files()
            ->where('processing_status', 'completed')
            ->get()
            ->map(fn ($file): string => "{$file->original_name}:\n".mb_substr(
                (string) ($file->summary ?: $file->extracted_text),
                0,
                12000,
            ));
        if ($files->isNotEmpty()) {
            $input[] = [
                'role' => 'user',
                'content' => "Documents de référence traités :\n".mb_substr(
                    $files->implode("\n\n"),
                    0,
                    30000,
                ),
            ];
        }

        $input[] = [
            'role' => 'user',
            'content' => 'Contexte SurveyJS actuel (catalogue compact, autoritatif) : '.json_encode(
                $this->compactDraft($conversation->draft_data ?? []),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
            ),
        ];

        return $input;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function compactDraft(array $draft): array
    {
        $questions = [];
        $walk = function (mixed $elements, ?string $page = null) use (&$walk, &$questions): void {
            if (! is_array($elements)) {
                return;
            }

            foreach ($elements as $element) {
                if (! is_array($element)) {
                    continue;
                }
                if (is_string($element['name'] ?? null) && is_string($element['type'] ?? null)) {
                    $questions[] = array_filter([
                        'page' => $page,
                        'name' => $element['name'],
                        'type' => $element['type'],
                        'title' => $element['title'] ?? null,
                        'description' => $element['description'] ?? null,
                        'choices' => $element['choices'] ?? null,
                        'correctAnswer' => $element['correctAnswer'] ?? null,
                        'isRequired' => $element['isRequired'] ?? null,
                        'inputType' => $element['inputType'] ?? null,
                        'validators' => $element['validators'] ?? null,
                        'visibleIf' => $element['visibleIf'] ?? null,
                        'enableIf' => $element['enableIf'] ?? null,
                        'min' => $element['min'] ?? null,
                        'max' => $element['max'] ?? null,
                        'rateMin' => $element['rateMin'] ?? null,
                        'rateMax' => $element['rateMax'] ?? null,
                        'rateStep' => $element['rateStep'] ?? null,
                        'placeholder' => $element['placeholder'] ?? null,
                    ], fn (mixed $value): bool => $value !== null);
                }
                $walk($element['elements'] ?? null, $page);
            }
        };

        $walk($draft['elements'] ?? null);
        foreach ((array) ($draft['pages'] ?? []) as $page) {
            if (is_array($page)) {
                $walk($page['elements'] ?? null, is_string($page['name'] ?? null) ? $page['name'] : null);
            }
        }

        return [
            'title' => $draft['title'] ?? null,
            'description' => $draft['description'] ?? null,
            'question_count' => count($questions),
            'questions' => $questions,
        ];
    }
}
