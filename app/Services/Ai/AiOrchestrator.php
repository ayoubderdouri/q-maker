<?php

namespace App\Services\Ai;

use App\Exceptions\SurveyDraftConflictException;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiOrchestrator
{
    public function __construct(
        private readonly OpenAiService $openAi,
        private readonly ConversationContextService $context,
        private readonly SurveyOperationService $operations,
        private readonly SurveyVersionService $versions,
    ) {}

    /**
     * @param  array<string, mixed>  $draft
     * @param  list<string>  $fileIds
     * @return array{message: AiMessage, conversation: AiConversation}
     */
    public function send(
        AiConversation $conversation,
        string $content,
        array $draft,
        int $expectedRevision,
        array $fileIds = [],
    ): array {
        $this->operations->validate($draft);
        $expectedQuestionCount = $this->expectedQuestionCount($content, $draft);
        $expectedQuestionTypes = $this->expectedQuestionTypes($content);
        $requestedDifficulty = $this->requestedDifficulty($content);

        $userMessage = DB::transaction(function () use ($conversation, $content, $draft, $expectedRevision, $fileIds): AiMessage {
            $conversation = AiConversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($conversation->draft_revision !== $expectedRevision) {
                throw new SurveyDraftConflictException;
            }

            if ($conversation->draft_data !== $draft) {
                $conversation->draft_data = $draft;
                $conversation->draft_revision++;
                $conversation->save();
            }

            $message = $conversation->messages()->create([
                'role' => 'user',
                'content' => $content,
                'status' => 'completed',
            ]);

            if ($fileIds !== []) {
                $conversation->files()
                    ->whereIn('id', $fileIds)
                    ->update(['message_id' => $message->id]);
            }

            return $message;
        });

        $conversation->refresh();
        $baseRevision = $conversation->draft_revision;

        try {
            $result = $this->openAi->structured(
                $conversation,
                'survey_operation',
                $this->instructions(),
                [
                    ...$this->context->build($conversation),
                    [
                        'role' => 'user',
                        'content' => 'Contraintes vérifiables pour cette demande : '.json_encode(
                            array_filter([
                                'expected_final_question_count' => $expectedQuestionCount,
                                'allowed_types_for_new_or_changed_questions' => $expectedQuestionTypes,
                                'requested_difficulty' => $requestedDifficulty,
                                'preserve_unrelated_question_ids_and_content' => true,
                            ], fn (mixed $value): bool => $value !== null && $value !== []),
                            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                        ),
                    ],
                ],
                $this->schema(),
                $userMessage,
            );

            $reply = trim((string) ($result['assistant_message'] ?? ''));
            $description = trim((string) ($result['description'] ?? 'Modification demandée par l’assistant.'));
            $operationList = $result['operations'] ?? [];
            if ($reply === '' || ! is_array($operationList)) {
                $shape = sprintf(
                    'assistant_message=%s, description=%s, operations=%s',
                    get_debug_type($result['assistant_message'] ?? null),
                    get_debug_type($result['description'] ?? null),
                    get_debug_type($result['operations'] ?? null),
                );
                throw ValidationException::withMessages([
                    'operation' => "La réponse structurée de l’IA est invalide ({$shape}).",
                ]);
            }
            $validatedOperations = [];
            foreach (array_values($operationList) as $operation) {
                if (! is_array($operation)) {
                    throw ValidationException::withMessages([
                        'operation' => 'Chaque opération doit être un objet.',
                    ]);
                }
                $validatedOperations[] = $operation;
            }
            $operationList = $validatedOperations;

            $draftAfter = $conversation->draft_data ?? [];
            if ($operationList !== []) {
                $draftAfter = $this->operations->apply($draftAfter, $operationList);
            }
            if ($expectedQuestionCount !== null
                && $this->operations->questionCount($draftAfter) !== $expectedQuestionCount) {
                throw ValidationException::withMessages([
                    'operation' => "Le nombre final de questions doit être exactement {$expectedQuestionCount}.",
                ]);
            }
            $this->assertRequestedTypes(
                $operationList,
                $conversation->draft_data ?? [],
                $draftAfter,
                $expectedQuestionTypes,
            );

            $assistantMessage = DB::transaction(function () use (
                $conversation,
                $baseRevision,
                $reply,
                $description,
                $operationList,
                $draftAfter,
            ): AiMessage {
                $conversation = AiConversation::query()->lockForUpdate()->findOrFail($conversation->id);
                if ($conversation->draft_revision !== $baseRevision) {
                    throw new SurveyDraftConflictException;
                }

                $message = $conversation->messages()->create([
                    'role' => 'assistant',
                    'content' => $reply,
                    'operation' => [
                        'description' => $description,
                        'operations' => $operationList,
                    ],
                    'status' => 'completed',
                ]);

                if ($operationList !== []) {
                    $conversation->update([
                        'draft_data' => $draftAfter,
                        'draft_revision' => $conversation->draft_revision + 1,
                    ]);
                    $this->versions->snapshot($conversation->refresh(), $draftAfter, $description, $message);
                }

                return $message;
            });

            return [
                'message' => $assistantMessage,
                'conversation' => $conversation->refresh(),
            ];
        } catch (\Throwable $exception) {
            $conversation->messages()->create([
                'role' => 'assistant',
                'content' => 'Je n’ai pas pu appliquer cette demande. Le brouillon précédent reste inchangé.',
                'status' => 'failed',
                'error' => $exception instanceof SurveyDraftConflictException
                    ? $exception->getMessage()
                    : 'AI operation failed.',
            ]);

            throw $exception;
        }
    }

    private function instructions(): string
    {
        return <<<'PROMPT'
Tu es un générateur et un éditeur de quiz intégré à SurveyJS. Le brouillon JSON courant fourni est autoritatif.
Tu dois produire des questions pertinentes, variées, non dupliquées, correctement formulées et cohérentes avec le sujet.
Respecte exactement le nombre demandé, la difficulté, la langue et les types demandés.
Pour les questions à choix, fournis au moins deux options distinctes et correctAnswer avec une valeur exactement égale à une option.
Pour checkbox, ranking et tagbox, correctAnswer est une liste de valeurs valides. Les questions boolean et rating générées doivent aussi définir correctAnswer.
Une question text ou comment reste ouverte et n'a pas besoin d'options, sauf si un correctAnswer est explicitement utile.
Utilise uniquement des types SurveyJS standard : text, comment, radiogroup, checkbox, dropdown, buttongroup, carousel, boolean, rating, ranking, tagbox, imagepicker, file, matrix, matrixdropdown, matrixdynamic, multipletext, paneldynamic, expression, signaturepad.
Retourne des opérations ciblées plutôt que le survey complet. N'utilise create_survey que si le brouillon est vide ou contient uniquement le modèle initial « Votre question ».
Pour une modification, utilise add_questions, update_question, delete_questions, update_options ou update_survey_metadata.
Ne modifie jamais les name des questions existantes. Utilise exactement les identifiants du contexte.
Préserve les éléments, options, réponses, logique et contenu sans rapport avec la demande.
Pour delete_questions, questions est une liste de name existants. Pour add_questions, questions est une liste d'objets SurveyJS complets.
Pour update_options, fournis choices et correct_answer lorsque la réponse attendue doit changer.
Ne demande pas de données absentes si l'intention est suffisamment précise. Explique brièvement l’action acceptée.
Si aucune modification n'est nécessaire, retourne operations vide.
Ne publie ni n’enregistre jamais le survey.
PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    private function schema(): array
    {
        return [
            'type' => 'object',
            'required' => ['assistant_message', 'description', 'operations'],
            'properties' => [
                'assistant_message' => ['type' => 'string'],
                'description' => ['type' => 'string'],
                'operations' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'required' => ['type'],
                        'properties' => [
                            'type' => [
                                'type' => 'string',
                                'enum' => [
                                    'create_survey',
                                    'add_questions',
                                    'update_question',
                                    'delete_questions',
                                    'update_options',
                                    'update_survey_metadata',
                                ],
                            ],
                            'question' => ['type' => ['string', 'null']],
                            'page' => ['type' => ['string', 'null']],
                            'survey' => [
                                'type' => ['object', 'null'],
                                'additionalProperties' => true,
                            ],
                            'patch' => [
                                'type' => ['object', 'null'],
                                'additionalProperties' => true,
                            ],
                            'questions' => [
                                'type' => 'array',
                                'items' => [
                                    'oneOf' => [
                                        [
                                            'type' => 'object',
                                            'additionalProperties' => true,
                                        ],
                                        ['type' => 'string'],
                                    ],
                                ],
                            ],
                            'choices' => [
                                'type' => 'array',
                                'items' => [
                                    'oneOf' => [
                                        ['type' => 'string'],
                                        ['type' => 'number'],
                                        ['type' => 'boolean'],
                                        ['type' => 'object', 'additionalProperties' => true],
                                    ],
                                ],
                            ],
                            'correct_answer' => [
                                'oneOf' => [
                                    ['type' => 'string'],
                                    ['type' => 'number'],
                                    ['type' => 'boolean'],
                                    [
                                        'type' => 'array',
                                        'items' => [
                                            'oneOf' => [
                                                ['type' => 'string'],
                                                ['type' => 'number'],
                                            ],
                                        ],
                                    ],
                                    ['type' => 'null'],
                                ],
                            ],
                        ],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function expectedQuestionCount(string $request, array $draft): ?int
    {
        $current = $this->operations->questionCount($draft);
        $number = $this->requestedNumber($request);
        if ($number === null) {
            return null;
        }

        if (preg_match('/\b(add|ajoute|ajouter|add(?:ed)?)\b|\b(de plus|more)\b/iu', $request)) {
            return $current + $number;
        }
        if (preg_match('/\b(remove|delete|supprime|retire)\b/iu', $request)) {
            return max(0, $current - $number);
        }
        if (preg_match('/\b(questions?|quiz)\b/iu', $request)
            && preg_match('/\b(with|avec|create|crée|génère|generate|make|faire|questions?)\b/iu', $request)) {
            return $number;
        }

        return null;
    }

    private function requestedNumber(string $request): ?int
    {
        $request = mb_strtolower($request);
        $numbers = [
            'un' => 1, 'une' => 1, 'one' => 1,
            'deux' => 2, 'two' => 2,
            'trois' => 3, 'three' => 3,
            'quatre' => 4, 'four' => 4,
            'cinq' => 5, 'five' => 5,
            'six' => 6,
            'sept' => 7, 'seven' => 7,
            'huit' => 8, 'eight' => 8,
            'neuf' => 9, 'nine' => 9,
            'dix' => 10, 'ten' => 10,
        ];
        $wordPattern = implode('|', array_keys($numbers));
        if (preg_match('/(?:^|\D)(\d+)[^.!?\n]{0,30}\bquestions?\b/iu', $request, $matches)) {
            return (int) $matches[1];
        }
        if (preg_match('/(?:^|\b)('.$wordPattern.')[^.!?\n]{0,30}\bquestions?\b/iu', $request, $wordMatches)) {
            return $numbers[$wordMatches[1]] ?? null;
        }
        if (preg_match('/\b(add|ajoute|ajouter|remove|delete|supprime|retire)\s+(?:the\s+)?(\d+|'.$wordPattern.')\b/iu', $request, $matchesWithoutNoun)) {
            $number = $matchesWithoutNoun[2];
        } else {
            return null;
        }

        return ctype_digit($number) ? (int) $number : ($numbers[$number] ?? null);
    }

    /**
     * @return list<string>
     */
    private function expectedQuestionTypes(string $request): array
    {
        $request = mb_strtolower($request);
        $types = [];
        if (preg_match('/\b(qcm|choix multiples?|choix multiple|multiple[ -]choice|single[ -]choice)\b/iu', $request)) {
            $types = [...$types, 'radiogroup', 'checkbox', 'dropdown'];
        }
        if (preg_match('/\b(vrai[ \/-]+faux|true[ \/-]+false|boolean)\b/iu', $request)) {
            $types[] = 'boolean';
        }
        if (preg_match('/\b(question(?:s)? ouverte?s?|open[ -]ended|short answer|text questions?)\b/iu', $request)) {
            $types = [...$types, 'text', 'comment'];
        }
        if (preg_match('/\b(rating|évaluation|notation)\b/iu', $request)) {
            $types[] = 'rating';
        }
        if (preg_match('/\bradiogroup\b/iu', $request)) {
            $types[] = 'radiogroup';
        }

        return array_values(array_unique($types));
    }

    private function requestedDifficulty(string $request): ?string
    {
        $request = mb_strtolower($request);

        return match (true) {
            preg_match('/\b(facile|débutant|beginner|easy)\b/iu', $request) === 1 => 'facile',
            preg_match('/\b(moyen|intermédiaire|intermediate|medium)\b/iu', $request) === 1 => 'intermédiaire',
            preg_match('/\b(difficile|avancé|advanced|hard|expert|technique)\b/iu', $request) === 1 => 'difficile',
            default => null,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $operations
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  list<string>  $allowedTypes
     */
    private function assertRequestedTypes(
        array $operations,
        array $before,
        array $after,
        array $allowedTypes,
    ): void {
        if ($allowedTypes === []) {
            return;
        }

        $beforeNames = $this->questionTypes($before);
        $afterTypes = $this->questionTypes($after);
        $affected = [];
        $created = false;
        foreach ($operations as $operation) {
            if (($operation['type'] ?? null) === 'create_survey') {
                $created = true;
            }
            if (($operation['type'] ?? null) === 'add_questions') {
                foreach ((array) ($operation['questions'] ?? []) as $question) {
                    if (is_array($question) && is_string($question['name'] ?? null)) {
                        $affected[$question['name']] = true;
                    }
                }
            }
            if (in_array($operation['type'] ?? null, ['update_question', 'update_options'], true)
                && is_string($operation['question'] ?? null)) {
                $affected[$operation['question']] = true;
            }
        }
        if ($created) {
            $affected = array_fill_keys(array_keys($afterTypes), true);
        }
        if (! $created) {
            foreach (array_diff_key($afterTypes, $beforeNames) as $name => $type) {
                $affected[$name] = true;
            }
        }

        foreach ($affected as $name => $_) {
            $type = $afterTypes[$name] ?? null;
            if (is_string($type) && ! in_array($type, $allowedTypes, true)) {
                throw ValidationException::withMessages([
                    'operation' => "Le type de question {$name} ne respecte pas le type demandé.",
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $survey
     * @return array<string, string>
     */
    private function questionTypes(array $survey): array
    {
        $types = [];
        $walk = function (mixed $elements) use (&$walk, &$types): void {
            if (! is_array($elements)) {
                return;
            }
            foreach ($elements as $element) {
                if (! is_array($element)) {
                    continue;
                }
                $name = $element['name'] ?? null;
                $type = $element['type'] ?? null;
                if (is_string($name) && is_string($type) && $type !== 'panel') {
                    $types[$name] = $type;
                }
                $walk($element['elements'] ?? null);
            }
        };
        $walk($survey['elements'] ?? null);
        foreach ((array) ($survey['pages'] ?? []) as $page) {
            if (is_array($page)) {
                $walk($page['elements'] ?? null);
            }
        }

        return $types;
    }
}
