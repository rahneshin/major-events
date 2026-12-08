<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\KnowledgeProcessingStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Jobs\IndexKnowledgeSource;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\KnowledgeIndexer;
use Illuminate\Console\Command;

class IndexKnowledge extends Command
{
    protected $signature = 'knowledge:index
        {uuid?* : شناسه‌ی منبع (اختیاری)}
        {--all : همه‌ی منابع تأییدشده‌ی پردازش‌شده}
        {--sync : همین‌جا اجرا شود (بدون صف)}';

    protected $description = 'ساخت chunkهای جست‌وجو برای منابع تأییدشده‌ی پایگاه دانش';

    public function handle(KnowledgeIndexer $indexer): int
    {
        $query = KnowledgeSource::query();

        if ($this->option('all')) {
            $query->where('review_status', KnowledgeReviewStatus::Approved->value)
                ->where('processing_status', KnowledgeProcessingStatus::Processed->value);
        } elseif ((array) $this->argument('uuid') !== []) {
            $query->whereIn('uuid', (array) $this->argument('uuid'));
        } else {
            $this->error('uuid منبع یا گزینه‌ی --all را بدهید.');

            return self::INVALID;
        }

        $sources = $query->get();

        foreach ($sources as $source) {
            if ($this->option('sync')) {
                $this->line(sprintf('%s: %d chunk', $source->title, $indexer->index($source)));
            } else {
                IndexKnowledgeSource::dispatch($source);
                $this->line('queued: ' . $source->title);
            }
        }

        $this->info($sources->count() . ' منبع پردازش شد.');

        return self::SUCCESS;
    }
}
