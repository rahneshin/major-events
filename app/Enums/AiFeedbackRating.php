<?php

declare(strict_types=1);

namespace App\Enums;

/** بازخورد کاربر روی کیفیت یک پیشنهاد AI (Step 18A). */
enum AiFeedbackRating: string
{
    case Useful = 'useful';
    case Wrong = 'wrong';
    case Irrelevant = 'irrelevant';

    public function label(): string
    {
        return __('ai.feedback.' . $this->value);
    }
}
