## UPDATE — Step 16-0 — مهاجرت به PostgreSQL + pgvector — ۱۴۰۵/۰۹/۱۷
Status: DONE (کد نوشته شد؛ اجرا با امیر)
Branch: chore/postgres (از `main`)
Files created: [migration 000170 (CREATE EXTENSION vector)، tests/Feature/Infrastructure/DatabaseDriverTest.php]
Files modified: [.github/workflows/ci.yml (سرویس pgvector/pgvector:pg16 + افزونه‌های gd/zip/intl/…)، phpunit.xml (pgsql + major_events_test)، .env.example]
Decisions: [
  - تست‌ها روی همان Postgres لوکال اجرا می‌شوند ولی روی دیتابیس جدا (`major_events_test`)؛ نیازی به `.env.testing` نیست.
  - علت احتمالی قرمزی CI مرحله‌ی 15: نبودن افزونه‌های gd/zip/intl (mPDF، PhpSpreadsheet، PhpWord) در گام setup-php؛ در این پچ اضافه شد.
]
Known issues / TODO: [قبل از اولین اجرا: `createdb major_events_test` و (در صورت نبودن دسترسی) `CREATE EXTENSION vector` با کاربر superuser؛ هر کوئری خام SQLite-محور در کدهای قبلی (اگر باشد) با اجرای کامل تست‌ها پیدا می‌شود]
Next suggested step: 16A
