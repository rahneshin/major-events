<?php

/*
|--------------------------------------------------------------------------
| پایگاه دانش (Step 15)
|--------------------------------------------------------------------------
| مدیریت منابع دانش: آپلود، استخراج متن، کنترل کیفیت و تأیید انسانی.
| هیچ منبعی بدون تأیید انسان وارد ایندکس/RAG (Step 16) نمی‌شود.
*/
return [
    'disk' => env('KNOWLEDGE_DISK', 'local'),
    'directory' => 'knowledge',

    // سقف حجم آپلود (کیلوبایت). سقف پیش‌فرض Livewire هم ۱۲ مگابایت است؛
    // برای افزایش، config/livewire.php (temporary_file_upload.rules) و php.ini را هم تغییر دهید.
    'max_upload_kb' => (int) env('KNOWLEDGE_MAX_UPLOAD_KB', 12288),

    // موتور استخراج متن: local (PHP داخل Laravel) | http (سرویس Python/FastAPI در knowledge-extractor/)
    'extractor' => [
        'driver' => env('KNOWLEDGE_EXTRACTOR', 'local'),
        'http' => [
            'url' => env('KNOWLEDGE_EXTRACTOR_URL', 'http://127.0.0.1:8100'),
            'token' => env('KNOWLEDGE_EXTRACTOR_TOKEN'),
            'timeout' => (int) env('KNOWLEDGE_EXTRACTOR_TIMEOUT', 300),
        ],
    ],

    // true ← پردازش همزمان (بدون صف)؛ برای تست و توسعه
    'run_inline' => (bool) env('KNOWLEDGE_RUN_INLINE', false),
    'queue' => env('KNOWLEDGE_QUEUE'),

    // فرمت‌های مجاز؛ kind: pdf | ooxml | text
    'formats' => [
        'pdf' => ['kind' => 'pdf', 'mimes' => ['application/pdf']],
        'pptx' => ['kind' => 'ooxml', 'entry' => 'ppt/presentation.xml', 'mimes' => [
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'application/zip', 'application/x-zip-compressed', 'application/octet-stream',
        ]],
        'docx' => ['kind' => 'ooxml', 'entry' => 'word/document.xml', 'mimes' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip', 'application/x-zip-compressed', 'application/octet-stream',
        ]],
        'xlsx' => ['kind' => 'ooxml', 'entry' => 'xl/workbook.xml', 'mimes' => [
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/zip', 'application/x-zip-compressed', 'application/octet-stream',
        ]],
        'txt' => ['kind' => 'text', 'mimes' => ['text/plain']],
        'md' => ['kind' => 'text', 'mimes' => ['text/plain', 'text/markdown', 'text/x-markdown']],
    ],

    // محدودیت‌های ایمنی استخراج (جلوگیری از zip-bomb و مصرف حافظه)
    'limits' => [
        'max_zip_entries' => 20000,
        'max_uncompressed_mb' => 300,
        'max_xml_entry_mb' => 40,
        'max_pages' => 3000,
        'max_page_chars' => 12000,
        'max_sheet_rows' => 5000,
    ],

    // کنترل کیفیت خودکار (فقط «پرچم» می‌گذارد؛ تصمیم نهایی با انسان است)
    'quality' => [
        'stale_years' => 8,
        'flag_low_relevance' => true,
        'min_words_for_relevance' => 40,

        // عبارت‌های نامرتبط با رویداد ورزشی (مثلاً اسلایدهای ECG)؛ * یعنی پیشوند
        'off_topic_markers' => [
            'ecg', 'ekg', 'electrocardiogra*', 'electrode placement', 'chest leads',
            'myocardial*', 'arrhythmia*', 'cardiac arrest algorithm',
            'نوار قلب', 'الکترود', 'آریتمی',
        ],

        // اصطلاحات مرتبط با مدیریت رویداد ورزشی (برای تشخیص صفحه‌ی کم‌ارتباط)
        'relevance_terms' => [
            'event*', 'sport*', 'sponsor*', 'budget*', 'risk*', 'volunteer*', 'venue*', 'market*',
            'ticket*', 'tournament*', 'participant*', 'spectator*', 'logistic*', 'contract*', 'media',
            'evaluation', 'bid', 'schedule*', 'team*', 'league*', 'competition*', 'athlete*', 'staff*',
            'رویداد*', 'ورزش*', 'اسپانسر*', 'بودجه*', 'ریسک*', 'داوطلب*', 'مسابقه*', 'تماشاگر*',
            'قرارداد*', 'رسانه*', 'ارزیابی', 'برنامه*', 'لجستیک*', 'بازاریاب*', 'کمیته*', 'ورزشکار*',
        ],

        // الگوهای حقوقی/قضایی خارجی؛ کلید = کد حوزه‌ی قضایی (اگر منبع همان حوزه باشد، پرچم نمی‌خورد)
        'foreign_patterns' => [
            'US' => [
                '/\bADA\b/', '/\bOSHA\b/', '/(?<!\d)911(?!\d)/', '/Americans with Disabilities/i',
                '/Title IX/', '/\bHIPAA\b/', '/\bFERPA\b/', '/United States/i', '/\bU\.S\./',
            ],
            'EU' => ['/\bGDPR\b/', '/European Union/i'],
        ],
    ],

    // چک‌لیست پذیرش (پیوست B)؛ auto = محاسبه‌ی خودکار، manual = تیک انسانی، deferred = مرحله‌ی بعد
    'checklist' => [
        'file_readable' => 'auto',
        'title_author' => 'manual',
        'year_edition' => 'manual',
        'language_domain' => 'manual',
        'jurisdiction' => 'manual',
        'structure_preserved' => 'manual',
        'irrelevant_pages' => 'auto',
        'outdated_data' => 'auto',
        'extraction_checked' => 'manual',
        'retrieval_tested' => 'deferred',
        'authority_review' => 'auto',
        'license_access' => 'auto',
    ],

    // ۱۳ فصل منبع MANAGING SPORT EVENTS (برچسب‌گذاری موضوعی)
    'topics' => [
        ['key' => 'event_industry', 'chapter' => 1, 'title_en' => 'Understanding the Sport Event Industry', 'title_fa' => 'شناخت صنعت رویداد ورزشی',
            'tags' => ['event_industry', 'event_types', 'sport_tourism', 'facility_management', 'special_populations'],
            'keywords' => ['sport tourism', 'mega event*', 'multisport', 'event industry', 'youth sport*', 'گردشگری ورزشی', 'رویدادهای بزرگ', 'صنعت رویداد']],
        ['key' => 'event_concept', 'chapter' => 2, 'title_en' => 'Event Concept and Planning', 'title_fa' => 'مفهوم‌سازی و برنامه‌ریزی رویداد',
            'tags' => ['concept', 'feasibility', 'strategic_planning', 'goals'],
            'keywords' => ['feasibility', 'event concept', 'strategic plan*', 'mission', 'goals', 'stakeholder*', 'امکان‌سنجی', 'مفهوم رویداد', 'برنامه‌ریزی راهبردی', 'ذی‌نفع*']],
        ['key' => 'bidding', 'chapter' => 3, 'title_en' => 'Bidding and Hosting', 'title_fa' => 'مناقصه و پیشنهاد میزبانی',
            'tags' => ['bid', 'hosting', 'rights'],
            'keywords' => ['bid', 'bidding', 'host city', 'hosting rights', 'bid committee', 'میزبانی', 'پیشنهاد میزبانی', 'مناقصه']],
        ['key' => 'human_resources', 'chapter' => 4, 'title_en' => 'Event Human Resources', 'title_fa' => 'نیروی انسانی رویداد',
            'tags' => ['staffing', 'volunteers', 'training'],
            'keywords' => ['volunteer*', 'staffing', 'recruit*', 'training', 'job description*', 'human resource*', 'داوطلب*', 'نیروی انسانی', 'جذب نیرو', 'آموزش نیرو']],
        ['key' => 'budgeting', 'chapter' => 5, 'title_en' => 'Event Budgeting', 'title_fa' => 'بودجه‌ریزی رویداد',
            'tags' => ['budget', 'revenue', 'expenses', 'cashflow'],
            'keywords' => ['budget*', 'revenue*', 'expense*', 'cash flow', 'break-even', 'financial plan*', 'بودجه*', 'درآمد*', 'هزینه*', 'نقطه سر به سر']],
        ['key' => 'sponsorship', 'chapter' => 6, 'title_en' => 'Event Sponsorship', 'title_fa' => 'اسپانسرینگ رویداد',
            'tags' => ['sponsorship', 'packages', 'activation'],
            'keywords' => ['sponsor*', 'sponsorship package*', 'activation', 'in-kind', 'naming rights', 'اسپانسر*', 'حامی مالی', 'بسته حمایت', 'حقوق نام‌گذاری']],
        ['key' => 'marketing', 'chapter' => 7, 'title_en' => 'Event Marketing', 'title_fa' => 'بازاریابی رویداد',
            'tags' => ['marketing', 'ticketing', 'audience'],
            'keywords' => ['marketing', 'ticket*', 'target market', 'segmentation', 'brand*', 'audience', 'بازاریابی', 'بلیت*', 'بخش‌بندی بازار', 'مخاطب*']],
        ['key' => 'promotion_media', 'chapter' => 8, 'title_en' => 'Promotion and Media Relations', 'title_fa' => 'ترویج و روابط رسانه‌ای',
            'tags' => ['promotion', 'media', 'pr'],
            'keywords' => ['media relation*', 'press release*', 'public relation*', 'promotion*', 'broadcast*', 'social media', 'روابط عمومی', 'اطلاعیه مطبوعاتی', 'رسانه*', 'تبلیغات']],
        ['key' => 'contracts', 'chapter' => 9, 'title_en' => 'Contractual Considerations', 'title_fa' => 'ملاحظات قراردادی',
            'tags' => ['contracts', 'agreements', 'negotiation'],
            'keywords' => ['contract*', 'agreement*', 'negotiat*', 'liability clause*', 'indemnif*', 'قرارداد*', 'توافق‌نامه', 'مذاکره', 'تعهدات']],
        ['key' => 'risk_management', 'chapter' => 10, 'title_en' => 'Risk Management and Liability', 'title_fa' => 'مدیریت ریسک و قصور',
            'tags' => ['risk', 'negligence', 'insurance', 'safety'],
            'keywords' => ['risk*', 'negligence', 'liability', 'insurance', 'waiver*', 'safety plan*', 'ریسک*', 'قصور', 'بیمه', 'ایمنی', 'مسئولیت']],
        ['key' => 'services_logistics', 'chapter' => 11, 'title_en' => 'Event Services and Logistics', 'title_fa' => 'خدمات و لجستیک رویداد',
            'tags' => ['logistics', 'services', 'transport', 'catering'],
            'keywords' => ['logistic*', 'transport*', 'catering', 'accommodation', 'equipment', 'security', 'لجستیک*', 'حمل‌ونقل', 'پذیرایی', 'اسکان', 'تجهیزات', 'حراست']],
        ['key' => 'event_day', 'chapter' => 12, 'title_en' => 'Event Day Operations', 'title_fa' => 'مدیریت روز رویداد',
            'tags' => ['event_day', 'operations', 'command_center'],
            'keywords' => ['event day', 'run of show', 'command center', 'operations', 'check-in', 'crowd management', 'روز رویداد', 'اجرای برنامه', 'مرکز فرماندهی', 'کنترل جمعیت']],
        ['key' => 'post_event', 'chapter' => 13, 'title_en' => 'Event Details and Post-Event Evaluation', 'title_fa' => 'جزئیات و ارزیابی پسارویداد',
            'tags' => ['evaluation', 'post_event', 'legacy'],
            'keywords' => ['evaluation', 'post-event', 'debrief*', 'survey*', 'lessons learned', 'legacy', 'ارزیابی', 'پسارویداد', 'نظرسنجی', 'درس‌آموخته*']],
    ],
];
