<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion;

/**
 * یک سطر پیش‌نمایش تبدیل: فیلد هدف، مقدار، و «منبع» مقدار (مدل / کد / پیش‌فرض / ویرایش مدیر).
 * اگر `options` پر باشد، کاربر می‌تواند مقدار را پیش از تأیید از میان آن‌ها انتخاب کند.
 */
final class ConversionField
{
    public const SOURCE_MODEL = 'model';

    public const SOURCE_CODE = 'code';

    public const SOURCE_DEFAULT = 'default';

    public const SOURCE_EDITED = 'edited';

    /**
     * @param  array<string, string>  $options  مقدار ← برچسب (خالی = غیرقابل‌انتخاب)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly mixed $value,
        public readonly string $display,
        public readonly string $source,
        public readonly array $options = [],
    ) {}

    public function isChoice(): bool
    {
        return $this->options !== [];
    }

    public function sourceLabel(): string
    {
        return __('ai.review.source.' . $this->source);
    }
}
