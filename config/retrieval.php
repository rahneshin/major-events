<?php

/*
|--------------------------------------------------------------------------
| بازیابی دانش (Step 16): Chunking، Embedding و جست‌وجوی ترکیبی
|--------------------------------------------------------------------------
| فقط منابع «تأییدشده‌ی» پردازش‌شده ایندکس و بازیابی می‌شوند. پرچم‌دارهای بررسی‌نشده
| و صفحه‌های حذف‌شده توسط انسان هرگز chunk نمی‌شوند.
*/
return [
    // false ← بعد از تأیید/پردازش منبع، ایندکس خودکار صف نمی‌شود (در phpunit خاموش است)
    'auto_index' => (bool) env('RETRIEVAL_AUTO_INDEX', true),
    'queue' => env('RETRIEVAL_QUEUE'),

    // اندازه‌ها بر حسب «توکن تخمینی» (حدود ۳٫۵ نویسه = ۱ توکن؛ فارسی/انگلیسی)
    'chunking' => [
        'target_tokens' => (int) env('CHUNK_TARGET_TOKENS', 550),
        'min_tokens' => (int) env('CHUNK_MIN_TOKENS', 200),
        'max_tokens' => (int) env('CHUNK_MAX_TOKENS', 800),
        'overlap_tokens' => (int) env('CHUNK_OVERLAP_TOKENS', 60),
    ],

    'embedding' => [
        // http = سرویس Python (knowledge-extractor/embedder.py)؛ fake = برای تست و توسعه‌ی بدون مدل
        'driver' => env('EMBEDDING_DRIVER', 'http'),
        'model' => env('EMBEDDING_MODEL', 'BAAI/bge-m3'),
        // تغییر بُعد = ساخت دوباره‌ی ستون embedding و Embedding مجدد همه‌ی chunkها
        'dimensions' => (int) env('EMBEDDING_DIMENSIONS', 1024),
        'batch_size' => (int) env('EMBEDDING_BATCH_SIZE', 16),
        'http' => [
            'url' => env('EMBEDDER_URL', 'http://127.0.0.1:8101'),
            'token' => env('EMBEDDER_TOKEN', env('KNOWLEDGE_EXTRACTOR_TOKEN')),
            'timeout' => (int) env('EMBEDDER_TIMEOUT', 120),
        ],
    ],

    'search' => [
        'candidates' => 40,
        'rrf_k' => 60,
        'default_limit' => 8,
        'max_limit' => 20,
        'max_query_chars' => 500,
        // برای فارسی stemmer نداریم؛ simple = بدون ریشه‌یابی، بدون حذف ناخواسته
        'fts_config' => 'simple',
        // ضریب اعتبار منبع روی امتیاز نهایی (rerank ساده)
        'authority_weights' => ['A' => 1.0, 'B' => 0.95, 'C' => 0.85, 'D' => 0.7, 'unknown' => 0.9],
    ],

    'log_queries' => (bool) env('RETRIEVAL_LOG_QUERIES', true),
];
