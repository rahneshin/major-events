<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Enums\AccountType;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * مدیریت کاربران توسط ادمین سیستم (Step 17B): افزودن کاربر مجاز، تعلیق/فعال‌سازی، اجازه‌ی میزبانی.
 * در سیستم بسته، «اضافه‌شدن توسط ادمین» همان چیزی است که اجازه‌ی ورود می‌دهد.
 */
final class AdminUserService
{
    public function create(User $admin, string $phone, ?string $name = null, ?AccountType $accountType = null, bool $canHost = true): User
    {
        $this->assertAdmin($admin);

        $normalized = PhoneNumber::normalize($phone);

        if ($normalized === null) {
            throw ValidationException::withMessages(['phone' => __('auth.invalid_phone')]);
        }

        if (User::withTrashed()->where('phone', $normalized)->exists()) {
            throw ValidationException::withMessages(['phone' => __('access.user_exists')]);
        }

        $user = new User([
            'phone' => $normalized,
            'name' => filled($name) ? trim((string) $name) : null,
            'account_type' => $accountType,
            'status' => 'active',
        ]);

        // فیلدهای حساس عمداً در $fillable نیستند
        $user->forceFill(['can_host_events' => $canHost, 'added_by' => $admin->id])->save();

        return $user;
    }

    public function setCanHost(User $admin, User $user, bool $value): void
    {
        $this->assertAdmin($admin);

        $user->forceFill(['can_host_events' => $value])->save();
    }

    public function setStatus(User $admin, User $user, string $status): void
    {
        $this->assertAdmin($admin);

        if (! in_array($status, ['active', 'suspended'], true)) {
            throw ValidationException::withMessages(['status' => __('access.bad_status')]);
        }

        // ادمین نمی‌تواند خودش یا ادمین دیگر را تعلیق کند
        if ($user->is($admin) || $user->isSuperAdmin()) {
            throw ValidationException::withMessages(['status' => __('access.cannot_change_admin')]);
        }

        $user->forceFill(['status' => $status])->save();
    }

    private function assertAdmin(User $admin): void
    {
        if (! $admin->isSuperAdmin() || ! $admin->isActive()) {
            throw new AuthorizationException;
        }
    }
}
