<?php

declare(strict_types=1);

namespace App\Services\Ai;

/** خروجی مدل بعد از کنترل پس از تولید؛ آماده‌ی ذخیره */
final class CheckedOutput
{
    /**
     * @param  array{summary: string, known_facts: list<string>, assumptions: list<string>, information_gaps: list<string>}  $summary
     * @param  list<array<string, mixed>>  $recommendations  ویژگی‌های AiRecommendation (بدون ai_plan_id/event_id)
     * @param  list<string>  $warnings
     */
    public function __construct(
        public readonly array $summary,
        public readonly array $recommendations,
        public readonly int $rejectedRefs,
        public readonly array $warnings,
    ) {}
}
