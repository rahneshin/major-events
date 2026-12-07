<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\IndexKnowledgeSource;
use App\Models\KnowledgePage;
use App\Services\Knowledge\KnowledgeIndexer;

/** تصمیم انسان روی صفحه (حذف، بررسی‌شدن، ویرایش متن) ایندکس منبع تأییدشده را تازه می‌کند. */
final class KnowledgePageIndexObserver
{
    public function __construct(private readonly KnowledgeIndexer $indexer) {}

    public function updated(KnowledgePage $page): void
    {
        if (! config('retrieval.auto_index')) {
            return;
        }

        if (! $page->wasChanged(['is_excluded', 'reviewed_at', 'text', 'title', 'chapter'])) {
            return;
        }

        $source = $page->source;

        if ($source !== null && $this->indexer->canIndex($source)) {
            IndexKnowledgeSource::dispatch($source)->afterCommit();
        }
    }
}
