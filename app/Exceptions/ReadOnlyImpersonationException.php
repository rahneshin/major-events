<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** هر نوشتن در دیتابیس هنگام «مشاهده به‌جای کاربر» با این خطا (۴۰۳) رد می‌شود */
class ReadOnlyImpersonationException extends HttpException
{
    public function __construct()
    {
        parent::__construct(403, __('access.read_only'));
    }
}
