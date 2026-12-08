<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\KnowledgeSource;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Step 16 — ساخت chunkهای یک منبع تأییدشده. درخواست‌های پشت‌سرهمِ هم‌منبع تا شروع پردازش یکی می‌شوند.
 */
class IndexKnowledgeSource implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public int $uniqueFor = 120;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public KnowledgeSource $source)
    {
        if (filled(config('retrieval.queue'))) {
            $this->onQueue((string) config('retrieval.queue'));
        }
    }

    public function uniqueId(): string
    {
        return 'knowledge-index-' . $this->source->getKey();
    }

    public function handle(KnowledgeIndexer $indexer): void
    {
        $count = $indexer->index($this->source->refresh());

        if ($count > 0 && config('retrieval.embedding.driver') !== 'none') {
            EmbedKnowledgeChunks::dispatch($this->source->getKey());
        }
    }
}
