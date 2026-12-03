# Step 15 — پایگاه دانش: آپلود، استخراج، کنترل کیفیت و تأیید انسانی

> این فایل را در `docs/ai/90-PROGRESS.md` (ردیف Step 15) و Decision Log کپی/خلاصه کنید.

## وضعیت
- کد کامل شد؛ **تست‌ها و migration هنوز توسط شما اجرا نشده‌اند** (طبق روال، بعد از apply اجرا می‌شوند).

## تصمیم‌های معماری (Decision Log)
| # | تصمیم | دلیل |
|---|-------|------|
| D15-1 | استخراج متن پشت Interface `DocumentExtractor`؛ دو پیاده‌سازی: `local` (PHP) و `http` (سرویس Python/FastAPI) | امکان جایگزینی بدون تغییر بقیه‌ی کد؛ Python برای PDF/OCR/AI بهتر است |
| D15-2 | سرویس Python فقط JSON برمی‌گرداند و به DB وصل نیست | tenant و Policy فقط در Laravel کنترل شوند؛ تزریق از طریق متن سند به داده آسیب نزند |
| D15-3 | آپلود: Knowledge Admin (= super admin) برای کتابخانه‌ی global + owner/admin هر سازمان برای کتابخانه‌ی خودش | تصمیم Amir |
| D15-4 | دو نوع کتابخانه: `global` و `organization`؛ ادمین سیستم به کتابخانه‌ی خصوصی سازمان‌ها دسترسی ندارد | جداسازی tenant |
| D15-5 | هیچ منبعی بدون تأیید انسان و چک‌لیست پذیرش «تأییدشده» نمی‌شود؛ پیشنهادهای AI فقط پیشنهادند و قابل ویرایش/رد | قانون پروژه |
| D15-6 | متن استخراج‌شده همیشه «داده» است؛ هیچ دستوری از داخل سند اجرا نمی‌شود | امنیت (prompt injection) |
| D15-7 | بردار/RAG در Step 16 با PostgreSQL + pgvector | تصمیم Amir؛ بدون سرویس جداگانه |
| D15-8 | فایل اصلی روی دیسک خصوصی (`local`)، نام تصادفی؛ دانلود فقط مدیران کتابخانه | حقوق مالکیت منبع |

## فایل‌های اصلی
- Migration: `2026_12_04_000160_create_knowledge_tables` (۵ جدول)
- Models: `KnowledgeSource`, `KnowledgeSourceVersion`, `KnowledgePage`, `KnowledgeTopic`
- Policy: `KnowledgeSourcePolicy` (ثبت در `AppServiceProvider`)
- Services: `KnowledgeSourceService`, `KnowledgeProcessor`, `QualityFlagger`, `TopicTagger`, `KnowledgeChecklist`, `FileInspector`
- Extraction: `DocxExtractor`, `PptxExtractor`, `XlsxExtractor`, `PdfExtractor`, `PlainTextExtractor`, `HttpDocumentExtractor`
- Job: `ProcessKnowledgeSource`
- UI: `/knowledge` و `/knowledge/{source}` (Livewire)، لینک منو در سایدبار
- Python: `knowledge-extractor/` (FastAPI)
- Config: `config/knowledge.php`، زبان: `lang/fa/knowledge.php`
- تست‌ها: `tests/Feature/Knowledge/*`

## متغیرهای اختیاری `.env`
```
KNOWLEDGE_EXTRACTOR=local            # یا http
KNOWLEDGE_EXTRACTOR_URL=http://127.0.0.1:8100
KNOWLEDGE_EXTRACTOR_TOKEN=
KNOWLEDGE_RUN_INLINE=false           # true = بدون صف (فقط توسعه)
KNOWLEDGE_MAX_UPLOAD_KB=12288
```

## محدودیت‌های شناخته‌شده
- PDF در حالت `local` نیاز به `composer require smalot/pdfparser` دارد (یا از سرویس Python استفاده کنید).
- PDF اسکن‌شده (بدون متن) فعلاً OCR ندارد؛ هشدار ثبت می‌شود.
- تولید پیشنهاد AI (خلاصه/موضوع) در این مرحله فقط **ساختار ذخیره، نمایش، ویرایش و تأیید/رد** را دارد (`knowledge_pages.ai_suggestions`)؛ فراخوانی مدل در Step 16/17.
- «آزمون بازیابی» در چک‌لیست پذیرش به Step 16 موکول شده (الزامی نیست).
- سقف آپلود پیش‌فرض ۱۲MB (هم‌سقف Livewire).
- تاریخ‌های اعتبار منبع با ورودی میلادی (`type=date`) ثبت می‌شوند.

## قدم بعدی
Step 16: تکه‌بندی (chunking) صفحه‌های تأییدشده، embedding و ایندکس در pgvector.
