<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgeScope: string
{
    case Global = 'global';
    case Organization = 'organization';

    public function label(): string
    {
        return __('knowledge.scope.' . $this->value);
    }
}
