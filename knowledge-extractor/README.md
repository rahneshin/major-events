# knowledge-extractor

سرویس کوچک FastAPI برای استخراج متن از PDF / DOCX / PPTX / XLSX / TXT / MD.
فقط JSON برمی‌گرداند و به دیتابیس دسترسی ندارد؛ ذخیره، پرچم‌گذاری و تأیید انسانی در Laravel انجام می‌شود.

## اجرا (سرور لینوکسی)

```bash
cd knowledge-extractor
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
cp .env.example .env        # توکن را عوض کنید
set -a; source .env; set +a
uvicorn main:app --host 127.0.0.1 --port 8100 --workers 2
```

سپس در `.env` لاراول:

```
KNOWLEDGE_EXTRACTOR=http
KNOWLEDGE_EXTRACTOR_URL=http://127.0.0.1:8100
KNOWLEDGE_EXTRACTOR_TOKEN=<همان توکن>
```

برای بازگشت به استخراج داخلی PHP: `KNOWLEDGE_EXTRACTOR=local`.

## نکات امنیتی
- فقط روی `127.0.0.1` گوش بدهد (پورت را در فایروال باز نکنید).
- توکن طولانی و تصادفی بگذارید.
- برای اجرای دائمی از systemd یا supervisor استفاده کنید.

## OCR
PDFهای اسکن‌شده متن ندارند و هشدار `mostly_empty_pdf_needs_ocr` می‌گیرند. OCR (مثلاً Tesseract) در مرحله‌ی بعد اضافه می‌شود.
