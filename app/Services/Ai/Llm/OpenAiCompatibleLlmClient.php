<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

use App\Services\Ai\Contracts\LlmClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/** هر API سازگار با OpenAI Chat Completions (OpenAI، OpenRouter، سرور محلی و …) با `response_format=json_schema`. */
final class OpenAiCompatibleLlmClient implements LlmClient
{
    public function isConfigured(): bool
    {
        return filled(config('ai.openai.api_key')) && filled(config('ai.openai.model'));
    }

    public function provider(): string
    {
        return 'openai';
    }

    public function model(): string
    {
        return (string) config('ai.openai.model');
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        if (! $this->isConfigured()) {
            throw new LlmException('not_configured');
        }

        $config = (array) config('ai.openai');
        $tokensParam = preg_replace('/[^a-z_]/', '', (string) ($config['max_tokens_param'] ?? 'max_tokens')) ?: 'max_tokens';

        $payload = [
            'model' => (string) $config['model'],
            'messages' => [
                ['role' => 'system', 'content' => $request->system],
                ['role' => 'user', 'content' => $request->user],
            ],
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => $request->schemaName, 'schema' => $request->schema, 'strict' => false],
            ],
            $tokensParam => $request->maxTokens,
        ];

        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        try {
            $response = Http::withToken((string) $config['api_key'])
                ->timeout((int) config('ai.timeout', 180))
                ->acceptJson()
                ->asJson()
                ->post(rtrim((string) ($config['base_url'] ?? 'https://api.openai.com/v1'), '/') . '/chat/completions', $payload);
        } catch (Throwable $e) {
            throw new LlmException('http_failed', 'network_error', $e);
        }

        if (! $response->successful()) {
            throw $this->httpError($response);
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $choice = (array) (($json['choices'][0] ?? null) ?: []);
        $finish = isset($choice['finish_reason']) && is_string($choice['finish_reason']) ? $choice['finish_reason'] : null;

        if ($finish === 'length') {
            throw new LlmException('truncated', 'max_tokens_reached');
        }

        $content = (string) ($choice['message']['content'] ?? '');
        $data = json_decode($content, true);

        if (! is_array($data)) {
            throw new LlmException('bad_response', 'content_is_not_json');
        }

        $usage = (array) ($json['usage'] ?? []);

        return new LlmResponse(
            data: $data,
            rawText: $content,
            inputTokens: (int) ($usage['prompt_tokens'] ?? 0),
            outputTokens: (int) ($usage['completion_tokens'] ?? 0),
            model: (string) ($json['model'] ?? $config['model']),
            stopReason: $finish,
        );
    }

    private function httpError(Response $response): LlmException
    {
        $status = $response->status();
        $message = mb_substr((string) $response->json('error.message', ''), 0, 200);
        $reason = match (true) {
            in_array($status, [401, 403], true) => 'unauthorized',
            $status === 429 => 'rate_limited',
            $status >= 500 => 'http_failed',
            default => 'bad_request',
        };

        return new LlmException($reason, 'http_' . $status . ($message !== '' ? ': ' . $message : ''));
    }
}
