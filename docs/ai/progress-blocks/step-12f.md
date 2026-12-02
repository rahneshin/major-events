# بلوک به‌روزرسانی PROGRESS — Step 12F (حذفی دوشکست، زمان‌بندی خودکار، رتبه‌ی نهایی چندمرحله‌ای)

> روی `step/13-dashboard-notifications` سوار شده است. ۱۲D (حذفی تک‌شکست/گروهی) در آن شاخه نبود؛ ۱۲F عمداً مستقل از ۱۲D نوشته شد و ۱۲E (سری‌ها/صفحه‌ی عمومی) را لمس نمی‌کند.

## وضعیت
| زیرمرحله | وضعیت |
|---|---|
| 12F حذفی دوشکست + بازی دوم فینال | ✅ نوشته شد — هنوز اجرا/تست نشده |
| 12F زمان‌بندی خودکار زمین/ساعت | ✅ نوشته شد — هنوز اجرا/تست نشده |
| 12F رتبه‌ی نهایی چندمرحله‌ای | ✅ نوشته شد — هنوز اجرا/تست نشده |
| 12F `tasks.competition_id` | ✅ نوشته شد — هنوز اجرا/تست نشده |

## جدید
- موتورهای خالص: `DoubleEliminationGenerator`، `CourtScheduler`، `FinalRankCalculator`
- سرویس‌ها: `DoubleEliminationService`، `MatchScheduleService`، `FinalRankingService`؛ `SportMatchObserver` (روی مدل با `#[ObservedBy]`)
- رابط: بخش‌های «جدول حذفی» (`BracketBoard`) و «زمان‌بندی خودکار» (`AutoSchedulePanel`) در صفحه‌ی ورزش
- قالب `double_knockout` در `config/competitions.php` (بعد از merge: `php artisan db:seed --class=CompetitionTemplateSeeder`)
- مهاجرت `2026_11_28_000070_add_competition_id_to_tasks_table`؛ `Task::competition()`، `Competition::tasks()`، پذیرش `competition_id` در `TaskService`
- ترجمه‌ها: `lang/fa/bracket.php` + دو برچسب در `competition.sections`
- تست‌ها: `DoubleEliminationGeneratorTest`، `CourtSchedulerTest`، `FinalRankCalculatorTest`، `DoubleEliminationFlowTest`، `AutoScheduleTest`، `TaskCompetitionLinkTest`

## قواعد پیاده‌شده
1. جدول: n بین ۳ و ۲۵۶؛ همیشه ۲n−۲ بازی واقعی + یک بازی دوم فینال شرطی. بای‌ها بازی نمی‌سازند؛ شرکت‌کننده مستقیم به مقصد بعدی می‌رود. `bracket` = winners/losers/grand_final، `round` = دور همان جدول، `number` = ترتیب برگزاری؛ منبع هر سمت در `a_source/b_source` (`seed`/`winner_of`/`loser_of`/`reset_of`).
2. ورودی بازنده‌ها از جدول برنده‌ها در دورهای فرد وارونه است (بازی تکراری در اولین ورود پیش نمی‌آید؛ در دورهای بعد تضمین نیست).
3. فینال بزرگ: سمت a = قهرمان برنده‌ها. بازی دوم فقط اگر سمت b ببرد؛ وگرنه `cancelled` و خارج از رده‌بندی (`grand_final_reset=false` در config مرحله: بدون بازی دوم).
4. پیشروی با تأییدشدن نتیجه (Observer). مساوی در حذفی و لغو بازی جدول ممنوع. ویرایش/حذف نتیجه‌ی پیشروی‌کرده فقط وقتی که بازی‌های بعدی نتیجه ندارند.
5. انصراف: برد اداری حریف؛ اگر حریف هنوز نامشخص، با رسیدن حریف خودکار؛ اگر هر دو منصرف‌اند، سید بهتر (`draw_position`).
6. رتبه: قهرمان ۱، نایب‌قهرمان ۲، بقیه به ترتیب دور حذف در جدول بازنده‌ها با رتبه‌ی مشترک (۳، ۴، ۵، ۵، ۷، ۷، ۷، ۷، ۱۱…).
7. رتبه‌ی چندمرحله‌ای: آخرین مرحله اول، بعد حذف‌شده‌های مرحله‌های قبل با رتبه‌ی همان مرحله (مشترک‌ها `tied`). `MatchService::finish` برای حذفی دوشکست یا ورزشِ چندمرحله‌ای از `FinalRankingService` استفاده می‌کند؛ لیگ تک‌مرحله‌ای همان مسیر قبلی.
8. زمان‌بندی خودکار: زودترین زمین/ساعت آزاد، پنجره‌ی روزانه، شبکه‌ی ۱۵ دقیقه، استراحت شرکت‌کننده، پیش‌نیازهای جدول، روز تعطیل (جمعه)، زمین‌های ورزش‌های دیگر همان رویداد اشغال حساب می‌شوند. مرحله‌ی بعدی بعد از پایان مرحله‌ی قبلی. بازی‌های زمان‌دار دست نمی‌خورند مگر «چیدن دوباره».

## نقاط احتمالی تداخل با ۱۲D/۱۲E (هنگام merge)
- `StageFormat::isSupported()`، `DrawService::generateFixtures()` (یک بلوک dispatch)، `MatchService::finish()` و `applyWithdrawal()` (بلوک اضافه‌شده)
- `CompetitionShow::sections()`، `competition-show.blade.php` (دو `@elseif`)، `lang/fa/competition.php` (`sections`)، `config/competitions.php` (قالب)
- `RefreshDatabase`/تست‌های `MatchResultTest` تغییری نکرده‌اند.

## کارهای بعدی
- فرم وظیفه (UI) هنوز انتخاب ورزش ندارد؛ فقط لایه‌ی سرویس/مدل آماده است.
- نمای جدول حذفی فقط‌خواندنی است؛ ثبت نتیجه در «برنامه‌ی بازی‌ها».
