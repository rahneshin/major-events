<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

final class LlmResponse
{
    /** @param  array<string, mixed>  $data  JSON رمزگشایی‌شده‌ی خروجی ساختاریافته */
    public function __construct(
        public readonly array $data,
        public readonly string $rawText,
        public readonly int $inputTokens,
        public readonly int $outputTokens,
        public readonly string $model,
        public readonly ?string $stopReason = null,
    ) {}
}
