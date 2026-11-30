<?php

declare(strict_types=1);

namespace App\Services\Competitions\Engine;

/**
 * رتبه‌ی نهایی (Step 12F) — موتور خالص.
 *
 *  - doubleElimination: از نتیجه‌ی جدول حذفی دوشکست. قهرمان = برنده‌ی بازی تعیین‌کننده‌ی فینال بزرگ؛
 *    نایب‌قهرمان = بازنده‌ی همان بازی؛ بقیه به ترتیب «دور حذف در جدول بازنده‌ها» (دیرتر حذف = رتبه‌ی بهتر)؛
 *    هم‌دورها رتبه‌ی مشترک می‌گیرند (۱، ۲، ۳، ۴، ۵، ۵، ۷، ۷، ۷، ۷، ۱۱ …) و `tied=true`.
 *  - mergeStages: رتبه‌ی نهایی ورزشِ چندمرحله‌ای. شرکت‌کننده‌های آخرین مرحله با رتبه‌ی همان مرحله؛ هر کس که
 *    زودتر حذف شده پشت سر همه‌ی مرحله‌ی بعدی و بر اساس رتبه‌اش در آخرین مرحله‌ای که بازی کرده می‌آید.
 */
final class FinalRankCalculator
{
    /**
     * @param  list<array{number: int, bracket: string, round: int, a: int|null, b: int|null, winner: int|null, cancelled: bool}>  $matches
     * @return array<int, array{rank: int, tied: bool}>|null null = جدول هنوز تمام نشده
     */
    public function doubleElimination(array $matches): ?array
    {
        $first = null;
        $reset = null;
        $everyone = [];

        foreach ($matches as $match) {
            foreach (['a', 'b'] as $side) {
                if ($match[$side] !== null) {
                    $everyone[$match[$side]] = true;
                }
            }

            if ($match['bracket'] === DoubleEliminationGenerator::GRAND_FINAL) {
                if ($match['round'] === 1) {
                    $first = $match;
                } else {
                    $reset = $match;
                }
            }
        }

        if ($first === null) {
            return null;
        }

        $decisive = match (true) {
            $reset !== null && ! $reset['cancelled'] => $reset,
            default => $first,
        };

        if ($decisive['winner'] === null || $decisive['a'] === null || $decisive['b'] === null) {
            return null;
        }

        $champion = $decisive['winner'];
        $runnerUp = $decisive['a'] === $champion ? $decisive['b'] : $decisive['a'];

        $result = [
            $champion => ['rank' => 1, 'tied' => false],
            $runnerUp => ['rank' => 2, 'tied' => false],
        ];

        /** @var array<int, int> $eliminatedIn */
        $eliminatedIn = [];
        foreach ($matches as $match) {
            if ($match['bracket'] !== DoubleEliminationGenerator::LOSERS || $match['cancelled'] || $match['winner'] === null) {
                continue;
            }

            $loser = $match['a'] === $match['winner'] ? $match['b'] : $match['a'];
            if ($loser !== null) {
                $eliminatedIn[$loser] = max($eliminatedIn[$loser] ?? 0, $match['round']);
            }
        }

        $groups = [];
        foreach (array_keys($everyone) as $id) {
            if (! isset($result[$id])) {
                $groups[$eliminatedIn[$id] ?? 0][] = $id;
            }
        }
        krsort($groups);

        $next = 3;
        foreach ($groups as $ids) {
            foreach ($ids as $id) {
                $result[$id] = ['rank' => $next, 'tied' => count($ids) > 1];
            }
            $next += count($ids);
        }

        return $result;
    }

    /**
     * @param  list<array{participants: list<int>, ranks: array<int, int>|null}>  $stages  به ترتیب مرحله (اولین مرحله اول)
     * @return array<int, array{rank: int, tied: bool}>
     */
    public function mergeStages(array $stages): array
    {
        $result = [];
        $next = 1;

        foreach (array_reverse($stages) as $stage) {
            if ($stage['ranks'] === null) {
                continue;
            }

            $groups = [];
            foreach ($stage['participants'] as $id) {
                if (! isset($result[$id]) && isset($stage['ranks'][$id])) {
                    $groups[$stage['ranks'][$id]][] = $id;
                }
            }
            ksort($groups);

            foreach ($groups as $ids) {
                foreach ($ids as $id) {
                    $result[$id] = ['rank' => $next, 'tied' => count($ids) > 1];
                }
                $next += count($ids);
            }
        }

        return $result;
    }
}
