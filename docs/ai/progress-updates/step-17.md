## UPDATE — Step 17 — Prompt Composer و برنامه‌ریز AI (+ فیکس سقف آپلود) — ۱۴۰۵/۰۹/۱۸
Status: DONE (کد و تست نوشته شد؛ اجرای migration و تست‌ها با امیر)
Branch: step/17-prompt-composer-ai-planner (از `main` بعد از مرج 15 و 16)
Files created: [
  config/ai.php، migration 2026_12_09_000180_create_ai_tables (prompt_templates، ai_plans، ai_recommendations، ai_call_logs + FK روی tasks.ai_recommendation_id)،
  Enums: AiModule / AiPlanStatus / AiEvidenceStatus / AiApprovalStatus،
  Models: PromptTemplate / AiPlan / AiRecommendation / AiCallLog،
  app/Services/Ai/*: Contracts/LlmClient، Llm/{AnthropicLlmClient, OpenAiCompatibleLlmClient, FakeLlmClient, LlmRequest, LlmResponse, LlmException}،
    PromptComposer، DefaultPrompts، PromptTemplateRepository، EventProfileBuilder، GapDetector/Gap، EvidenceCollector/EvidenceSet،
    InjectionGuard، OutputSchema، RecommendationChecker/CheckedOutput، SensitiveTopicDetector، PlanGenerator، AiPlanService، AiQuota،
  Jobs/GenerateAiPlan، Providers/AiServiceProvider، Exceptions: AiNotAllowedException / AiInputIncompleteException،
  Livewire/Events/EventAiPlanner (+ view)، Console: ai:plan و ai:ping، database/seeders/PromptTemplateSeeder، lang/fa/ai.php،
  docker/uploads.ini (فیکس آپلود)،
  tests/Feature/Ai/{AiPromptComposerTest, AiRecommendationCheckerTest, AiPlanGenerationTest, AiPromptInjectionTest, AiAccessTest, AiPlannerComponentTest}.php و tests/Support/AiTestHelpers.php
]
Files modified: [bootstrap/providers.php، EventPolicy (useAiPlanner)، EventShow + event-show.blade (تب «برنامه‌ریز AI»)، config/queue.php (retry_after=1000)، phpunit.xml (AI_DRIVER=fake)، .env.example، Dockerfile (uploads.ini)، lang/fa/validation.php (کلید uploaded)]
Migrations: [2026_12_09_000180_create_ai_tables]
Routes added: [— (تب داخل هاب رویداد: /events/{event}?tab=ai)]
Decisions: [
  - مدل پشت interface `LlmClient` است؛ درایورها: anthropic (tool اجباری برای خروجی ساختاریافته)، openai (هر API سازگار)، fake (توسعه/تست). انتخاب مدل نهایی «تصمیم باز» است؛ با `AI_MODEL` عوض می‌شود.
  - پرامپت از اجزای نسخه‌دار A–H ساخته می‌شود؛ قالب‌ها در `prompt_templates` (نسخه‌ی فعالِ بالاتر)، وگرنه متن پایه‌ی داخل کد (`DefaultPrompts`). بخش امنیتی (GUARD) همیشه در کد اضافه می‌شود.
  - بازیابی هر ماژول جداگانه با همان RetrievalService (tenant، فقط approved+processed)؛ chunk های شبیه دستور حذف و جداکننده‌های بلوک خنثی می‌شوند.
  - خروجی همیشه با Schema سمت سرور اعتبارسنجی می‌شود؛ یک بار با یادداشت اصلاح دوباره تلاش می‌شود (`AI_MAX_ATTEMPTS`).
  - ارجاع ناموجود رد می‌شود؛ documented بدون ارجاع ← needs_review، inferred بدون ارجاع ← design_suggestion.
  - ایمنی/پزشکی/حقوقی/مالی ⇒ needs_expert_review=true به‌صورت قطعی (ماژول بودجه/ریسک همیشه؛ واژه‌های حساس در config/ai.php).
  - هزینه‌ی بدون مبنا حذف می‌شود؛ تاریخ پیشنهادی را کد از آفست روز و تاریخ شروع رویداد حساب می‌کند، نه مدل.
  - سهمیه: یک درخواست = یک طرح؛ فقط بعد از اولین فراخوانی واقعی مدل مصرف می‌شود (`quota_consumed_at`)؛ طرح‌های در صف رزرو حساب می‌شوند.
  - همه‌ی پیشنهادها `pending` ساخته می‌شوند؛ هیچ Task/بودجه/ریسکی ساخته نمی‌شود (Step 18).
  - فقط مدیران رویداد با حساب سازمانی (`EventPolicy@useAiPlanner`) تب را می‌بینند.
]
Known issues / TODO: [
  - کلید API فقط در `.env`/Railway Variables (ANTHROPIC_API_KEY)؛ بدون کلید پیام «تنظیم نشده» می‌آید و سهمیه مصرف نمی‌شود.
  - روی Railway باید `queue:work` فعال باشد (docker/start.sh دارد)؛ در local با AI_RUN_INLINE=true هم‌زمان اجرا می‌شود.
  - قالب‌ها را می‌توان با `php artisan db:seed --class=PromptTemplateSeeder` در دیتابیس seed کرد (اختیاری).
  - ویرایش قالب‌ها در UI ادمین → Step 20؛ بازبینی/تأیید و تبدیل به وظیفه → Step 18.
  - آزمون کیفیت مدل (فارسی/عربی/انگلیسی، هزینه) برای انتخاب نهایی مدل هنوز انجام نشده.
]
Next suggested step: 18 — پیشنهاد AI ← تأیید ← وظیفه/بودجه/ریسک
