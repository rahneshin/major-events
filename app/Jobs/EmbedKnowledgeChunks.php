<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Knowledge\Embedding\ChunkEmbedder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Step 16 — Embedding دسته‌ایِ chunkهای در انتظار (همه‌ی منابع یا یک منبع). */
class EmbedKnowledgeChunks implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public int $timeout = 900;

    public function __construct(public ?int $sourceId = null)
    {
        if (filled(config('retrieval.queue'))) {
            $this->onQueue((string) config('retrieval.queue'));
        }
    }

    public function handle(ChunkEmbedder $embedder): void
    {
        $embedder->embedPending($this->sourceId);
    }
}
