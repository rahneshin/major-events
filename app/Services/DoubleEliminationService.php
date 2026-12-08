<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\CompetitorStatus;
use App\Enums\MatchStatus;
use App\Enums\ResultStatus;
use App\Enums\StageFormat;
use App\Enums\StageStatus;
use App\Models\Competitor;
use App\Models\SportMatch;
use App\Models\Stage;
use App\Models\StageEntry;
use App\Models\User;
use App\Services\Competitions\Engine\DoubleEliminationGenerator;
use App\Support\LogsActivity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Step 12F — جدول حذفی دوشکست: ساخت جدول، پیشروی برنده/بازنده، قفل ویرایش و انصراف.
 *
 * ساخت: از خانه‌های قرعه‌ی همان مرحله (`draw_position` = ترتیب سید) و موتور خالص `DoubleEliminationGenerator`.
 * پیشروی خودکار با `SportMatchObserver` است (بدون دست‌زدن به `MatchService`):
 *  - `guard` (قبل از ذخیره): مساوی در حذفی ممنوع؛ لغو بازی جدول ممنوع؛ ویرایش/حذف نتیجه‌ای که پیشروی کرده
 *    فقط وقتی مجاز است که بازی‌های بعدی (برنده/بازنده/بازی دوم فینال) هنوز نتیجه ندارند.
 *  - `afterChange` (بعد از ذخیره): با «تأییدشدن» نتیجه، برنده در `next_match` و بازنده در `loser_next_match` می‌نشیند؛
 *    با برگشت نتیجه، جای‌گیری قبلی برداشته می‌شود. تغییرهای داخلی با `saveQuietly` است تا رویداد دوباره فعال نشود.
 * فینال بزرگ: سمت a = قهرمان جدول برنده‌ها. بازی دوم (شرطی) فقط وقتی لازم است که سمت b در بازی اول ببرد؛
 * وگرنه «لغوشده» می‌شود و در رده‌بندی نمی‌آید.
 * انصراف: بازی‌ای که حریفش مشخص است برد اداری حریف می‌شود؛ اگر حریف هنوز نامشخص است، به‌محض رسیدن حریف.
 */
class DoubleEliminationService
{
    use LogsActivity;

    public function __construct(private DoubleEliminationGenerator $generator) {}

    // ------------------------------------------------------------------ ساخت

    /**
     * @return int تعداد بازی‌های ساخته‌شده (با بازی دوم شرطی)
     *
     * @throws InvalidArgumentException
     */
    public function generate(Stage $stage, User $actor): int
    {
        if ($stage->format !== StageFormat::DoubleElim) {
            throw new InvalidArgumentException(__('competition.errors.format_not_supported'));
        }

        if ($stage->status !== StageStatus::Drawn) {
            throw new InvalidArgumentException(__('competition.errors.not_drawn'));
        }

        if ($stage->matches()->exists()) {
            throw new InvalidArgumentException(__('competition.errors.fixtures_exist'));
        }

        $ids = $stage->entries()->pluck('competitor_id')->map(fn ($id) => (int) $id)->all();

        if (count($ids) < DoubleEliminationGenerator::MIN_COMPETITORS) {
            throw new InvalidArgumentException(__('bracket.errors.too_few', ['min' => DoubleEliminationGenerator::MIN_COMPETITORS]));
        }

        $plan = $this->generator->generate($ids, (bool) $stage->config('grand_final_reset', true));
        $now = now();

        $rows = array_map(fn (array $m): array => [
            'uuid' => (string) Str::uuid(),
            'stage_id' => $stage->id,
            'round' => $m['round'],
            'leg' => 1,
            'number' => $m['number'],
            'bracket' => $m['bracket'],
            'a_id' => $m['a'],
            'b_id' => $m['b'],
            'a_source' => json_encode($m['a_source']),
            'b_source' => json_encode($m['b_source']),
            'status' => MatchStatus::Scheduled->value,
            'counts_in_standings' => true,
            'is_manual' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ], $plan['matches']);

        DB::transaction(function () use ($stage, $rows, $plan): void {
            foreach (array_chunk($rows, 100) as $chunk) {
                DB::table('matches')->insert($chunk);
            }

            $idByNumber = DB::table('matches')->where('stage_id', $stage->id)->pluck('id', 'number');

            foreach ($plan['matches'] as $m) {
                $links = [];

                if ($m['next'] !== null) {
                    $links['next_match_id'] = $idByNumber[$m['next']['number']];
                    $links['next_slot'] = $m['next']['slot'];
                }

                if ($m['loser_next'] !== null) {
                    $links['loser_next_match_id'] = $idByNumber[$m['loser_next']['number']];
                    $links['loser_next_slot'] = $m['loser_next']['slot'];
                }

                if ($links !== []) {
                    DB::table('matches')->where('id', $idByNumber[$m['number']])->update($links);
                }
            }

            $stage->update(['config' => array_merge($stage->config ?? [], [
                'bracket' => [
                    'size' => $plan['size'],
                    'winners_rounds' => $plan['winners_rounds'],
                    'losers_rounds' => $plan['losers_rounds'],
                    'grand_final_reset' => $plan['grand_final_reset'],
                ],
            ])]);
        });

        return count($rows);
    }

    // ------------------------------------------------------- رویدادهای مدل بازی

    /**
     * قبل از ذخیره‌ی تغییر نتیجه‌ی یک بازی حذفی دوشکست.
     *
     * @throws InvalidArgumentException
     */
    public function guard(SportMatch $match): void
    {
        if (! $match->isDirty(['status', 'result_status', 'winner_id', 'score_a', 'score_b'])) {
            return;
        }

        if (! $this->isBracketMatch($match)) {
            return;
        }

        $new = $match->getAttributes();
        $old = $match->getRawOriginal();

        if (($new['status'] ?? null) === MatchStatus::Finished->value && empty($new['winner_id'])) {
            throw new InvalidArgumentException(__('bracket.errors.draw_not_allowed'));
        }

        if ($match->isDirty('status') && ($new['status'] ?? null) === MatchStatus::Cancelled->value) {
            throw new InvalidArgumentException(__('bracket.errors.cancel_not_allowed'));
        }

        $was = $this->snapshot($old);
        $now = $this->snapshot($new);

        if ($was['decisive'] && (! $now['decisive'] || $was['winner'] !== $now['winner']) && $this->downstreamHasResult($match)) {
            throw new InvalidArgumentException(__('bracket.errors.next_has_result'));
        }
    }

    /**
     * بعد از ذخیره‌ی تغییر نتیجه: برداشتن جای‌گیری قبلی و/یا پیشروی برنده و بازنده.
     */
    public function afterChange(SportMatch $match): void
    {
        if (! $match->wasChanged(['status', 'result_status', 'winner_id'])) {
            return;
        }

        if (! $this->isBracketMatch($match)) {
            return;
        }

        $old = $match->getRawOriginal();
        $was = $this->snapshot($old);
        $now = $this->snapshot($match->getAttributes());

        if ($was['decisive'] === $now['decisive'] && $was['winner'] === $now['winner']) {
            return;
        }

        DB::transaction(function () use ($match, $old, $was, $now): void {
            if ($was['decisive'] && $was['winner'] !== null) {
                $this->retract($match, $was['winner'], $this->otherSide($old, $was['winner']));
            }

            if ($now['decisive']) {
                $this->propagate($match);
            }
        });
    }

    // ----------------------------------------------------------------- انصراف

    /**
     * بعد از «انصراف» یک شرکت‌کننده: بازی‌های بی‌نتیجه‌ی او که حریفشان معلوم است، برد اداری حریف می‌شود.
     * (بازی‌هایی که حریفشان هنوز نامشخص است، با رسیدن حریف خودکار حل می‌شوند.)
     */
    public function resolveWithdrawal(Competitor $competitor, Stage $stage): void
    {
        $matches = $stage->matches()
            ->where(fn ($q) => $q->where('a_id', $competitor->id)->orWhere('b_id', $competitor->id))
            ->whereNull('result_status')
            ->whereNotIn('status', [MatchStatus::Walkover->value, MatchStatus::Cancelled->value])
            ->orderBy('number')
            ->get();

        foreach ($matches as $match) {
            $this->autoResolve($match);
        }
    }

    // ---------------------------------------------------------------- internals

    private function isBracketMatch(SportMatch $match): bool
    {
        return $match->stage?->format === StageFormat::DoubleElim;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{decisive: bool, winner: int|null}
     */
    private function snapshot(array $raw): array
    {
        $winner = isset($raw['winner_id']) ? (int) $raw['winner_id'] : 0;

        $decisive = ($raw['result_status'] ?? null) === ResultStatus::Confirmed->value
            && in_array($raw['status'] ?? null, [MatchStatus::Finished->value, MatchStatus::Walkover->value], true)
            && $winner > 0;

        return ['decisive' => $decisive, 'winner' => $decisive ? $winner : null];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function otherSide(array $raw, int $winner): ?int
    {
        $a = (int) ($raw['a_id'] ?? 0);
        $b = (int) ($raw['b_id'] ?? 0);
        $other = $a === $winner ? $b : $a;

        return $other > 0 ? $other : null;
    }

    private function isFirstGrandFinal(SportMatch $match): bool
    {
        return $match->bracket === DoubleEliminationGenerator::GRAND_FINAL && (int) $match->round === 1;
    }

    private function resetMatchOf(SportMatch $match): ?SportMatch
    {
        return SportMatch::query()
            ->where('stage_id', $match->stage_id)
            ->where('bracket', DoubleEliminationGenerator::GRAND_FINAL)
            ->where('round', 2)
            ->first();
    }

    private function downstreamHasResult(SportMatch $match): bool
    {
        $ids = array_values(array_filter([$match->next_match_id, $match->loser_next_match_id]));

        if ($this->isFirstGrandFinal($match) && ($reset = $this->resetMatchOf($match)) !== null) {
            $ids[] = $reset->id;
        }

        if ($ids === []) {
            return false;
        }

        return SportMatch::query()
            ->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNotNull('result_status')->orWhere('status', MatchStatus::Walkover->value))
            ->exists();
    }

    private function retract(SportMatch $match, int $winner, ?int $loser): void
    {
        $this->clearSlot($match->next_match_id, $match->next_slot, $winner);

        if ($loser !== null) {
            $this->clearSlot($match->loser_next_match_id, $match->loser_next_slot, $loser);
        }

        if ($this->isFirstGrandFinal($match) && ($reset = $this->resetMatchOf($match)) !== null) {
            $reset->forceFill([
                'a_id' => null,
                'b_id' => null,
                'status' => MatchStatus::Scheduled->value,
                'counts_in_standings' => true,
            ])->saveQuietly();
        }
    }

    private function clearSlot(mixed $matchId, mixed $slot, int $competitorId): void
    {
        if ($matchId === null || ! in_array($slot, ['a', 'b'], true)) {
            return;
        }

        $target = SportMatch::query()->find($matchId);
        $column = $slot . '_id';

        if ($target !== null && (int) $target->{$column} === $competitorId) {
            $target->forceFill([$column => null])->saveQuietly();
        }
    }

    private function propagate(SportMatch $match): void
    {
        $winner = (int) $match->winner_id;
        $loser = $this->otherSide($match->getAttributes(), $winner);

        $this->place($match->next_match_id, $match->next_slot, $winner);

        if ($loser !== null) {
            $this->place($match->loser_next_match_id, $match->loser_next_slot, $loser);
        }

        if ($this->isFirstGrandFinal($match)) {
            $this->settleReset($match, $winner);
        }
    }

    private function place(mixed $matchId, mixed $slot, int $competitorId): void
    {
        if ($matchId === null || ! in_array($slot, ['a', 'b'], true)) {
            return;
        }

        $target = SportMatch::query()->find($matchId);
        if ($target === null) {
            return;
        }

        $target->forceFill([$slot . '_id' => $competitorId])->saveQuietly();

        $this->autoResolve($target);
    }

    /**
     * بازی دوم فینال: لازم نیست اگر قهرمان جدول برنده‌ها (سمت a) بازی اول را برده باشد.
     */
    private function settleReset(SportMatch $final, int $winner): void
    {
        $reset = $this->resetMatchOf($final);
        if ($reset === null) {
            return;
        }

        if ($winner === (int) $final->a_id) {
            $reset->forceFill([
                'a_id' => null,
                'b_id' => null,
                'status' => MatchStatus::Cancelled->value,
                'counts_in_standings' => false,
                'scheduled_at' => null,
                'court' => null,
            ])->saveQuietly();

            return;
        }

        $reset->forceFill([
            'a_id' => $final->a_id,
            'b_id' => $final->b_id,
            'status' => MatchStatus::Scheduled->value,
            'counts_in_standings' => true,
        ])->saveQuietly();

        $this->autoResolve($reset);
    }

    /**
     * وقتی هر دو سمت یک بازی معلوم‌اند و کسی منصرف شده، برد اداری برای حریف ثبت می‌شود
     * (اگر هر دو منصرف‌اند، برای سید بهتر؛ تا زنجیره به یک شرکت‌کننده‌ی واقعی برسد).
     */
    private function autoResolve(SportMatch $target): void
    {
        $target = $target->refresh();

        if ($target->a_id === null || $target->b_id === null) {
            return;
        }

        if ($target->result_status !== null || $target->status === MatchStatus::Walkover || $target->status === MatchStatus::Cancelled) {
            return;
        }

        $withdrawn = Competitor::query()
            ->whereIn('id', [$target->a_id, $target->b_id])
            ->where('status', CompetitorStatus::Withdrawn->value)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($withdrawn === []) {
            return;
        }

        $winner = count($withdrawn) === 1
            ? ($withdrawn[0] === (int) $target->a_id ? (int) $target->b_id : (int) $target->a_id)
            : $this->betterSeed($target);

        $target->forceFill([
            'status' => MatchStatus::Walkover->value,
            'winner_id' => $winner,
            'score_a' => null,
            'score_b' => null,
            'points_a' => null,
            'points_b' => null,
            'result_status' => ResultStatus::Confirmed->value,
            'entered_by' => null,
            'confirmed_by' => null,
        ])->saveQuietly();

        $this->propagate($target->refresh());
    }

    private function betterSeed(SportMatch $match): int
    {
        $best = StageEntry::query()
            ->where('stage_id', $match->stage_id)
            ->whereIn('competitor_id', [$match->a_id, $match->b_id])
            ->orderBy('draw_position')
            ->value('competitor_id');

        return (int) ($best ?? $match->a_id);
    }
}
