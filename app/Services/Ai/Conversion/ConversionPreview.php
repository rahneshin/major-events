<?php

declare(strict_types=1);

namespace App\Services\Ai\Conversion;

/**
 * پیش‌نمایش فیلد‌به‌فیلد پیش از تبدیل. `blockedReason` پر باشد یعنی همین الان نمی‌شود تبدیل کرد
 * (مثلاً بودجه‌ی قفل‌شده)؛ UI دکمه را غیرفعال و دلیل را نشان می‌دهد.
 */
final class ConversionPreview
{
    /**
     * @param  list<ConversionField>  $fields
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly array $fields,
        public readonly array $warnings = [],
        public readonly ?string $blockedReason = null,
    ) {}

    public function isBlocked(): bool
    {
        return $this->blockedReason !== null;
    }

    public function field(string $name): ?ConversionField
    {
        foreach ($this->fields as $field) {
            if ($field->name === $name) {
                return $field;
            }
        }

        return null;
    }
}
