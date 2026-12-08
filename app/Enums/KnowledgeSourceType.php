<?php

declare(strict_types=1);

namespace App\Enums;

enum KnowledgeSourceType: string
{
    case Book = 'book';
    case Slides = 'slides';
    case Article = 'article';
    case Regulation = 'regulation';
    case Report = 'report';
    case Template = 'template';
    case Other = 'other';

    public function label(): string
    {
        return __('knowledge.type.' . $this->value);
    }
}
