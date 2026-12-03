"""
سرویس استخراج متن برای «پایگاه دانش» (Step 15).

- فقط JSON برمی‌گرداند؛ هرگز به دیتابیس وصل نمی‌شود.
- فقط روی 127.0.0.1 اجرا شود و از بیرون در دسترس نباشد.
- احراز هویت با Bearer token مشترک با Laravel.
"""
from __future__ import annotations

import hmac
import io
import os
import re
import zipfile
from typing import Any

from fastapi import FastAPI, File, Form, Header, HTTPException, UploadFile

TOKEN = os.environ.get("KNOWLEDGE_EXTRACTOR_TOKEN", "")
MAX_BYTES = int(os.environ.get("MAX_UPLOAD_MB", "25")) * 1024 * 1024
MAX_PAGES = int(os.environ.get("MAX_PAGES", "3000"))
MAX_PAGE_CHARS = int(os.environ.get("MAX_PAGE_CHARS", "12000"))
MAX_SHEET_ROWS = int(os.environ.get("MAX_SHEET_ROWS", "5000"))
MAX_UNCOMPRESSED = int(os.environ.get("MAX_UNCOMPRESSED_MB", "300")) * 1024 * 1024
ALLOWED = {"pdf", "pptx", "docx", "xlsx", "txt", "md"}

if not TOKEN and os.environ.get("ALLOW_NO_AUTH") != "1":
    raise RuntimeError("KNOWLEDGE_EXTRACTOR_TOKEN تنظیم نشده است.")

app = FastAPI(title="knowledge-extractor", docs_url=None, redoc_url=None, openapi_url=None)

CHAPTER_RE = re.compile(r"^\s*(chapter|part|ch\.)\s*[0-9IVXivx]+|^\s*فصل\s", re.IGNORECASE)


# ---------------------------------------------------------------- کمکی‌ها
def clean(text: str) -> str:
    text = text.replace("\r\n", "\n").replace("\r", "\n")
    text = re.sub(r"[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]", "", text)
    text = text.replace("\u200b", "").replace("\ufeff", "").replace("\u200e", "").replace("\u200f", "")
    text = text.replace("\u064a", "\u06cc").replace("\u0643", "\u06a9")  # ی و ک عربی ← فارسی
    text = re.sub(r"[ \t\u00a0]+", " ", text)
    text = re.sub(r" *\n *", "\n", text)
    text = re.sub(r"\n{3,}", "\n\n", text)
    return text.strip()


class Sections:
    """خطوط را به بخش/صفحه تبدیل می‌کند و بخش‌های بلند را می‌شکند."""

    def __init__(self, kind: str) -> None:
        self.kind = kind
        self.pages: list[dict[str, Any]] = []
        self.title: str | None = None
        self.chapter: str | None = None
        self.lines: list[str] = []
        self.chars = 0

    def start(self, title: str | None, chapter: str | None = None) -> None:
        self.flush()
        self.title = clean(title) if title else None
        self.chapter = clean(chapter) if chapter else None

    def add(self, line: str) -> None:
        line = clean(line)
        if not line:
            return
        if self.lines and self.chars + len(line) > MAX_PAGE_CHARS:
            self.flush()
        self.lines.append(line)
        self.chars += len(line) + 1

    def flush(self) -> None:
        if not self.lines:
            return
        self.pages.append(
            {
                "number": len(self.pages) + 1,
                "kind": self.kind,
                "title": self.title,
                "chapter": self.chapter,
                "text": "\n".join(self.lines),
                "notes": None,
                "error": None,
            }
        )
        self.lines, self.chars = [], 0

    def finish(self) -> list[dict[str, Any]]:
        self.flush()
        return self.pages[:MAX_PAGES]


def assert_safe_zip(data: bytes) -> None:
    try:
        with zipfile.ZipFile(io.BytesIO(data)) as z:
            infos = z.infolist()
            if len(infos) > 20000 or sum(i.file_size for i in infos) > MAX_UNCOMPRESSED:
                raise HTTPException(422, "archive_too_large")
    except zipfile.BadZipFile:
        raise HTTPException(422, "unreadable_archive")


# ---------------------------------------------------------------- استخراج
def extract_pdf(data: bytes) -> dict[str, Any]:
    import fitz  # PyMuPDF

    try:
        doc = fitz.open(stream=data, filetype="pdf")
    except Exception:
        raise HTTPException(422, "pdf_unreadable")

    if doc.needs_pass:
        raise HTTPException(422, "pdf_encrypted")

    pages, empty = [], 0
    for index, page in enumerate(doc):
        if index >= MAX_PAGES:
            break
        text = clean(page.get_text("text"))
        empty += 1 if not text else 0
        pages.append({"number": index + 1, "kind": "page", "title": None, "chapter": None, "text": text, "notes": None, "error": None})

    warnings = ["mostly_empty_pdf_needs_ocr"] if pages and empty / len(pages) > 0.8 else []
    meta = {k: v for k, v in {"title": doc.metadata.get("title"), "author": doc.metadata.get("author")}.items() if v}
    return {"pages": pages, "meta": meta, "warnings": warnings}


def extract_docx(data: bytes) -> dict[str, Any]:
    import docx
    from docx.table import Table
    from docx.text.paragraph import Paragraph

    assert_safe_zip(data)
    document = docx.Document(io.BytesIO(data))
    sections = Sections("section")

    for child in document.element.body.iterchildren():
        tag = child.tag.rsplit("}", 1)[-1]
        if tag == "p":
            paragraph = Paragraph(child, document)
            text = paragraph.text
            if not text.strip():
                continue
            style = (paragraph.style.name if paragraph.style is not None else "") or ""
            if re.fullmatch(r"(heading 1|title|عنوان 1)", style, re.IGNORECASE):
                sections.start(text, text)
            elif re.fullmatch(r"(heading 2|عنوان 2)", style, re.IGNORECASE):
                sections.start(text, sections.chapter)
            else:
                sections.add(text)
        elif tag == "tbl":
            table = Table(child, document)
            for row in table.rows:
                cells = [re.sub(r"\s+", " ", c.text).strip() for c in row.cells]
                cells = [c for c in cells if c]
                if cells:
                    sections.add(" | ".join(cells))

    core = document.core_properties
    meta = {k: v for k, v in {"title": core.title, "author": core.author}.items() if v}
    return {"pages": sections.finish(), "meta": meta, "warnings": []}


def extract_pptx(data: bytes) -> dict[str, Any]:
    from pptx import Presentation
    from pptx.util import Emu  # noqa: F401  (اطمینان از نصب کامل)

    assert_safe_zip(data)
    presentation = Presentation(io.BytesIO(data))
    pages, chapter = [], None

    def shapes(container):
        for shape in container:
            if shape.shape_type == 6 and hasattr(shape, "shapes"):  # گروه
                yield from shapes(shape.shapes)
            else:
                yield shape

    for index, slide in enumerate(presentation.slides):
        if index >= MAX_PAGES:
            break
        title = None
        lines: list[str] = []
        title_shape = slide.shapes.title
        if title_shape is not None and title_shape.has_text_frame:
            title = clean(title_shape.text_frame.text) or None

        for shape in shapes(slide.shapes):
            if title_shape is not None and shape.shape_id == title_shape.shape_id:
                continue
            if getattr(shape, "has_text_frame", False) and shape.has_text_frame:
                text = clean(shape.text_frame.text)
                if text:
                    lines.append(text)
            if getattr(shape, "has_table", False) and shape.has_table:
                for row in shape.table.rows:
                    cells = [re.sub(r"\s+", " ", c.text).strip() for c in row.cells]
                    cells = [c for c in cells if c]
                    if cells:
                        lines.append(" | ".join(cells))

        if title and CHAPTER_RE.search(title):
            chapter = title

        notes = None
        if slide.has_notes_slide and slide.notes_slide.notes_text_frame is not None:
            notes = clean(slide.notes_slide.notes_text_frame.text) or None

        pages.append(
            {"number": index + 1, "kind": "slide", "title": title, "chapter": chapter, "text": clean("\n".join(lines)), "notes": notes, "error": None}
        )

    core = presentation.core_properties
    meta = {k: v for k, v in {"title": core.title, "author": core.author}.items() if v}
    return {"pages": pages, "meta": meta, "warnings": []}


def extract_xlsx(data: bytes) -> dict[str, Any]:
    import openpyxl

    assert_safe_zip(data)
    workbook = openpyxl.load_workbook(io.BytesIO(data), read_only=True, data_only=True)
    sections = Sections("sheet")
    warnings: list[str] = []

    for sheet in workbook.worksheets:
        if sheet.sheet_state != "visible":
            warnings.append(f"hidden_sheet_skipped:{sheet.title}")
            continue
        sections.start(sheet.title)
        for row_index, row in enumerate(sheet.iter_rows(values_only=True), start=1):
            if row_index > MAX_SHEET_ROWS:
                warnings.append(f"rows_truncated:{sheet.title}")
                break
            cells = [str(c).strip() for c in row if c is not None and str(c).strip() != ""]
            if cells:
                sections.add(" | ".join(cells))

    props = workbook.properties
    meta = {k: v for k, v in {"title": props.title, "author": props.creator}.items() if v}
    return {"pages": sections.finish(), "meta": meta, "warnings": warnings}


def extract_text(data: bytes, extension: str) -> dict[str, Any]:
    try:
        raw = data.decode("utf-8-sig")
    except UnicodeDecodeError:
        raise HTTPException(422, "text_not_utf8")

    sections = Sections("section" if extension == "md" else "text")
    if extension == "md":
        for line in raw.replace("\r\n", "\n").split("\n"):
            match = re.match(r"^(#{1,3})\s+(.+?)\s*#*$", line)
            if match:
                title = match.group(2)
                sections.start(title, title if len(match.group(1)) == 1 else sections.chapter)
            else:
                sections.add(line)
    else:
        for paragraph in re.split(r"\n{2,}", raw.replace("\r\n", "\n")):
            sections.add(paragraph)
    return {"pages": sections.finish(), "meta": {}, "warnings": []}


EXTRACTORS = {
    "pdf": extract_pdf,
    "docx": extract_docx,
    "pptx": extract_pptx,
    "xlsx": extract_xlsx,
}


# ---------------------------------------------------------------- API
def authorize(authorization: str | None) -> None:
    if not TOKEN:
        return
    supplied = (authorization or "").removeprefix("Bearer ").strip()
    if not hmac.compare_digest(supplied.encode(), TOKEN.encode()):
        raise HTTPException(401, "unauthorized")


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/extract")
async def extract(
    file: UploadFile = File(...),
    extension: str = Form(...),
    authorization: str | None = Header(default=None),
) -> dict[str, Any]:
    authorize(authorization)

    extension = extension.lower().strip(".")
    if extension not in ALLOWED:
        raise HTTPException(415, "unsupported_type")

    data = bytearray()
    while chunk := await file.read(1024 * 1024):
        data.extend(chunk)
        if len(data) > MAX_BYTES:
            raise HTTPException(413, "file_too_large")

    if not data:
        raise HTTPException(422, "empty_file")

    payload = bytes(data)
    try:
        if extension in ("txt", "md"):
            return extract_text(payload, extension)
        return EXTRACTORS[extension](payload)
    except HTTPException:
        raise
    except Exception:
        # جزئیات خطا به کلاینت نشت نمی‌کند
        raise HTTPException(422, "extraction_failed")
