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
