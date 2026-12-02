<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Step 14 — Exports (PDF / Excel / Word)
    |--------------------------------------------------------------------------
    |
    | فایل‌ها روی دیسک خصوصی ذخیره می‌شوند و فقط با لینک امضاشده‌ی موقت قابل دانلودند.
    |
    */

    // دیسک خصوصی (هرگز public)
    'disk' => env('EXPORT_DISK', 'local'),

    'directory' => 'exports',

    // عمر فایل تولیدشده؛ بعد از آن `exports:prune` پاکش می‌کند
    'ttl_hours' => (int) env('EXPORT_TTL_HOURS', 24),

    // عمر لینک دانلود امضاشده (دقیقه)؛ رابط با هر poll لینک تازه می‌سازد
    'signed_url_minutes' => (int) env('EXPORT_URL_MINUTES', 10),

    // سقف درخواست در ساعت برای هر کاربر (ضد اسپم و فشار CPU)
    'requests_per_hour' => (int) env('EXPORT_REQUESTS_PER_HOUR', 20),

    // true = ساخت فایل در همان درخواست (بدون نیاز به `queue:work`)؛ پیش‌فرض فقط در local
    'run_inline' => (bool) env('EXPORT_RUN_INLINE', env('APP_ENV', 'production') === 'local'),

    // سقف ردیف هر بخش (وظایف/بازی‌ها/تراکنش‌ها)؛ بیشتر از آن با یادداشت «بریده شد»
    'max_rows' => (int) env('EXPORT_MAX_ROWS', 5000),

    // لوگوی سازمان (فقط png/jpg) و حداکثر حجم بایت
    'logo_max_bytes' => 2 * 1024 * 1024,

    // فونت‌های TTF برای PDF (mPDF با woff2 کار نمی‌کند)
    'font_dir' => resource_path('fonts/vazirmatn/ttf'),

    // پوشه‌ی موقت mPDF
    'temp_dir' => storage_path('app/mpdf'),

    // تاریخ «ماندگاری» رکوردهای ناموفق (روز)
    'failed_retention_days' => 7,

    // «در حال تولید» بیش از این (دقیقه) = گیرکرده؛ prune آن را failed می‌کند
    'stuck_after_minutes' => 30,

];
