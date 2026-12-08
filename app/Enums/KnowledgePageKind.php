<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgePageKind: string
{
    case Page = 'page';
    case Slide = 'slide';
    case Section = 'section';
    case Sheet = 'sheet';
    case Text = 'text';

    public function label(): string
    {
        return __('knowledge.kind.' . $this->value);
    }
}
