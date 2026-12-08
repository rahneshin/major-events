<?php

declare(strict_types=1);

namespace App\Livewire\Competitions;

use App\Models\Competition;
use App\Services\MatchScheduleService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Component;

/**
 * Step 12F — زمان‌بندی خودکار زمین/ساعت (پیش‌نمایش، سپس اعمال). فقط manage.
 */
class AutoSchedulePanel extends Component
{
    public Competition $competition;

    public string $courts = '';

    public string $startDate = '';

    public string $dayStart = '09:00';

    public string $dayEnd = '21:00';

    public string $matchMinutes = '60';

    public string $restMinutes = '15';

    public bool $fridayOff = true;

    public bool $reschedule = false;

    public ?string $notice = null;

    public ?string $error = null;

    /** @var array{count: int, unscheduled: int, days: int, finish: string|null, rows: list<array{number: int, a: string, b: string, at: string, court: string}>}|null */
    public ?array $preview = null;

    public function mount(Competition $competition): void
    {
        $this->authorize('manage', $competition);
        $this->competition = $competition;

        $saved = (array) ($competition->firstStage()?->config('schedule') ?? []);
        $this->courts = (string) ($saved['courts'] ?? '');
        $this->startDate = (string) ($saved['start_date'] ?? '');
        $this->dayStart = (string) ($saved['day_start'] ?? $this->dayStart);
        $this->dayEnd = (string) ($saved['day_end'] ?? $this->dayEnd);
        $this->matchMinutes = (string) ($saved['match_minutes'] ?? config('competitions.match_minutes', 60));
        $this->restMinutes = (string) ($saved['rest_minutes'] ?? $this->restMinutes);
        $this->fridayOff = (bool) ($saved['friday_off'] ?? true);
    }

    public function previewPlan(MatchScheduleService $service): void
    {
        $this->authorize('manage', $this->competition);
        $this->notice = $this->error = $this->preview = null;

        try {
            $plan = $service->preview($this->competition, $this->input());
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->preview = [
            'count' => count($plan['assignments']),
            'unscheduled' => count($plan['unscheduled']),
            'days' => $plan['days'],
            'finish' => $plan['finish']
                ? fa_num(fa_date(Carbon::instance($plan['finish']), 'Y/m/d')) . ' ' . fa_num($plan['finish']->format('H:i'))
                : null,
            'rows' => array_map(fn (array $r): array => [
                'number' => (int) $r['match']->number,
                'a' => (string) ($r['match']->a?->name ?? '—'),
                'b' => (string) ($r['match']->b?->name ?? '—'),
                'at' => fa_num(fa_date(Carbon::instance($r['start']), 'Y/m/d')) . ' ' . fa_num($r['start']->format('H:i')),                'court' => $r['court'],
            ], array_slice($plan['assignments'], 0, 40)),
        ];
    }

    public function apply(MatchScheduleService $service): void
    {
        $this->authorize('manage', $this->competition);
        $this->notice = $this->error = $this->preview = null;

        try {
            $result = $service->apply($this->competition, auth()->user(), $this->input());
            $this->notice = __('bracket.ui.applied', ['count' => fa_num($result['scheduled'])]);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function render(): View
    {
        return view('livewire.competitions.auto-schedule-panel');
    }

    /**
     * @return array<string, mixed>
     */
    private function input(): array
    {
        return [
            'courts' => $this->courts,
            'start_date' => $this->startDate,
            'day_start' => $this->dayStart,
            'day_end' => $this->dayEnd,
            'match_minutes' => $this->matchMinutes,
            'rest_minutes' => $this->restMinutes,
            'friday_off' => $this->fridayOff,
            'reschedule' => $this->reschedule,
        ];
    }
}
