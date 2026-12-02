<?php

use App\Models\Event;
use App\Models\User;
use App\Services\BudgetService;
use App\Services\RiskService;

/**
 * Helper های تست Step 14 (پیشوند `ex_`). هر فایل تست آن را `require_once` می‌کند
 * تا تنها هم قابل اجرا باشد (`php artisan test tests/Feature/Export/X.php`).
 */

/** رویداد نمونه با وظیفه، خط بودجه و ریسک (حساب سازمانی ← همه‌ی قابلیت‌ها) */
function ex_event(User $owner): Event
{
    $event = tk_event($owner);
    $event->update(['title' => 'لیگ فوتسال & «دانشگاه»', 'city' => 'کرج']);

    tk_task($event, $owner, ['title' => 'هماهنگی سالن <مرکزی>']);
    tk_task($event, $owner, ['title' => 'چاپ برگه‌ها']);

    app(BudgetService::class)->addLine($event, $owner, [
        'type' => 'expense',
        'category' => 'venue',
        'name' => 'اجاره سالن',
        'planned_amount' => 5_000_000,
    ]);

    app(RiskService::class)->create($event, $owner, [
        'title' => 'ازدحام ورودی',
        'category' => 'crowd',
        'likelihood' => 3,
        'impact' => 4,
    ]);

    return $event->fresh();
}
