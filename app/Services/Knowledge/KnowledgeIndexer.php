<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Enums\KnowledgeProcessingStatus;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Services\Knowledge\Chunking\Chunker;
use App\Support\Knowledge\TextCleaner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ساخت chunkهای جست‌وجو از صفحه‌های نسخه‌ی جاریِ یک منبع.
 * قاعده‌ی سخت: منبعِ تأییدنشده یا پردازش‌نشده هرگز chunk ندارد (ایندکس خالی می‌شود).
 * صفحه‌ی حذف‌شده‌ی انسانی و صفحه‌ی پرچم‌دارِ بررسی‌نشده وارد ایندکس نمی‌شوند.
 */
final class KnowledgeIndexer
{
    public function __construct(private readonly TopicTagger $tagger) {}

    public function canIndex(KnowledgeSource $source): bool
    {
        return $source->isApproved()
            && $source->processing_status === KnowledgeProcessingStatus::Processed
            && ! $source->trashed();
    }

    /** @return Collection<int, KnowledgePage> */
    public function indexablePages(KnowledgeSource $source): Collection
    {
        $version = $source->currentVersionRecord();

        if ($version === null) {
            return new Collection;
        }

        return KnowledgePage::query()
            ->where('knowledge_source_version_id', $version->id)
            ->where('is_excluded', false)
            ->where(function ($query) {
                $query->where('has_flags', false)->orWhereNotNull('reviewed_at');
            })
            ->orderBy('number')
            ->get();
    }

    /** @return int تعداد chunkهای ساخته‌شده */
    public function index(KnowledgeSource $source): int
    {
        $version = $source->currentVersionRecord();

        if ($version === null || ! $this->canIndex($source)) {
            $this->deindex($source);

            return 0;
        }

        $pages = $this->indexablePages($source)->map(fn (KnowledgePage $page) => [
            'number' => $page->number,
            'kind' => $page->kind instanceof \BackedEnum ? $page->kind->value : (string) $page->kind,
            'chapter' => $page->chapter,
            'title' => $page->title,
            'text' => (string) $page->text,
            'notes' => $page->notes,
        ])->all();

        $drafts = Chunker::fromConfig()->chunk($pages);
        $now = now();
        $rows = [];

        foreach ($drafts as $draft) {
            $language = TextCleaner::detectLanguage($draft->text);
            $topics = $this->tagger->suggest(($draft->heading ?? '') . "\n" . $draft->text);

            $rows[] = [
                'knowledge_source_id' => $source->id,
                'knowledge_source_version_id' => $version->id,
                'chunk_index' => $draft->index,
                'page_start' => $draft->pageStart,
                'page_end' => $draft->pageEnd,
                'heading_path' => $draft->heading !== null ? mb_substr($draft->heading, 0, 1000) : null,
                'text' => $draft->text,
                'token_estimate' => $draft->tokens,
                'content_hash' => $draft->hash(),
                'language' => $language === 'unknown' ? null : $language,
                'topic_tags' => $topics !== [] ? json_encode($topics, JSON_UNESCAPED_UNICODE) : null,
                'embedding_model' => null,
                'embedded_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($source, $rows) {
            // همه‌ی chunkهای قبلی منبع (هر نسخه) جایگزین می‌شوند؛ بازیابی فقط نسخه‌ی جاری را می‌شناسد
            KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->delete();

            foreach (array_chunk($rows, 100) as $batch) {
                KnowledgeChunk::query()->insert($batch);
            }
        });

        return count($rows);
    }

    public function deindex(KnowledgeSource $source): void
    {
        KnowledgeChunk::query()->where('knowledge_source_id', $source->id)->delete();
    }
}
