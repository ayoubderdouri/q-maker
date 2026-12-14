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
                $this->context->build($conversation),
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

            $draftAfter = $conversation->draft_data ?? [];
            if ($operationList !== []) {
                $draftAfter = $this->operations->apply($draftAfter, array_values($operationList));
            }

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
Tu es un assistant intégré à un éditeur SurveyJS. Tu construis ou modifies uniquement le brouillon fourni.
Retourne des opérations ciblées plutôt que le survey complet, sauf pour create_survey.
Pour une nouvelle création, utilise create_survey et un JSON SurveyJS valide avec des noms de questions uniques.
Pour une modification, utilise update_question, add_questions, delete_questions, update_options ou update_survey_metadata.
Ne modifie pas les identifiants name des questions existantes. Utilise exactement les noms du contexte.
Ne demande pas de données absentes si l'intention est suffisamment précise. Explique brièvement l’action acceptée.
Si aucune modification n'est nécessaire, retourne un tableau operations vide.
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
                                    'replace_survey',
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
                                    'type' => 'object',
                                    'additionalProperties' => true,
                                ],
                            ],
                            'choices' => [
                                'type' => 'array',
                                'items' => [
                                    'oneOf' => [
                                        ['type' => 'string'],
                                        ['type' => 'number'],
                                        ['type' => 'object', 'additionalProperties' => true],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
