<?php

use App\Services\Competitions\Engine\CourtScheduler;

function cs_opts(array $extra = []): array
{
    return $extra + [
        'start' => new DateTimeImmutable('2026-12-05 09:00', new DateTimeZone('Asia/Tehran')),
        'courts' => ['A', 'B'],
        'match_minutes' => 60,
        'rest_minutes' => 30,
        'day_start' => '09:00',
        'day_end' => '12:00',
        'step_minutes' => 15,
    ];
}

it('never overlaps a court or a participant and respects dependencies', function () {
    $matches = [
        ['id' => 1, 'participants' => [1, 2], 'after' => [], 'priority' => 1],
        ['id' => 2, 'participants' => [3, 4], 'after' => [], 'priority' => 1],
        ['id' => 3, 'participants' => [1, 3], 'after' => [], 'priority' => 2],
        ['id' => 4, 'participants' => [], 'after' => [1, 2], 'priority' => 3],
    ];

    $result = (new CourtScheduler)->schedule($matches, cs_opts());
    $by = array_column($result['assignments'], null, 'id');

    expect($result['unscheduled'])->toBe([]);
    expect($by[1]['start'])->toBe($by[2]['start']);
    expect($by[1]['court'])->not->toBe($by[2]['court']);
    // شرکت‌کننده‌ی ۱ و ۳ بعد از بازی اول باید ۳۰ دقیقه استراحت کنند
    expect($by[3]['start'])->toBeGreaterThanOrEqual($by[1]['end'] + 30 * 60);
    expect($by[4]['start'])->toBeGreaterThanOrEqual(max($by[1]['end'], $by[2]['end']) + 30 * 60);
});

it('rolls over to the next day and skips off weekdays', function () {
    // ۲۰۲۶-۱۲-۰۴ جمعه است (ISO 5)
    $matches = array_map(fn ($i) => ['id' => $i, 'participants' => [], 'after' => [], 'priority' => $i], range(1, 7));

    $result = (new CourtScheduler)->schedule($matches, cs_opts([
        'start' => new DateTimeImmutable('2026-12-04 09:00', new DateTimeZone('Asia/Tehran')),
        'courts' => ['A'],
        'rest_minutes' => 0,
        'off_weekdays' => [5],
    ]));

    $days = array_unique(array_map(fn ($a) => date('Y-m-d', $a['start']), $result['assignments']));
    expect($result['unscheduled'])->toBe([]);
    expect($days)->not->toContain('2026-12-04');
    expect(count($days))->toBeGreaterThanOrEqual(2);
});

it('reports matches that do not fit the horizon and their dependants', function () {
    $matches = [
        ['id' => 1, 'participants' => [], 'after' => [], 'priority' => 1],
        ['id' => 2, 'participants' => [], 'after' => [1], 'priority' => 2],
    ];

    $result = (new CourtScheduler)->schedule($matches, cs_opts(['courts' => ['A'], 'max_days' => 1, 'day_end' => '10:00', 'rest_minutes' => 0]));

    expect(array_column($result['assignments'], 'id'))->toBe([1]);
    expect($result['unscheduled'][0])->toBe(['id' => 2, 'reason' => 'horizon']);
});

it('is deterministic and honours busy courts', function () {
    $matches = [['id' => 1, 'participants' => [], 'after' => [], 'priority' => 1]];
    $start = cs_opts()['start']->getTimestamp();

    $a = (new CourtScheduler)->schedule($matches, cs_opts(['busy_courts' => ['A' => [[$start, $start + 3600]]]]));
    $b = (new CourtScheduler)->schedule($matches, cs_opts(['busy_courts' => ['A' => [[$start, $start + 3600]]]]));

    expect($a)->toBe($b);
    expect($a['assignments'][0]['court'])->toBe('B');
    expect($a['assignments'][0]['start'])->toBe($start);
});

it('validates its options', function () {
    expect(fn () => (new CourtScheduler)->schedule([], cs_opts(['courts' => []])))->toThrow(InvalidArgumentException::class);
    expect(fn () => (new CourtScheduler)->schedule([], cs_opts(['day_end' => '09:30'])))->toThrow(InvalidArgumentException::class);
});
