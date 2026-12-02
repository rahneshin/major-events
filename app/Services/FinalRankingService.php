<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MatchStatus;
use App\Enums\ResultStatus;
use App\Enums\StageFormat;
use App\Models\Competition;
use App\Models\Competitor;
use App\Models\SportMatch;
use App\Models\Stage;
use App\Models\StageEntry;
use App\Services\Competitions\Engine\FinalRankCalculator;

/**
 * Step 12F — رتبه‌ی نهایی ورزش از همه‌ی مرحله‌ها.
 *
 * هر مرحله رتبه‌ی خودش را دارد (لیگ: رده‌بندی؛ حذفی دوشکست: ترتیب حذف). رتبه‌ی ورزش با
 * `FinalRankCalculator::mergeStages` ساخته می‌شود: شرکت‌کننده‌های آخرین مرحله اول، بعد کسانی که زودتر حذف شده‌اند.
 * فرمتی که اینجا شناخته نیست (`null`) در رتبه‌بندی نمی‌آید.
 */
class FinalRankingService
{
    public function __construct(
        private StandingsService $standings,
        private FinalRankCalculator $calculator,
    ) {}

    /**
     * @return array<int, array{rank: int, tied: bool}>|null null = این مرحله هنوز رتبه‌ای ندارد یا فرمتش پشتیبانی نمی‌شود
     */
    public function forStage(Stage $stage): ?array
    {
        return match ($stage->format) {
            StageFormat::RoundRobin => $this->fromStandings($stage),
            StageFormat::DoubleElim => $this->fromBracket($stage),
            default => null,
        };
    }

    /**
     * رتبه‌ها را روی `stage_entries.final_rank` (هر مرحله) و `competitors.final_rank` (کل ورزش) می‌نویسد.
     */
    public function apply(Competition $competition): void
    {
        $stageRanks = [];
        $inputs = [];

        foreach ($competition->stages()->with('entries')->get() as $stage) {
            $ranks = $this->forStage($stage);
            $stageRanks[$stage->id] = $ranks;

            $inputs[] = [
                'participants' => $stage->entries->pluck('competitor_id')->map(fn ($id) => (int) $id)->all(),
                'ranks' => $ranks === null ? null : array_map(fn (array $r): int => $r['rank'], $ranks),
            ];
        }

        foreach ($stageRanks as $stageId => $ranks) {
            foreach ($ranks ?? [] as $competitorId => $row) {
                StageEntry::query()
                    ->where('stage_id', $stageId)
                    ->where('competitor_id', $competitorId)
                    ->update(['final_rank' => $row['rank']]);
            }
        }

        foreach ($this->calculator->mergeStages($inputs) as $competitorId => $row) {
            Competitor::query()->whereKey($competitorId)->update(['final_rank' => $row['rank']]);
        }
    }

    /**
     * @return array<int, array{rank: int, tied: bool}>
     */
    private function fromStandings(Stage $stage): array
    {
        $out = [];

        foreach ($this->standings->forStage($stage) as $row) {
            $out[(int) $row['competitor_id']] = ['rank' => (int) $row['rank'], 'tied' => (bool) ($row['tied'] ?? false)];
        }

        return $out;
    }

    /**
     * @return array<int, array{rank: int, tied: bool}>|null
     */
    private function fromBracket(Stage $stage): ?array
    {
        $matches = $stage->matches()->get()->map(function (SportMatch $m): array {
            $decisive = $m->result_status === ResultStatus::Confirmed && $m->status->isPlayed() && $m->winner_id !== null;

            return [
                'number' => (int) $m->number,
                'bracket' => (string) $m->bracket,
                'round' => (int) $m->round,
                'a' => $m->a_id !== null ? (int) $m->a_id : null,
                'b' => $m->b_id !== null ? (int) $m->b_id : null,
                'winner' => $decisive ? (int) $m->winner_id : null,
                'cancelled' => $m->status === MatchStatus::Cancelled,
            ];
        })->all();

        return $this->calculator->doubleElimination($matches);
    }
}
