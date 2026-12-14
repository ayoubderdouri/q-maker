<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiTokenUsage;

class TokenUsageService
{
    /**
     * @param  array<string, mixed>  $usage
     */
    public function record(
        AiConversation $conversation,
        string $requestType,
        string $model,
        array $usage,
        string $status,
        ?AiMessage $message = null,
    ): AiTokenUsage {
        $inputTokens = (int) data_get($usage, 'input_tokens', 0);
        $outputTokens = (int) data_get($usage, 'output_tokens', 0);
        $cachedInputTokens = (int) data_get($usage, 'input_tokens_details.cached_tokens', 0);

        return $conversation->tokenUsages()->create([
            'user_id' => $conversation->user_id,
            'message_id' => $message?->id,
            'request_type' => $requestType,
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cached_input_tokens' => $cachedInputTokens,
            'estimated_cost' => $this->estimateCost(
                $model,
                $inputTokens,
                $outputTokens,
                $cachedInputTokens,
            ),
            'status' => $status,
        ]);
    }

    private function estimateCost(
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $cachedInputTokens,
    ): ?float {
        $allPricing = config('ai.openai.pricing');
        $pricing = is_array($allPricing) ? ($allPricing[$model] ?? null) : null;
        if (! is_array($pricing)
            || ! is_numeric($pricing['input_per_million'] ?? null)
            || ! is_numeric($pricing['output_per_million'] ?? null)) {
            return null;
        }

        $cachedPrice = is_numeric($pricing['cached_input_per_million'] ?? null)
            ? (float) $pricing['cached_input_per_million']
            : (float) $pricing['input_per_million'];
        $uncachedInputTokens = max(0, $inputTokens - $cachedInputTokens);

        return
            ($uncachedInputTokens / 1_000_000 * (float) $pricing['input_per_million'])
            + ($cachedInputTokens / 1_000_000 * $cachedPrice)
            + ($outputTokens / 1_000_000 * (float) $pricing['output_per_million']);
    }
}
