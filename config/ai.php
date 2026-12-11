<?php

/*
|--------------------------------------------------------------------------
| Step 17 — Prompt Composer و برنامه‌ریز AI
|--------------------------------------------------------------------------
| کلیدها فقط در `.env` نگه‌داری می‌شوند (هرگز در دیتابیس یا گیت).
| ارائه‌دهنده‌ی مدل پشت interface `LlmClient` است و با `AI_DRIVER` عوض می‌شود:
|   anthropic | openai (هر API سازگار با OpenAI) | fake (فقط توسعه/تست؛ خروجی آزمایشی)
| انتخاب مدل نهایی «تصمیم باز» است؛ پس از آزمون کیفیت فارسی/عربی/انگلیسی و هزینه تعیین می‌شود.
*/
return [
    'driver' => env('AI_DRIVER', 'anthropic'),

    'queue' => env('AI_QUEUE'),

    // true = تولید برنامه در همان درخواست (بدون queue:work)؛ پیش‌فرض فقط در local
    'run_inline' => (bool) env('AI_RUN_INLINE', env('APP_ENV', 'production') === 'local'),

    'timeout' => (int) env('AI_TIMEOUT', 180),

    'max_output_tokens' => (int) env('AI_MAX_OUTPUT_TOKENS', 6000),

    // null = پارامتر ارسال نمی‌شود (بعضی مدل‌ها temperature را نمی‌پذیرند)
    'temperature' => env('AI_TEMPERATURE') !== null ? (float) env('AI_TEMPERATURE') : null,

    // تعداد دفعات تلاش برای هر ماژول (خروجی نامعتبر / خطای موقت شبکه)
    'max_attempts' => (int) env('AI_MAX_ATTEMPTS', 2),

    'retry_delay_ms' => (int) env('AI_RETRY_DELAY_MS', 1500),

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'model' => env('AI_MODEL', 'claude-sonnet-5-5'),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
    ],

    'openai' => [
        'api_key' => env('AI_OPENAI_API_KEY'),
        'base_url' => env('AI_OPENAI_BASE_URL', 'https://api.openai.com/v1'),
        'model' => env('AI_OPENAI_MODEL', 'gpt-4o'),
        // بعضی مدل‌های جدید به‌جای max_tokens فقط max_completion_tokens می‌پذیرند
        'max_tokens_param' => env('AI_OPENAI_MAX_TOKENS_PARAM', 'max_tokens'),
    ],

    // قیمت هر یک میلیون توکن (دلار)؛ خالی = هزینه محاسبه/ثبت نمی‌شود
    'pricing' => [
        'input_per_mtok' => env('AI_PRICE_INPUT_PER_MTOK'),
        'output_per_mtok' => env('AI_PRICE_OUTPUT_PER_MTOK'),
    ],

    'retrieval' => [
        // شواهد نهایی هر ماژول در پرامپت
        'limit_per_module' => (int) env('AI_EVIDENCE_PER_MODULE', 6),
        // سقف نویسه‌ی هر chunk در پرامپت (کنترل هزینه)
        'max_chunk_chars' => (int) env('AI_EVIDENCE_MAX_CHARS', 1800),
        // اگر با فیلتر موضوع کمتر از این تعداد شاهد برگشت، یک بار بدون فیلتر موضوع هم جست‌وجو می‌شود
        'min_with_topics' => 2,
    ],

    // Step 18A — رجیستری تبدیل‌گرهای پیشنهاد AI به شیء اجرایی. ترتیب = اولویت پیش‌فرض.
    // نوع جدید = یک کلاس (RecommendationConverter) + یک خط اینجا + یک تست.
    'converters' => [
        \App\Services\Ai\Conversion\Converters\TaskConverter::class,
        \App\Services\Ai\Conversion\Converters\RiskConverter::class,
        \App\Services\Ai\Conversion\Converters\BudgetLineConverter::class,
        \App\Services\Ai\Conversion\Converters\CampaignItemConverter::class,
        \App\Services\Ai\Conversion\Converters\MilestoneConverter::class,
    ],

    'plan' => [
        'max_recommendations_per_module' => 10,
        'max_answer_chars' => 500,
        'recent_plans_shown' => 5,
    ],

    // حالت‌های هدف‌محور (سند محصول §۱۵): ماژول‌های اولویت‌دار پیش‌فرض برای هر هدف اصلی
    'goal_modes' => [
        'social' => ['strategy', 'operations', 'risk', 'evaluation'],
        'commercial' => ['marketing', 'sponsorship', 'budget', 'evaluation'],
        'participation' => ['strategy', 'marketing', 'operations', 'evaluation'],
        'tourism' => ['strategy', 'logistics', 'marketing', 'budget'],
        'performance' => ['competitions', 'operations', 'risk', 'logistics'],
        'mixed' => ['strategy', 'operations', 'budget', 'risk'],
    ],

    // واژه‌های حساس: ایمنی / پزشکی / حقوقی / مالی ⇒ needs_expert_review همیشه true
    'sensitive_terms' => [
        'safety' => ['ایمنی', 'تخلیه', 'آتش', 'ازدحام', 'جمعیت', 'safety', 'evacuation', 'crowd', 'fire ', 'emergency'],
        'medical' => ['پزشک', 'پزشکی', 'آمبولانس', 'اورژانس', 'مصدوم', 'دوپینگ', 'medical', 'ambulance', 'first aid', 'doping', 'injur'],
        'legal' => ['قرارداد', 'حقوقی', 'مجوز', 'قانون', 'آیین‌نامه', 'بیمه', 'حق پخش', 'copyright', 'contract', 'license', 'licence', 'liability', 'insurance', 'legal'],
        'financial' => ['بودجه', 'هزینه', 'درآمد', 'ریال', 'تومان', 'قیمت', 'سرمایه', 'budget', 'cost', 'revenue', 'price', 'payment'],
    ],
];
