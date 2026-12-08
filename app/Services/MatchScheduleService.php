<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\MatchStatus;
use App\Models\Competition;
use App\Models\SportMatch;
use App\Models\User;
use App\Services\Competitions\Engine\CourtScheduler;
use App\Support\LogsActivity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Step 12F — زمان‌بندی خودکار زمین/ساعت برای همه‌ی بازی‌های بی‌نتیجه‌ی یک ورزش (لیگ و حذفی).
 *
 * قواعد: روی `CourtScheduler` سوار است. بازی‌های دارای زمان از قبل، «اشغال» حساب می‌شوند مگر `reschedule=true`؛
 * زمین‌های دیگر ورزش‌های همین رویداد هم اشغال حساب می‌شوند. مرحله‌ی بعدی بعد از پایان مرحله‌ی قبلی شروع می‌شود.
 * `preview` چیزی ذخیره نمی‌کند؛ `apply` فقط `scheduled_at` و `court` را می‌نویسد (نه نتیجه).
 */
class MatchScheduleService
{
    use LogsActivity;

    public const MAX_COURTS = 20;

    public function __construct(
        private CompetitionService $competitions,
        private CourtScheduler $scheduler,
    ) {}

    /**
     * @param  array<string, mixed>  $input  courts, start_date (Y-m-d), day_start, day_end, match_minutes, rest_minutes, friday_off, reschedule
     * @return array{assignments: list<array{match: SportMatch, start: CarbonImmutable, end: CarbonImmutable, court: string}>, unscheduled: list<array{match: SportMatch, reason: string}>, finish: CarbonImmutable|null, days: int}
     *
     * @throws InvalidArgumentException
     */
    public function preview(Competition $competition, array $input): array
    {
        $this->competitions->assertWritable($competition);

        return $this->plan($competition, $this->options($input, $competition));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{scheduled: int, unscheduled: int, finish: CarbonImmutable|null, days: int}
     *
     * @throws InvalidArgumentException
     */
    public function apply(Competition $competition, User $actor, array $input): array
    {
        $this->competitions->assertWritable($competition);

        $options = $this->options($input, $competition);
        $plan = $this->plan($competition, $options);

        if ($plan['assignments'] === []) {
            throw new InvalidArgumentException(__('bracket.errors.nothing_to_schedule'));
        }

        DB::transaction(function () use ($plan, $competition, $options): void {
            foreach ($plan['assignments'] as $row) {
                SportMatch::query()->whereKey($row['match']->id)->update([
                    'scheduled_at' => $row['start'],
                    'court' => $row['court'],
                    'status' => $row['match']->status === MatchStatus::Postponed
                        ? MatchStatus::Scheduled->value
                        : $row['match']->status->value,
                ]);
            }

            foreach ($competition->stages()->whereHas('matches')->get() as $stage) {
                $stage->update(['config' => array_merge($stage->config ?? [], ['schedule' => $options['saved']])]);
            }
        });

        self::logActivity('competition.auto_scheduled', $competition, $competition->event_id, [
            'scheduled' => count($plan['assignments']),
            'unscheduled' => count($plan['unscheduled']),
        ]);

        return [
            'scheduled' => count($plan['assignments']),
            'unscheduled' => count($plan['unscheduled']),
            'finish' => $plan['finish'],
            'days' => $plan['days'],
        ];
    }

    // ---------------------------------------------------------------- internals

    /**
     * @param  array<string, mixed>  $options
     * @return array{assignments: list<array{match: SportMatch, start: CarbonImmutable, end: CarbonImmutable, court: string}>, unscheduled: list<array{match: SportMatch, reason: string}>, finish: CarbonImmutable|null, days: int}
     */
    private function plan(Competition $competition, array $options): array
    {
        $tz = (string) config('app.timezone');
        $duration = $options['match_minutes'] * 60;

        $stages = $competition->stages()->get();
        $stageIds = $stages->pluck('id');

        /** @var Collection<int, SportMatch> $all */
        $all = SportMatch::query()->whereIn('stage_id', $stageIds)->orderBy('stage_id')->orderBy('number')->orderBy('id')->get();
        $byId = $all->keyBy('id');

        $schedulable = fn (SportMatch $m): bool => in_array($m->status, [MatchStatus::Scheduled, MatchStatus::Postponed], true)
            && $m->result_status === null
            && ($options['reschedule'] || $m->scheduled_at === null);

        $todoIds = $all->filter($schedulable)->pluck('id')->all();

        $busyCourts = [];
        $busyPeople = [];

        $others = SportMatch::query()
            ->whereNotNull('scheduled_at')
            ->whereNotNull('court')
            ->where('status', '!=', MatchStatus::Cancelled->value)
            ->whereHas('stage.competition', fn ($q) => $q->where('event_id', $competition->event_id)->where('competitions.id', '!=', $competition->id))
            ->get(['id', 'scheduled_at', 'court']);

        foreach ($others as $m) {
            $busyCourts[$m->court][] = [$m->scheduled_at->getTimestamp(), $m->scheduled_at->getTimestamp() + $duration];
        }

        $fixedEnd = [];
        foreach ($all as $m) {
            if (in_array($m->id, $todoIds, true) || $m->scheduled_at === null || $m->status === MatchStatus::Cancelled) {
                continue;
            }

            $from = $m->scheduled_at->getTimestamp();
            $fixedEnd[$m->id] = $from + $duration;

            if ($m->court !== null) {
                $busyCourts[$m->court][] = [$from, $from + $duration];
            }
            foreach (array_filter([$m->a_id, $m->b_id]) as $person) {
                $busyPeople[(int) $person][] = [$from, $from + $duration];
            }
        }

        $assignments = [];
        $unscheduled = [];
        $cursor = $options['start'];
        $finish = null;
        $rest = $options['rest_minutes'] * 60;

        foreach ($stages as $stage) {
            $stageMatches = $all->where('stage_id', $stage->id);
            $isLeague = $stage->format->value === 'round_robin';
            $idByNumber = $isLeague ? [] : $stageMatches->pluck('id', 'number')->all();

            $engine = [];
            foreach ($stageMatches->filter($schedulable) as $m) {
                $after = [];
                foreach ([$m->a_source, $m->b_source] as $source) {
                    foreach (['winner_of', 'loser_of', 'reset_of'] as $key) {
                        if (is_array($source) && isset($source[$key], $idByNumber[$source[$key]])) {
                            $after[] = (int) $idByNumber[$source[$key]];
                        }
                    }
                }

                $engine[] = [
                    'id' => (int) $m->id,
                    'participants' => array_values(array_map('intval', array_filter([$m->a_id, $m->b_id]))),
                    'after' => array_values(array_unique($after)),
                    'priority' => $isLeague ? (int) $m->round : (int) $m->number,
                ];
            }

            if ($engine === []) {
                continue;
            }

            $result = $this->scheduler->schedule($engine, [
                'start' => $cursor,
                'courts' => $options['courts'],
                'match_minutes' => $options['match_minutes'],
                'rest_minutes' => $options['rest_minutes'],
                'day_start' => $options['day_start'],
                'day_end' => $options['day_end'],
                'step_minutes' => $options['step_minutes'],
                'max_days' => $options['max_days'],
                'off_weekdays' => $options['off_weekdays'],
                'busy_courts' => $busyCourts,
                'busy_participants' => $busyPeople,
                'fixed_end' => $fixedEnd,
            ]);

            foreach ($result['assignments'] as $a) {
                $match = $byId[$a['id']];
                $assignments[] = [
                    'match' => $match,
                    'start' => CarbonImmutable::createFromTimestamp($a['start'], $tz),
                    'end' => CarbonImmutable::createFromTimestamp($a['end'], $tz),
                    'court' => $a['court'],
                ];

                $busyCourts[$a['court']][] = [$a['start'], $a['end']];
                $fixedEnd[$a['id']] = $a['end'];
                foreach ($engine as $e) {
                    if ($e['id'] === $a['id']) {
                        foreach ($e['participants'] as $person) {
                            $busyPeople[$person][] = [$a['start'], $a['end']];
                        }
                    }
                }
            }

            foreach ($result['unscheduled'] as $u) {
                $unscheduled[] = ['match' => $byId[$u['id']], 'reason' => $u['reason']];
            }

            if ($result['finish'] !== null) {
                $finish = max($finish ?? 0, $result['finish']);
                $cursor = CarbonImmutable::createFromTimestamp($result['finish'] + $rest, $tz);
            }
        }

        usort($assignments, fn (array $x, array $y): int => $x['start']->getTimestamp() <=> $y['start']->getTimestamp());

        return [
            'assignments' => $assignments,
            'unscheduled' => $unscheduled,
            'finish' => $finish !== null ? CarbonImmutable::createFromTimestamp($finish, $tz) : null,
            'days' => count(array_unique(array_map(fn (array $r): string => $r['start']->format('Y-m-d'), $assignments))),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function options(array $input, Competition $competition): array
    {
        $courts = preg_split('/[\r\n,،;]+/u', is_array($input['courts'] ?? null) ? implode("\n", $input['courts']) : (string) ($input['courts'] ?? '')) ?: [];
        $courts = array_values(array_unique(array_filter(array_map('trim', $courts), fn (string $c): bool => $c !== '')));

        if ($courts === [] || count($courts) > self::MAX_COURTS || array_filter($courts, fn (string $c): bool => mb_strlen($c) > 60) !== []) {
            throw new InvalidArgumentException(__('bracket.errors.courts_invalid', ['max' => self::MAX_COURTS]));
        }

        $date = (string) ($input['start_date'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
            throw new InvalidArgumentException(__('bracket.errors.date_invalid'));
        }

        $dayStart = (string) ($input['day_start'] ?? '09:00');
        $dayEnd = (string) ($input['day_end'] ?? '21:00');
        foreach ([$dayStart, $dayEnd] as $clock) {
            if (! preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $clock)) {
                throw new InvalidArgumentException(__('bracket.errors.time_invalid'));
            }
        }

        $stageMinutes = $competition->firstStage()?->config('match_minutes');
        $matchMinutes = $this->int($input['match_minutes'] ?? ($stageMinutes ?? config('competitions.match_minutes', 60)), 10, 480);
        $restMinutes = $this->int($input['rest_minutes'] ?? 15, 0, 720);

        $toMinutes = fn (string $c): int => (int) substr($c, 0, strpos($c, ':')) * 60 + (int) substr($c, strpos($c, ':') + 1);
        if ($toMinutes($dayEnd) - $toMinutes($dayStart) < $matchMinutes) {
            throw new InvalidArgumentException(__('bracket.errors.window_invalid'));
        }

        $fridayOff = (bool) ($input['friday_off'] ?? false);
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', $date . ' ' . $dayStart, (string) config('app.timezone'));

        return [
            'courts' => $courts,
            'start' => $start,
            'day_start' => $dayStart,
            'day_end' => $dayEnd,
            'match_minutes' => $matchMinutes,
            'rest_minutes' => $restMinutes,
            'step_minutes' => (int) config('competitions.schedule.step_minutes', 15),
            'max_days' => (int) config('competitions.schedule.max_days', 60),
            'off_weekdays' => $fridayOff ? [5] : [],
            'reschedule' => (bool) ($input['reschedule'] ?? false),
            'saved' => [
                'courts' => implode("\n", $courts),
                'start_date' => $date,
                'day_start' => $dayStart,
                'day_end' => $dayEnd,
                'match_minutes' => $matchMinutes,
                'rest_minutes' => $restMinutes,
                'friday_off' => $fridayOff,
            ],
        ];
    }

    private function int(mixed $value, int $min, int $max): int
    {
        if (! is_numeric($value) || (int) $value < $min || (int) $value > $max) {
            throw new InvalidArgumentException(__('bracket.errors.minutes_invalid', ['min' => $min, 'max' => $max]));
        }

        return (int) $value;
    }
}
