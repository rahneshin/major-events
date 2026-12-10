<?php

declare(strict_types=1);

namespace App\Support;

use App\Exceptions\ReadOnlyImpersonationException;

/**
 * قفل «فقط‌خواندنی» برای مشاهده‌ی به‌جای کاربر (Step 17B).
 * دو لایه‌ی مستقل در سطح داده (نه UI):
 *  ۱) هر دستور SQL نوشتنی (insert/update/delete/…) رد می‌شود، مگر جدول‌های session و cache.
 *  ۲) هر رویداد ذخیره/حذف مدل Eloquent رد می‌شود.
 * وضعیت فقط در همان درخواست فعال است و middleware در ابتدا و انتهای هر درخواست آن را خاموش می‌کند.
 */
final class ReadOnlyGuard
{
    private static bool $active = false;

    public static function activate(): void
    {
        self::$active = true;
    }

    public static function deactivate(): void
    {
        self::$active = false;
    }

    public static function isActive(): bool
    {
        return self::$active;
    }

    public static function inspectSql(string $sql): void
    {
        if (! self::$active) {
            return;
        }

        if (preg_match('/^\s*(insert|update|delete|truncate|alter|drop|create|merge|copy|grant|revoke|replace)\b/i', $sql) !== 1) {
            return;
        }

        // نوشتن‌های فنیِ فریم‌ورک که داده‌ی کسب‌وکار نیستند
        if (preg_match('/^\s*(insert\s+into|update|delete\s+from)\s+"?(sessions|cache|cache_locks)"?(\s|\()/i', $sql) === 1) {
            return;
        }

        throw new ReadOnlyImpersonationException;
    }

    public static function inspectModelEvent(): void
    {
        if (self::$active) {
            throw new ReadOnlyImpersonationException;
        }
    }
}
