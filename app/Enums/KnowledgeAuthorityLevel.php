<?php

declare(strict_types=1);

namespace App\Enums;

/** سطح اعتبار منبع: A بالاترین، D پایین‌ترین */
enum KnowledgeAuthorityLevel: string
{
    case A = 'A';
    case B = 'B';
    case C = 'C';
    case D = 'D';

    public function label(): string
    {
        return __('knowledge.authority.' . $this->value);
    }
}
