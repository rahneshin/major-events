<?php

declare(strict_types=1);

namespace App\Services\Ai\Llm;

use RuntimeException;
use Throwable;

/**
 * reason ∈ not_configured | unauthorized | bad_request | rate_limited | http_failed | bad_response | truncated
 */
final class LlmException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message = '', ?Throwable $previous = null)
    {
        parent::__construct($message !== '' ? $message : $reason, 0, $previous);
    }

    /** خطای موقت/خروجی خراب ← یک بار دیگر امتحان می‌شود؛ بقیه بی‌فایده‌اند */
    public function isRetryable(): bool
    {
        return in_array($this->reason, ['http_failed', 'rate_limited', 'bad_response'], true);
    }
}
