<?php

namespace App\Exceptions;

use App\Services\Ai\Gap;
use Exception;

/** اطلاعات رویداد ناقص است؛ سؤال‌های تکمیلی باید قبل از تولید پاسخ داده شوند */
class AiInputIncompleteException extends Exception
{
    /** @param  list<Gap>  $gaps */
    public function __construct(public readonly array $gaps)
    {
        parent::__construct(__('ai.errors.incomplete'));
    }
}
