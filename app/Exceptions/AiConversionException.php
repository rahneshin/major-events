<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** خطای قابل‌نمایش به کاربر در بازبینی/تبدیل پیشنهادهای AI (Step 18A). پیام همیشه ترجمه‌شده است. */
class AiConversionException extends RuntimeException
{
    public static function notApproved(): self
    {
        return new self(__('ai.review.err_not_approved'));
    }

    public static function expertConfirmationRequired(): self
    {
        return new self(__('ai.review.err_expert_required'));
    }

    public static function alreadyConverted(): self
    {
        return new self(__('ai.review.err_already_converted'));
    }

    public static function converterUnknown(string $key): self
    {
        return new self(__('ai.review.err_converter_unknown', ['key' => $key]));
    }

    public static function converterUnsupported(): self
    {
        return new self(__('ai.review.err_converter_unsupported'));
    }

    public static function locked(): self
    {
        return new self(__('ai.review.err_locked_after_conversion'));
    }

    public static function batchNotConfirmed(): self
    {
        return new self(__('ai.review.err_batch_not_confirmed'));
    }

    public static function invalidEdit(string $field): self
    {
        return new self(__('ai.review.err_invalid_edit', ['field' => __('ai.review.field.' . $field)]));
    }
}
