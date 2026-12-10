<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\LoginAccessReason;
use App\Models\EventInvitation;
use App\Models\OrganizationInvitation;
use App\Models\User;

/**
 * «چه شماره‌ای اجازه‌ی ورود دارد؟» (Step 17B)
 *  ۱) کاربری که از قبل در سیستم هست (ادمین اضافه کرده یا قبلاً عضو بوده)
 *  ۲) شماره‌ای که دعوت‌نامه‌ی معلق (رویداد/سازمان) دارد
 *  ۳) هر شماره، فقط اگر ثبت‌نام عمومی باز باشد (REGISTRATION_OPEN=true)
 */
final class LoginAccess
{
    public function reasonFor(string $normalizedPhone): ?LoginAccessReason
    {
        if (User::query()->where('phone', $normalizedPhone)->exists()) {
            return LoginAccessReason::User;
        }

        if (config('access.allow_invited') && $this->hasPendingInvitation($normalizedPhone)) {
            return LoginAccessReason::Invited;
        }

        if (config('access.registration_open')) {
            return LoginAccessReason::Open;
        }

        return null;
    }

    public function hasPendingInvitation(string $normalizedPhone): bool
    {
        $event = EventInvitation::query()
            ->where('phone', $normalizedPhone)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->exists();

        if ($event) {
            return true;
        }

        return OrganizationInvitation::query()
            ->where('phone', $normalizedPhone)
            ->where('status', 'pending')
            ->where('expires_at', '>', now())
            ->exists();
    }

    /** کاربری که تازه ساخته می‌شود چه اجازه‌ای برای ساخت رویداد/سازمان دارد */
    public function canHostFor(LoginAccessReason $reason): bool
    {
        return match ($reason) {
            LoginAccessReason::Invited => (bool) config('access.invited_can_host'),
            default => true,
        };
    }
}
