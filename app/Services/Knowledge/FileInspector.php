<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Services\Knowledge\Extraction\ExtractionException;
use App\Services\Knowledge\Extraction\OoxmlPackage;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * اعتبارسنجی فایل آپلودی: پسوند مجاز، حجم، MIME واقعی (از محتوا، نه از مرورگر)،
 * امضای فایل (PDF)، ساختار بسته (OOXML) و UTF-8 بودن متن.
 */
final class FileInspector
{
    /** @return array{extension: string, mime: string, size: int, hash: string} */
    public function inspect(UploadedFile $file): array
    {
        $formats = (array) config('knowledge.formats');
        $extension = strtolower((string) $file->getClientOriginalExtension());

        if (! isset($formats[$extension])) {
            $this->fail('unsupported_type');
        }

        $path = $file->getRealPath();

        if (! is_string($path) || ! is_file($path) || ! is_readable($path)) {
            $this->fail('unreadable_file');
        }

        $size = (int) filesize($path);

        if ($size <= 0) {
            $this->fail('empty_file');
        }

        if ($size > (int) config('knowledge.max_upload_kb') * 1024) {
            $this->fail('file_too_large');
        }

        $format = $formats[$extension];
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($path);

        switch ($format['kind']) {
            case 'pdf':
                $head = (string) file_get_contents($path, false, null, 0, 1024);
                if (! str_contains($head, '%PDF-') || $mime !== 'application/pdf') {
                    $this->fail('mime_mismatch');
                }

                break;

            case 'ooxml':
                if (! in_array($mime, $format['mimes'], true)) {
                    $this->fail('mime_mismatch');
                }
                $this->assertOoxml($path, (string) $format['entry']);

                break;

            default: // text
                if (! str_starts_with($mime, 'text/')) {
                    $this->fail('mime_mismatch');
                }
                $content = (string) file_get_contents($path);
                if (str_contains($content, "\0") || ! mb_check_encoding($content, 'UTF-8')) {
                    $this->fail('text_not_utf8');
                }
        }

        return [
            'extension' => $extension,
            'mime' => $mime,
            'size' => $size,
            'hash' => (string) hash_file('sha256', $path),
        ];
    }

    private function assertOoxml(string $path, string $entry): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $this->fail('mime_mismatch');
        }

        try {
            OoxmlPackage::assertSafe($zip);
        } catch (ExtractionException) {
            $zip->close();
            $this->fail('archive_too_large');
        }

        $valid = $zip->locateName($entry) !== false;
        $zip->close();

        if (! $valid) {
            $this->fail('mime_mismatch');
        }
    }

    private function fail(string $key): never
    {
        throw ValidationException::withMessages(['file' => __('knowledge.errors.' . $key)]);
    }
}
