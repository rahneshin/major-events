<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

use App\Services\Ai\Contracts\LlmClient;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Anthropic Messages API؛ خروجی ساختاریافته با «tool اجباری»:
 * مدل مجبور است ابزاری با `input_schema` همان Schema را صدا بزند و `input` آن JSON خروجی است.
 */
final class AnthropicLlmClient implements LlmClient
{
    public function isConfigured(): bool
    {
        return filled(config('ai.anthropic.api_key')) && filled(config('ai.anthropic.model'));
    }

    public function provider(): string
    {
        return 'anthropic';
    }

    public function model(): string
    {
        return (string) config('ai.anthropic.model');
    }

    public function generate(LlmRequest $request): LlmResponse
    {
        if (! $this->isConfigured()) {
            throw new LlmException('not_configured');
        }

        $config = (array) config('ai.anthropic');

        $payload = [
            'model' => (string) $config['model'],
            'max_tokens' => $request->maxTokens,
            'system' => $request->system,
            'messages' => [['role' => 'user', 'content' => $request->user]],
            'tools' => [[
                'name' => $request->schemaName,
                'description' => 'Return the structured result exactly in this schema.',
                'input_schema' => $request->schema,
            ]],
            'tool_choice' => ['type' => 'tool', 'name' => $request->schemaName],
        ];

        if ($request->temperature !== null) {
            $payload['temperature'] = $request->temperature;
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => (string) $config['api_key'],
                'anthropic-version' => (string) ($config['version'] ?? '2023-06-01'),
            ])
                ->timeout((int) config('ai.timeout', 180))
                ->acceptJson()
                ->asJson()
                ->post(rtrim((string) ($config['base_url'] ?? 'https://api.anthropic.com'), '/') . '/v1/messages', $payload);
        } catch (Throwable $e) {
            throw new LlmException('http_failed', 'network_error', $e);
        }

        if (! $response->successful()) {
            throw $this->httpError($response);
        }

        $json = $response->json();
        $json = is_array($json) ? $json : [];
        $stop = isset($json['stop_reason']) && is_string($json['stop_reason']) ? $json['stop_reason'] : null;

        if ($stop === 'max_tokens') {
            throw new LlmException('truncated', 'max_tokens_reached');
        }

        $data = null;

        foreach ((array) ($json['content'] ?? []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'tool_use' && is_array($block['input'] ?? null)) {
                $data = $block['input'];

                break;
            }
        }

        if ($data === null) {
            throw new LlmException('bad_response', 'no_tool_use_block');
        }

        $usage = (array) ($json['usage'] ?? []);

        return new LlmResponse(
            data: $data,
            rawText: (string) json_encode($data, JSON_UNESCAPED_UNICODE),
            inputTokens: (int) ($usage['input_tokens'] ?? 0),
            outputTokens: (int) ($usage['output_tokens'] ?? 0),
            model: (string) ($json['model'] ?? $config['model']),
            stopReason: $stop,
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
