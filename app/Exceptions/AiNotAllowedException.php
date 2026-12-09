<?php

namespace App\Exceptions;

use Exception;

/** کاربر اجازه‌ی استفاده از برنامه‌ریز AI در این رویداد را ندارد (نقش یا طرح حساب) */
class AiNotAllowedException extends Exception
{
    public function __construct(string $message = '')
    {
        parent::__construct($message !== '' ? $message : __('ai.errors.not_allowed'));
    }
}
