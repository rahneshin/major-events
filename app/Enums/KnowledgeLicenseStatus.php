<?php

declare(strict_types=1);

namespace App\Enums;

/** وضعیت مجوز استفاده؛ null در دیتابیس = «نامشخص» (حدس زده نمی‌شود) */
enum KnowledgeLicenseStatus: string
{
    case Owned = 'owned';
    case Licensed = 'licensed';
    case OpenLicense = 'open_license';
    case Restricted = 'restricted';

    public function label(): string
    {
        return __('knowledge.license.' . $this->value);
    }
}
