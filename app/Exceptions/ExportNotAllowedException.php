<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * درخواست خروجی رد شد (دسترسی، طرح حساب یا سقف درخواست). پیام فارسی و قابل‌نمایش به کاربر است.
 */
class ExportNotAllowedException extends RuntimeException
{
    public static function forbidden(): self
    {
        return new self(__('export.errors.forbidden'));
    }

    public static function planDoesNotInclude(string $formatLabel): self
    {
        return new self(__('export.errors.plan', ['format' => $formatLabel]));
    }

    public static function rateLimited(): self
    {
        return new self(__('export.errors.rate_limited'));
    }
}
