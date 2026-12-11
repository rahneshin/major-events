# 90 — PROGRESS (وضعیت پروژه، Manifest فایل‌ها، Decision Log، Changelog)

> **این فایل منبع حقیقت وضعیت پروژه است.** بعد از هر مرحله، بلوک `UPDATE` را در «Changelog» بچسبان، جدول وضعیت، Manifest و جدول Routeها را به‌روز کن، سپس commit کن.
> **به چت‌بات:** وضعیت واقعی مخزن را فقط از همین فایل و کد واقعی بخوان. اگر چیزی اینجا نیست، فرض نکن وجود دارد. **کد واقعی بر هر سندی برای «چه چیزی الان وجود دارد» برتری دارد.**

---

## ۱. خلاصه‌ی فنی فعلی

| مورد | مقدار |
|---|---|
| نسخه‌ی PHP (در `composer.json`/CI) | `^8.3` / 8.3 — ⚠️ **ولی `composer.lock` بسته‌هایی با نیاز PHP ≥ 8.4 دارد** (مشکل ۷؛ در 06B تعیین تکلیف شود) |
| Laravel | constraint `^13.17`؛ **نسخه‌ی قفل‌شده v13.43.0** |
| Livewire | v4.4.8 (قفل‌شده) |
| Pest / Larastan / Pint | 5.3.7 / 3.15.0 / 1.32.3 (قفل‌شده) |
| دیتابیس | SQLite (تا Step 16) |
| مخزن Git | https://github.com/rahneshin/major-events |
| شاخه‌ی کاری فعلی | `step/11-sponsorship` (روی سر `fix/panel-review`؛ قبلاً `step/10-final-calender`) (از سر `feat/hr-invite` @ `e775e53`؛ شامل 01 تا 07 + UI-2 + 06B + 08a + 09 + 08b/08c + منابع انسانی + 10) |
| شاخه‌ی اصلی | `main` — هنوز فقط Step 00؛ **مرج نشده** (مشکل ۴) |
| آخرین مرحله‌ی DONE | **14** (خروجی PDF/Word/Excel؛ کد و تست نوشته شد، **اجرا توسط امیر**)، **12** (مسابقات 12A–12F؛ همه نوشته و اعمال شد، تست‌ها اجرا نشده)، **13** (داشبورد و اعلان‌ها؛ کد و تست نوشته شد، **اجرا توسط امیر**)، **11** (اسپانسرینگ و بازاریابی)، **10** (ریسک)، **منابع انسانی** (`feat/hr-invite`)، **08b + 08c**، 09، 08a، 06B، 07، UI-2 |
| مرحله‌ی بعدی | **15** (پایگاه دانش: آپلود، شناسنامه، استخراج، کنترل کیفیت) — بعد از اجرا و سبز شدن 12 و 14 روی سیستم امیر و مرج به `main` |
| تاریخ آخرین به‌روزرسانی | ۱۴۰۵/۰۹/۰۹ (Step 14: خروجی؛ هم‌زمان Step 12 کامل ثبت شد) |

### توپولوژی شاخه‌ها (بررسی‌شده با `git merge-base --is-ancestor`)

زنجیره‌ی خطی: `main`(Step 00) ← `step/01-ui-rtl-jalali` ← `step/02-otp-login` ← `step/03-account-type-entitlement` ← `step/04-organizations` ← `feat/modern-panels-frontend` ← `step/05-events-core` ← `step/06-event-members` ← `step/07-committees` ← **`step/08-dashboard-site-template`** (= UI-2 + docs).

| شاخه | در زنجیره‌ی اصلی؟ | توضیح |
|---|---|---|
| `step/01` … `step/04-organizations` | ✅ | هسته‌ی ورود/حساب/سازمان |
| `feat/modern-panels-frontend` | ✅ | فرانت اولیه، `/app`، شل `/admin` |
| `step/05-events-core`، `step/06-event-members`، `step/07-committees` | ✅ | رویداد، اعضا، کمیته |
| `step/08-dashboard-site-template` | ✅ (سر زنجیره) | **UI-2: بازطراحی قالب؛ نام شاخه با «Step 08 وظایف» تداخل دارد — فقط نام است** |
| `step/04-system-dashboard` | ❌ **جدا** | مسیر `/system` + `System\SystemDashboard`؛ در زنجیره نیست و Gate ندارد → تکلیف در 06B |

> قاعده: شاخه‌ی Step وظایف را `step/08-tasks` (یا `step/08a-tasks-core`) از سر زنجیره بساز تا با شاخه‌ی قالب اشتباه نشود.

---

## ۲. جدول وضعیت مراحل

وضعیت‌ها: ⬜ شروع‌نشده · 🟨 در حال انجام · ✅ انجام‌شده · 🟥 مسدود

| # | مرحله | وضعیت | شاخه | تست‌ها | توضیح |
|---|---|---|---|---|---|
| 00 | نصب Laravel، Git، محیط | ✅ | step/00-tooling-and-locale | سبز | Pest + Larastan + Livewire + locale fa + CI |
| 01 | زیرساخت UI/RTL/جلالی | ✅ | step/01-ui-rtl-jalali | سبز | لایوت RTL، کامپوننت‌ها، Jalali، PhoneNumber |
| 02 | ورود با موبایل (OTP) | ✅ | step/02-otp-login | سبز | OTP، Livewire، rate-limit، driver log |
| 03 | نوع حساب و Entitlement | ✅ | step/03-account-type-entitlement | سبز + دستی | onboarding، plans.php، ارتقا |
| 04 | سازمان مجازی و اعضا | ✅ | step/04-organizations | Pest | سازمان، دعوت، نقش، انتقال مالکیت |
| UI | فرانت + پنل کاربر + شل ادمین | ✅ | feat/modern-panels-frontend | دستی | landing، /app، /admin، motion |
| 05 | رویداد (هسته) | ✅ | step/05-events-core | دستی | CRUD، اهداف، وضعیت، هاب |
| 06 | اعضا و نقش‌های رویداد | ✅ | step/06-event-members | دستی | event_user، دعوت، activity_logs |
| 07 | کمیته‌ها | ✅ | step/07-committees | Pest نوشته شده | طبق اعلام امیر انجام‌شده؛ **نتیجه‌ی `php artisan test` در PROGRESS ثبت نشده — امیر ثبت کند** |
| UI-2 | بازطراحی قالب «Lane lines» | ✅ | step/08-dashboard-site-template | دستی | توکن‌های pool/ink/flag/signal، لندینگ، داشبورد، لیست رویدادها |
| **06B** | **تثبیت و امنیت پایه** | ✅ (پچ آماده؛ تست‌ها را امیر اجرا کند) | step/06b-hardening | Pest نوشته شد | gate ادمین، `/system`، توکن دعوت هش، rate-limit، تست امنیت/نشت، Larastan در CI، pin PHP، seeder |
| 08a | وظایف: دیتابیس و منطق | ✅ (پچ آماده؛ اجرا با امیر) | step/08-tasks | Pest نوشته شد | tasks، وابستگی (DFS)، blocked خودکار، Policy، پیوست خصوصی، Milestone، پیشرفت |
| 08b | وظایف: تب رابط | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/08b-08c-tasks-ui | Pest (Livewire) نوشته شد | تب «وظایف»: لیست+فیلتر، فرم، پنل جزئیات (زیروظیفه، پیش‌نیاز، کامنت، پیوست)، نقاط عطف، پیشرفت |
| 08c | Kanban، تقویم، وظایف من، یادآور | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/08b-08c-tasks-ui | Pest نوشته شد | کانبان (drag بومی + منوی وضعیت)، تقویم شمسی، صفحه‌ی «وظایف من»، `tasks:remind` + اعلان |
| 09 | بودجه و درآمد | ✅ (کد و تست نوشته شد؛ اجرای تست‌ها و migration با امیر) | step/09-budget | Pest نوشته شد | خطوط، تراکنش، رسید، نسخه‌ی مصوب/قفل، هشدار اضافه‌هزینه، سربه‌سر؛ تب «بودجه» در هاب رویداد |
| 10 | ریسک و حادثه | ✅ (کد و تست نوشته شد؛ اجرای تست‌ها و migration با امیر) | step/10-risk | Pest نوشته شد | ثبت ریسک با امتیاز احتمال×اثر، ماتریس ۵×۵ (سازمانی)، چک‌لیست‌های پیشنهادی (پزشکی/آب‌وهوا/جمعیت/تخلیه)، وظیفه‌ی کنترلی، ثبت حادثه؛ تب «ریسک» در هاب رویداد |
| 11 | اسپانسرینگ و بازاریابی | ✅ (کد و تست نوشته شد؛ اجرای تست‌ها و migration با امیر) | step/11-sponsorship | Pest نوشته شد | اسپانسر با وضعیت‌های جذب→قرارداد→تحویل، دارایی با موجودی، بسته‌ی اسپانسری، پیگیری تعهد با هشدار موعد و مدرک، پیوند به وظیفه‌ی روز رویداد؛ برنامه‌ی بازاریابی، تقویم محتوا (قبل/حین/بعد) و KPI؛ تب‌های «اسپانسرینگ» و «بازاریابی»؛ فقط حساب سازمانی |
| 12 | مسابقات (12A–12F) | ✅ (کد نوشته و اعمال شد؛ اجرای migration و تست‌ها با امیر) | step/12de-combined (+ پچ 12F اعمال‌شده روی سیستم امیر؛ فیکس تداخل Jalali را امیر خودش انجام داد) | Pest نوشته شد | قالب‌ها و ثبت‌نام، قرعه (تصادفی/سید)، لیگ و رده‌بندی، ثبت/تأیید نتیجه، حذفی تک‌شکست و گروهی←حذفی، ورزش رتبه‌ای (heats) و جدول مدال، صفحه‌ی عمومی `/c/{token}`، حذفی دوشکست، زمان‌بندی خودکار زمین/ساعت، رتبه‌ی نهایی چندمرحله‌ای، `tasks.competition_id`؛ تب «مسابقات» |
| 13 | داشبورد و اعلان | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/13-dashboard-notifications | Pest نوشته شد | داشبورد رویداد (تب)، داشبورد خانه (وظایف من + دعوت‌ها)، اعلان‌ها (database + sms)، ترجیحات، سقف پیامک، Job صف‌شده با retry/backoff، زنگوله، مرکز کنترل روز رویداد |
| 14 | خروجی گرفتن | ✅ (کد و تست نوشته شد؛ نصب بسته‌ها، migration و تست‌ها با امیر) | step/14-export | Pest نوشته شد | گزارش «برنامه‌ی رویداد / وظایف / بودجه / رجیستر ریسک» به PDF فارسی (mPDF + Vazirmatn)، Excel (PhpSpreadsheet) و Word (PhpWord)؛ تولید در Job (در local هم‌زمان)؛ دانلود با لینک امضاشده‌ی موقت + Policy؛ حساب عادی فقط PDF بدون لوگو؛ تب «خروجی»؛ `exports:prune` روزانه |
| 15 | پایگاه دانش: آپلود/استخراج | ✅ | | | جزئیات: `progress-updates/step-15*.md` |
| 16 | Chunk/Embedding/جست‌وجو | ✅ | | | جزئیات: `progress-updates/step-16*.md` |
| 17 | Prompt Composer و AI Planner | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/17-prompt-composer-ai-planner | Pest نوشته شد | قالب‌های نسخه‌دار A–H، بازیابی هر ماژول، خلأ اطلاعاتی، LlmClient (anthropic/openai/fake)، اعتبارسنجی Schema، کنترل ارجاع و needs_expert_review، سهمیه‌ی ماهانه، تب «برنامه‌ریز AI»، `ai:plan` و `ai:ping` |
| 17B | کنترل دسترسی و ثبت‌نام بسته | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/17b-closed-access | Pest نوشته شد | `04-ACCESS-CONTROL.md`: ورود فقط برای کاربران افزوده‌شده/دعوت‌شده، `can_host_events`، `/admin/users`، مشاهده‌ی فقط‌خواندنی |
| 18A | بازبینی پیشنهادها + رجیستری تبدیل‌گرها | ✅ (کد و تست نوشته شد؛ اجرا با امیر) | step/18a-ai-review | Pest نوشته شد | تأیید/رد/ویرایش/به‌تعویق، پیش‌نمایش و تبدیل به وظیفه/ریسک/خط بودجه/آیتم کمپین/نقطه‌ی عطف، تبدیل دسته‌ای، بازخورد، رجیستری `config('ai.converters')` |
| 18B | مشاور مسابقات (آیین‌نامه‌ی رشته) | ⬜ | | | `05-AI-ROADMAP.md` §۴؛ نیازمند برچسب رشته روی منابع |
| 18C | تصویر کلی رویداد (Context Snapshot) | ⬜ | | | `05-AI-ROADMAP.md` §۵ |
| 18D | چت‌بات رویداد | ⬜ | | | `05-AI-ROADMAP.md` §۶؛ بعد از 18C |
| 19 | ارزیابی پسارویداد | ⬜ | | | |
| 20 | پنل ادمین و امنیت (Filament) | ⬜ | | | شل ساده در /admin موجود است (بدون gate) |
| 21 | PWA و بهینه‌سازی | ⬜ | | | |
| 22 | استقرار و پایلوت | ⬜ | | | |

---

## ۳. پیش‌فرض‌های محصول (قابل تغییر توسط امیر)

منبع: `config/plans.php`

| کلید | کاربر عادی | کاربر سازمانی |
|---|---|---|
| active_events | 1 | نامحدود |
| committees_per_event | 3 | نامحدود |
| members_per_event | 10 | نامحدود |
| tasks_per_event | 50 | نامحدود |
| organizations | 0 | 3 |
| knowledge_ai_requests_per_month | 0 | 100 |
| features (عادی) | `tasks_basic`, `budget_basic`, `export_pdf` | `*` |

---

## ۴. Decision Log (تصمیم‌های معماری)

| تاریخ | تصمیم | دلیل | جایگزین‌های ردشده | مرحله |
|---|---|---|---|---|
| ۱۴۰۵/۰۸/۲۹ | SQLite تا Step 16 | سادگی محلی | PostgreSQL از ابتدا | 00 |
| ۱۴۰۵/۰۸/۲۹ | ورود فقط OTP | سادگی کاربر ایرانی | ایمیل/رمز | 02 |
| ۱۴۰۵/۰۸/۲۹ | SMS driver=log | تا انتخاب سرویس | — | 02 |
| ۱۴۰۵/۰۸/۲۹ | کاهش سازمانی→عادی ممنوع | جلوگیری از نقض سقف | کاهش مشروط | 03 |
| ۱۴۰۵/۰۸/۲۹ | محدودیت‌ها فقط EntitlementService | تغییر سقف بدون کد | if پراکنده | 03 |
| ۱۴۰۵/۰۸/۲۹ | مالک سازمان فقط با transfer ترک می‌کند | یکپارچگی مالکیت | حذف آزاد مالک | 04 |
| ۱۴۰۵/۰۸/۲۹ | پنل ادمین موقت Livewire؛ Filament در Step 20 | سرعت UI اولیه | Filament از ابتدا | UI |
| ۱۴۰۵/۰۸/۲۹ | سازنده رویداد = event_owner خودکار | سادگی | نقش جدا | 05/06 |
| ۱۴۰۵/۰۸/۲۹ | گذار وضعیت با لیست مجاز در Enum | جلوگیری از وضعیت نامعتبر | free-form | 05 |
| ۱۴۰۵/۰۸/۲۹ | دعوت عضو با موبایل؛ اگر کاربر هست مستقیم عضو | UX | فقط لینک | 06 |
| ۱۴۰۵/۰۸/۳۰ | رئیس کمیته در سطح رویداد **مشتق‌شده** (`Event::roleOf`) | بدون همگام‌سازی pivot | نوشتن role در event_user | 07 |
| ۱۴۰۵/۰۸/۳۰ | حذف کمیته‌ی دارای وظیفه ممنوع | وظیفه‌ی بدون کمیته نشود | انتقال خودکار | 07 |
| ۱۴۰۵/۰۸/۳۰ | یکتایی نام کمیته در سرویس (نه DB) | softDeletes | unique در DB | 07 |
| ۱۴۰۵/۰۸/۳۰ | کلیدهای `CommitteeType` در **کد** مرجع‌اند | کد واقعی برتر است | نام‌های بلند در docs قدیمی | 07 |
| ۱۴۰۵/۰۸/۳۰ | بازطراحی قالب = مرحله‌ی **UI-2** (نه Step 08) | شماره‌ی 08 برای «وظایف» می‌ماند | تغییر شماره‌ی همه‌ی مراحل | UI-2 |
| ۱۴۰۵/۰۸/۳۰ | alias های `indigo/violet/fuchsia` → پالت `pool` در CSS | صفحات قدیمی نشکنند | بازنویسی همه‌ی صفحات | UI-2 |
| ۱۴۰۵/۰۸/۳۰ | ترتیب اجرا: 07 ← **06B** ← 08 | امنیت قبل از ماژول‌های جدید (دستور امیر) | 08 مستقیم | 06B |
| ۱۴۰۵/۰۸/۳۰ | ادمین سیستم = `users.is_super_admin` + Gate `access-admin` (middleware `can:`)؛ فقط با `php artisan user:make-admin`؛ در `$fillable` نیست؛ کاربر suspended رد می‌شود | حداقل سطح حمله | نقش از UI | 06B |
| ۱۴۰۵/۰۸/۳۰ | `/system` با cherry-pick فایل‌های `step/04-system-dashboard` + همان Gate (گزینه‌ی الف) | پیش‌فرض سند | ادغام در /admin | 06B |
| ۱۴۰۵/۰۸/۳۰ | توکن دعوت رویداد = SHA-256 در `token_hash` (قابل جست‌وجو با `findByToken` + `hash_equals`)؛ توکن خام فقط در `$invitation->plainToken` همان درخواست | یکسان‌سازی با دعوت سازمان و امکان لینک در Step 13 | bcrypt (غیرقابل جست‌وجو) | 06B |
| ۱۴۰۵/۰۸/۳۰ | rate-limit دعوت: ۲۰ دعوت در ساعت برای هر کاربر (رویداد و سازمان) | جلوگیری از اسپم و شمارش شماره‌ها | بدون محدودیت | 06B |
| ۱۴۰۵/۰۸/۳۰ | قفل نسخه‌ی PHP با `config.platform.php = 8.3.0` در composer.json (CI روی 8.3 می‌ماند) | حل ناسازگاری lock با 8.3 | ارتقای CI به 8.4 | 06B |
| ۱۴۰۵/۰۸/۳۰ | `redirectGuestsTo(auth.login)` در bootstrap/app.php | route با نام `login` نداریم؛ مهمان خطای ۵۰۰ می‌گرفت | تعریف alias `login` | 06B |
| ۱۴۰۵/۰۸/۳۰ | `tasks.competition_id` در 12F اضافه شود، نه 08 | جدول competitions هنوز نیست | ستون بدون FK در 08 | 08 |
| ۱۴۰۵/۰۸/۳۰ | `tasks.ai_recommendation_id` بدون FK تا Step 18 | جدول هنوز نیست | — | 08 |
| ۱۴۰۵/۰۸/۳۰ | ساب‌تسک فقط یک سطح؛ فقط `done` پیش‌نیاز را آزاد می‌کند | سادگی و پیش‌بینی‌پذیری | عمق نامحدود | 08 |
| ۱۴۰۵/۰۹/۰۱ | دسترسی بودجه در `BudgetLinePolicy` (کشف خودکار با قرارداد نام؛ بدون تغییر AppServiceProvider): `manage`/`approve` = `EventPolicy@update`؛ `viewSummary` فقط مجموع برای `committee_head` و `member`؛ `viewer` و غیرعضو هیچ | ماتریس MASTER: ویرایش بودجه فقط مالک/مدیر؛ مشاهده‌ی مجموع یا هیچ | رئیس کمیته با ویرایش کمیته‌ای | 09 |
| ۱۴۰۵/۰۹/۰۱ | «کارشناس مالی» نقش جدا نشد؛ فعلاً با مدیر رویداد یکی است | نقش جدید = تغییر `EventRole` و ماتریس (خارج از دامنه‌ی 09) | نقش `finance` | 09 |
| ۱۴۰۵/۰۹/۰۱ | کلید feature جدید `budget_full` (حساب سازمانی با `*` دارد؛ عادی ندارد)؛ `budget_basic` همان قبلی | بدون تغییر `config/plans.php` | افزودن به plans | 09 |
| ۱۴۰۵/۰۹/۰۱ | نسخه‌ی مصوب: بدون ردیف نسخه = مقدماتی ۱؛ تأیید = snapshot + قفل خطوط؛ `startRevision` یک ردیف `draft` می‌سازد؛ تراکنش واقعی هرگز قفل نمی‌شود؛ `budget_lines.version` = نسخه‌ی کاری هنگام آخرین تغییر | ساده، بدون ستون قفل روی `events` | ستون `locked` روی رویداد | 09 |
| ۱۴۰۵/۰۹/۰۱ | هشدار اضافه‌هزینه: واقعی > برنامه + آستانه٪ (دقیقاً ۱۰٪ هشدار نیست)؛ پیش‌فرض `config/budget.php`، override هر رویداد در `events.metadata.budget.overrun_threshold_percent` | «قابل تنظیم» بدون migration روی events | ستون جدید | 09 |
| ۱۴۰۵/۰۹/۰۱ | سربه‌سر = ceil((هزینه‌ی ثابت − درآمد ثابت) × N ÷ (درآمد متغیر − هزینه‌ی متغیر)) با N = `expected_participants`؛ فقط وقتی داده کافی است، وگرنه «داده کافی نیست» | سند: سربه‌سر فقط با داده کافی | حدس/پیش‌فرض | 09 |
| ۱۴۰۵/۰۹/۰۱ | رسید روی دیسک خصوصی `local` (حداکثر ۵MB؛ pdf/jpg/png؛ فقط حساب سازمانی)؛ دانلود با اکشن Livewire دارای `authorize` (route جدید نداریم) | بدون تغییر `routes/web.php` | route دانلود | 09 |
| ۱۴۰۵/۰۹/۰۱ | `budget_lines` و `transactions` softDelete؛ حذف خط دارای تراکنش ممنوع؛ دسته‌ی `other_revenue` به ۱۲ دسته‌ی سند اضافه شد | قانون ۱۱ و نیاز به دسته‌ی عمومی درآمد | حذف سخت | 09 |
| ۱۴۰۵/۰۹/۰۱ | شماره‌ی migration بودجه ۲۰ (`2026_11_25_000020`) | هم‌پیشوند نشدن با Step 08 که هم‌زمان توسط مدل دیگر نوشته می‌شود | ۱۱ | 09 |
| ۱۴۰۵/۰۹/۰۲ | تب «اعضا» → «منابع انسانی» (`EventHumanResources`): دعوت با موبایل (+ کمیته و «پست») ← پیامکِ لینک `/invite/{token}` ← با کلیک و ورود OTP خودکار عضو رویداد + کمیته/پست می‌شود (`HumanResourceService::enroll/accept`)؛ دعوت‌شده به «انتخاب نوع حساب» نمی‌رسد (حساب عادی خودکار، `AccountUpgrade.reason=event_invitation`) و اگر نام را دعوت‌کننده وارد کرده باشد، به «تکمیل پروفایل» هم نمی‌رسد؛ توکن در session می‌ماند و بعد از OTP برمی‌گردد؛ ورود همچنان فقط OTP (لینک جادویی بدون OTP عمداً نیست)؛ یک دعوت pending برای هر (رویداد، شماره) و دعوت/ارسال مجدد توکن را عوض می‌کند؛ عضو فعلی لینک نمی‌گیرد و مستقیم پست می‌گیرد؛ پست = `committee_user.post`؛ `committee_head` قابل‌انتخاب نیست؛ بیننده پست نمی‌گیرد؛ پنل کاربر `MyAssignments` | دعوت پذیرفته‌نشدنی قبلی (بدون route) و تداخل سه‌گانه‌ی رئیس کمیته | ساخت کاربر قبل از پذیرش، لینک جادویی | HR |
| ۱۴۰۵/۰۹/۰۲ | Step 10 روی سر `feat/hr-invite` (@ `e775e53`، شامل 08b/08c و منابع انسانی) ساخته شد. تنها تماس با فایل‌های مشترک: یک بلوک `@elseif ($tab === 'risk')` در `event-show.blade.php` و یک خط `risk_basic` در `config/plans.php` | کمینه‌کردن تداخل مرج | تغییر `Event.php`/lang رویداد | 10 |
| ۱۴۰۵/۰۹/۰۲ | کلید feature: `risk_basic` (به plan عادی اضافه شد) و `risk_full` (فقط سازمانی با `*`). عادی = ثبت ساده‌ی فهرست + وظیفه‌ی کنترلی؛ سازمانی = ماتریس ۵×۵، چک‌لیست‌ها، حادثه | سند: «ثبت ساده بدون ماتریس پیشرفته» (بخش اختیاری سند؛ تفکیک دقیق، فرض ماست) | حادثه هم برای عادی | 10 |
| ۱۴۰۵/۰۹/۰۲ | `score = likelihood × impact` در `saving` مدل محاسبه می‌شود (ذخیره‌ی مقدار ناسازگار ممکن نیست). سطح: ۱–۴ کم، ۵–۹ متوسط، ۱۰–۱۴ زیاد، ۱۵–۲۵ بحرانی (`RiskLevel`) | ساده و تست‌پذیر | آستانه‌ی قابل‌تنظیم | 10 |
| ۱۴۰۵/۰۹/۰۲ | `RiskStatus`: open / mitigating / closed / occurred. «فعال» = open و mitigating (ماتریس، خلاصه و فیلتر پیش‌فرض)؛ ثبت حادثه وضعیت ریسک را خودکار تغییر نمی‌دهد | سند وضعیت را مشخص نکرده؛ فرض ماست (⚠️ امیر تأیید کند) | تغییر خودکار به occurred | 10 |
| ۱۴۰۵/۰۹/۰۲ | دسترسی ریسک در `RiskPolicy` (کشف خودکار): `viewRegister` = هر کسی که رویداد را می‌بیند (شفافیت برای کل تیم، حتی viewer)؛ `manage` = `EventPolicy@update`؛ `reportIncident` = سطح مدیریت + رئیس کمیته + عضو (viewer نه). ویرایش/حل/حذف حادثه فقط `manage` | ماتریس 01-DOMAIN §10 ریسک را پوشش نمی‌دهد؛ فرض صریح (⚠️ امیر تأیید کند) | مخفی‌بودن ریسک از viewer مثل بودجه | 10 |
| ۱۴۰۵/۰۹/۰۲ | مسئول ریسک فقط عضو غیر-viewer همین رویداد؛ وظیفه/ریسک مرتبط حادثه فقط داخل همین رویداد؛ پیوند وظیفه با جدول واسط `risk_task` (cascade)؛ حذف ریسک فقط پیوند را برمی‌دارد و وظیفه می‌ماند | امنیت tenant و بی‌اثر نبودن حذف | حذف وظیفه همراه ریسک | 10 |
| ۱۴۰۵/۰۹/۰۲ | «ساخت وظیفه‌ی کنترلی» از `TaskService::create` با `module=risk` استفاده می‌کند (محدودیت طرح اعمال می‌شود)؛ اولویت از سطح ریسک: بحرانی=فوری، زیاد=بالا، بقیه=متوسط؛ شرح وظیفه = اقدام‌های کنترلی ریسک | استفاده‌ی مجدد از منطق 08a | سرویس جدا برای وظیفه | 10 |
| ۱۴۰۵/۰۹/۰۲ | چک‌لیست‌های پیشنهادی در `config/risk.php` (ثابت، ۴ قالب × ۳ مورد)؛ فقط «قالب» با برچسب «پیشنهاد؛ نیازمند تأیید متخصص»؛ هر مورد با `template_key` یکتا فقط یک‌بار به هر رویداد اضافه می‌شود | قانون: ادعای تخصصی قطعی نداریم | جدول قالب در DB | 10 |
| ۱۴۰۵/۰۹/۰۲ | شماره‌ی migration ریسک ۴۰ (`2026_11_26_000040`) | هم‌پیشوند نشدن با migrationهای منابع انسانی (۳۰ و ۳۱) | ۱۲ | 10 |
| ۱۴۰۵/۰۹/۰۵ | Step 11 روی سر `fix/panel-review` (آخرین پوش) ساخته شد؛ `main` هنوز فقط Step 00 است | آخرین زنجیره‌ی کار | مرج به main | 11 |
| ۱۴۰۵/۰۹/۰۵ | ماژول اسپانسرینگ **و** بازاریابی هر دو پشت یک ویژگی `sponsorship` (فقط حساب سازمانی، `*` در `config/plans.php`)؛ حساب عادی در UI فقط پیام ارتقا می‌بیند و سرویس‌ها هر نوشتنی را رد می‌کنند | سند: «ماژول فقط برای حساب سازمانی» | کلید جدا برای بازاریابی | 11 |
| ۱۴۰۵/۰۹/۰۵ | جدول‌های `sponsorship_packages` و `sponsorship_package_asset` نسبت به سند اضافه شد؛ `sponsors.package_id` اختیاری؛ ستون `kpi` سند به `kpi_metric/kpi_target/kpi_actual` شکسته شد؛ `sponsor_deliverables.event_id` برای محدودسازی tenant تکرار شد و `quantity` اضافه شد | «بسته = تجمیع دارایی‌ها» و KPI قابل‌سنجش بدون جدول/ستون ممکن نیست | JSON برای بسته | 11 |
| ۱۴۰۵/۰۹/۰۵ | وضعیت اسپانسر: prospect→negotiating→signed→delivered و lost؛ «delivered» فقط وقتی تعهد بازی نمانده؛ «lost» تعهدهای باز را لغو می‌کند و موجودی را آزاد؛ delivered→signed مجاز (بازگشایی) | قاعده‌ی تحویل و آزادسازی موجودی | انتقال آزاد | 11 |
| ۱۴۰۵/۰۹/۰۵ | موجودی دارایی = مجموع `quantity` تعهدهای غیرلغوشده ≤ `inventory`؛ کاهش موجودی زیر تخصیص و حذف دارایی در حال استفاده رد می‌شود؛ ساخت تعهد از بسته همه‌یا‌هیچ است | جلوگیری از فروش بیش‌ازحد | رزرو نرم | 11 |
| ۱۴۰۵/۰۹/۰۵ | تعهد معوق = `due_at` گذشته و وضعیت pending/in_progress؛ «نزدیک» = تا `config/sponsorship.due_soon_days` (۷) روز؛ هشدار فقط در UI (اعلان واقعی در Step 13) | سند: «هشدار موعد»؛ اعلان‌ها در 13 | فرمان `sponsorship:remind` | 11 |
| ۱۴۰۵/۰۹/۰۵ | ⚠️ دسترسی: `manage` = EventPolicy@update؛ `viewModule` = مدیریت + رئیس کمیته + عضو (viewer و غیرعضو هیچ)؛ ارقام و اطلاعات تماس فقط برای `manage` در UI؛ بازاریابی (`view`) برای همه‌ی اعضای رویداد شفاف است | قراردادها حساس‌اند مثل بودجه؛ تقویم محتوا عملیاتی است | دسترسی مسئول وظیفه‌ی پیوندی | 11 |
| ۱۴۰۵/۰۹/۰۵ | پیوند تعهد↔وظیفه با `sponsor_deliverables.task_id` (یک وظیفه برای هر تعهد)؛ ساخت از `TaskService::create` با `module=sponsorship`, `phase=during`, اولویت بالا، موعد = پایان روز؛ وظیفه‌ی حذف‌شده پیوند را آزاد می‌کند؛ همگام‌سازی خودکار وضعیت وظیفه↔تعهد نداریم | استفاده‌ی مجدد از 08a؛ سادگی | همگام‌سازی دوطرفه | 11 |
| ۱۴۰۵/۰۹/۰۵ | مدرک تحویل روی دیسک خصوصی `local` (`sponsor-evidence/{event}`، PDF/JPG/PNG تا ۵ مگابایت)، دانلود فقط با اکشن Livewire دارای authorize؛ حذف تعهد فایل را برای ممیزی نگه می‌دارد | هم‌سو با رسید بودجه | دیسک عمومی | 11 |
| ۱۴۰۵/۰۹/۰۵ | بازاریابی: یک برنامه برای هر رویداد (`marketing_plans.event_id` یکتا)؛ مرحله‌ی تقویم همان `TaskPhase`؛ مسئول فقط عضو غیر-viewer؛ آیتم لغوشده در جمع KPI نمی‌آید؛ برداشتن شاخص، هدف و مقدار واقعی را پاک می‌کند | سند: برنامه + تقویم + KPI | enum جدا برای مرحله | 11 |
| ۱۴۰۵/۰۹/۰۵ | شماره‌ی migration اسپانسرینگ ۵۰ (`2026_11_27_000050`) | هم‌پیشوند نشدن با قبلی‌ها | | 11 |

| ۱۴۰۵/۰۹/۰۱ | `blocked` فقط خودکار؛ دستی قابل‌انتخاب نیست؛ هنگام وجود پیش‌نیاز ناتمام فقط `cancelled` مجاز است | قاعده‌ی «blocked خودکار» سند | blocked دستی با دلیل | 08a |
| ۱۴۰۵/۰۹/۰۱ | آزادشدن blocked ← `todo` (وضعیت قبلی `doing` ذخیره نمی‌شود) | سادگی | ستون وضعیت قبلی | 08a |
| ۱۴۰۵/۰۹/۰۱ | پیش‌نیاز **حذف‌شده (soft delete)** مانع نمی‌شود؛ پیش‌نیاز **لغوشده** همچنان مانع است | حذف = برداشتن صریح؛ لغو ≠ انجام | هر دو آزاد کنند | 08a |
| ۱۴۰۵/۰۹/۰۱ | وظیفه‌ی done/cancelled با افزودن پیش‌نیاز جدید دوباره blocked نمی‌شود | تاریخچه‌ی انجام‌شده حفظ شود | بازگشایی خودکار | 08a |
| ۱۴۰۵/۰۹/۰۱ | حذف والد ← soft delete زیروظیفه‌ها؛ زیروظیفه کمیته‌ی والد را به ارث می‌برد | یکپارچگی | یتیم‌ماندن | 08a |
| ۱۴۰۵/۰۹/۰۱ | درصد پیشرفت فقط از وظایف «برگ» (بدون زیروظیفه) و بدون لغوشده‌ها | شمارش دوباره نشود | شمارش همه | 08a |
| ۱۴۰۵/۰۹/۰۱ | مجوز وظیفه: ساخت/ویرایش/وابستگی = سطح مدیریت یا رئیس همان کمیته؛ حذف فقط سطح مدیریت؛ تغییر وضعیت و پیوست = مدیریت/رئیس کمیته/assignee؛ viewer هیچ‌چیز؛ کامنت = همه‌ی اعضای غیر‌viewer | ماتریس 01-DOMAIN §10 + فرض‌های صریح (⚠️ کامنت viewer را امیر تأیید کند) | viewer هم کامنت بگذارد | 08a |
| ۱۴۰۵/۰۹/۰۱ | به `viewer` نمی‌شود وظیفه سپرد؛ با حذف عضو از رویداد، assignee وظایفش `null` می‌شود | assignee باید عضو فعال باشد | نگه‌داشتن | 08a |
| ۱۴۰۵/۰۹/۰۱ | سقف پیوست: ۵MB هر فایل (`config/tasks.php`)؛ ۲۰MB کل رویداد برای حساب عادی (`plans.php` ← `attachment_mb_per_event`)؛ نوع‌های مجاز لیست سفید (بدون svg/html/zip) | پیشنهاد سند، تأیید ضمنی با دستور ادامه | بدون سقف | 08a |
| ۱۴۰۵/۰۹/۰۱ | پیوست‌ها روی دیسک خصوصی با نام تصادفی؛ دانلود فقط از route با `TaskPolicy@view` + scoped bindings + `nosniff` | جلوگیری از نشت/XSS | دیسک public | 08a |
| ۱۴۰۵/۰۹/۰۱ | ستون‌های افزوده نسبت به سند: `tasks.created_by`، `task_attachments.uuid`، `milestones.description/reached_at`؛ `priority`=low/medium/high/urgent؛ `milestones.status`=pending/reached/cancelled | سند مقدار نداده بود | — | 08a |

| ۱۴۰۵/۰۹/۰۱ | کانبان **بدون پکیج جدید**: کشیدن-رهای بومی HTML5 با Alpine (دسکتاپ) + منوی «انتقال به» روی هر کارت (موبایل/لمسی)؛ ستون «منتظر پیش‌نیاز» قابل‌رها نیست (خودکار) | قانون «کم‌وابستگی»؛ بدون تغییر `package.json/lock`؛ موبایل با منو پوشش داده می‌شود | SortableJS | 08c |
| ۱۴۰۵/۰۹/۰۱ | لیست/کانبان/تقویم سه «نما» از **یک** کامپوننت `EventTasks` با فیلتر مشترک؛ پنل جزئیات یک drawer؛ پیوند مستقیم `?tab=tasks&task=<uuid>` | کمترین پیچیدگی ارتباط بین کامپوننت‌ها | کامپوننت جدا برای هر نما | 08b/08c |
| ۱۴۰۵/۰۹/۰۱ | موعد وارد‌شده (شمسی، فقط تاریخ) = **پایان همان روز** (۲۳:۵۹) تا وظیفه‌ی «امروز» از ۰۰:۰۱ تأخیردار نشود؛ شروع = ابتدای روز | تجربه‌ی درست | ساعت ۰۰:۰۰ | 08b |
| ۱۴۰۵/۰۹/۰۱ | **تقویم شمسی کاملاً سمت مرورگر** (`resources/js/jalali.js`، Alpine `jalaliCalendar`) به‌جای رندر سروری: شبکه‌ی ۶ هفته‌ای با روزهای ماه قبل/بعد، شروع هفته شنبه، جمعه و تعطیلات رسمی ثابت قرمز، تاریخ میلادی کوچک گوشه‌ی هر خانه، انتخاب ماه/سال، پنل «برنامه‌ی روز» با دکمه‌ی «وظیفه در این روز»، موبایل با نقطه‌های رنگی؛ ناوبری بدون رفت‌وبرگشت به سرور | تقویم قبلی ساده/تخمینی بود؛ UX مشابه تقویم‌های فارسی خوب | کتابخانه‌ی خارجی (وابستگی جدید) | 08c |
| ۱۴۰۵/۰۹/۰۱ | **انتخاب‌گر تاریخ شمسی** (`<x-jalali-picker wire:model=…>`) برای شروع/موعد/نقطه‌ی عطف؛ مقدار به سرور **ISO میلادی** می‌رسد (سرور هیچ تبدیل شمسیِ ورودی ندارد) | حذف خطای تایپ تاریخ و وابستگی به پارس متنی | ورودی متنی شمسی | 08b |
| ۱۴۰۵/۰۹/۰۱ | هسته‌ی تبدیل تاریخ JS = الگوریتم «jalaali» (جدول breaks، MIT)؛ راستی‌آزمایی: ۲۵٬۹۳۳ روز (۱۹۹۰–۲۰۶۰) با ICU **و** با الگوریتم Verta روز‌به‌روز یکسان (صفر اختلاف) | لیست‌های سروری (Verta) و تقویم (JS) هرگز اختلاف روز ندارند | — | 08c |
| ۱۴۰۵/۰۹/۰۱ | تعطیلات قمری (عید فطر، عاشورا، …) نمایش داده نمی‌شود؛ فقط تعطیلات رسمی ثابت شمسی | تاریخ قمری رصدی است و حدس‌زدنش غلط‌انداز است | جدول سالانه‌ی دستی | 08c |
| ۱۴۰۵/۰۹/۰۱ | «وظایف من» = صفحه‌ی `/tasks` (route `tasks.mine`)؛ فقط وظایف assignee=خود کاربر در رویدادهای `visibleTo`؛ لینک در منوی اصلی (نوار پایین موبایل ۵ ستون شد) | سند 08c | تب در داشبورد | 08c |
| ۱۴۰۵/۰۹/۰۱ | یادآور: دستور `tasks:remind` (روزانه ۰۸:۰۰) — فقط `todo/doing` با assignee فعال و رویداد فعال؛ «نزدیک موعد» یک‌بار برای هر موعد، «دارای تأخیر» هر ۳ روز؛ ضد-تکرار با `Cache::add` (بدون migration)؛ کانال فقط `database` تا Step 13 | بدون ستون جدید؛ SMS در Step 13 | ستون `reminded_at` | 08c |
| ۱۴۰۵/۰۹/۰۱ | محدودیت‌های لیست: حداکثر ۳۰۰ ردیف (`config/tasks.php` ← `list_limit`) با پیام؛ رویداد بایگانی/لغوشده فقط‌خواندنی (UI + اکشن‌ها) | کارایی و قانون وضعیت رویداد | pagination | 08b |
| ۱۴۰۵/۰۹/۰۱ | کانبان/تقویم/«وظایف من» برای همه‌ی پلن‌ها (بدون گیت ویژگی) | سند محدودیتی ننوشته | گیت `tasks_full` | 08c |

| ۱۴۰۵/۰۹/۰۵ | Step 13 از سر `fix/panel-review` (@ `4050bc6`) ساخته شد؛ به 11 و 12 (مدل دیگر) وابسته نیست و به جدول/مدل آن‌ها ارجاع ندارد. شماره‌ی migration ۱۳۰ (`2026_12_01_000130`) تا با 11/12 هم‌پیشوند نشود | هم‌زمانی با مدل دیگر | ۵۰ | 13 |
| ۱۴۰۵/۰۹/۰۵ | همه‌ی اعلان‌ها از پایه‌ی `AppNotification` می‌آیند: کانال‌ها از `NotificationPreferenceService::channels()` (in-app پیش‌فرض؛ پیامک فقط وقتی خود اعلان «مهم» باشد و ترجیح کاربر روشن و سقف روزانه پر نشده باشد) | کنترل هزینه‌ی پیامک؛ سند: فقط موارد مهم | پیامک برای همه‌ی اعلان‌ها | 13 |
| ۱۴۰۵/۰۹/۰۵ | «مهم» = تخصیص وظیفه‌ی `urgent`، `due_soon` (نه overdue)، اطلاعیه‌ی علامت‌خورده «فوری»؛ پیامک دعوت همچنان مستقیم از `HumanResourceService` (گیرنده ممکن است هنوز کاربر نباشد) | دعوت‌شده‌ی بدون حساب اعلان in-app ندارد | عبور دعوت از ترجیحات | 13 |
| ۱۴۰۵/۰۹/۰۵ | سقف پیامک: ۵ در روز برای هر کاربر (`config/notifications.php` ← `sms.per_user_per_day`، روز به وقت تهران) و ۳ اطلاعیه‌ی پیامکی در روز برای هر رویداد؛ با `RateLimiter` (کش) بدون جدول | ساده و بدون migration اضافه | جدول sms_logs | 13 |
| ۱۴۰۵/۰۹/۰۵ | اعلان‌ها صف‌شده نیستند (in-app فوری)؛ **فقط ارسال پیامک** Job صف‌شده است (`SendSmsMessage`: ۳ تلاش، backoff ۳۰ و ۱۲۰ ثانیه، پاسخ `false` = شکست، `failed()` خطا را در لاگ می‌نویسد با شماره‌ی ماسک‌شده) | بدون وابستگی به `queue:work` برای دیده‌شدن اعلان درون‌برنامه | صف‌کردن همه‌ی اعلان‌ها | 13 |
| ۱۴۰۵/۰۹/۰۵ | اعلان «به شما وظیفه سپرده شد» با `TaskObserver` (ثبت در `NotificationServiceProvider`) و بدون دست‌زدن به `TaskService`؛ فقط وقتی کاربر واردشده‌ای اقدام کرده، نه خودِ مجری، فقط assignee فعال در رویداد فعال | تداخل نکردن با 12F (تغییر Task/TaskService) و سکوت در seed/کنسول/تست‌های قدیمی | hook داخل TaskService | 13 |
| ۱۴۰۵/۰۹/۰۵ | داشبورد رویداد = تب `dashboard`، مرکز کنترل = تب `control` در هاب؛ هر بخش همان Policy تب خودش را دارد (مجموع بودجه ← `viewSummary`، ریسک ← `viewRegister`؛ فعالیت‌های `budget.*` برای بیننده پنهان) | بیننده از داشبورد چیزی نبیند که تب بودجه پنهان می‌کند | نمایش همه به همه | 13 |
| ۱۴۰۵/۰۹/۰۵ | «کمیته‌ی عقب‌افتاده» = کمیته‌ای که حداقل یک وظیفه‌ی باز با موعد گذشته دارد (blocked هم باز است)؛ مرتب بر اساس تعداد تأخیر | سند تعریف نداشت؛ فرض ماست (⚠️ امیر تأیید کند) | درصد پیشرفت زیر آستانه | 13 |
| ۱۴۰۵/۰۹/۰۵ | مرکز کنترل: فقط وظایف فاز `during` (برگ‌ها)، حوادث بازِ حل‌نشده، اطلاعیه‌ی سریع؛ دیدن = `view`، ارسال اطلاعیه = `update` و فقط رویداد فعال؛ اطلاعیه‌ها در `event_announcements` ذخیره و برای اعضا (جز فرستنده) اعلان می‌شوند | نسخه‌ی اولیه‌ی سند | کانال زنده/WebSocket | 13 |
| ۱۴۰۵/۰۹/۰۵ | دعوت‌های pending در داشبورد خانه با تطبیق شماره‌ی خود کاربر دیده و با `HumanResourceService::accept` پذیرفته می‌شوند (بدون نیاز به توکن خام) | مشکل ۱۴ | ساخت لینک از توکن هش‌شده (ممکن نیست) | 13 |
| ۱۴۰۵/۰۹/۰۹ | کتابخانه‌ها: **mPDF** برای PDF (شکل‌دهی عربی/فارسی و RTL داخلی؛ فونت TTF تعبیه‌شده)، **phpoffice/phpspreadsheet** مستقیم برای Excel، **phpoffice/phpword** برای Word | «انتخاب کتابخانه با امیر تأیید شود»؛ امیر ساخت را خواست | Browsershot (نیاز Node/Chrome روی سرور)؛ `maatwebsite/excel` (لایه‌ی اضافه روی همان PhpSpreadsheet و وابسته به نسخه‌ی Laravel) | 14 |
| ۱۴۰۵/۰۹/۰۹ | یک «مدل خنثی‌ی گزارش» (`Report` + `ReportSection`) از `ReportBuilder` ساخته می‌شود و هر سه رندر فقط همان را می‌خوانند؛ مبلغ‌ها سلول `{v,f}` (Excel عدد واقعی، PDF/Word متن فارسی) | یک بار منطق گزارش، سه قالب | سه builder جدا | 14 |
| ۱۴۰۵/۰۹/۰۹ | مجوز هر گزارش = Policy همان تب: برنامه `view`، وظایف `TaskPolicy@viewAny`، بودجه `viewSummary` (ریز خطوط/تراکنش فقط `manage`)، ریسک `viewRegister` (حادثه‌ها فقط طرح کامل). مجوز در درخواست، در اجرای Job و در دانلود دوباره سنجیده می‌شود | عضو حذف‌شده یا نقش کاهش‌یافته نباید فایل بگیرد | فقط سنجش هنگام درخواست | 14 |
| ۱۴۰۵/۰۹/۰۹ | Entitlement: `export_pdf` (همه)، `export_excel` / `export_word` (فقط `*` سازمانی)، `export_branding` = لوگوی سازمان (فقط `*`) ← «کاربر عادی فقط PDF ساده». `config/plans.php` تغییر نکرد | قاعده‌ی MASTER | کلید جدید برای هر قالب در plans | 14 |
| ۱۴۰۵/۰۹/۰۹ | فایل روی دیسک خصوصی `local` (`exports/{event_uuid}/{export_uuid}.ext`)؛ دانلود فقط با `temporarySignedRoute` (۱۰ دقیقه) + ورود + `GeneratedExportPolicy@download`؛ ماندگاری فایل ۲۴ ساعت؛ `exports:prune` روزانه ۰۳:۳۰ | قانون «پیوست/فایل هرگز public نیست» | `public` disk؛ لینک دائمی | 14 |
| ۱۴۰۵/۰۹/۰۹ | تولید در Job `GenerateExport` (بدون retry؛ خطا ← `failed` با پیام عمومی و جزئیات فقط در لاگ). `EXPORT_RUN_INLINE` پیش‌فرض فقط در `APP_ENV=local` درست است تا بدون `queue:work` هم کار کند | `QUEUE_CONNECTION=database` | همیشه صف | 14 |
| ۱۴۰۵/۰۹/۰۹ | سقف: ۲۰ درخواست در ساعت برای هر کاربر؛ ۵۰۰۰ ردیف در هر بخش (با یادداشت «بریده شد»)؛ فقط کلیدهای شناخته‌شده‌ی گزینه‌ها ذخیره می‌شود | فشار CPU/حافظه و ورودی غیرمطمئن | بدون سقف | 14 |

### تصمیم‌های باز
- [ ] سرویس پیامک ایرانی (Step 02/13)
- [ ] RAG داخل Laravel یا FastAPI (Step 15)
- [x] **14:** کتابخانه PDF فارسی — mPDF + Vazirmatn TTF (در Decision Log)
- [ ] **14:** مرور بصری PDF/Word فارسی (راست‌به‌چپ، ارقام، شکستن ردیف‌ها) روی نمونه‌ی واقعی؛ آپلود لوگوی سازمان هنوز UI ندارد (`organizations.logo_path` فقط اگر پر شود در خروجی می‌آید)
- [x] **06B:** `/system` — cherry-pick + Gate (انجام شد)
- [x] **06B:** ناسازگاری PHP — قفل `platform.php=8.3.0` (انجام شد؛ بعد از اعمال پچ باید `composer update` اجرا و `composer.lock` کامیت شود)
- [x] **08c:** Kanban — بدون پکیج (drag بومی + منوی وضعیت)؛ اگر UX لمسی کافی نبود، SortableJS بعداً اضافه شود
- [x] **08a:** سقف حجم پیوست وظایف — با پیشنهاد سند پیاده شد (۵MB / ۲۰MB)؛ قابل تغییر در `config/tasks.php` و `config/plans.php`
- [ ] **08a:** آیا `viewer` اجازه‌ی کامنت داشته باشد؟ (فعلاً نه)
- [x] **13:** اعلان «به شما وظیفه سپرده شد» + SMS یادآورها (انجام شد؛ پیامک فقط موارد مهم و با سقف روزانه)
- [ ] **13:** سرویس پیامک واقعی هنوز وصل نیست (`SMS_DRIVER=log`)؛ برای ارسال صف‌شده در production باید `php artisan queue:work` اجرا شود
- [ ] **13:** تعریف «کمیته‌ی عقب‌افتاده» و دیدن ریسک/حادثه توسط بیننده را امیر تأیید کند

---

## ۵. Manifest فایل‌های مهم مخزن

### Auth / Account (02–03)
- OtpService, SmsGateway (+Log/Null)، PhoneLogin, VerifyOtp, CompleteProfile
- AccountType, EntitlementService, `config/plans.php`, SelectAccountType, AccountPage
- Middleware `EnsureAccountTypeSelected` (alias `account.type`)، `LimitExceededException`

### Organizations (04)
- Organization, OrganizationInvitation, OrgRole, OrganizationType
- OrganizationService, OrganizationPolicy
- Livewire Orgs: OrganizationIndex, OrganizationForm, OrganizationShow

### Events (05–06)
- Enums: EventStatus, EventType, EventScale, MainGoalType, GoalKind, EventRole
- Models: Event, EventGoal, EventStakeholder, EventInvitation, ActivityLog
- Services: EventService, EventMemberService
- Policy: EventPolicy
- Livewire: EventIndex, EventForm (wizard)، EventShow (هاب + تب اعضا)
- Trait: `App\Support\LogsActivity`
- Migrations: `2026_11_20_000004_create_events_tables`, `2026_11_20_000005_create_event_members_tables`
- `lang/fa/event.php`

### Committees (07)
- Enums: CommitteeType, CommitteeRole
- Model: Committee (softDeletes)؛ Policy: CommitteePolicy؛ Service: CommitteeService
- Notification: AddedToCommittee (database)
- Livewire: EventCommittees + `event-committees.blade.php`
- Migrations: `2026_11_20_000006_create_committees_tables`, `2026_11_21_000007_alter_committees_add_soft_deletes`, `2026_11_21_000008_create_notifications_table`
- `lang/fa/committee.php`؛ تست: `tests/Feature/Committees/CommitteeTest.php`

### Tasks (08a)
- Enums: TaskStatus, TaskPhase, TaskModule, TaskPriority, TaskSource, MilestoneStatus
- Models: Task (softDeletes، uuid)، TaskComment، TaskAttachment (uuid)، Milestone؛ روابط `Event::tasks()/milestones()`، `Committee::tasks()`
- Services: TaskService (CRUD، transition، وابستگی، کامنت، پیوست، پیشرفت)، MilestoneService
- Support: `DependencyGraph` (DFS خالص، بدون DB)
- Policies: TaskPolicy، MilestonePolicy (ثبت در AppServiceProvider)
- Controller: TaskAttachmentController (دانلود خصوصی)
- Config: `config/tasks.php`، `plans.php` ← `attachment_mb_per_event`
- Migration: `2026_11_23_000011_create_tasks_tables` (tasks، task_dependencies، task_comments، task_attachments، milestones)
- `lang/fa/task.php`؛ `Committee::hasTasks()` به جدول واقعی وصل شد؛ `EventMemberService::removeMember` وظایف عضو را unassign می‌کند
- تست‌ها: `tests/Feature/Tasks/{TaskCoreTest,TaskDependencyTest,TaskPolicyTest,TaskAttachmentTest,MilestoneTest}.php`، `tests/Unit/DependencyGraphTest.php`؛ کمک‌تابع‌های `tk_*` در `tests/Pest.php`

### Tasks UI (08b/08c)
- Livewire: `Events/EventTasks` (لیست/کانبان/تقویم، فرم، drawer جزئیات، نقاط عطف)، `Tasks/MyTasks`
- Views: `livewire/events/event-tasks.blade.php`، `livewire/tasks/my-tasks.blade.php`؛ تب `tasks` در `event-show.blade.php`؛ لینک «وظایف من» در `layouts/app.blade.php`
- JS: `resources/js/jalali.js` (هسته‌ی تبدیل + `jalaliCalendar` + `jalaliPicker`)؛ Blade: `components/jalali-picker.blade.php`
- Console/Notifications: `tasks:remind` (`app/Console/Commands/RemindTasks.php`)، `TaskDueReminder`؛ زمان‌بندی در `routes/console.php`
- Config: `tasks.php` ← `reminder_days`، `list_limit`؛ متن‌ها: `lang/fa/task.php` ← `ui.*`
- تست‌ها: `Tasks/EventTasksComponentTest`، `Tasks/MyTasksTest`، `Tasks/RemindTasksTest`؛ تست JS: `npm run test:js` (`tests/js/jalali.test.mjs`، مقایسه با ICU)؛ `tk_blocked` در `tests/Pest.php`

### Security (06B)
- Migrations: `2026_11_22_000009_add_is_super_admin_to_users_table`, `2026_11_22_000010_hash_event_invitation_tokens`
- Gate `access-admin` (AppServiceProvider)؛ `User::isSuperAdmin()`؛ `UserFactory::superAdmin()`
- Command: `app/Console/Commands/MakeAdmin.php` (`user:make-admin {phone} {--revoke}`)
- Livewire: `System\SystemDashboard` + `livewire/system/system-dashboard.blade.php`
- `EventInvitation::hashToken()/findByToken()`، `EventMemberService::INVITES_PER_HOUR`
- `phpstan-baseline.neon` (خالی؛ در صورت خطای Larastan با `--generate-baseline` پر شود)

### Budget (09)
- Enums: BudgetLineType, BudgetCategory, CostBehavior, BudgetVersionStatus
- Models: BudgetLine (softDeletes، uuid)، Transaction (softDeletes، uuid)، BudgetVersion
- Service: BudgetService؛ Policy: BudgetLinePolicy (کشف خودکار)؛ Support: `App\Support\Money`
- Livewire: `Events\EventBudget` + `livewire/events/event-budget.blade.php` (تب «بودجه» در `event-show.blade.php`)
- `config/budget.php`؛ `lang/fa/budget.php`
- Migration: `2026_11_25_000020_create_budget_tables`
- تست: `tests/Feature/Budget/{BudgetServiceTest,BudgetAccessTest}.php`، `tests/Unit/MoneyTest.php`

### Risk (10)
- Migration: `2026_11_26_000030_create_risk_tables` (`risks`, `risk_task`, `incidents`)
- Models: `Risk` (score در `saving`)، `Incident`
- Enums: `RiskCategory`, `RiskResponse`, `RiskStatus`, `RiskLevel`, `IncidentSeverity`
- Service: `RiskService` (CRUD، register/matrix/summary، چک‌لیست‌ها، وظیفه‌ی کنترلی، حادثه)
- Policy: `RiskPolicy` (`viewRegister`, `manage`, `reportIncident`)
- Livewire/View: `Events/EventRisk` + `livewire/events/event-risk.blade.php`؛ تب `risk` در `event-show.blade.php`
- Config/Lang: `config/risk.php` (چک‌لیست‌ها)، `lang/fa/risk.php`؛ `risk_basic` در `config/plans.php`
- Tests: `tests/Unit/RiskLevelTest.php`, `tests/Feature/Risk/{RiskServiceTest,RiskAccessTest}.php`

### Sponsorship & Marketing (11)
- Migration: `2026_11_27_000050_create_sponsorship_tables` (`sponsorship_packages`, `sponsorship_assets`, `sponsorship_package_asset`, `sponsors`, `sponsor_deliverables`, `marketing_plans`, `campaign_items`)
- Models: `Sponsor`, `SponsorshipAsset`, `SponsorshipPackage`, `SponsorDeliverable`, `MarketingPlan`, `CampaignItem` (+ رابطه‌ها در `Event`)
- Enums: `SponsorStatus`, `SponsorCategory`, `AssetType`, `DeliverableStatus`, `CampaignStatus`, `CampaignChannel`, `KpiMetric` (مرحله‌ی تقویم = `TaskPhase`)
- Services: `SponsorshipService` (اسپانسر، دارایی/موجودی، بسته، تعهد، مدرک، وظیفه، خلاصه و هشدار)، `MarketingService` (برنامه، تقویم، KPI)
- Policies: `SponsorPolicy` (`viewModule`, `manage`)، `CampaignItemPolicy` (`view`, `manage`)
- Livewire/View: `Events/EventSponsorship`, `Events/EventMarketing` + `livewire/events/event-{sponsorship,marketing}.blade.php`؛ تب‌های `sponsorship` و `marketing` در `event-show.blade.php`/`EventShow`
- Config/Lang: `config/sponsorship.php`، `lang/fa/{sponsorship,marketing}.php`؛ کلیدهای تب در `lang/fa/event.php`؛ اکشن‌ها در `lang/fa/activity.php` و `ActivityDescriber`
- Tests: `tests/Unit/SponsorStatusTest.php`, `tests/Feature/Sponsorship/{SponsorshipServiceTest,SponsorshipAccessTest}.php`, `tests/Feature/Marketing/MarketingServiceTest.php`؛ helperهای `sp_*` در `tests/Pest.php`

### Dashboard & Notifications (13)
- Migration: `2026_12_01_000130_create_notification_preferences_and_announcements` (`notification_preferences`, `event_announcements`)
- Models: `NotificationPreference`, `EventAnnouncement`
- Services: `DashboardService` (forEvent / controlCenter / forUser / countdown)، `NotificationPreferenceService` (کانال‌ها، ترجیحات، سقف پیامک)، `AnnouncementService`
- Notifications: پایه‌ی `AppNotification`؛ `TaskAssigned`، `EventAnnouncementPosted`؛ `TaskDueReminder` و `AddedToCommittee` به پایه‌ی جدید منتقل شدند؛ کانال `Channels\SmsChannel`
- Job: `Jobs\SendSmsMessage` (۳ تلاش، backoff، `failed()` ← لاگ)
- Observer/Provider: `Observers\TaskObserver`، `Providers\NotificationServiceProvider` (در `bootstrap/providers.php`)
- Support: `NotificationLink`
- Livewire/View: `Events\EventDashboard`، `Events\EventControlCenter`، `Notifications\NotificationBell`، `Notifications\NotificationCenter`؛ تب‌های `dashboard` و `control` در `event-show.blade.php`؛ زنگوله و لینک اعلان‌ها در `layouts/app.blade.php`؛ تایل «وظایف باز من» و بخش دعوت‌ها در `app/dashboard.blade.php`
- Config/Lang: `config/notifications.php`، `lang/fa/{notification,dashboard,control}.php`
- Tests: `tests/Feature/Notifications/{NotificationPreferenceTest,TaskNotificationTest,AnnouncementTest,NotificationCenterTest}.php`، `tests/Feature/Dashboard/DashboardTest.php`؛ `notifications.index` به `RouteAccessTest` اضافه شد

### Competitions (12)
- Migrations: `2026_11_28_000060_create_competitions_tables`، `2026_11_28_000061_create_stage_and_match_tables`، `2026_11_28_000070` (`tasks.competition_id` با FK)، `2026_12_02_000140_create_heats_tables`
- موتورهای خالص `app/Services/Competitions/Engine/*` (قرعه، لیگ، رده‌بندی، حذفی، دوحذفی، زمان‌بند، رتبه‌ی نهایی، heats)؛ سرویس‌ها: `CompetitionService`، `RegistrationService`، `DrawService`، `StandingsService`، `MatchService`، `KnockoutService`، `DoubleEliminationService`، `MatchScheduleService`، `FinalRankingService`، `HeatService`، `MedalTableService`، `PublicLinkService`، `PublicCompetitionService`
- Livewire: `Events\EventCompetitions` (تب)، `Competitions\CompetitionShow`، `Competitions\RankedShow`؛ کنترلر عمومی `PublicCompetitionController`
- Seeders: `CompetitionTemplateSeeder`، `RankedTemplateSeeder`؛ جزئیات هر زیرمرحله: `docs/ai/progress-blocks/step-12*.md`

### Export (14)
- Migration: `2026_12_03_000150_create_generated_exports_table`
- Enums: `ExportFormat` (pdf/xlsx/docx + feature + mime)، `ExportReportType` (program/tasks/budget/risks)، `ExportStatus`
- Model/Policy: `GeneratedExport` (کلید مسیر `uuid`)، `GeneratedExportPolicy` (کشف خودکار با نام)؛ استثنا `ExportNotAllowedException`
- Services: `ExportService` (مجوز، طرح، درخواست، `generate`، لینک امضاشده، `prune`)، `Export\ReportBuilder` (مدل خنثی)، `Export\Renderers\{PdfRenderer, XlsxRenderer, DocxRenderer, ReportRenderer}`؛ Support: `Export\Report`، `Export\ReportSection`
- Job/Command: `Jobs\GenerateExport`، `exports:prune` (زمان‌بندی روزانه ۰۳:۳۰ در `routes/console.php`)
- Controller: `ExportDownloadController`؛ Livewire: `Events\EventExports` + view `livewire/events/event-exports.blade.php`؛ تب `exports` در `EventShow`/`event-show.blade.php`
- Views (PDF): `resources/views/exports/{pdf-style,pdf-header,pdf-section}.blade.php`
- Config/Lang/Fonts: `config/exports.php`، `lang/fa/export.php`، `resources/fonts/vazirmatn/ttf/Vazirmatn-{Regular,Bold}.ttf` (OFL؛ mPDF با woff2 کار نمی‌کند)
- Tests: `tests/Feature/Export/{ReportBuilderTest,ExportServiceTest,ExportAccessTest,ExportComponentTest}.php`
- Packages جدید: `mpdf/mpdf`، `phpoffice/phpspreadsheet`، `phpoffice/phpword`

### UI (UI و UI-2)
- layouts: public, app, admin, guest (**public و app = قالب جدید UI-2**؛ admin/guest قدیمی)
- Blade components: button, input, textarea, select, card, badge, modal, toast, empty-state, pagination, confirm-dialog, page-header, date-picker + **UI-2:** brand-mark, lane-rope, lanes, event-row
- `resources/css/app.css` (توکن‌های pool/ink/flag/signal + alias های قدیمی)، `resources/js/app.js` (x-reveal, x-inview, counter, countdown)
- Livewire: App\Dashboard (جدید)، Admin\Dashboard (قدیمی، **بدون gate**)
- `public/home.blade.php` (لندینگ جدید)

### تست‌های موجود
- Feature: Account/EntitlementTest, Auth/OtpLoginTest, Committees/CommitteeTest, Orgs/OrganizationTest, ExampleTest
- **08b/08c:** Tasks/EventTasksComponentTest, Tasks/MyTasksTest, Tasks/RemindTasksTest, JS: tests/js/jalali.test.mjs؛ `Security/RouteAccessTest` ← `tasks.mine`
- **08a:** Tasks/* (5 فایل) + Unit/DependencyGraphTest؛ تست `CommitteeTest` («حذف کمیته‌ی دارای وظیفه») با جدول واقعی بازنویسی شد
- **06B:** Security/RouteAccessTest, Security/TenantIsolationTest, Security/MakeAdminCommandTest, Security/InviteRateLimitTest, Events/EventCoreTest, Events/EventMemberTest
- **14:** Export/ReportBuilderTest, ExportServiceTest (فایل واقعی PDF/XLSX/DOCX، prune، سقف)، ExportAccessTest (ماتریس مجوز/طرح/دانلود امضاشده)، ExportComponentTest (Livewire)؛ `exports.download` به رفتار `signed` وابسته است
- Unit: JalaliTest, PhoneNumberTest, ExampleTest
- نتیجه‌ی اجرای تست‌های 06B هنوز ثبت نشده — امیر ثبت کند.

### مستندات (`docs/`)
- `docs/ai/`: 00-MASTER-CONTEXT, 01-DOMAIN-MODEL, 02-COMPETITIONS, 03-KNOWLEDGE-AND-AI, 10-STEPS-PART1, 11-STEPS-PART2, 90-PROGRESS, PROJECT-OVERVIEW
- `docs/spec/product-roadmap.md` (بخش‌های ۴۵ تا ۵۶ نادیده)
- ⚠️ `docs/reference/competition-engines/` (در MASTER و 02 به آن ارجاع شده) **هنوز در مخزن نیست** — قبل از Step 12B اضافه شود.

### Routeها و مجوزها
(میان‌افزار `account.type` = پروفایل کامل + نوع حساب انتخاب‌شده؛ مجوز واقعی داخل کامپوننت Livewire با `authorize()`؛ اکشن‌های Livewire جداگانه authorize می‌شوند.)

| مسیر | نام | میان‌افزار | مجوز (Policy/Gate) | وضعیت |
|---|---|---|---|---|
| `/` | home | — | عمومی | ✅ |
| `/styleguide` | styleguide | فقط `local` | — | ✅ |
| `/login`, `/verify` | auth.login/verify | guest | — | ✅ |
| `/complete-profile`, `/select-account-type`, `POST /logout` | auth.* | auth | — | ✅ |
| `/app` | app.dashboard | auth, account.type | داده‌ی خود کاربر | ✅ |
| `/account` | account.index | auth, account.type | داده‌ی خود کاربر | ✅ |
| `/organizations` | orgs.index | auth, account.type | `viewAny` | ✅ |
| `/organizations/create` | orgs.create | " | `create` | ✅ |
| `/organizations/{organization}` | orgs.show | " | `view` (+ اکشن‌ها: invite/manageMembers/transferOwnership) | ✅ |
| `/organizations/{organization}/edit` | orgs.edit | " | `update` | ✅ |
| `/events` | events.index | " | `viewAny` | ✅ |
| `/events/create` | events.create | " | `create` (+ سقف active_events) | ✅ |
| `/events/{event}` (uuid) | events.show | " | `view` (+ اکشن‌ها: transition/manageMembers/delete) | ✅ |
| `/events/{event}/edit` | events.edit | " | `update` | ✅ |
| `/events/{event}/committees` | events.committees | " | `view` (redirect به `?tab=committees`) | ✅ |
| `/events/{event}?tab=budget` | events.show (تب) | " | `view` برای ورود؛ داخل `EventBudget`: `viewSummary` (مجموع) / `manage` و `approve` (جزئیات و اکشن‌ها) از `BudgetLinePolicy`؛ هر اکشن Livewire جداگانه authorize و شناسه‌ها فقط داخل همین رویداد | ✅ 09 |
| `/notifications` | notifications.index | auth, account.type | فقط اعلان‌ها/ترجیحات خود کاربر (رابطه‌ی `notifications` + ترجیح با `user_id` خود)؛ اکشن‌ها هرگز id کاربر نمی‌گیرند | ✅ 13 |
| `/events/{event}?tab=dashboard` | events.show (تب) | " | `view`؛ مجموع بودجه ← `BudgetLinePolicy@viewSummary`، ریسک ← `RiskPolicy@viewRegister` | ✅ 13 |
| `/events/{event}?tab=control` | events.show (تب) | " | `view` برای دیدن؛ `publish` اطلاعیه ← `EventPolicy@update` + رویداد فعال | ✅ 13 |
| `/tasks` | tasks.mine | auth, account.type | فقط وظایف خود کاربر؛ `TaskPolicy@transition` برای تغییر وضعیت | ✅ 08c |
| `/events/{event}?tab=tasks[&task=uuid]` | events.show (تب) | " | `view` برای ورود؛ داخل `EventTasks`: هر اکشن با `TaskPolicy`/`MilestonePolicy` | ✅ 08b |
| `/events/{event}?tab=risk` | events.show (تب) | " | `view` برای ورود؛ داخل `EventRisk`: `viewRegister` / `manage` / `reportIncident` از `RiskPolicy`؛ هر اکشن Livewire جداگانه authorize و شناسه‌ها فقط داخل همین رویداد؛ ماتریس/چک‌لیست/حادثه فقط طرح سازمانی | ✅ 10 |
| `/events/{event}/tasks/{task}/attachments/{attachment}` | tasks.attachments.download | auth, account.type (+ scoped bindings) | `TaskPolicy@view` (۴۰۳ بیرونی‌ها؛ ۴۰۴ ترکیب نادرست رویداد/وظیفه/پیوست) | ✅ 08a |
| `/events/{event}?tab=competitions` و `/events/{event}/competitions/{competition}` (+ `/ranked`) | events.show (تب)، competitions.show، competitions.ranked | auth, account.type | `view` برای ورود؛ اکشن‌ها با `CompetitionPolicy`/`MatchPolicy`؛ فقط حساب سازمانی | ✅ 12 |
| `/c/{token}` | competitions.public | `throttle:60,1` (بدون auth) | توکن ۴۰ نویسه؛ ۴۰۴ یکسان برای نامعتبر/غیرفعال؛ فقط داده‌ی لیست‌سفید؛ noindex | ✅ 12E |
| `/events/{event}?tab=exports` | events.show (تب) | auth, account.type | `view` برای ورود؛ هر گزارش با Policy تب خودش (برنامه `view`، وظایف `viewAny`، بودجه `viewSummary`، ریسک `viewRegister`)؛ قالب با Entitlement | ✅ 14 |
| `/exports/{export}/download` (uuid) | exports.download | auth, account.type, `signed` | `GeneratedExportPolicy@download` (فقط درخواست‌دهنده‌ی دارای دسترسی)؛ لینک امضاشده‌ی ۱۰ دقیقه‌ای؛ منقضی ← ۴۰۴ | ✅ 14 |
| `/admin` | admin.dashboard | auth, account.type, `can:access-admin` | Gate `access-admin` (+ `authorize` در mount) | ✅ 06B |
| `/system` | system.dashboard | auth, account.type, `can:access-admin` | Gate `access-admin` (+ `authorize` در mount) | ✅ 06B |

---

## ۶. مشکلات شناخته‌شده

| # | شرح | شدت | وضعیت |
|---|---|---|---|
| 1 | فونت Vazirmatn ممکن است woff2 کامل نباشد | پایین | باز |
| 2 | SMS واقعی انتخاب نشده (driver=log) | متوسط | باز |
| 3 | پذیرش دعوت رویداد از لینک عمومی UI جدا ندارد | پایین | باز |
| 4 | `main` هنوز Step 00 است؛ کار روی زنجیره‌ی step/* است | متوسط | باز — **مرج با PR توسط امیر** (06B-3) |
| 5 | تست‌های Pest برای Events/Members کامل نیست | متوسط | ✅ نوشته شد (06B)؛ اجرا با امیر |
| 6 | `/admin` (و `/system`) بدون gate؛ `users.is_super_admin` وجود ندارد | **بالا (امنیتی)** | ✅ حل شد (06B) |
| 7 | `composer.lock` با `composer.json` هم‌خوان نیست (`hekmatinasser/verta` فقط در json) و بسته‌هایی با نیاز PHP ≥ 8.4 دارد، در حالی که `composer.json`/CI روی 8.3 است → `composer install` در CI احتمالاً خطا می‌دهد | **بالا (CI)** | ✅ pin شد؛ **امیر باید `composer update` بزند و lock را کامیت کند** |
| 8 | `event_invitations.token` خام است ولی `organization_invitations.token_hash` هش | متوسط | ✅ حل شد (06B) |
| 9 | CI: Larastan اجرا نمی‌شود | پایین | ✅ گام اضافه شد؛ اگر خطا داد baseline بسازید |
| 10 | صفحات هاب رویداد/کمیته/سازمان هنوز با قالب قدیمی (alias های indigo/slate)؛ لایوت admin/guest قدیمی | پایین | باز — تدریجی |
| 11 | `committees` ستون `uuid` ندارد (docs قدیمی داشت) | پایین | ثبت‌شده؛ در صورت نیاز |
| 12 | نمایش اعلان‌ها در UI نیست (فقط ذخیره) | پایین | ✅ حل شد (13): زنگوله + `/notifications` |
| 13 | بعد از pull: `composer install`، `npm run build`، `php artisan migrate` | — | یادآوری |
| 14 | دعوت‌های pending رویداد لینک/پیامک ندارند (توکن خام هیچ‌جا ارسال نمی‌شود) | متوسط | ✅ برای کاربرِ موجود حل شد (13): پذیرش از داشبورد خانه؛ پیامک لینک همچنان از HR |
| 15 | `organization_invitations` توکن خام را دور می‌ریزد (فقط هش bcrypt) و `findByToken` ندارد | پایین | Step 13 |

---

## ۷. Changelog

## UPDATE — Step 18A — بازبینی پیشنهادهای AI + رجیستری تبدیل‌گرها
Status: DONE (کد و تست نوشته شد؛ **هیچ migration یا تستی اجرا نشده**؛ اجرا با امیر)
Branch: step/18a-ai-review (از `main` بعد از مرج Step 17B)
Files created: [
  database/migrations/2026_12_11_000200_create_ai_review_tables.php،
  Enums/AiFeedbackRating، Models/{AiRecommendationConversion, AiRecommendationFeedback}،
  Exceptions/AiConversionException،
  Services/Ai/RecommendationReviewService،
  Services/Ai/Conversion/{RecommendationConverter, ConverterRegistry, ConversionPreview, ConversionField, AbstractConverter}،
  Services/Ai/Conversion/Converters/{TaskConverter, RiskConverter, BudgetLineConverter, CampaignItemConverter, MilestoneConverter}،
  resources/views/livewire/events/partials/ai-recommendation-review.blade.php،
  tests/Support/AiReviewTestHelpers.php،
  tests/Feature/Ai/{AiRecommendationReviewTest, AiRecommendationReviewComponentTest}.php
]
Files modified: [
  Models/AiRecommendation (ستون‌های بازبینی، EDITABLE، effective()/isEdited()/isConverted()، روابط)،
  Enums/AiApprovalStatus (badgeClasses)، Livewire/Events/EventAiPlanner (اکشن‌های بازبینی)،
  resources/views/livewire/events/event-ai-planner.blade.php (مقدارهای مؤثر، نوار دسته‌ای، include پارشیال)،
  config/ai.php (converters)، Providers/AppServiceProvider (singleton رجیستری)،
  lang/fa/ai.php (کلیدهای feedback.* و review.*)،
  tests/Feature/Ai/AiPlannerComponentTest.php (کلید پیام پایین صفحه: ai.review.footer_hint)
]
Migrations: [2026_12_11_000200_create_ai_review_tables — ستون‌های reviewed_by/reviewed_at/edited_payload/expert_confirmed_at روی ai_recommendations؛ جدول‌های ai_recommendation_conversions و ai_recommendation_feedback]
Routes added: [—] (همه در تب «برنامه‌ریز AI»)
Decisions: [
  - متن اصلی مدل هرگز تغییر نمی‌کند؛ ویرایش مدیر در `edited_payload` و فقط برای فیلدهای `AiRecommendation::EDITABLE` (title، action_description، phase، suggested_start/due، estimated_cost، risk_level).
  - ویرایش پیشنهاد تأییدشده ← برگشت به pending و پاک‌شدن تیک متخصص.
  - ردیابی تبدیل با جدول مشترک `ai_recommendation_conversions` (یکتا روی پیشنهاد + نوع هدف)؛ ستون جدید روی risks/budget_lines/… اضافه نشد. (tasks.ai_recommendation_id هم پر می‌شود.)
  - یک پیشنهاد می‌تواند به چند نوع هدف تبدیل شود، ولی هر نوع فقط یک بار؛ بعد از اولین تبدیل، تأیید/رد/ویرایش قفل است.
  - تبدیل دسته‌ای: هر پیشنهاد تراکنش جدا، گزارش جزئی (converted/failed)؛ هدف = اولین تبدیل‌گر پشتیبان که هنوز اعمال نشده.
  - تأیید دسته‌ای فقط با تیک صریح؛ پیشنهاد needs_expert_review فقط با تیک جدا (uuid) تأیید می‌شود، وگرنه در گزارش skipped می‌آید.
  - تبدیل‌گرها فقط از سرویس‌های دامنه (TaskService/RiskService/BudgetService/MarketingService/MilestoneService) استفاده می‌کنند؛ مبلغ/تاریخ/اولویت را کد حساب می‌کند نه متن مدل.
  - ریسک: احتمال/اثر از risk_level (کم=۲×۲، متوسط=۳×۳، زیاد=۴×۳، بحرانی=۴×۴) و دسته از واژه‌های حساس؛ هر دو در پیش‌نمایش قابل‌تغییر.
  - بودجه‌ی قفل‌شده ← پیش‌نمایش «مسدود» و تبدیل ممکن نیست؛ پیشنهاد دست‌نخورده و قابل‌تبدیل می‌ماند.
  - کمیته‌ی وظیفه فقط با تطبیق دقیق نام owner_role با کمیته‌ی همان رویداد؛ مسئول هیچ‌گاه خودکار انتخاب نمی‌شود.
  - وابستگی وظایف از local_id همان طرح و ماژول، در هر دو ترتیب تبدیل؛ یال حلقه‌ساز رد و `ai.dependency_skipped` لاگ می‌شود.
  - ورودی هزینه در فرم ویرایش به تومان است و به ریال ذخیره می‌شود.
]
Known issues / TODO: [
  - تبدیل‌گر کمیته و تعهد اسپانسرینگ عمداً در 18A نیست (رجیستری قابل‌توسعه است).
  - پیشنهاد AI بدون مسئول به‌صورت متن owner_role نمایش داده می‌شود؛ انتخاب مسئول در پیش‌نمایش اضافه نشد.
  - کد در محیط بدون PHP نوشته شد؛ احتمال خطای کوچک سینتکس/نام ستون وجود دارد تا اجرای اول تست‌ها.
]
Next suggested step: 18B — مشاور مسابقات (آیین‌نامه‌ی رشته)

## UPDATE — UI-3 — لندینگ «Game Day» (جایگزین استادیوم) — ۱۴۰۵/۰۹/۰۹
Status: DONE (بصری؛ اجرا و مرور توسط امیر)
Branch: landing-redesign (روی سر `step/14-export` @ 1905d9d)
Commit: feat(landing): game-day landing page, scroll storytelling, remove stadium scene
Files created: [resources/css/landing.css, resources/js/landing.js, resources/views/public/landing/mock.blade.php, public/images/landing/README.md]
Files modified: [resources/views/public/home.blade.php (بازنویسی کامل), resources/views/layouts/public.blade.php (ناوبری/فوتر/theme-color), resources/css/app.css (import landing), resources/js/app.js (import landing)]
Files removed: [resources/css/stadium.css, resources/js/stadium.js, resources/views/components/stadium.blade.php]
Migrations: []
New env keys: []
New packages: [] (بدون وابستگی جدید؛ فقط Alpine موجود + CSS)
Routes added: []
Decisions: [
  - صحنه‌ی استادیوم حذف شد (سنگین روی موبایل، ۵۶۰vh اسکرول). جایگزین: هیرو + ticker + «هرج‌ومرج→نظم» (وابسته به اسکرول) + «مسیر کار» (تنها بخش pin‌شده، ۵ فصل با مدل رابط) + bento + نوع حساب (از config/plans.php) + FAQ + CTA.
  - پالت «Lane lines» حفظ شد تا با پنل‌ها یکدست بماند؛ زرد `flag` رنگ انرژی/CTA است.
  - حرکت‌ها فقط بهبودند: بدون JS یا با reduced-motion همه‌چیز در حالت نهایی و خوانا است؛ بخش pin‌شده فقط در عرض ≥۱۰۲۴px و بدون reduced-motion فعال است و در غیر این صورت به لیست عمودی تبدیل می‌شود.
  - عکس اختیاری است: public/images/landing/hero.* و finale.*؛ نبودنشان صفحه را نمی‌شکند.
  - فقط ویژگی‌های واقعاً ساخته‌شده «فعال» برچسب خورده‌اند (تا Step 14 شامل خروجی)؛ فقط پایگاه دانش/برنامه‌ریز هوشمند «به‌زودی» است. هیچ آمار یا نظر مشتری ساختگی نیست؛ داده‌ی کارت‌ها «نمونه» است.
]
Known issues / TODO: [عکس‌های واقعی هنوز اضافه نشده. با پایان Step 15 برچسب «پایگاه دانش» را به «فعال» تغییر بده.]
Tests: [فقط ExampleTest موجود (`GET /` → 200)؛ تست جدید لازم نبود]
Next suggested step: 15

## UPDATE — Step 14 — خروجی PDF / Excel / Word — ۱۴۰۵/۰۹/۰۹

Status: DONE (کد و تست نوشته شد؛ **هیچ تست/آرتیسان/مایگریشن/PHP/composer در محیط نویسنده اجرا نشد**)
Branch: step/14-export (روی سر `step/12de-combined` + پچ 12F + فیکس Jalali‌ی امیر)
Commit: feat(export): pdf, excel and word exports
Files created: [Migration 000150؛ ۳ enum؛ GeneratedExport، GeneratedExportPolicy، ExportNotAllowedException؛ ExportService، Export/ReportBuilder، ۴ فایل Renderers؛ Support/Export/{Report,ReportSection}؛ Jobs/GenerateExport؛ Console/PruneExports؛ ExportDownloadController؛ Livewire EventExports + view؛ ۳ view پی‌دی‌اف؛ config/exports.php؛ lang/fa/export.php؛ فونت‌های Vazirmatn TTF؛ ۴ فایل تست]
Files modified: [routes/web.php (use + مسیر دانلود)، routes/console.php (prune)، EventShow و event-show.blade (تب exports)، این فایل]
Migrations: [2026_12_03_000150_create_generated_exports_table — اجرا نشده؛ توسط امیر]
New env keys: [اختیاری: EXPORT_RUN_INLINE، EXPORT_DISK، EXPORT_TTL_HOURS، EXPORT_URL_MINUTES، EXPORT_REQUESTS_PER_HOUR، EXPORT_MAX_ROWS]
New packages: [mpdf/mpdf، phpoffice/phpspreadsheet، phpoffice/phpword — با `composer require` نصب شود؛ `composer.json`/`composer.lock` در این پچ نیست]
Routes added: [exports.download — `/exports/{export}/download`؛ تب `exports` در events.show]
Decisions: [ردیف‌های 14 در Decision Log]
Tests: نوشته شد، اجرا نشد (طبق دستور امیر)
Known issues / TODO: [امیر: `composer require mpdf/mpdf phpoffice/phpspreadsheet phpoffice/phpword` سپس `php artisan migrate && php artisan test --filter=Export && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`؛ مرور بصری PDF و Word فارسی (راست‌به‌چپ، ارقام، فونت)؛ در production برای Job باید `queue:work` اجرا و `storage/app` قابل‌نوشتن باشد (پوشه‌ی موقت mPDF: `storage/app/mpdf`)؛ لوگوی سازمان فقط اگر `logo_path` پر باشد (آپلود لوگو هنوز UI ندارد)؛ خروجی‌های ریسک/وظایف/بودجه فقط داده‌ی همین رویداد را می‌خوانند؛ خروجی بازی‌ها فقط بازی‌های زمان‌بندی‌شده را می‌آورد؛ اگر پچ روی شاخه‌ای با تغییرات محلی در `routes/web.php`/`event-show.blade.php` تداخل داد از `git apply --3way` استفاده شود]
Next suggested step: 15 (پایگاه دانش) — بعد از سبز شدن 12 و 14 و مرج به `main`

## UPDATE — Step 12 — مسابقات (۱۲A تا ۱۲F، جمع‌بندی) — ۱۴۰۵/۰۹/۰۹

Status: DONE (کد نوشته و اعمال شد؛ **تست/migration توسط امیر هنوز تأیید نشده**)
Branch: step/12de-combined (12A–12E) + پچ `step-12f-on-12de.patch` اعمال‌شده روی سیستم امیر؛ تداخل هلپر Jalali را امیر حل کرد (`fix/jalali-helper-clash`)
Files created/modified: [فهرست کامل در Manifest «Competitions (12)» و بلوک‌های `docs/ai/progress-blocks/step-12a-12b.md` … `step-12f.md`]
Migrations: [000060، 000061، 000070 (`tasks.competition_id`)، 000140 (heats) — اجرا نشده؛ توسط امیر]
Decisions: [در بلوک‌های 12a–12f؛ مواردی با ⚠️ (امتیازدهی `squash_league`، قوانین انصراف/قفل ویرایش) نیازمند تأیید امیرند]
Known issues / TODO: [`php artisan migrate && php artisan db:seed --class=CompetitionTemplateSeeder` (و `RankedTemplateSeeder`) و `php artisan test --filter=Competitions`؛ فرم وظیفه هنوز انتخاب ورزش ندارد (فقط لایه‌ی سرویس/مدل)؛ نمای جدول حذفی فقط‌خواندنی؛ `docs/reference/competition-engines/` هنوز در مخزن نیست؛ بلوک‌های progress-blocks بعد از سبز شدن تست‌ها حذف یا آرشیو شوند]
Next suggested step: 14 (انجام شد) ← 15

## UPDATE — Step 11 — اسپانسرینگ و بازاریابی — ۱۴۰۵/۰۹/۰۵

Status: DONE (کد نوشته شد؛ **هیچ تست/آرتیسان/مایگریشن/PHP اجرا نشد**)
Branch: step/11-sponsorship (روی سر `fix/panel-review`)
Files created: [migration 000050، ۶ مدل، ۷ enum، SponsorshipService، MarketingService، SponsorPolicy، CampaignItemPolicy، EventSponsorship، EventMarketing + ۲ ویو، config/sponsorship.php، lang/fa/sponsorship.php و marketing.php، ۴ فایل تست + Unit/SponsorStatusTest]
Files modified: [Event (رابطه‌ها)، EventShow و event-show (دو تب)، lang/fa/event.php و activity.php، ActivityDescriber، tests/Pest.php (helperهای sp_*)، این فایل]
Decision: [جزئیات در Decision Log، ردیف‌های ۱۱]
Tests: [Unit: SponsorStatus؛ Feature: SponsorshipService (طرح، وضعیت‌ها، موجودی، بسته، موعد/هشدار، مدرک، وظیفه)، SponsorshipAccess (ماتریس مجوز، tenant، واحد تومان، مخفی‌بودن تماس برای عضو)، MarketingService (برنامه، تقویم، KPI، مسئول، طرح، Livewire)] — نوشته شد، اجرا نشد
Known issues / TODO: [امیر: `php artisan migrate && php artisan test && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`؛ تأیید فرض‌های ⚠️ (دسترسی عضو/رئیس کمیته، پنهان‌بودن ارقام و تماس، وضعیت‌های اسپانسر)؛ اتصال حمایت قطعی نقدی به درآمد بودجه و اعلان موعد تعهد در Step 13؛ مرور بصری دو تب جدید در عرض ~۳۶۰px]
Next suggested step: 12 (مسابقات)

## UPDATE — Step 13 — داشبورد و اعلان‌ها — ۱۴۰۵/۰۹/۰۵

Status: DONE (کد و تست نوشته شد؛ **هیچ تست/آرتیسان/مایگریشن/PHP اجرا نشد**)
Branch: step/13-dashboard-notifications (روی سر `fix/panel-review` @ `4050bc6`؛ مستقل از 11 و 12)
Commit: feat(dashboard): dashboards and notifications
Files created: [Migration 000130؛ NotificationPreference، EventAnnouncement؛ DashboardService، NotificationPreferenceService، AnnouncementService؛ AppNotification، TaskAssigned، EventAnnouncementPosted، Channels/SmsChannel؛ Jobs/SendSmsMessage؛ Observers/TaskObserver؛ Providers/NotificationServiceProvider؛ Support/NotificationLink؛ Livewire: EventDashboard، EventControlCenter، NotificationBell، NotificationCenter + ۴ view؛ config/notifications.php؛ lang/fa/{notification,dashboard,control}.php؛ ۵ فایل تست]
Files modified: [TaskDueReminder و AddedToCommittee (پایه‌ی AppNotification + url)؛ EventShow و event-show.blade (تب‌های dashboard/control)؛ App\Livewire\App\Dashboard و dashboard.blade (وظایف باز من، دعوت‌ها، پذیرش)؛ layouts/app.blade (زنگوله + لینک اعلان‌ها)؛ routes/web.php؛ bootstrap/providers.php؛ lang/fa/{event,activity,ui}.php؛ RouteAccessTest؛ این فایل]
Migrations: [2026_12_01_000130_create_notification_preferences_and_announcements — اجرا نشده؛ توسط امیر]
New env keys: []
New packages: []
Routes added: [notifications.index — `/notifications`؛ تب‌های `dashboard` و `control` در events.show]
Decisions: [ردیف‌های 13 در Decision Log]
Known issues / TODO: [امیر: `php artisan migrate && php artisan test && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`؛ مرور بصری ~۳۶۰px (زنگوله و تب‌های جدید)؛ پیامک واقعی هنوز وصل نیست؛ در production `queue:work` لازم است؛ اگر هنگام merge با 11/12 تداخل در `EventShow.php`/`event-show.blade.php`/`routes/web.php` آمد، هر دو طرف را نگه دارید؛ تست‌های Livewire مربوط به `assertForbidden` بعد از `call` برای اولین بار اجرا می‌شوند]
Tests: اجرا نشد (طبق دستور امیر)
Next suggested step: بعد از سبز شدن موارد بالا و پایان 11/12 ← Step 14

## UPDATE — 10-fix — بازبینی پنل‌ها، فرم وظیفه، تقویم، ممیزی — ۱۴۰۵/۰۹/۰۴

Status: DONE (کد نوشته شد؛ **هیچ تست/آرتیسان/مایگریشن/مرورگری اجرا نشد**)
Branch: روی سر `step/10-final-calender`
Files created: [app/Support/ActivityDescriber.php، lang/fa/activity.php، components: audit-stamp، activity-log، last-action]
Files modified: [EventTasks (فرم → مودال)، EventRisk (کمیته‌ی وظیفه‌ی کنترلی + فیلتر پیوند + تاریخ ISO)، EventBudget/EventForm (تاریخ ISO)، Jalali (long/range/stamp + پذیرش ISO)، helpers (jalali_long/jalali_range/person_name)، jalali.js/jalali-picker (پاپ‌آپ fixed)، app.css (رفع transform باقی‌مانده از page-enter؛ توکن‌های money/success/expense؛ مودال)، dashboard (حذف ساعت/دقیقه/ثانیه، فقط روز)، event-row/event-show، event-budget (درآمد سبز/هزینه قرمز ملایم)، ۳۵ ویو (مهاجرت رنگ‌های slate/gray/rose/emerald/amber/indigo/violet/fuchsia به توکن‌های ink/signal/success/flag/pool)، tests/Unit/JalaliTest]
Fixed: [ویرایش وظیفه‌ی دوم به بعد (فرم بالای صفحه دیده نمی‌شد)؛ تقویم انتخاب تاریخ (transform روی main پاپ‌آپ fixed را خراب می‌کرد)؛ ریسک: ساخت وظیفه‌ی کنترلی و پیوند وظیفه جدا شد + انتخاب کمیته؛ «ثبت شده در تاریخ … توسط …» و تاریخچه‌ی اقدامات؛ تاریخ نوشتاری «نهم تیر تا هفتم آبان ۱۴۰۵»]
Decision: [تاریخ‌ها در فرم‌ها ISO میلادی از انتخاب‌گر؛ `Jalali::parse` هر دو فرمت (ISO و شمسی) را می‌پذیرد → تست‌های قدیمی نمی‌شکنند]
Known issues / TODO: [امیر: `npm run build`، `php artisan migrate`، `php artisan test`، `./vendor/bin/pint --test`، `./vendor/bin/phpstan analyse`؛ مرور بصری عرض ~۳۶۰px؛ کامپوننت‌های قدیمی `date-picker` و `welcome.blade.php` (لندینگ) دست‌نخورده ماندند]
Next suggested step: بعد از سبز شدن موارد بالا ← Step 11

## UPDATE — Step 10 — ریسک و حادثه — ۱۴۰۵/۰۹/۰۲

Branch: step/10-risk (روی سر `feat/hr-invite` @ `e775e53`؛ فقط بخش ریسک)
Created/Changed: [ثبت ریسک با امتیاز احتمال×اثر؛ ماتریس ۵×۵ با فیلتر خانه؛ خلاصه (سطح‌ها، بازبینی عقب‌افتاده/نزدیک)؛ ۴ چک‌لیست پیشنهادی؛ وظیفه‌ی کنترلی (ساخت/پیوند/جداسازی)؛ ثبت حادثه با شدت/زمان/اقدام و نتیجه؛ تب «ریسک» در هاب رویداد؛ Policy؛ lang فارسی]
Migrations: [2026_11_26_000040_create_risk_tables — اجرا نشده؛ توسط امیر]
Tests: [Unit: RiskLevel؛ Feature: RiskService (امتیاز، اعتبارسنجی، مسئول، طرح، ماتریس/خلاصه، قالب‌ها، وظیفه، حادثه، رویداد بسته)، RiskAccess (ماتریس مجوز، Livewire، tenant، طرح عادی)] — نوشته شد، اجرا نشد
Known issues / TODO: [امیر: `php artisan migrate && php artisan test && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`؛ تأیید فرض‌های ⚠️ (viewer ریسک را ببیند؛ وضعیت‌های ریسک؛ حادثه فقط سازمانی)؛ lock فعلی به میرور `mirror.abrha.net` اشاره می‌کند و `hekmatinasser/verta` در lock نیست ← `composer update` و کامیت lock]
Next suggested step: 11 (طبق نقشه) و ادامه‌ی 08b/08c

## UPDATE — 08c-fix — تقویم شمسی حرفه‌ای و انتخاب‌گر تاریخ — ۱۴۰۵/۰۹/۰۱
Status: DONE (کد نوشته شد؛ تست‌های PHP اجرا نشد)
Branch: روی سر `feat/hr-invite` @ `5f42d29` (شامل 08a/08b/08c + HR + 10)
Files created: [resources/js/jalali.js، components/jalali-picker.blade.php، tests/js/jalali.test.mjs]
Files modified: [EventTasks (تاریخ ISO، `openCreateOn`، `calendarEvents`)، event-tasks.blade.php (تقویم جدید + انتخاب‌گر)، app.js، package.json (`test:js`)، lang/fa/task.php، EventTasksComponentTest]
Files removed: [app/Support/JalaliCalendar.php، tests/Unit/JalaliCalendarTest.php (منطق تقویم به مرورگر رفت)]
Verified (ابزاری، بیرون از تست‌های پروژه): `node --test tests/js/jalali.test.mjs` (۹ تست؛ ۲۵٬۹۳۳ روز با ICU)؛ مقایسه با الگوریتم Verta (صفر اختلاف)؛ اجرای مارک‌آپ واقعی با Alpine+jsdom (۳۷ بررسی)؛ `vite build` موفق و کلاس‌های Tailwind تولید شدند
Known issues / TODO: [تست‌های Pest اجرا نشد؛ تعطیلات قمری نمایش داده نمی‌شود]

## UPDATE — Step 08b + 08c — رابط وظایف، کانبان، تقویم، وظایف من، یادآور — ۱۴۰۵/۰۹/۰۱
Status: DONE (کد و تست نوشته شد؛ **اجرای تست‌ها توسط امیر**)
Branch: step/08b-08c-tasks-ui (از سر step/09-budget @ 3381cf3)
Commit: feat(tasks): tasks UI, kanban, calendar, my tasks and reminders
Files created: [Livewire/Events/EventTasks، Livewire/Tasks/MyTasks، دو view، JalaliCalendar، RemindTasks، TaskDueReminder، تست‌های Tasks/EventTasksComponentTest + MyTasksTest + RemindTasksTest، JS: tests/js/jalali.test.mjs]
Files modified: [event-show.blade.php (تب tasks)، layouts/app.blade.php (منو)، routes/web.php (tasks.mine)، routes/console.php (schedule)، config/tasks.php، lang/fa/task.php، lang/fa/event.php، tests/Pest.php (tk_blocked)، Security/RouteAccessTest، docs/ai/90-PROGRESS.md]
Migrations: [— (هیچ migration جدیدی لازم نبود)]
Routes added: [tasks.mine — `/tasks`]
Decisions: [ردیف‌های 08b/08c در Decision Log]
Known issues / TODO: [اعلان assignment و SMS در Step 13؛ کانبان لمسی با منوی وضعیت (SortableJS در صورت نیاز)؛ `pint`/`phpstan`/تست اجرا نشد؛ ویوهای Blade کامپایل/اجرا نشد (فقط توازن دستورها بررسی شد)؛ تست‌های Livewire فایل‌آپلود حساس به تشخیص MIME‌اند]
Tests: اجرا نشد (طبق دستور امیر)؛ lint سینتکس PHP همه‌ی فایل‌ها انجام شد
Next suggested step: 10 — ریسک


## UPDATE — Step 09 — بودجه و درآمد — ۱۴۰۵/۰۹/۰۱
Status: DONE (کد و تست نوشته شد؛ **اجرای migration، تست‌ها و Pint/Larastan توسط امیر**)
Branch: step/09-budget (روی سر `step/08-stadium-landing` @ d30f43d؛ شامل 01 تا 07 + UI-2 + 06B + 08a + قالب stadium)
Commit: feat(budget): budget lines, transactions and versions
Files created: [config/budget.php، lang/fa/budget.php، app/Enums/{BudgetLineType,BudgetCategory,CostBehavior,BudgetVersionStatus}.php، app/Models/{BudgetLine,Transaction,BudgetVersion}.php، app/Policies/BudgetLinePolicy.php، app/Services/BudgetService.php، app/Support/Money.php، app/Livewire/Events/EventBudget.php، resources/views/livewire/events/event-budget.blade.php، tests/Feature/Budget/{BudgetServiceTest,BudgetAccessTest}.php، tests/Unit/MoneyTest.php]
Files modified: [resources/views/livewire/events/event-show.blade.php (یک @elseif برای تب budget)، docs/ai/90-PROGRESS.md]
Migrations: [2026_11_25_000020_create_budget_tables (budget_lines، transactions، budget_versions)]
New env keys: []
New packages: []
Routes added: [] (تب داخل هاب رویداد؛ دانلود رسید = اکشن Livewire)
Decisions: [BudgetLinePolicy؛ نسخه/قفل؛ آستانه‌ی هشدار؛ سربه‌سر؛ رسید خصوصی؛ بدون نقش «کارشناس مالی»؛ feature `budget_full` — جزئیات در Decision Log]
Known issues / TODO: [«کارشناس مالی» نقش جدا ندارد؛ رسید حذف‌شده‌ی تراکنش برای ممیزی روی دیسک می‌ماند؛ هاب/لایوت قدیمی هنوز alias رنگ‌هاست (تب بودجه با توکن‌های UI-2 نوشته شده)؛ خروجی PDF/Excel بودجه در Step 14؛ ایمپورت اکسل بودجه انجام نشد؛ AI→BudgetLine در Step 18]
Tests: اجرا نشد (طبق دستور امیر)
Next suggested step: 10 — ریسک (و 08b/08c توسط مدل دیگر)
## UPDATE — Step 08a — وظایف: دیتابیس و منطق — ۱۴۰۵/۰۹/۰۱
Status: DONE (کد و تست نوشته شد؛ **اجرای مایگریشن و تست‌ها توسط امیر**)
Branch: step/08-tasks (از سر step/08-dashboard-site-template @ d2d65ea)
Commit: feat(tasks): tasks, dependencies and policy
Files created: [6 enum، Task/TaskComment/TaskAttachment/Milestone، TaskService، MilestoneService، DependencyGraph، TaskPolicy، MilestonePolicy، TaskAttachmentController، config/tasks.php، lang/fa/task.php، migration 000011، تست‌های Tasks/* و Unit/DependencyGraphTest]
Files modified: [Event، Committee (hasTasks)، AppServiceProvider، EventMemberService، routes/web.php، config/plans.php، lang/fa/account.php، tests/Pest.php، tests/Feature/Committees/CommitteeTest.php، docs/ai/90-PROGRESS.md]
Migrations: [2026_11_23_000011_create_tasks_tables]
Routes added: [tasks.attachments.download — TaskPolicy@view]
Decisions: [ردیف‌های 08a در Decision Log]
Known issues / TODO: [UI در 08b؛ اعلان assignment؛ تأیید امیر درباره‌ی کامنت viewer؛ `./vendor/bin/pint` و `phpstan` اجرا نشد (فرمت import ها ممکن است نیاز به `pint` داشته باشد)]
Tests: اجرا نشد (طبق دستور امیر) — فقط الگوریتم خالص DependencyGraph مستقل با PHP 8.3 بررسی و lint سینتکس همه‌ی فایل‌ها انجام شد
Next suggested step: 08b

## UPDATE — Step 06B — تثبیت و امنیت پایه — ۱۴۰۵/۰۸/۳۰
Status: DONE (کد و تست نوشته شد؛ **اجرای تست‌ها و مرج توسط امیر**)
Branch: step/06b-hardening (از سر step/08-dashboard-site-template)
Commit: feat(auth): super admin gate, hashed event invitation tokens, security tests and CI hardening
Files created: [MakeAdmin command، System\\SystemDashboard + view، phpstan-baseline.neon، tests/Feature/Security/{RouteAccessTest,TenantIsolationTest,MakeAdminCommandTest,InviteRateLimitTest}.php، tests/Feature/Events/{EventCoreTest,EventMemberTest}.php]
Files modified: [User، UserFactory، EventInvitation، EventMemberService، OrganizationService، AppServiceProvider، Admin\\Dashboard، routes/web.php، bootstrap/app.php، DatabaseSeeder، lang/fa/event.php، lang/fa/org.php، phpstan.neon، composer.json، .github/workflows/ci.yml، docs/ai/90-PROGRESS.md]
Migrations: [2026_11_22_000009_add_is_super_admin_to_users_table، 2026_11_22_000010_hash_event_invitation_tokens]
Routes added: [/system (system.dashboard)؛ /admin حالا با can:access-admin]
Decisions: [Gate access-admin؛ /system با cherry-pick؛ SHA-256 برای توکن دعوت؛ rate-limit ۲۰ در ساعت؛ pin PHP 8.3.0؛ redirectGuestsTo]
Fixes: [مهمان روی صفحات auth خطای ۵۰۰ (نبودن route login)؛ DatabaseSeeder به ستون email اشاره می‌کرد و `migrate:fresh --seed` خطا می‌داد]
Known issues / TODO: [امیر: `composer update` و کامیت lock؛ اجرای `php artisan migrate && php artisan test && ./vendor/bin/pint --test && ./vendor/bin/phpstan analyse`؛ ساخت ادمین با `php artisan user:make-admin 09...`؛ مرج PR و تگ v0.07.0 (06B-3)؛ در `step/04-system-dashboard` دیگر کاری نمانده و می‌توان حذفش کرد]
Tests: اجرا نشد (طبق دستور امیر)
Next suggested step: 08a

## UPDATE — Docs — سازماندهی مستندات و ثبت UI-2 / 06B — ۱۴۰۵/۰۸/۳۰
Status: DONE (فقط مستندات؛ کد دست نخورد)
Branch: docs/organize-and-step-06b-spec
Commit: docs: organize docs under docs/ai, record Step 07/UI-2, add 06B spec and split Step 08
Files created: []
Files modified: [docs/ai/00-MASTER-CONTEXT.md (جایگزین نسخه‌ی جدید)، docs/ai/01-DOMAIN-MODEL.md، docs/ai/02-COMPETITIONS.md، docs/ai/03-KNOWLEDGE-AND-AI.md (جابه‌جایی از docs/ به docs/ai/)، docs/ai/10-STEPS-PART1.md، docs/ai/90-PROGRESS.md، docs/ai/PROJECT-OVERVIEW.md]
Migrations: []
Decisions: [قالب = UI-2 و Step 08 = وظایف؛ ترتیب 07 ← 06B ← 08؛ `competition_id` در 12F؛ کد واقعی بر docs برتر]
Known issues / TODO: [docs/reference/competition-engines/ در مخزن نیست؛ ناسازگاری PHP و lock (مشکل ۷)]
Tests: اجرا نشد (فقط مستندات)
Next suggested step: 06B

## UPDATE — UI-2 — بازطراحی قالب «Lane lines» — ۱۴۰۵/۰۸/۳۰
Status: DONE (تست دستی)
Branch: step/08-dashboard-site-template (کامیت‌های `9f994df` … `6511cae`)
Commit: feat(ui): replace dashboard & site templates / replace public home template with Lane lines design
Files created: [components/brand-mark, components/lane-rope, components/lanes, components/event-row]
Files modified: [resources/css/app.css, resources/js/app.js, layouts/app, layouts/public, livewire/app/dashboard.blade, livewire/events/event-index.blade, public/home.blade, App\Livewire\App\Dashboard, App\Livewire\Events\EventIndex]
Migrations: []
New packages: []
Routes added: []
Decisions: [alias های indigo/violet/fuchsia → pool؛ صفحات جدید با توکن‌های pool/ink/flag/signal]
Known issues / TODO: [هاب رویداد، کمیته‌ها، فرم رویداد، سازمان، admin و guest هنوز قدیمی]
Tests: دستی
Next suggested step: 06B

## UPDATE — Step 07 — کمیته‌ها — ۱۴۰۵/۰۸/۳۰
Status: DONE (طبق اعلام امیر در ۱۴۰۵/۰۸/۳۰) — کد کامل؛ نتیجه‌ی `php artisan test` در اینجا ثبت نشده (امیر ثبت کند). دستور: `composer install && php artisan migrate && php artisan test && ./vendor/bin/pint --test`
Branch: step/07-committees (ادغام کامیت `b49446b` «first develope from step 07» + تکمیل)
Files created: [CommitteeService, CommitteePolicy, AddedToCommittee notification, Committee model, CommitteeType/CommitteeRole enums, EventCommittees (Livewire), event-committees.blade, lang/fa/committee.php, tests/Feature/Committees/CommitteeTest.php]
Files modified: [Event.php (committees، roleOf مشتق‌شده، hook انتقال مالکیت)، User.php (committees/events)، EventMemberService (حذف عضو ← خروج از کمیته‌ها)، EventShow (?tab=)، AppServiceProvider (policy)، routes/web.php]
Migrations: [2026_11_20_000006_create_committees_tables (از کامیت b49446b؛ دست‌نخورده)، 2026_11_21_000007_alter_committees_add_soft_deletes (softDeletes + حذف unique(event_id,name))، 2026_11_21_000008_create_notifications_table]
Routes: [/events/{event}/committees ← redirect به تب کمیته‌ها در Hub (۴۰۳ برای غیرعضو)]
Decisions:
  - نقش رویداد رئیس کمیته **مشتق‌شده** است (Event::roleOf): عضو معمولی که رئیس یک کمیته است = committee_head؛ در pivot چیزی نوشته/برگردانده نمی‌شود.
  - کلیدهای CommitteeType همان b49446b است (marketing/technical/medical/volunteers)، نه نام‌های PROJECT-OVERVIEW.
  - یکتایی نام کمیته در سرویس (نادیده‌گرفتن حذف‌شده‌ها)، نه در DB، چون softDeletes.
  - حذف کمیته‌ای که وظیفه دارد ممنوع است (Committee::hasTasks؛ تا Step 08 همیشه false؛ در Step 08 باید تست واقعی اضافه شود).
  - ساخت/ویرایش/حذف/ترتیب کمیته = EventPolicy@update؛ رئیس همان کمیته فقط شرح وظایف و اعضا را مدیریت می‌کند.
  - قالب پیشنهادی هنگام پر شدن سقف متوقف می‌شود (کمیته‌های ساخته‌شده حفظ می‌شوند).
  - اعلان درون‌برنامه با جدول notifications (database channel)؛ پیامک در Step 13.
Known issues: [composer.lock با composer.json هم‌خوان نیست (hekmatinasser/verta فقط در json) ← `composer update hekmatinasser/verta`؛ نمایش اعلان‌ها در UI هنوز نیست (Step 13)]
Next suggested step: 06B سپس 08 — وظایف

## UPDATE — Step 06 — اعضا و نقش‌های رویداد — ۱۴۰۵/۰۸/۲۹
Status: DONE (کد + UI تب اعضا؛ تست دستی)
Branch: step/06-event-members
Commit: feat(events): event members, roles, invitations, activity log
Files created: [EventRole, event_user, event_invitations, activity_logs, EventInvitation, ActivityLog, EventMemberService, LogsActivity]
Files modified: [Event.php, EventPolicy, EventShow, event-show.blade.php, lang/fa/event.php]
Migrations: [2026_11_20_000005_create_event_members_tables]
Routes added: [] (همان /events/{uuid} با تب members)
Decisions: [سازنده = event_owner؛ دعوت با موبایل؛ activity log پایه]
Known issues: [UI پذیرش دعوت از لینک عمومی؛ تست Pest کامل نیست]
Next suggested step: 07 — کمیته‌ها

## UPDATE — Step 05 — رویداد (هسته) — ۱۴۰۵/۰۸/۲۹
Status: DONE
Branch: step/05-events-core
Commit: feat(events): event core with goals and status workflow
Files created: [Event*, EventGoal, EventStakeholder, EventService, EventPolicy, EventIndex/Form/Show, enums, migration, lang/fa/event.php]
Files modified: [routes/web.php, AppServiceProvider, layouts/app sidebar]
Migrations: [2026_11_20_000004_create_events_tables]
Routes added: [/events*]
Decisions: [گذار وضعیت در Enum؛ uuid در URL؛ سقف active_events]
Next suggested step: 06

## UPDATE — UI shells — فرانت + پنل کاربر + ادمین — ۱۴۰۵/۰۸/۲۹
Status: DONE
Branch: feat/modern-panels-frontend (سپس در step/05 و 06 ادامه یافت)
Files created: [layouts/public, layouts/admin, public/home, App/Dashboard, Admin/Dashboard, motion CSS]
Routes: [/app, /admin, / home landing]

## UPDATE — Step 04 — سازمان مجازی و اعضا — ۱۴۰۵/۰۸/۲۹
Status: DONE
Branch: step/04-organizations
...

## UPDATE — Step 03 — نوع حساب و Entitlement — ۱۴۰۵/۰۸/۲۹
Status: DONE
Branch: step/03-account-type-entitlement
...

---

---

## ۸. روال به‌روزرسانی بعد از هر مرحله

1. فایل‌ها/پچ چت‌بات را اعمال کن (`git apply` / `git am`)
2. دستورها را اجرا کن (`composer install`, `php artisan migrate`, `npm run build`, `php artisan test`, `./vendor/bin/pint --test`)
3. تست دستی انجام بده (عرض ~۳۶۰px)
4. بلوک UPDATE را بچسبان؛ جدول وضعیت، Manifest و جدول «Routeها و مجوزها» را به‌روز کن
5. Commit و push کن؛ پس از CI سبز به `main` مرج کن
