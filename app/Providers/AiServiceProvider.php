<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Llm\AnthropicLlmClient;
use App\Services\Ai\Llm\FakeLlmClient;
use App\Services\Ai\Llm\OpenAiCompatibleLlmClient;
use Illuminate\Support\ServiceProvider;

class AiServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(LlmClient::class, fn () => match (config('ai.driver')) {
            'fake' => new FakeLlmClient,
            'openai' => new OpenAiCompatibleLlmClient,
            default => new AnthropicLlmClient,
        });
    }
}
