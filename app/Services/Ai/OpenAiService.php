<?php

namespace App\Services\Ai;

use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class OpenAiService
{
    public function __construct(private readonly TokenUsageService $tokenUsage) {}

    /**
     * @param  list<array{role: string, content: string}>  $input
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public function structured(
        AiConversation $conversation,
        string $requestType,
        string $instructions,
        array $input,
        array $schema,
        ?AiMessage $message = null,
    ): array {
        $apiKey = (string) config('ai.openai.api_key');
        if ($apiKey === '') {
            throw new RuntimeException('OpenAI is not configured.');
        }

        $model = (string) config('ai.openai.model');
        if ($model === '') {
            throw new RuntimeException('OpenAI model is not configured.');
        }
        $body = null;

        try {
            $response = Http::baseUrl((string) config('ai.openai.base_url'))
                ->withToken($apiKey)
                ->acceptJson()
                ->timeout((int) config('ai.openai.timeout'))
                ->retry(
                    3,
                    500,
                    function (Throwable $exception): bool {
                        if ($exception instanceof ConnectionException) {
                            return true;
                        }

                        if (! $exception instanceof RequestException) {
                            return false;
                        }

                        $status = $exception->response->status();

                        return $status === 429 || $status >= 500;
                    },
                    throw: false,
                )
                ->post('/responses', [
                    'model' => $model,
                    'instructions' => $instructions,
                    'input' => $input,
                    'text' => [
                        'format' => [
                            'type' => 'json_schema',
                            'name' => 'survey_ai_result',
                            'strict' => false,
                            'schema' => $schema,
                        ],
                    ],
                ]);

            $body = $response->json();
            if (! is_array($body)) {
                throw new RuntimeException('OpenAI returned an invalid response.', $response->status());
            }

            if (! $response->successful()) {
                $messageText = data_get($body, 'error.message', 'OpenAI request failed.');
                throw new RuntimeException(
                    is_string($messageText) ? $messageText : 'OpenAI request failed.',
                    $response->status(),
                );
            }

            $text = $this->extractOutputText($body);
            $decoded = json_decode($text, true);
            if (! is_array($decoded)) {
                throw new RuntimeException('OpenAI returned invalid structured output.');
            }

            $this->tokenUsage->record(
                $conversation,
                $requestType,
                $model,
                $body['usage'] ?? [],
                'completed',
                $message,
            );

            return $decoded;
        } catch (Throwable $exception) {
            $this->tokenUsage->record(
                $conversation,
                $requestType,
                $model,
                is_array($body) ? ($body['usage'] ?? []) : [],
                'failed',
                $message,
            );

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function extractOutputText(array $body): string
    {
        if (is_string($body['output_text'] ?? null)) {
            return $body['output_text'];
        }

        foreach ((array) ($body['output'] ?? []) as $output) {
            foreach ((array) ($output['content'] ?? []) as $content) {
                if (($content['type'] ?? null) === 'output_text' && is_string($content['text'] ?? null)) {
                    return $content['text'];
                }
            }
        }

        throw new RuntimeException('OpenAI returned no output text.');
    }
}
