<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiApprovalStatus;
use App\Enums\AiEvidenceStatus;
use App\Enums\AiModule;
use App\Enums\RiskLevel;
use App\Models\Event;
use App\Services\Knowledge\Retrieval\Evidence;

/**
 * کنترل «پس از تولید» (Step 17 §5): خروجی مدل هرگز بی‌واسطه ذخیره نمی‌شود.
 *  - ارجاع ناموجود (chunk_id خارج از شواهد همین ماژول) رد می‌شود.
 *  - documented/inferred بدون ارجاع معتبر تنزل می‌یابد (documented → needs_review، inferred → design_suggestion).
 *  - ایمنی/پزشکی/حقوقی/مالی ⇒ needs_expert_review=true (تشخیص قطعی، مستقل از مدل).
 *  - هزینه‌ی بدون مبنا حذف می‌شود؛ تاریخ‌ها را کد از آفست و تاریخ شروع رویداد حساب می‌کند؛ وابستگی‌ها پاک‌سازی می‌شوند.
 */
final class RecommendationChecker
{
    public function __construct(private readonly SensitiveTopicDetector $sensitive) {}

    /**
     * @param  array<string, mixed>  $data  خروجی معتبرِ Schema
     * @param  array<int, Evidence>  $evidenceByChunk  شواهدی که واقعاً به مدل داده شده
     */
    public function check(array $data, AiModule $module, Event $event, array $evidenceByChunk): CheckedOutput
    {
        $recs = array_values(array_filter((array) ($data['recommendations'] ?? []), 'is_array'));
        $max = max(1, (int) config('ai.plan.max_recommendations_per_module', 10));
        $warnings = [];

        if (count($recs) > $max) {
            $warnings[] = 'truncated:' . (count($recs) - $max);
            $recs = array_slice($recs, 0, $max);
        }

        [$ids, $idMap] = $this->localIds($recs);

        $rejectedRefs = 0;
        $downgraded = 0;
        $droppedDeps = 0;
        $droppedCosts = 0;
        $attributes = [];

        foreach ($recs as $i => $rec) {
            [$refs, $rejected] = $this->references((array) ($rec['evidence_refs'] ?? []), $evidenceByChunk);
            $rejectedRefs += $rejected;

            $status = AiEvidenceStatus::tryFrom((string) ($rec['evidence_status'] ?? '')) ?? AiEvidenceStatus::NeedsReview;

            if ($status->requiresReferences() && $refs === []) {
                $status = $status === AiEvidenceStatus::Documented ? AiEvidenceStatus::NeedsReview : AiEvidenceStatus::DesignSuggestion;
                $downgraded++;
            }

            $dependencies = [];

            foreach ((array) ($rec['depends_on'] ?? []) as $dependency) {
                $target = $idMap[$this->sanitizeId((string) $dependency)] ?? null;

                if ($target === null || $target === $ids[$i] || in_array($target, $dependencies, true)) {
                    $droppedDeps++;

                    continue;
                }

                $dependencies[] = $target;
            }

            $start = isset($rec['start_offset_days']) ? (int) $rec['start_offset_days'] : null;
            $due = isset($rec['due_offset_days']) ? (int) $rec['due_offset_days'] : null;

            if ($start !== null && $due !== null && $due < $start) {
                $due = $start;
            }

            $eventStart = $event->start_date;
            $cost = isset($rec['estimated_cost_rial']) ? max(0, (int) $rec['estimated_cost_rial']) : null;
            $costBasis = $this->text($rec['cost_basis'] ?? null, 2000);

            if ($cost !== null && $costBasis === null) {
                $cost = null;
                $droppedCosts++;
            }

            $title = (string) $this->text($rec['title'] ?? null, 255);
            $rationale = (string) $this->text($rec['rationale'] ?? null, 4000);
            $action = (string) $this->text($rec['action_description'] ?? null, 5000);
            $resources = $this->text($rec['resource_requirements'] ?? null, 3000);

            [$needsExpert, $reason] = $this->expertReview(
                $rec,
                $module,
                $cost,
                implode(' ', array_filter([$title, $rationale, $action, $resources, $costBasis])),
            );

            $attributes[] = [
                'module' => $module->value,
                'local_id' => $ids[$i],
                'position' => $i + 1,
                'title' => $title,
                'rationale' => $rationale,
                'goal_link' => $this->text($rec['goal_link'] ?? null, 2000),
                'action_description' => $action,
                'target_group' => $this->text($rec['target_group'] ?? null, 255),
                'owner_role' => $this->text($rec['owner_role'] ?? null, 120),
                'phase' => in_array($rec['phase'] ?? null, ['pre', 'during', 'post'], true) ? $rec['phase'] : null,
                'start_offset_days' => $start,
                'due_offset_days' => $due,
                'suggested_start' => ($eventStart !== null && $start !== null) ? $eventStart->copy()->addDays($start)->toDateString() : null,
                'suggested_due' => ($eventStart !== null && $due !== null) ? $eventStart->copy()->addDays($due)->toDateString() : null,
                'dependencies' => $dependencies,
                'resource_requirements' => $resources,
                'estimated_cost' => $cost,
                'cost_basis' => $costBasis,
                'risk_level' => (RiskLevel::tryFrom((string) ($rec['risk_level'] ?? '')) ?? RiskLevel::Medium)->value,
                'kpi' => $this->kpi($rec['kpi'] ?? null),
                'evidence_refs' => $refs,
                'assumptions' => $this->list($rec['assumptions'] ?? [], 15, 800),
                'evidence_status' => $status->value,
                'needs_expert_review' => $needsExpert,
                'expert_review_reason' => $needsExpert ? $reason : null,
                'approval_status' => AiApprovalStatus::Pending->value,
                'revision' => 1,
            ];
        }

        foreach ([
            'rejected_refs' => $rejectedRefs,
            'downgraded' => $downgraded,
            'dropped_dependencies' => $droppedDeps,
            'cost_without_basis' => $droppedCosts,
        ] as $name => $count) {
            if ($count > 0) {
                $warnings[] = $name . ':' . $count;
            }
        }

        return new CheckedOutput(
            summary: [
                'summary' => (string) $this->text($data['summary'] ?? null, 3000),
                'known_facts' => $this->list($data['known_facts'] ?? [], 40, 800),
                'assumptions' => $this->list($data['assumptions'] ?? [], 40, 800),
                'information_gaps' => $this->list($data['information_gaps'] ?? [], 40, 800),
            ],
            recommendations: $attributes,
            rejectedRefs: $rejectedRefs,
            warnings: $warnings,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $recs
     * @return array{0: array<int, string>, 1: array<string, string>} [شناسه‌ی نهایی هر ردیف، نگاشت شناسه‌ی اصلی ← نهایی]
     */
    private function localIds(array $recs): array
    {
        $ids = [];
        $map = [];
        $used = [];

        foreach ($recs as $i => $rec) {
            $raw = $this->sanitizeId((string) ($rec['local_id'] ?? ''));
            $id = $raw !== '' ? $raw : 'R' . ($i + 1);
            $base = $id;
            $n = 2;

            while (isset($used[$id])) {
                $id = $base . '-' . $n++;
            }

            $used[$id] = true;
            $ids[$i] = $id;

            if ($raw !== '' && ! isset($map[$raw])) {
                $map[$raw] = $id;
            }
        }

        return [$ids, $map];
    }

    private function sanitizeId(string $value): string
    {
        return mb_substr(preg_replace('/[^A-Za-z0-9_.\-]/', '', $value) ?? '', 0, 24);
    }

    /**
     * @param  array<int, mixed>  $refs
     * @param  array<int, Evidence>  $evidenceByChunk
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    private function references(array $refs, array $evidenceByChunk): array
    {
        $valid = [];
        $rejected = 0;

        foreach ($refs as $ref) {
            $chunkId = is_array($ref) ? (int) ($ref['chunk_id'] ?? 0) : 0;
            $evidence = $evidenceByChunk[$chunkId] ?? null;

            if ($evidence === null) {
                $rejected++;

                continue;
            }

            if (isset($valid[$chunkId])) {
                continue;
            }

            $valid[$chunkId] = [
                'chunk_id' => $evidence->chunkId,
                'source_id' => $evidence->sourceId,
                'source_uuid' => $evidence->sourceUuid,
                'source_title' => $evidence->sourceTitle,
                'heading' => $evidence->heading,
                'page_start' => $evidence->pageStart,
                'page_end' => $evidence->pageEnd,
                'year' => $evidence->year,
                'note' => $this->text($ref['note'] ?? null, 300),
            ];
        }

        return [array_values($valid), $rejected];
    }

    /**
     * @param  array<string, mixed>  $rec
     * @return array{0: bool, 1: string}
     */
    private function expertReview(array $rec, AiModule $module, ?int $cost, string $text): array
    {
        $categories = $this->sensitive->categories($text);

        if ($cost !== null) {
            $categories[] = 'financial';
        }

        if ($module === AiModule::Budget) {
            $categories[] = 'financial';
        }

        if ($module === AiModule::Risk) {
            $categories[] = 'safety';
        }

        $categories = array_values(array_unique($categories));
        $byModel = (bool) ($rec['needs_expert_review'] ?? false);
        $needs = $byModel || $categories !== [];
        $reason = (string) $this->text($rec['expert_review_reason'] ?? null, 500);

        if ($needs && $reason === '') {
            $reason = $categories === []
                ? __('ai.expert.by_model')
                : __('ai.expert.auto', ['categories' => implode('، ', array_map(
                    fn (string $category): string => __('ai.expert.category.' . $category),
                    $categories,
                ))]);
        }

        return [$needs, mb_substr($reason, 0, 500)];
    }

    /** @return array{name: ?string, measure: ?string, target: ?string}|null */
    private function kpi(mixed $kpi): ?array
    {
        if (! is_array($kpi)) {
            return null;
        }

        $clean = [
            'name' => $this->text($kpi['name'] ?? null, 255),
            'measure' => $this->text($kpi['measure'] ?? null, 1000),
            'target' => $this->text($kpi['target'] ?? null, 255),
        ];

        return array_filter($clean, fn ($value) => $value !== null) === [] ? null : $clean;
    }

    /** @return list<string> */
    private function list(mixed $items, int $maxItems, int $maxChars): array
    {
        $clean = [];

        foreach ((array) $items as $item) {
            $text = $this->text($item, $maxChars);

            if ($text !== null) {
                $clean[] = $text;
            }

            if (count($clean) >= $maxItems) {
                break;
            }
        }

        return $clean;
    }

    private function text(mixed $value, int $max): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $text = trim(strip_tags((string) $value));

        return $text === '' ? null : mb_substr($text, 0, $max);
    }
}
