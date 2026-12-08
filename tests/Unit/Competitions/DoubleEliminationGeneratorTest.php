<?php

use App\Services\Competitions\Engine\DoubleEliminationGenerator;

it('builds the standard seed order', function () {
    expect(DoubleEliminationGenerator::seedOrder(8))->toBe([1, 8, 4, 5, 2, 7, 3, 6]);
    expect(DoubleEliminationGenerator::seedOrder(4))->toBe([1, 4, 2, 3]);
});

it('rejects too few or duplicate competitors', function () {
    $g = new DoubleEliminationGenerator;

    expect(fn () => $g->generate([1, 2]))->toThrow(InvalidArgumentException::class);
    expect(fn () => $g->generate([1, 2, 2]))->toThrow(InvalidArgumentException::class);
});

it('creates exactly 2n-2 real matches plus one conditional reset for every size', function () {
    $g = new DoubleEliminationGenerator;

    foreach (range(3, 40) as $n) {
        $plan = $g->generate(range(101, 100 + $n));
        $real = array_filter($plan['matches'], fn ($m) => ! $m['conditional']);
        $conditional = array_filter($plan['matches'], fn ($m) => $m['conditional']);

        expect(count($real))->toBe(2 * $n - 2);
        expect(count($conditional))->toBe(1);
        expect(count($g->generate(range(1, $n), false)['matches']))->toBe(2 * $n - 2);
    }
});

it('feeds every slot exactly once and numbers feeders before their children', function () {
    $g = new DoubleEliminationGenerator;

    foreach ([3, 4, 5, 6, 7, 8, 9, 13, 16, 17, 31, 33] as $n) {
        $matches = $g->generate(range(1, $n))['matches'];
        $fed = [];

        foreach ($matches as $m) {
            foreach (['next', 'loser_next'] as $key) {
                if ($m[$key] !== null) {
                    $slot = $m[$key]['number'] . $m[$key]['slot'];
                    expect($fed)->not->toHaveKey($slot);
                    $fed[$slot] = true;
                    expect($m[$key]['number'])->toBeGreaterThan($m['number']);
                }
            }
        }

        foreach ($matches as $m) {
            if ($m['conditional']) {
                continue;
            }
            foreach (['a' => $m['a_source'], 'b' => $m['b_source']] as $slot => $source) {
                if (! isset($source['seed'])) {
                    expect($fed)->toHaveKey($m['number'] . $slot);
                }
            }
        }
    }
});

it('simulates complete tournaments: one champion and every other competitor loses exactly twice', function () {
    $g = new DoubleEliminationGenerator;
    mt_srand(42);

    foreach ([3, 5, 6, 8, 11, 16, 23] as $n) {
        $plan = $g->generate(range(1, $n));
        $slots = [];
        foreach ($plan['matches'] as $m) {
            $slots[$m['number']] = ['a' => $m['a'], 'b' => $m['b']];
        }
        $byNumber = array_column($plan['matches'], null, 'number');
        $finalNumber = collect($plan['matches'])->first(fn ($m) => $m['bracket'] === 'grand_final' && $m['round'] === 1)['number'];
        $resetNumber = collect($plan['matches'])->first(fn ($m) => $m['conditional'])['number'];

        $losses = array_fill(1, $n, 0);
        $played = [];
        $cancelled = [];

        do {
            $progress = false;
            foreach ($plan['matches'] as $m) {
                $x = $m['number'];
                if (isset($played[$x]) || isset($cancelled[$x]) || $slots[$x]['a'] === null || $slots[$x]['b'] === null) {
                    continue;
                }
                $progress = true;
                $played[$x] = true;
                [$w, $l] = mt_rand(0, 1) ? [$slots[$x]['a'], $slots[$x]['b']] : [$slots[$x]['b'], $slots[$x]['a']];
                $losses[$l]++;

                if ($m['next']) {
                    $slots[$m['next']['number']][$m['next']['slot']] = $w;
                }
                if ($m['loser_next']) {
                    $slots[$m['loser_next']['number']][$m['loser_next']['slot']] = $l;
                }
                if ($x === $finalNumber) {
                    if ($w === $slots[$x]['a']) {
                        $cancelled[$resetNumber] = true;
                    } else {
                        $slots[$resetNumber] = ['a' => $slots[$x]['a'], 'b' => $slots[$x]['b']];
                    }
                }
            }
        } while ($progress);

        expect(count($played) + count($cancelled))->toBe(count($plan['matches']));
        expect(collect($losses)->filter(fn ($v) => $v === 2)->count())->toBe($n - 1);
    }
});
