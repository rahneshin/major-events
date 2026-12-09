<?php

declare(strict_types=1);

namespace App\Services\Ai\Contracts;

use App\Services\Ai\Llm\LlmException;
use App\Services\Ai\Llm\LlmRequest;
use App\Services\Ai\Llm\LlmResponse;

/**
 * مرز تعویض‌پذیر ارائه‌دهنده‌ی مدل. خروجی همیشه «ساختاریافته» (JSON مطابق Schema) است؛
 * اعتبارسنجی نهایی و کنترل ارجاع‌ها کار لایه‌ی بالاتر است، نه ارائه‌دهنده.
 */
interface LlmClient
{
    /** @throws LlmException */
    public function generate(LlmRequest $request): LlmResponse;

    /** آیا کلید/تنظیمات لازم موجود است (بدون هیچ فراخوانی شبکه) */
    public function isConfigured(): bool;

    public function provider(): string;

    public function model(): string;
}
