<?php

namespace App\Providers;

use App\Models\Committee;
use App\Models\Event;
use App\Models\KnowledgeSource;
use App\Models\Milestone;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Policies\CommitteePolicy;
use App\Policies\EventPolicy;
use App\Policies\KnowledgeSourcePolicy;
use App\Policies\MilestonePolicy;
use App\Policies\OrganizationPolicy;
use App\Policies\TaskPolicy;
use App\Services\Ai\Conversion\ConverterRegistry;
use App\Services\EntitlementService;
use App\Services\Knowledge\Contracts\DocumentExtractor;
use App\Services\Knowledge\Extraction\HttpDocumentExtractor;
use App\Services\Knowledge\Extraction\LocalDocumentExtractor;
use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\NullSmsGateway;
use App\Services\Sms\SmsGateway;
use App\Support\ReadOnlyGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(EntitlementService::class);

        // Step 18A: رجیستری تبدیل‌گرهای پیشنهاد AI (فهرست از config/ai.php)
        $this->app->singleton(ConverterRegistry::class);

        // Step 15: استخراج متن منابع دانش (قابل تعویض با سرویس بیرونی در آینده)
        $this->app->bind(
            DocumentExtractor::class,
            fn () => config('knowledge.extractor.driver') === 'http'
                ? new HttpDocumentExtractor
                : new LocalDocumentExtractor,
        );

        $this->app->bind(SmsGateway::class, function () {
            return match (config('sms.driver', 'log')) {
                'null' => new NullSmsGateway,
                default => new LogSmsGateway,
            };
        });
    }

    public function boot(): void
    {
        // تضمین فارسی بودن زبان برنامه، مستقل از .env یا کش کانفیگ قدیمی
        app()->setLocale('fa');

        Gate::policy(Organization::class, OrganizationPolicy::class);
        Gate::policy(Event::class, EventPolicy::class);
        Gate::policy(Committee::class, CommitteePolicy::class);
        Gate::policy(Task::class, TaskPolicy::class);
        Gate::policy(Milestone::class, MilestonePolicy::class);
        Gate::policy(KnowledgeSource::class, KnowledgeSourcePolicy::class);

        // Step 17B: قفل فقط‌خواندنی «مشاهده به‌جای کاربر» — دو لایه‌ی مستقل در سطح داده
        $this->registerReadOnlyGuard();

        // لایه‌ی چهارم دسترسی: ادمین سیستم (/admin و /system)
        Gate::define('access-admin', fn (User $user): bool => $user->isSuperAdmin() && $user->isActive());

        Blade::if('feature', function (string $feature) {
            $user = Auth::user();

            if ($user === null) {
                return false;
            }

            return app(EntitlementService::class)->can($user, $feature);
        });
    }

    private function registerReadOnlyGuard(): void
    {
        // لایه‌ی ۱: هر رویداد ذخیره/حذف/بازیابی مدل
        EventFacade::listen(
            ['eloquent.saving: *', 'eloquent.deleting: *', 'eloquent.restoring: *', 'eloquent.forceDeleting: *'],
            function (): void {
                ReadOnlyGuard::inspectModelEvent();
            },
        );

        // لایه‌ی ۲: هر دستور SQL نوشتنی (شامل query builder)؛ قبل از اجرا
        try {
            DB::beforeExecuting(function (string $query): void {
                ReadOnlyGuard::inspectSql($query);
            });
        } catch (\Throwable) {
            // اتصال دیتابیس هنگام بوت در دسترس نیست (مثلاً package:discover)؛ لایه‌ی ۱ همچنان فعال است
        }
    }
}
