<?php

declare(strict_types=1);

namespace App\Services\Competitions\Engine;

use InvalidArgumentException;

/**
 * حذفی دوشکست (Step 12F) — موتور خالص: بدون DB و بدون Laravel.
 *
 * ساختار (اندازه‌ی جدول S = کوچک‌ترین توان ۲ ≥ n، k = log2 S):
 *  - جدول برنده‌ها: k دور؛ دور r دارای S/2^r بازی.
 *  - جدول بازنده‌ها: ۲(k−1) دور. برای j = 1..k−1:
 *      · دور ۲j−1 («هم‌ردیف»): j=1 بازنده‌های دور اول برنده‌ها دو‌به‌دو؛ j>1 برنده‌های دور قبلی دو‌به‌دو؛
 *      · دور ۲j («ورودی»): برنده‌ی دور قبلی بازنده‌ها در برابر بازنده‌ی دور j+1 جدول برنده‌ها؛
 *        برای j فرد ترتیب بازنده‌ها وارونه می‌شود تا در اولین ورود بازنده‌ها «بازی تکراری» پیش نیاید.
 *  - فینال بزرگ: برنده‌ی جدول برنده‌ها (سمت a) در برابر برنده‌ی جدول بازنده‌ها (سمت b)؛
 *    در صورت `grandFinalReset` یک بازی دوم «شرطی» هم ساخته می‌شود (فقط اگر سمت b در بازی اول ببرد).
 *
 * بای: سیدهای بزرگ‌تر از n وجود ندارند. بازی‌ای که فقط یک شرکت‌کننده‌ی واقعی دارد «ساخته نمی‌شود» و
 * شرکت‌کننده مستقیم به مقصد بعدی می‌رود (در جدول بازنده‌ها هم همین‌طور؛ زنجیره‌ی بای‌ها تا نزدیک‌ترین بازی واقعی
 * فشرده می‌شود). بنابراین همیشه دقیقاً ۲n−۲ بازی واقعی (+ بازی دوم شرطی) ساخته می‌شود.
 *
 * شماره‌ی بازی (`number`) ترتیب برگزاری است: هر بازی بعد از همه‌ی بازی‌هایی که ورودی‌اش را می‌سازند می‌آید.
 */
final class DoubleEliminationGenerator
{
    public const MIN_COMPETITORS = 3;

    public const MAX_COMPETITORS = 256;

    public const WINNERS = 'winners';

    public const LOSERS = 'losers';

    public const GRAND_FINAL = 'grand_final';

    /**
     * ترتیب سیدها روی جدول (سید ۱ و ۲ فقط در فینال به هم می‌رسند). مثال: seedOrder(8) = [1,8,4,5,2,7,3,6].
     *
     * @return list<int>
     */
    public static function seedOrder(int $size): array
    {
        if ($size < 2 || ($size & ($size - 1)) !== 0) {
            throw new InvalidArgumentException('Bracket size must be a power of two.');
        }

        $order = [1, 2];

        while (count($order) < $size) {
            $m = count($order) * 2;
            $next = [];
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $m + 1 - $seed;
            }
            $order = $next;
        }

        return $order;
    }

    /**
     * @param  list<int>  $competitorIds  به ترتیب سید: اندیس ۰ = سید ۱
     * @return array{size: int, winners_rounds: int, losers_rounds: int, grand_final_reset: bool, matches: list<array<string, mixed>>}
     *                                                                                                                                 هر بازی: number, bracket, round, position, a, b, a_source, b_source, next, loser_next, conditional, depth
     *                                                                                                                                 منبع: ['seed'=>s] | ['winner_of'=>n] | ['loser_of'=>n] | ['reset_of'=>n, 'side'=>'a'|'b']؛ مقصد: ['number'=>n, 'slot'=>'a'|'b']
     *
     * @throws InvalidArgumentException
     */
    public function generate(array $competitorIds, bool $grandFinalReset = true): array
    {
        $ids = array_values($competitorIds);
        $n = count($ids);

        if ($n < self::MIN_COMPETITORS || $n > self::MAX_COMPETITORS) {
            throw new InvalidArgumentException("Double elimination needs between 3 and 256 competitors, got {$n}.");
        }

        foreach ($ids as $id) {
            if (! is_int($id)) {
                throw new InvalidArgumentException('Competitor ids must be integers.');
            }
        }

        if (count(array_unique($ids)) !== $n) {
            throw new InvalidArgumentException('Competitor ids must be unique.');
        }

        $size = 1;
        while ($size < $n) {
            $size *= 2;
        }
        $k = (int) round(log($size, 2));
        $order = self::seedOrder($size);

        /** @var array<string, list<array{0: string, 1: int|string}>> $raw منبع خام هر بازی */
        $raw = [];

        for ($r = 1; $r <= $k; $r++) {
            $count = intdiv($size, 2 ** $r);
            for ($i = 1; $i <= $count; $i++) {
                $raw[self::key('W', $r, $i)] = $r === 1
                    ? [['seed', $order[2 * $i - 2]], ['seed', $order[2 * $i - 1]]]
                    : [['winner', self::key('W', $r - 1, 2 * $i - 1)], ['winner', self::key('W', $r - 1, 2 * $i)]];
            }
        }

        for ($j = 1; $j <= $k - 1; $j++) {
            $count = intdiv($size, 2 ** ($j + 1));

            for ($i = 1; $i <= $count; $i++) {
                $raw[self::key('L', 2 * $j - 1, $i)] = $j === 1
                    ? [['loser', self::key('W', 1, 2 * $i - 1)], ['loser', self::key('W', 1, 2 * $i)]]
                    : [['winner', self::key('L', 2 * $j - 2, 2 * $i - 1)], ['winner', self::key('L', 2 * $j - 2, 2 * $i)]];
            }

            for ($i = 1; $i <= $count; $i++) {
                $dropIndex = $j % 2 === 0 ? $i : $count + 1 - $i;
                $raw[self::key('L', 2 * $j, $i)] = [
                    ['winner', self::key('L', 2 * $j - 1, $i)],
                    ['loser', self::key('W', $j + 1, $dropIndex)],
                ];
            }
        }

        $finalKey = self::key('G', 1, 1);
        $raw[$finalKey] = [
            ['winner', self::key('W', $k, 1)],
            ['winner', self::key('L', 2 * ($k - 1), 1)],
        ];

        // ---- حل‌کردن بای‌ها: هر بازی play | bye | void
        /** @var array<string, array{kind: string, winner: array<int, mixed>|null, loser: array<int, mixed>|null, a: array<int, mixed>|null, b: array<int, mixed>|null}> $status */
        $status = [];

        $resolveNode = function (string $key) use (&$resolveNode, &$status, $raw, $ids, $n): array {
            if (isset($status[$key])) {
                return $status[$key];
            }

            $slots = [];
            foreach ($raw[$key] as [$type, $ref]) {
                if ($type === 'seed') {
                    $slots[] = $ref <= $n ? ['comp', $ref, $ids[$ref - 1]] : null;

                    continue;
                }

                $source = $resolveNode((string) $ref);
                $slots[] = $type === 'winner' ? $source['winner'] : $source['loser'];
            }

            [$a, $b] = $slots;

            if ($a === null && $b === null) {
                $node = ['kind' => 'void', 'winner' => null, 'loser' => null];
            } elseif ($a === null || $b === null) {
                $node = ['kind' => 'bye', 'winner' => $a ?? $b, 'loser' => null];
            } else {
                $node = ['kind' => 'play', 'winner' => ['win', $key], 'loser' => ['lose', $key]];
            }

            return $status[$key] = $node + ['a' => $a, 'b' => $b];
        };

        foreach (array_keys($raw) as $key) {
            $resolveNode($key);
        }

        $playable = array_values(array_filter(array_keys($raw), fn (string $key): bool => $status[$key]['kind'] === 'play'));

        // ---- عمق وابستگی (برای ترتیب برگزاری و زمان‌بندی)
        /** @var array<string, int> $depth */
        $depth = [];
        $depthOf = function (string $key) use (&$depthOf, &$depth, $status): int {
            if (isset($depth[$key])) {
                return $depth[$key];
            }

            $d = 1;
            foreach ([$status[$key]['a'], $status[$key]['b']] as $slot) {
                if (is_array($slot) && in_array($slot[0], ['win', 'lose'], true)) {
                    $d = max($d, 1 + $depthOf((string) $slot[1]));
                }
            }

            return $depth[$key] = $d;
        };

        foreach ($playable as $key) {
            $depthOf($key);
        }

        usort($playable, function (string $x, string $y) use ($depth): int {
            return [$depth[$x], self::bracketRank($x), self::roundOf($x), self::positionOf($x)]
                <=> [$depth[$y], self::bracketRank($y), self::roundOf($y), self::positionOf($y)];
        });

        $number = [];
        foreach ($playable as $i => $key) {
            $number[$key] = $i + 1;
        }

        $convert = function (?array $slot) use ($number): ?array {
            if ($slot === null) {
                return null;
            }

            return match ($slot[0]) {
                'comp' => ['seed' => $slot[1]],
                'win' => ['winner_of' => $number[$slot[1]]],
                default => ['loser_of' => $number[$slot[1]]],
            };
        };

        $matches = [];
        foreach ($playable as $key) {
            $node = $status[$key];

            $matches[$number[$key]] = [
                'number' => $number[$key],
                'bracket' => match ($key[0]) {
                    'W' => self::WINNERS,
                    'L' => self::LOSERS,
                    default => self::GRAND_FINAL,
                },
                'round' => self::roundOf($key),
                'position' => self::positionOf($key),
                'a' => $node['a'][0] === 'comp' ? $node['a'][2] : null,
                'b' => $node['b'][0] === 'comp' ? $node['b'][2] : null,
                'a_source' => $convert($node['a']),
                'b_source' => $convert($node['b']),
                'next' => null,
                'loser_next' => null,
                'conditional' => false,
                'depth' => $depth[$key],
            ];
        }

        foreach ($matches as $number_ => $match) {
            foreach (['a' => $match['a_source'], 'b' => $match['b_source']] as $slot => $source) {
                if (isset($source['winner_of'])) {
                    $matches[$source['winner_of']]['next'] = ['number' => $number_, 'slot' => $slot];
                } elseif (isset($source['loser_of'])) {
                    $matches[$source['loser_of']]['loser_next'] = ['number' => $number_, 'slot' => $slot];
                }
            }
        }

        if ($grandFinalReset) {
            $finalNumber = $number[$finalKey];
            $resetNumber = count($matches) + 1;

            $matches[$resetNumber] = [
                'number' => $resetNumber,
                'bracket' => self::GRAND_FINAL,
                'round' => 2,
                'position' => 1,
                'a' => null,
                'b' => null,
                'a_source' => ['reset_of' => $finalNumber, 'side' => 'a'],
                'b_source' => ['reset_of' => $finalNumber, 'side' => 'b'],
                'next' => null,
                'loser_next' => null,
                'conditional' => true,
                'depth' => $matches[$finalNumber]['depth'] + 1,
            ];
        }

        return [
            'size' => $size,
            'winners_rounds' => $k,
            'losers_rounds' => 2 * ($k - 1),
            'grand_final_reset' => $grandFinalReset,
            'matches' => array_values($matches),
        ];
    }

    private static function key(string $bracket, int $round, int $position): string
    {
        return $bracket . ':' . $round . ':' . $position;
    }

    private static function bracketRank(string $key): int
    {
        return match ($key[0]) {
            'W' => 0,
            'L' => 1,
            default => 2,
        };
    }

    private static function roundOf(string $key): int
    {
        return (int) explode(':', $key)[1];
    }

    private static function positionOf(string $key): int
    {
        return (int) explode(':', $key)[2];
    }
}
