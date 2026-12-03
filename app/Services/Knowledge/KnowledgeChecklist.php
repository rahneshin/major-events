<?php

declare(strict_types=1);

namespace App\Services\Knowledge;

use App\Enums\KnowledgeLicenseStatus;
use App\Enums\KnowledgeProcessingStatus;
use App\Models\KnowledgeSource;

/** چک‌لیست پذیرش منبع (پیوست B): بخشی خودکار، بخشی تیک انسانی. */
final class KnowledgeChecklist
{
    /** @return list<string> */
    public function keys(): array
    {
        return array_keys((array) config('knowledge.checklist'));
    }

    /** @return list<string> */
    public function manualKeys(): array
    {
        return array_keys(array_filter((array) config('knowledge.checklist'), fn ($mode) => $mode === 'manual'));
    }

    /** @return array<string, bool> */
    public function state(KnowledgeSource $source): array
    {
        $manual = (array) ($source->acceptance_checklist ?? []);
        $processed = $source->processing_status === KnowledgeProcessingStatus::Processed;
        $unreviewed = $processed ? $source->pagesQuery()->needsReview()->count() : 1;

        $state = [];

        foreach ((array) config('knowledge.checklist') as $key => $mode) {
            $state[$key] = match ($key) {
                'file_readable' => $processed,
                'irrelevant_pages', 'outdated_data' => $processed && $unreviewed === 0,
                'authority_review' => $source->authority_level !== null,
                'license_access' => $source->license_status !== null
                    && $source->license_status !== KnowledgeLicenseStatus::Restricted,
                default => $mode === 'manual' ? (bool) ($manual[$key] ?? false) : false,
            };
        }

        return $state;
    }

    /** @return list<string> کلیدهای ناقصِ الزامی (همه به‌جز deferred) */
    public function blockers(KnowledgeSource $source): array
    {
        $state = $this->state($source);
        $blockers = [];

        foreach ((array) config('knowledge.checklist') as $key => $mode) {
            if ($mode !== 'deferred' && ! ($state[$key] ?? false)) {
                $blockers[] = $key;
            }
        }

        return $blockers;
    }
}
