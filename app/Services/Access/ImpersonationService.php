<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Models\ImpersonationLog;
use App\Models\User;
use App\Support\ReadOnlyGuard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * «مشاهده به‌جای کاربر» (Step 17B): ادمین سیستم وارد حساب یک کاربر می‌شود تا رویدادهایش را ببیند،
 * ولی هیچ تغییری نمی‌تواند بدهد (قفل `ReadOnlyGuard`). هر نشست ثبت می‌شود و خودکار منقضی می‌شود.
 */
final class ImpersonationService
{
    public const SESSION_ADMIN = 'impersonator_id';

    public const SESSION_LOG = 'impersonation_log_id';

    public const SESSION_STARTED = 'impersonation_started_at';

    public function isActive(): bool
    {
        return session()->has(self::SESSION_ADMIN);
    }

    /** @throws InvalidArgumentException */
    public function start(User $admin, User $target, ?string $ip = null, ?string $userAgent = null): ImpersonationLog
    {
        if (! $admin->isSuperAdmin() || ! $admin->isActive()) {
            throw new InvalidArgumentException(__('access.imp_not_allowed'));
        }

        if ($this->isActive()) {
            throw new InvalidArgumentException(__('access.imp_already'));
        }

        if ($admin->is($target) || $target->isSuperAdmin() || ! $target->isActive()) {
            throw new InvalidArgumentException(__('access.imp_bad_target'));
        }

        $log = ImpersonationLog::query()->create([
            'admin_id' => $admin->id,
            'target_id' => $target->id,
            'ip' => $ip,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
            'started_at' => now(),
        ]);

        // بدون remember؛ Auth::login شناسه‌ی نشست را هم عوض می‌کند (session fixation)
        Auth::login($target);

        session()->put([
            self::SESSION_ADMIN => $admin->id,
            self::SESSION_LOG => $log->id,
            self::SESSION_STARTED => now()->toIso8601String(),
        ]);

        return $log;
    }

    /** ادمین را برمی‌گرداند؛ اگر نشست مشاهده‌ای نبود null */
    public function stop(string $reason = 'manual'): ?User
    {
        $adminId = session(self::SESSION_ADMIN);

        if ($adminId === null) {
            return null;
        }

        // قبل از هر نوشتن در DB قفل خاموش شود (ثبت پایان نشست یک نوشتن است)
        ReadOnlyGuard::deactivate();

        $logId = session(self::SESSION_LOG);

        if ($logId !== null) {
            ImpersonationLog::query()->whereKey($logId)->update([
                'ended_at' => now(),
                'ended_reason' => $reason,
            ]);
        }

        session()->forget([self::SESSION_ADMIN, self::SESSION_LOG, self::SESSION_STARTED]);

        $admin = User::query()->find($adminId);

        if ($admin !== null && $admin->isSuperAdmin() && $admin->isActive()) {
            Auth::login($admin);

            return $admin;
        }

        Auth::logout();
        session()->invalidate();

        return null;
    }

    public function expired(): bool
    {
        $started = session(self::SESSION_STARTED);

        if (! is_string($started)) {
            return true;
        }

        $max = max(1, (int) config('access.impersonation.max_minutes', 60));

        return Carbon::parse($started)->addMinutes($max)->isPast();
    }
}
