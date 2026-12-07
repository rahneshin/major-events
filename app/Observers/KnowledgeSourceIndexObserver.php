<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\IndexKnowledgeSource;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\KnowledgeIndexer;

/** ایندکس را با چرخه‌ی تأیید منبع همگام نگه می‌دارد: تأیید ← ایندکس؛ رد/حذف ← پاک‌سازی فوری. */
final class KnowledgeSourceIndexObserver
{
    public function __construct(private readonly KnowledgeIndexer $indexer) {}

    public function updated(KnowledgeSource $source): void
    {
        if (! $source->wasChanged(['review_status', 'processing_status', 'current_version'])) {
            return;
        }

        if (! $this->indexer->canIndex($source)) {
            if ($source->wasChanged('review_status') || $source->wasChanged('processing_status')) {
                $this->indexer->deindex($source);
            }

            return;
        }

        if (config('retrieval.auto_index')) {
            IndexKnowledgeSource::dispatch($source)->afterCommit();
        }
    }

    public function deleted(KnowledgeSource $source): void
    {
        KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->delete();
    }
}
