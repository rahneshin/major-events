<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** یک خلأ اطلاعاتی؛ `blocking=true` یعنی بدون تکمیل، تولید برنامه مجاز نیست. */
final class Gap
{
    public function __construct(
        public readonly string $key,
        public readonly bool $blocking,
    ) {}

    public function question(): string
    {
        return __('ai.gap.' . $this->key);
    }
}
