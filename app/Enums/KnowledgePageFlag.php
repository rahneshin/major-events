<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgePageFlag: string
{
    case Irrelevant = 'irrelevant';
    case Outdated = 'outdated';
    case ForeignJurisdiction = 'foreign_jurisdiction';
    case ExtractionError = 'extraction_error';

    public function label(): string
    {
        return __('knowledge.flag.' . $this->value);
    }

    public function badgeColor(): string
    {
        return match ($this) {
            self::Irrelevant => 'warning',
            self::Outdated => 'warning',
            self::ForeignJurisdiction => 'primary',
            self::ExtractionError => 'danger',
        };
    }
}
