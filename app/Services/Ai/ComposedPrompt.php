<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Services\Ai\Llm\LlmRequest;

/** پرامپتِ ساخته‌شده‌ی یک ماژول + نسخه‌ی اجزا (برای لاگ) */
final class ComposedPrompt
{
    /**
     * @param  array<string, int>  $components  کلید قالب ← نسخه
     * @param  list<int>  $evidenceIds
     */
    public function __construct(
        public readonly AiModule $module,
        public readonly string $system,
        public readonly string $user,
        public readonly array $components,
        public readonly string $hash,
        public readonly array $evidenceIds,
        public readonly int $excluded,
    ) {}

    public function toRequest(int $maxTokens, ?float $temperature): LlmRequest
    {
        return new LlmRequest(
            system: $this->system,
            user: $this->user,
            schemaName: OutputSchema::NAME,
            schema: OutputSchema::schema(),
            maxTokens: $maxTokens,
            temperature: $temperature,
            meta: ['module' => $this->module->value],
        );
    }
}
