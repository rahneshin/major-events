<?php

declare(strict_types=1);

namespace App\Services\Competitions\Engine;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * زمان‌بندی خودکار زمین/ساعت (Step 12F) — موتور خالص، قطعی، بدون DB.
 *
 * هر بازی به «زودترین» (روز، ساعت، زمین) می‌رسد به‌طوری که:
 *  - داخل پنجره‌ی روزانه (day_start..day_end) و روی شبکه‌ی `step_minutes` باشد و از انتهای پنجره بیرون نزند؛
 *  - هیچ زمینی هم‌زمان دو بازی نداشته باشد؛
 *  - هر شرکت‌کننده‌ی «شناخته‌شده» بین دو بازی‌اش حداقل `rest_minutes` استراحت داشته باشد؛
 *  - هر بازی بعد از پایان همه‌ی پیش‌نیازهایش (برنده/بازنده‌ی بازی‌های قبلی در جدول حذفی) + استراحت شروع شود؛
 *  - روزهای تعطیل هفته (`off_weekdays`، شماره‌ی ISO: دوشنبه=۱ … یکشنبه=۷؛ جمعه=۵) رد شود.
 * ترتیب پردازش: وابستگی‌ها (Kahn) و سپس `priority` و ترتیب ورودی؛ همین ورودی ← همین خروجی.
 */
final class CourtScheduler
{
    public const MAX_ITERATIONS = 20000;

    /**
     * @param  list<array{id: int, participants: list<int>, after: list<int>, priority: int}>  $matches
     * @param  array{
     *     start: DateTimeImmutable, courts: list<string>, match_minutes: int, rest_minutes?: int,
     *     day_start?: string, day_end?: string, step_minutes?: int, max_days?: int, off_weekdays?: list<int>,
     *     busy_courts?: array<string, list<array{0: int, 1: int}>>,
     *     busy_participants?: array<int, list<array{0: int, 1: int}>>,
     *     fixed_end?: array<int, int>
     * }  $options  `busy_*` بازه‌های [شروع، پایان] به timestamp؛ `fixed_end` پایان پیش‌نیازهای بیرون از این دسته
     * @return array{assignments: list<array{id: int, start: int, end: int, court: string}>, unscheduled: list<array{id: int, reason: string}>, finish: int|null}
     *
     * @throws InvalidArgumentException
     */
    public function schedule(array $matches, array $options): array
    {
        $o = $this->normalize($options);

        $duration = $o['match_minutes'] * 60;
        $rest = $o['rest_minutes'] * 60;

        /** @var array<string, list<array{0: int, 1: int}>> $busyCourts */
        $busyCourts = $o['busy_courts'];
        /** @var array<int, list<array{0: int, 1: int}>> $busyPeople */
        $busyPeople = $o['busy_participants'];

        $byId = [];
        $position = [];
        foreach (array_values($matches) as $i => $match) {
            $byId[$match['id']] = $match;
            $position[$match['id']] = $i;
        }

        // ---- ترتیب پردازش (Kahn با اولویت)
        $pending = [];
        $children = [];
        foreach ($byId as $id => $match) {
            $pending[$id] = 0;
            foreach (array_unique($match['after']) as $dep) {
                if ($dep !== $id && isset($byId[$dep])) {
                    $pending[$id]++;
                    $children[$dep][] = $id;
                }
            }
        }

        $order = [];
        $queue = array_keys(array_filter($pending, fn (int $count): bool => $count === 0));

        while ($queue !== []) {
            usort($queue, fn (int $x, int $y): int => [$byId[$x]['priority'], $position[$x]] <=> [$byId[$y]['priority'], $position[$y]]);
            $id = array_shift($queue);
            $order[] = $id;

            foreach ($children[$id] ?? [] as $child) {
                if (--$pending[$child] === 0) {
                    $queue[] = $child;
                }
            }
        }

        $assignments = [];
        $unscheduled = [];
        $endOf = [];
        $failed = [];
        $finish = null;

        foreach (array_diff(array_keys($byId), $order) as $id) {
            $unscheduled[] = ['id' => $id, 'reason' => 'cycle'];
            $failed[$id] = true;
        }

        foreach ($order as $id) {
            $match = $byId[$id];

            foreach ($match['after'] as $dep) {
                if (isset($failed[$dep])) {
                    $unscheduled[] = ['id' => $id, 'reason' => 'dependency'];
                    $failed[$id] = true;

                    continue 2;
                }
            }

            $t = $o['start_ts'];
            foreach ($match['after'] as $dep) {
                $end = $endOf[$dep] ?? $o['fixed_end'][$dep] ?? null;
                if ($end !== null) {
                    $t = max($t, $end + $rest);
                }
            }

            $placed = false;
            $t = $this->nextSlot($t, $duration, $o);

            for ($i = 0; $t !== null && $i < self::MAX_ITERATIONS; $i++) {
                $bump = null;
                foreach ($match['participants'] as $person) {
                    foreach ($busyPeople[$person] ?? [] as [$s, $e]) {
                        if ($t < $e + $rest && $s < $t + $duration + $rest) {
                            $bump = max($bump ?? 0, $e + $rest);
                        }
                    }
                }

                if ($bump !== null) {
                    $t = $this->nextSlot(max($bump, $t + 1), $duration, $o);

                    continue;
                }

                $court = null;
                $blockedUntil = null;
                foreach ($o['courts'] as $name) {
                    $block = null;
                    foreach ($busyCourts[$name] ?? [] as [$s, $e]) {
                        if ($t < $e && $s < $t + $duration) {
                            $block = max($block ?? 0, $e);
                        }
                    }

                    if ($block === null) {
                        $court = $name;

                        break;
                    }

                    $blockedUntil = $blockedUntil === null ? $block : min($blockedUntil, $block);
                }

                if ($court === null) {
                    $t = $this->nextSlot(max((int) $blockedUntil, $t + 1), $duration, $o);

                    continue;
                }

                $assignments[] = ['id' => $id, 'start' => $t, 'end' => $t + $duration, 'court' => $court];
                $endOf[$id] = $t + $duration;
                $busyCourts[$court][] = [$t, $t + $duration];
                foreach ($match['participants'] as $person) {
                    $busyPeople[$person][] = [$t, $t + $duration];
                }
                $finish = max($finish ?? 0, $t + $duration);
                $placed = true;

                break;
            }

            if (! $placed) {
                $unscheduled[] = ['id' => $id, 'reason' => 'horizon'];
                $failed[$id] = true;
            }
        }

        return ['assignments' => $assignments, 'unscheduled' => $unscheduled, 'finish' => $finish];
    }

    /**
     * زودترین شروع مجاز (روی شبکه، داخل پنجره، روز غیرتعطیل) که t یا بعد از آن است؛ null = خارج از افق.
     *
     * @param  array<string, mixed>  $o
     */
    private function nextSlot(int $t, int $duration, array $o): ?int
    {
        /** @var DateTimeImmutable $base */
        $base = $o['base_day'];
        /** @var DateTimeZone $tz */
        $tz = $o['tz'];

        $day = (new DateTimeImmutable('@' . $t))->setTimezone($tz)->setTime(0, 0);
        $offset = (int) $base->diff($day)->days;
        $step = $o['step_minutes'] * 60;

        for ($i = 0; $offset + $i < $o['max_days']; $i++) {
            $date = $day->modify('+' . $i . ' days');

            if (in_array((int) $date->format('N'), $o['off_weekdays'], true)) {
                continue;
            }

            $windowStart = $date->setTime($o['day_start'][0], $o['day_start'][1])->getTimestamp();
            $windowEnd = $date->setTime($o['day_end'][0], $o['day_end'][1])->getTimestamp();

            $candidate = max($t, $windowStart);
            if ($candidate > $windowStart) {
                $candidate = $windowStart + (int) ceil(($candidate - $windowStart) / $step) * $step;
            }

            if ($candidate + $duration <= $windowEnd) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function normalize(array $options): array
    {
        $start = $options['start'] ?? null;
        if (! $start instanceof DateTimeImmutable) {
            throw new InvalidArgumentException('start must be a DateTimeImmutable.');
        }

        $courts = array_values(array_unique(array_map('strval', $options['courts'] ?? [])));
        if ($courts === []) {
            throw new InvalidArgumentException('At least one court is required.');
        }

        $matchMinutes = (int) ($options['match_minutes'] ?? 0);
        $restMinutes = (int) ($options['rest_minutes'] ?? 0);
        $stepMinutes = (int) ($options['step_minutes'] ?? 15);
        $maxDays = (int) ($options['max_days'] ?? 60);

        if ($matchMinutes < 1 || $restMinutes < 0 || $stepMinutes < 1 || $maxDays < 1) {
            throw new InvalidArgumentException('Invalid scheduling durations.');
        }

        $dayStart = $this->clock((string) ($options['day_start'] ?? '09:00'));
        $dayEnd = $this->clock((string) ($options['day_end'] ?? '21:00'));
        $window = ($dayEnd[0] * 60 + $dayEnd[1]) - ($dayStart[0] * 60 + $dayStart[1]);

        if ($window < $matchMinutes) {
            throw new InvalidArgumentException('The daily window is shorter than one match.');
        }

        $tz = $start->getTimezone();

        return [
            'tz' => $tz instanceof DateTimeZone ? $tz : new DateTimeZone('UTC'),
            'base_day' => $start->setTime(0, 0),
            'start_ts' => $start->getTimestamp(),
            'courts' => $courts,
            'match_minutes' => $matchMinutes,
            'rest_minutes' => $restMinutes,
            'step_minutes' => $stepMinutes,
            'max_days' => $maxDays,
            'day_start' => $dayStart,
            'day_end' => $dayEnd,
            'off_weekdays' => array_values(array_map('intval', $options['off_weekdays'] ?? [])),
            'busy_courts' => $options['busy_courts'] ?? [],
            'busy_participants' => $options['busy_participants'] ?? [],
            'fixed_end' => $options['fixed_end'] ?? [],
        ];
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function clock(string $value): array
    {
        if (! preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $value, $m)) {
            throw new InvalidArgumentException("Invalid time [{$value}].");
        }

        return [(int) $m[1], (int) $m[2]];
    }
}
