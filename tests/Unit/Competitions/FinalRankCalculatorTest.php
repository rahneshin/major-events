<?php

use App\Services\Competitions\Engine\FinalRankCalculator;

function fr_match(int $n, string $bracket, int $round, int $a, int $b, ?int $winner, bool $cancelled = false): array
{
    return ['number' => $n, 'bracket' => $bracket, 'round' => $round, 'a' => $a, 'b' => $b, 'winner' => $winner, 'cancelled' => $cancelled];
}

it('ranks a double elimination bracket by elimination round with shared ranks', function () {
    $matches = [
        fr_match(1, 'losers', 1, 5, 6, 5),   // 6 حذف در دور ۱
        fr_match(2, 'losers', 1, 7, 8, 7),   // 8 حذف در دور ۱
        fr_match(3, 'losers', 2, 5, 4, 4),   // 5 حذف در دور ۲
        fr_match(4, 'losers', 2, 7, 3, 3),   // 7 حذف در دور ۲
        fr_match(5, 'losers', 3, 4, 3, 4),   // 3 حذف
        fr_match(6, 'losers', 4, 4, 2, 2),   // 4 حذف (بازنده‌ی فینال بازنده‌ها)
        fr_match(7, 'grand_final', 1, 1, 2, 1),
        fr_match(8, 'grand_final', 2, 1, 2, null, true),
    ];

    $ranks = (new FinalRankCalculator)->doubleElimination($matches);

    expect($ranks[1])->toBe(['rank' => 1, 'tied' => false]);
    expect($ranks[2])->toBe(['rank' => 2, 'tied' => false]);
    expect($ranks[4])->toBe(['rank' => 3, 'tied' => false]);
    expect($ranks[3])->toBe(['rank' => 4, 'tied' => false]);
    expect($ranks[5])->toBe(['rank' => 5, 'tied' => true]);
    expect($ranks[7])->toBe(['rank' => 5, 'tied' => true]);
    expect($ranks[6]['rank'])->toBe(7);
    expect($ranks[8]['rank'])->toBe(7);
});

it('uses the reset grand final when it was played and returns null until decided', function () {
    $base = [
        fr_match(1, 'losers', 1, 3, 4, 3),
        fr_match(2, 'grand_final', 1, 1, 2, 2),
    ];

    expect((new FinalRankCalculator)->doubleElimination([...$base, fr_match(3, 'grand_final', 2, 1, 2, null)]))->toBeNull();

    $ranks = (new FinalRankCalculator)->doubleElimination([...$base, fr_match(3, 'grand_final', 2, 1, 2, 1)]);
    expect($ranks[1]['rank'])->toBe(1);
    expect($ranks[2]['rank'])->toBe(2);
});

it('merges stage ranks: later stage first, earlier-eliminated after, ties kept', function () {
    $merged = (new FinalRankCalculator)->mergeStages([
        ['participants' => [1, 2, 3, 4, 5, 6], 'ranks' => [1 => 1, 2 => 1, 3 => 2, 4 => 2, 5 => 3, 6 => 3]],
        ['participants' => [1, 2, 3, 4], 'ranks' => [2 => 1, 1 => 2, 4 => 3, 3 => 4]],
    ]);

    expect($merged[2])->toBe(['rank' => 1, 'tied' => false]);
    expect($merged[1]['rank'])->toBe(2);
    expect($merged[4]['rank'])->toBe(3);
    expect($merged[3]['rank'])->toBe(4);
    expect($merged[5])->toBe(['rank' => 5, 'tied' => true]);
    expect($merged[6])->toBe(['rank' => 5, 'tied' => true]);
});
