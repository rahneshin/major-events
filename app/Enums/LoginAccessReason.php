<?php

declare(strict_types=1);

namespace App\Enums;

/** چرا یک شماره اجازه‌ی ورود دارد؛ `null` یعنی اجازه ندارد. */
enum LoginAccessReason: string
{
    case User = 'user';
    case Invited = 'invited';
    case Open = 'open';
}
