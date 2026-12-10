## UPDATE — Step 17B — کنترل دسترسی و ثبت‌نام بسته
Status: DONE (کد و تست نوشته شد؛ اجرای migration و تست‌ها با امیر)
Branch: step/17b-closed-access (از `main` بعد از مرج Step 17)
Files created: [
  config/access.php، migration 2026_12_10_000190_add_closed_access_to_users (users.can_host_events، users.added_by، impersonation_logs)،
  Enums/LoginAccessReason، Models/ImpersonationLog، Exceptions/ReadOnlyImpersonationException،
  Services/Access/{LoginAccess, AdminUserService, ImpersonationService}، Support/ReadOnlyGuard،
  Http/Middleware/ReadOnlyWhileImpersonating، Http/Controllers/ImpersonationController،
  Livewire/Admin/Users (+ view)، components/impersonation-banner، lang/fa/access.php،
  tests/Feature/Access/{ClosedRegistrationTest, AdminUsersTest, ImpersonationTest}.php،
  docs/ai/04-ACCESS-CONTROL.md، docs/ai/05-AI-ROADMAP.md
]
Files modified: [OtpService (بررسی دسترسی در send/verify)، User (canHostEvents)، EventPolicy/OrganizationPolicy (create)، EventIndex/Dashboard (canCreate)، EnsureAccountTypeSelected (مسیر مجاز)، AppServiceProvider (قفل فقط‌خواندنی)، bootstrap/app.php، routes/web.php، layouts admin/app/guest، phone-login.blade، phpunit.xml (REGISTRATION_OPEN=true برای تست‌های قدیمی)، docs/ai/11-STEPS-PART2.md و 90-PROGRESS.md]
Migrations: [2026_12_10_000190_add_closed_access_to_users]
Routes added: [GET /admin/users، POST /admin/users/{uuid}/impersonate، POST /impersonation/stop]
Decisions: [
  - REGISTRATION_OPEN پیش‌فرض false؛ کاربران موجود دست‌نخورده می‌مانند (برای مسدودکردن، از /admin/users).
  - شماره‌ی غیرمجاز: بدون کد/پیامک، پاسخ ظاهراً موفق (ضد شمارش کاربران)، محدودیت نرخ فعال، لاگ notice.
  - دعوت‌شده (معلق و معتبر) وارد می‌شود ولی can_host_events=false (قابل‌تغییر با ACCESS_INVITED_CAN_HOST یا توسط ادمین).
  - مشاهده‌ی فقط‌خواندنی با قفل سطح داده (Eloquent + SQL) نه UI؛ انقضای خودکار؛ لاگ کامل.
]
Known issues / TODO: [
  - اگر صفحه‌ای هنگام مشاهده چیزی می‌نویسد (مثلاً علامت خوانده‌شدن اعلان)، ۴۰۳ می‌دهد؛ باید همان نوشتن حذف/مشروط شود.
  - `DB::beforeExecuting` در بوت داخل try/catch است؛ اگر روی نسخه‌ی Laravel موجود نباشد فقط لایه‌ی Eloquent فعال می‌ماند (تست ImpersonationTest این را آشکار می‌کند).
  - نمایش لاگ مشاهده‌ها در پنل ادمین → Step 20.
]
Next suggested step: 18A — بازبینی پیشنهادها + رجیستری تبدیل‌گرها (طراحی در 05-AI-ROADMAP.md)
