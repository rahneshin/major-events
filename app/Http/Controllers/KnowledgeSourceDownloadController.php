<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\KnowledgeSource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** دانلود فایل اصلی منبع دانش؛ فقط مدیران همان کتابخانه (Policy `download`). فایل روی دیسک خصوصی است. */
class KnowledgeSourceDownloadController extends Controller
{
    public function __invoke(Request $request, KnowledgeSource $source): StreamedResponse
    {
        abort_unless($request->user()?->can('download', $source), 403);

        $version = $source->currentVersionRecord();
        abort_if($version === null, 404);

        $disk = Storage::disk($version->disk);
        abort_unless($disk->exists($version->path), 404);

        return $disk->download($version->path, $version->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
