<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Enums\KnowledgeAuthorityLevel;
use App\Enums\KnowledgeLicenseStatus;
use App\Enums\KnowledgeProcessingStatus;
use App\Enums\KnowledgeReviewStatus;
use App\Enums\KnowledgeScope;
use App\Enums\KnowledgeSourceType;
use App\Jobs\ProcessKnowledgeSource;
use App\Models\ActivityLog;
use App\Models\KnowledgePage;
use App\Models\KnowledgeSource;
use App\Models\KnowledgeSourceVersion;
use App\Models\KnowledgeTopic;
use App\Models\Organization;
use App\Models\User;
use App\Support\Knowledge\TextCleaner;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class KnowledgeSourceService
{
    public function __construct(
        private readonly FileInspector $inspector,
        private readonly KnowledgeChecklist $checklist,
    ) {}

    /* ------------------------------------------------------------------ آپلود */

    /**
     * @param  array<string, mixed>  $meta
     */
    public function upload(User $actor, UploadedFile $file, array $meta, ?Organization $organization = null): KnowledgeSource
    {
        if (! $actor->can('create', [KnowledgeSource::class, $organization])) {
            throw new AuthorizationException(__('knowledge.errors.forbidden'));
        }

        $data = $this->normalizeMeta($meta);
        $info = $this->inspector->inspect($file);
        $this->assertNotDuplicate($organization, $info['hash']);

        $uuid = (string) Str::uuid();
        $disk = (string) config('knowledge.disk', 'local');
        $path = $this->storeFile($file, $organization, $uuid, 1, $info['extension'], $disk);

        try {
            [$source, $version] = DB::transaction(function () use ($actor, $organization, $data, $info, $uuid, $disk, $path, $file) {
                $source = KnowledgeSource::query()->create($data + [
                    'uuid' => $uuid,
                    'scope' => $organization ? KnowledgeScope::Organization : KnowledgeScope::Global,
                    'organization_id' => $organization?->id,
                    'review_status' => KnowledgeReviewStatus::Pending,
                    'processing_status' => KnowledgeProcessingStatus::Pending,
                    'current_version' => 1,
                    'file_path' => $path,
                    'file_hash' => $info['hash'],
                    'uploaded_by' => $actor->id,
                ]);

                $version = $source->versions()->create([
                    'version' => 1,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => $this->safeName((string) $file->getClientOriginalName()),
                    'extension' => $info['extension'],
                    'mime' => $info['mime'],
                    'size' => $info['size'],
                    'file_hash' => $info['hash'],
                    'processing_status' => KnowledgeProcessingStatus::Pending,
                    'uploaded_by' => $actor->id,
                ]);

                $this->log($actor, 'knowledge.source_uploaded', $source, [
                    'scope' => $source->scope->value,
                    'organization_id' => $organization?->id,
                    'extension' => $info['extension'],
                ]);

                return [$source, $version];
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        $this->dispatchProcessing($version);

        return $source->refresh();
    }

    public function uploadVersion(KnowledgeSource $source, User $actor, UploadedFile $file): KnowledgeSourceVersion
    {
        $this->authorizeManage($actor, $source);

        $info = $this->inspector->inspect($file);

        if ($source->versions()->reorder()->where('file_hash', $info['hash'])->exists()) {
            throw ValidationException::withMessages(['file' => __('knowledge.errors.duplicate_version')]);
        }

        $this->assertNotDuplicate($source->organization, $info['hash'], $source->id);

        $next = ((int) $source->versions()->reorder()->max('version')) + 1;
        $disk = (string) config('knowledge.disk', 'local');
        $path = $this->storeFile($file, $source->organization, $source->uuid, $next, $info['extension'], $disk);

        try {
            $version = DB::transaction(function () use ($source, $actor, $file, $info, $next, $disk, $path) {
                $version = $source->versions()->create([
                    'version' => $next,
                    'disk' => $disk,
                    'path' => $path,
                    'original_name' => $this->safeName((string) $file->getClientOriginalName()),
                    'extension' => $info['extension'],
                    'mime' => $info['mime'],
                    'size' => $info['size'],
                    'file_hash' => $info['hash'],
                    'processing_status' => KnowledgeProcessingStatus::Pending,
                    'uploaded_by' => $actor->id,
                ]);

                // نسخه‌ی جدید = محتوای جدید ← تأیید قبلی باطل و بازبینی دوباره لازم است
                $source->forceFill([
                    'current_version' => $next,
                    'file_path' => $path,
                    'file_hash' => $info['hash'],
                    'review_status' => KnowledgeReviewStatus::Pending,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                    'review_note' => null,
                    'acceptance_checklist' => null,
                    'processing_status' => KnowledgeProcessingStatus::Pending,
                    'processing_error' => null,
                    'page_count' => 0,
                    'flagged_page_count' => 0,
                    'char_count' => 0,
                ])->save();

                $this->log($actor, 'knowledge.version_uploaded', $source, ['version' => $next]);

                return $version;
            });
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }

        $this->dispatchProcessing($version);

        return $version;
    }

    public function reprocess(KnowledgeSource $source, User $actor): void
    {
        $this->authorizeManage($actor, $source);

        $version = $source->currentVersionRecord();

        if ($version === null) {
            throw ValidationException::withMessages(['file' => __('knowledge.errors.file_missing')]);
        }

        $version->forceFill(['processing_status' => KnowledgeProcessingStatus::Pending, 'processing_error' => null])->save();
        $source->forceFill([
            'processing_status' => KnowledgeProcessingStatus::Pending,
            'processing_error' => null,
            'review_status' => KnowledgeReviewStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ])->save();

        $this->log($actor, 'knowledge.source_reprocessed', $source, ['version' => $version->version]);
        $this->dispatchProcessing($version);
    }

    /* --------------------------------------------------------------- فراداده */

    /** @param  array<string, mixed>  $meta */
    public function updateMetadata(KnowledgeSource $source, User $actor, array $meta): KnowledgeSource
    {
        $this->authorizeManage($actor, $source);

        $source->forceFill($this->normalizeMeta($meta))->save();
        $this->log($actor, 'knowledge.metadata_updated', $source, []);

        return $source->refresh();
    }

    public function setChecklistItem(KnowledgeSource $source, User $actor, string $key, bool $value): void
    {
        $this->authorizeManage($actor, $source);

        if (! in_array($key, $this->checklist->manualKeys(), true)) {
            throw ValidationException::withMessages(['checklist' => __('knowledge.errors.checklist_auto')]);
        }

        $state = (array) ($source->acceptance_checklist ?? []);
        $state[$key] = $value;
        $source->forceFill(['acceptance_checklist' => $state])->save();
    }

    /** @param  list<int>  $topicIds */
    public function setTopics(KnowledgeSource $source, User $actor, array $topicIds): void
    {
        $this->authorizeManage($actor, $source);

        $valid = KnowledgeTopic::query()->whereIn('id', array_map('intval', $topicIds))->pluck('id')->all();
        $source->topics()->sync($valid);
        $this->log($actor, 'knowledge.topics_updated', $source, ['count' => count($valid)]);
    }

    /* ------------------------------------------------------------ بازبینی صفحه */

    public function markPageReviewed(KnowledgeSource $source, User $actor, int $pageId): void
    {
        $page = $this->findPage($source, $actor, $pageId);
        $page->forceFill(['reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
        $this->refreshCounts($source);
    }

    public function excludePage(KnowledgeSource $source, User $actor, int $pageId): void
    {
        $page = $this->findPage($source, $actor, $pageId);
        $page->forceFill(['is_excluded' => true, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
        $this->refreshCounts($source);
    }

    public function includePage(KnowledgeSource $source, User $actor, int $pageId): void
    {
        $page = $this->findPage($source, $actor, $pageId);
        $page->forceFill(['is_excluded' => false, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
        $this->refreshCounts($source);
    }

    /**
     * ویرایش دستی صفحه توسط انسان؛ متن اصلی استخراج‌شده در original_text نگه‌داشته می‌شود.
     */
    public function editPage(KnowledgeSource $source, User $actor, int $pageId, ?string $title, ?string $chapter, string $text): void
    {
        $page = $this->findPage($source, $actor, $pageId);

        $text = TextCleaner::clean($text);

        if ($text === '' && blank($title)) {
            throw ValidationException::withMessages(['pageText' => __('knowledge.errors.page_empty')]);
        }

        $page->forceFill([
            'title' => filled($title) ? mb_substr(trim((string) $title), 0, 500) : null,
            'chapter' => filled($chapter) ? mb_substr(trim((string) $chapter), 0, 500) : null,
            'original_text' => $page->is_edited ? $page->original_text : $page->text,
            'text' => $text,
            'char_count' => mb_strlen($text),
            'is_edited' => true,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
        ])->save();

        $this->refreshCounts($source);
        $this->log($actor, 'knowledge.page_edited', $source, ['page_id' => $page->id]);
    }

    /**
     * پیشنهاد AI روی صفحه: accept (اعمال موضوع‌های پیشنهادی) | reject.
     * پیشنهاد تا تصمیم انسان هیچ اثری روی داده‌ی تأییدشده ندارد.
     *
     * @param  list<string>|null  $topics  موضوع‌های ویرایش‌شده توسط انسان (null = همان پیشنهاد)
     */
    public function resolveSuggestion(KnowledgeSource $source, User $actor, int $pageId, string $decision, ?array $topics = null): void
    {
        $page = $this->findPage($source, $actor, $pageId);
        $suggestion = (array) $page->ai_suggestions;

        if ($suggestion === [] || ! in_array($decision, ['accept', 'reject'], true)) {
            throw ValidationException::withMessages(['suggestion' => __('knowledge.errors.no_suggestion')]);
        }

        if ($decision === 'accept') {
            $keys = $topics ?? (array) ($suggestion['topics'] ?? []);
            $valid = KnowledgeTopic::query()->whereIn('key', $keys)->pluck('key')->all();
            $page->suggested_topics = array_values($valid);
            $suggestion['status'] = $topics === null ? 'accepted' : 'edited';
        } else {
            $suggestion['status'] = 'rejected';
        }

        $page->forceFill([
            'ai_suggestions' => $suggestion,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
        ])->save();
    }

    /* ----------------------------------------------------------- تأیید و رد */

    public function approve(KnowledgeSource $source, User $actor): KnowledgeSource
    {
        $this->authorizeManage($actor, $source);

        $blockers = $this->checklist->blockers($source);

        if ($blockers !== []) {
            $labels = array_map(fn (string $key) => __('knowledge.checklist.' . $key), $blockers);

            throw ValidationException::withMessages([
                'approve' => __('knowledge.errors.approve_blocked', ['items' => implode('، ', $labels)]),
            ]);
        }

        $source->forceFill([
            'review_status' => KnowledgeReviewStatus::Approved,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => null,
        ])->save();

        $this->log($actor, 'knowledge.source_approved', $source, ['version' => $source->current_version]);

        return $source->refresh();
    }

    public function reject(KnowledgeSource $source, User $actor, ?string $note = null): KnowledgeSource
    {
        $this->authorizeManage($actor, $source);

        $source->forceFill([
            'review_status' => KnowledgeReviewStatus::Rejected,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_note' => filled($note) ? mb_substr(trim((string) $note), 0, 2000) : null,
        ])->save();

        $this->log($actor, 'knowledge.source_rejected', $source, []);

        return $source->refresh();
    }

    /** بازگرداندن منبع تأییدشده/ردشده به وضعیت «در انتظار بازبینی» */
    public function reopen(KnowledgeSource $source, User $actor): KnowledgeSource
    {
        $this->authorizeManage($actor, $source);

        $source->forceFill([
            'review_status' => KnowledgeReviewStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ])->save();

        $this->log($actor, 'knowledge.source_reopened', $source, []);

        return $source->refresh();
    }

    public function delete(KnowledgeSource $source, User $actor): void
    {
        $this->authorizeManage($actor, $source);

        $this->log($actor, 'knowledge.source_deleted', $source, ['title' => $source->title]);
        $source->delete();
    }

    /* ------------------------------------------------------------- کمکی‌ها */

    public function refreshCounts(KnowledgeSource $source): void
    {
        $source->forceFill([
            'flagged_page_count' => $source->pagesQuery()->where('has_flags', true)->count(),
        ])->save();
    }

    private function findPage(KnowledgeSource $source, User $actor, int $pageId): KnowledgePage
    {
        $this->authorizeManage($actor, $source);

        // فقط صفحه‌های نسخه‌ی جاریِ همین منبع (جلوگیری از دسترسی به صفحه‌ی منبع دیگر)
        return $source->pagesQuery()->whereKey($pageId)->firstOrFail();
    }

    private function authorizeManage(User $actor, KnowledgeSource $source): void
    {
        if (! $actor->can('manage', $source)) {
            throw new AuthorizationException(__('knowledge.errors.forbidden'));
        }
    }

    private function assertNotDuplicate(?Organization $organization, string $hash, ?int $exceptSourceId = null): void
    {
        $query = KnowledgeSource::query()->where('file_hash', $hash);

        $organization === null
            ? $query->where('scope', KnowledgeScope::Global->value)
            : $query->where('scope', KnowledgeScope::Organization->value)->where('organization_id', $organization->id);

        if ($exceptSourceId !== null) {
            $query->where('id', '!=', $exceptSourceId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['file' => __('knowledge.errors.duplicate')]);
        }
    }

    private function storeFile(UploadedFile $file, ?Organization $organization, string $uuid, int $version, string $extension, string $disk): string
    {
        $base = trim((string) config('knowledge.directory', 'knowledge'), '/');
        $dir = $base . '/' . ($organization ? 'org-' . $organization->id : 'global') . '/' . $uuid;
        $name = 'v' . $version . '-' . Str::lower(Str::random(12)) . '.' . $extension;

        $stored = Storage::disk($disk)->putFileAs($dir, $file, $name);

        if (! is_string($stored)) {
            throw ValidationException::withMessages(['file' => __('knowledge.errors.store_failed')]);
        }

        return $stored;
    }

    private function dispatchProcessing(KnowledgeSourceVersion $version): void
    {
        if (config('knowledge.run_inline')) {
            ProcessKnowledgeSource::dispatchSync($version);

            return;
        }

        ProcessKnowledgeSource::dispatch($version);
    }

    private function safeName(string $name): string
    {
        $clean = preg_replace('/[\\\\\/:*?"<>|\x00-\x1F]/u', '_', $name) ?? 'document';

        return mb_substr(trim($clean) !== '' ? trim($clean) : 'document', 0, 200);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function normalizeMeta(array $meta): array
    {
        $str = fn (string $key, int $max = 255): ?string => filled($meta[$key] ?? null)
            ? mb_substr(trim((string) $meta[$key]), 0, $max)
            : null;

        $title = $str('title');

        if ($title === null) {
            throw ValidationException::withMessages(['title' => __('knowledge.errors.title_required')]);
        }

        $year = filled($meta['year'] ?? null) ? (int) $meta['year'] : null;
        if ($year !== null && ($year < 1800 || $year > 2100)) {
            throw ValidationException::withMessages(['year' => __('knowledge.errors.year_invalid')]);
        }

        $tags = $meta['domain_tags'] ?? [];
        if (is_string($tags)) {
            $tags = preg_split('/[,،\n]+/u', $tags) ?: [];
        }
        $tags = array_values(array_unique(array_filter(array_map(
            fn ($t) => mb_substr(trim((string) $t), 0, 40),
            (array) $tags,
        ))));

        $language = (string) ($meta['language'] ?? '');

        return [
            'title' => $title,
            'author' => $str('author'),
            'publisher' => $str('publisher'),
            'year' => $year,
            'edition' => $str('edition', 60),
            'source_type' => KnowledgeSourceType::tryFrom((string) ($meta['source_type'] ?? '')) ?? KnowledgeSourceType::Other,
            'language' => in_array($language, ['fa', 'en', 'ar', 'other'], true) ? $language : null,
            'domain_tags' => $tags !== [] ? array_slice($tags, 0, 20) : null,
            'jurisdiction' => filled($meta['jurisdiction'] ?? null) ? mb_substr(strtoupper(trim((string) $meta['jurisdiction'])), 0, 16) : null,
            'authority_level' => KnowledgeAuthorityLevel::tryFrom((string) ($meta['authority_level'] ?? '')),
            'license_status' => KnowledgeLicenseStatus::tryFrom((string) ($meta['license_status'] ?? '')),
            'valid_from' => $this->date($meta['valid_from'] ?? null),
            'valid_until' => $this->date($meta['valid_until'] ?? null),
        ];
    }

    private function date(mixed $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse((string) $value)->startOfDay();
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  array<string, mixed>  $properties */
    private function log(User $actor, string $action, KnowledgeSource $source, array $properties): void
    {
        ActivityLog::query()->create([
            'user_id' => $actor->id,
            'subject_type' => KnowledgeSource::class,
            'subject_id' => $source->id,
            'action' => $action,
            'properties' => $properties,
            'ip' => request()?->ip(),
        ]);
    }
}
