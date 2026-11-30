<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\GeneratedExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * دانلود خصوصی خروجی (Step 14).
 *
 * سه لایه: لینک امضاشده‌ی موقت (middleware `signed`) + ورود به سیستم + Policy `download`
 * (فقط درخواست‌دهنده‌ای که هنوز به آن گزارش دسترسی دارد). فایل منقضی‌شده ۴۰۴ می‌دهد.
 */
final class ExportDownloadController extends Controller
{
    public function __invoke(Request $request, GeneratedExport $export): StreamedResponse
    {
        abort_unless($request->user()?->can('download', $export), 403);
        abort_unless($export->isDownloadable(), 404);

        $disk = Storage::disk($export->disk);

        abort_unless($disk->exists((string) $export->path), 404);

        return $disk->download((string) $export->path, $export->filename, [
            'Content-Type' => $export->format->mime(),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
