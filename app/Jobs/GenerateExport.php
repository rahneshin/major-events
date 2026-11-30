<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\GeneratedExport;
use App\Services\ExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Step 14 — ساخت فایل خروجی در پس‌زمینه.
 *
 * `ExportService::generate` خودش خطا را می‌گیرد و رکورد را `failed` می‌کند؛ بنابراین Job
 * retry نمی‌شود (دوباره‌سازی فایل سنگین بدون تغییر علت، فایده ندارد).
 */
class GenerateExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public GeneratedExport $export) {}

    public function handle(ExportService $service): void
    {
        $service->generate($this->export);
    }
}
