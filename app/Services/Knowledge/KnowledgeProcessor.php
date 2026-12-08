<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Enums\KnowledgeProcessingStatus;
use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Models\KnowledgeSourceVersion;
use App\Models\KnowledgeTopic;
use App\Services\Knowledge\Contracts\DocumentExtractor;
use App\Services\Knowledge\Extraction\ExtractedDocument;
use App\Services\Knowledge\Extraction\ExtractionException;
use App\Support\Knowledge\TextCleaner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * پردازش یک نسخه از منبع: استخراج متن ← پرچم‌گذاری کیفی ← پیشنهاد موضوع ← ذخیره‌ی صفحه‌ها.
 * متن استخراج‌شده همیشه «داده» است؛ هیچ دستوری از داخل سند اجرا نمی‌شود.
 */
final class KnowledgeProcessor
{
    public function __construct(
        private readonly DocumentExtractor $extractor,
        private readonly QualityFlagger $flagger,
        private readonly TopicTagger $tagger,
    ) {}

    public function process(KnowledgeSourceVersion $version): void
    {
        $source = $version->source;

        if ($source === null) {
            return;
        }

        KnowledgeTopic::ensureSeeded();
        $this->mark($source, $version, KnowledgeProcessingStatus::Processing, null);

        try {
            $document = $this->withLocalCopy(
                $version,
                fn (string $path) => $this->extractor->extract($path, $version->extension),
            );

            $this->persist($source, $version, $document);
        } catch (ExtractionException $e) {
            $this->markFailed($version, $e->getMessage());
        } catch (Throwable $e) {
            report($e);
            $this->markFailed($version, __('knowledge.errors.extraction_failed'));
        }
    }

    public function markFailed(KnowledgeSourceVersion $version, string $message): void
    {
        $source = $version->source;

        if ($source !== null) {
            $this->mark($source, $version, KnowledgeProcessingStatus::Failed, mb_substr($message, 0, 500));
        }
    }

    private function mark(KnowledgeSource $source, KnowledgeSourceVersion $version, KnowledgeProcessingStatus $status, ?string $error): void
    {
        $version->forceFill(['processing_status' => $status, 'processing_error' => $error])->save();

        if ($version->version === $source->current_version) {
            $source->forceFill(['processing_status' => $status, 'processing_error' => $error])->save();
        }
    }

    /** @template T  @param  callable(string): T  $callback  @return T */
    private function withLocalCopy(KnowledgeSourceVersion $version, callable $callback): mixed
    {
        $disk = Storage::disk($version->disk);

        if (! $disk->exists($version->path)) {
            throw new ExtractionException(__('knowledge.errors.file_missing'));
        }

        $local = null;

        try {
            $candidate = $disk->path($version->path);
            $local = is_file($candidate) ? $candidate : null;
        } catch (Throwable) {
            $local = null;
        }

        if ($local !== null) {
            return $callback($local);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'kn_');
        $stream = $disk->readStream($version->path);

        if ($tmp === false || ! is_resource($stream)) {
            throw new ExtractionException(__('knowledge.errors.file_missing'));
        }

        try {
            file_put_contents($tmp, $stream);

            return $callback($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    private function persist(KnowledgeSource $source, KnowledgeSourceVersion $version, ExtractedDocument $document): void
    {
        $now = now();
        $rows = [];
        $flagged = 0;
        $chars = 0;
        $empty = 0;
        $topicHits = [];
        $languageSample = '';

        foreach ($document->pages as $page) {
            $hasContent = $page->text !== '' || ($page->title !== null && $page->title !== '')
                || ($page->notes !== null && $page->notes !== '') || $page->error !== null;

            if (! $hasContent) {
                $empty++;

                continue;
            }

            $flags = $this->flagger->flag($page, $source);
            $suggested = $this->tagger->suggest(($page->title ?? '') . "\n" . $page->text);

            foreach ($suggested as $key) {
                $topicHits[$key] = ($topicHits[$key] ?? 0) + 1;
            }

            if ($flags !== []) {
                $flagged++;
            }

            $length = mb_strlen($page->text);
            $chars += $length;

            if (mb_strlen($languageSample) < 5000) {
                $languageSample .= ' ' . $page->text;
            }

            $rows[] = [
                'knowledge_source_id' => $source->id,
                'knowledge_source_version_id' => $version->id,
                'number' => $page->number,
                'kind' => $page->kind,
                'chapter' => $page->chapter !== null ? mb_substr($page->chapter, 0, 500) : null,
                'title' => $page->title !== null ? mb_substr($page->title, 0, 500) : null,
                'text' => $page->text,
                'notes' => $page->notes,
                'char_count' => $length,
                'flags' => $flags !== [] ? json_encode($flags, JSON_UNESCAPED_UNICODE) : null,
                'has_flags' => $flags !== [],
                'suggested_topics' => $suggested !== [] ? json_encode($suggested) : null,
                'ai_suggestions' => null,
                'is_edited' => false,
                'original_text' => null,
                'is_excluded' => false,
                'reviewed_by' => null,
                'reviewed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows === []) {
            throw new ExtractionException(__('knowledge.errors.no_text'));
        }

        DB::transaction(function () use ($source, $version, $rows, $flagged, $chars, $empty, $document, $topicHits, $languageSample, $now) {
            KnowledgePage::query()->where('knowledge_source_version_id', $version->id)->delete();

            foreach (array_chunk($rows, 200) as $chunk) {
                KnowledgePage::query()->insert($chunk);
            }

            $version->forceFill([
                'processing_status' => KnowledgeProcessingStatus::Processed,
                'processing_error' => null,
                'processed_at' => $now,
                'page_count' => count($rows),
                'extracted_meta' => [
                    'core' => $document->meta,
                    'detected_language' => TextCleaner::detectLanguage($languageSample),
                    'empty_pages' => $empty,
                    'warnings' => $document->warnings,
                    'extractor' => class_basename($this->extractor),
                ],
            ])->save();

            if ($version->version === $source->current_version) {
                $source->forceFill([
                    'processing_status' => KnowledgeProcessingStatus::Processed,
                    'processing_error' => null,
                    'processed_at' => $now,
                    'page_count' => count($rows),
                    'flagged_page_count' => $flagged,
                    'char_count' => $chars,
                ])->save();

                // موضوع‌های منبع: فقط اگر هنوز دستی تعیین نشده‌اند، از روی پیشنهادها پر می‌شوند (قابل ویرایش)
                if (! $source->topics()->exists() && $topicHits !== []) {
                    $min = max(2, (int) ceil(count($rows) * 0.05));
                    $keys = array_keys(array_filter($topicHits, fn (int $hits) => $hits >= $min));

                    if ($keys !== []) {
                        $source->topics()->sync(KnowledgeTopic::query()->whereIn('key', $keys)->pluck('id')->all());
                    }
                }
            }
        });
    }
}
