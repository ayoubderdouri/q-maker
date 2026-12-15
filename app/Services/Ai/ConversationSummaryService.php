<?php

namespace App\Services\Ai;

use App\Models\AiConversation;

class ConversationSummaryService
{
    public function __construct(private readonly OpenAiService $openAi) {}

    public function summarizeIfNeeded(AiConversation $conversation): AiConversation
    {
        $recentLimit = max(4, (int) config('ai.recent_messages'));
        $threshold = max($recentLimit, (int) config('ai.summarize_after_messages'));
        $messages = $conversation->messages()->get();

        if ($messages->count() <= $threshold) {
            return $conversation;
        }

        $toSummarize = $messages->slice(0, max(0, $messages->count() - $recentLimit));
        if ($conversation->summarized_through_message) {
            $markerIndex = $messages->search(
                fn ($message): bool => $message->id === $conversation->summarized_through_message,
            );
            if ($markerIndex !== false) {
                $toSummarize = $messages->slice(
                    $markerIndex + 1,
                    max(0, $messages->count() - $recentLimit - ($markerIndex + 1)),
                );
            }
        }
        $lastMessage = $toSummarize->last();
        if (! $lastMessage || $conversation->summarized_through_message === $lastMessage->id) {
            return $conversation->refresh();
        }

        $history = $conversation->summary
            ? "Résumé existant :\n{$conversation->summary}\n\n"
            : '';
        $history .= $toSummarize
            ->map(fn ($message): string => strtoupper($message->role).":\n{$message->content}")
            ->implode("\n\n");

        $result = $this->openAi->structured(
            $conversation,
            'conversation_summary',
            'Résume fidèlement cette conversation. Conserve les contraintes de nombre, difficulté, langue et types, les identifiants des questions mentionnées, les décisions et les modifications acceptées. N’ajoute aucune information.',
            [['role' => 'user', 'content' => $history]],
            [
                'type' => 'object',
                'required' => ['summary'],
                'properties' => [
                    'summary' => ['type' => 'string'],
                ],
                'additionalProperties' => false,
            ],
        );

        $conversation->update([
            'summary' => (string) ($result['summary'] ?? ''),
            'summarized_through_message' => $lastMessage->id,
        ]);

        return $conversation->refresh();
    }
}
