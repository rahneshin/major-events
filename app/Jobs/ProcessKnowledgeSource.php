<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\KnowledgeSourceVersion;
use App\Services\Knowledge\KnowledgeProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

/**
 * Step 15 — استخراج متن و کنترل کیفیت یک نسخه از منبع دانش در پس‌زمینه.
 * `KnowledgeProcessor` خطاها را خودش می‌گیرد و وضعیت را `failed` می‌کند (retry خودکار ندارد).
 */
class ProcessKnowledgeSource implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public KnowledgeSourceVersion $version)
    {
        if (filled(config('knowledge.queue'))) {
            $this->onQueue((string) config('knowledge.queue'));
        }
    }

    public function handle(KnowledgeProcessor $processor): void
    {
        $processor->process($this->version);
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        app(KnowledgeProcessor::class)->markFailed($this->version, __('knowledge.errors.extraction_failed'));
    }
}
