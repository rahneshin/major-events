<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

final class LlmRequest
{
    /**
     * @param  array<string, mixed>  $schema  JSON Schema خروجی
     * @param  array<string, mixed>  $meta  اطلاعات کمکی (مثلاً module)؛ به مدل ارسال نمی‌شود
     */
    public function __construct(
        public readonly string $system,
        public readonly string $user,
        public readonly string $schemaName,
        public readonly array $schema,
        public readonly int $maxTokens = 6000,
        public readonly ?float $temperature = null,
        public readonly array $meta = [],
    ) {}

    public function withUser(string $user): self
    {
        return new self($this->system, $user, $this->schemaName, $this->schema, $this->maxTokens, $this->temperature, $this->meta);
    }
}
