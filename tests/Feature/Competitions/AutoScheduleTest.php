<?php

require_once __DIR__ . '/../../Support/CompetitionTestHelpers.php';

use App\Livewire\Competitions\AutoSchedulePanel;
use App\Livewire\Competitions\BracketBoard;
use App\Models\SportMatch;
use App\Services\CompetitionService;
use App\Services\MatchScheduleService;
use Livewire\Livewire;

function as_input(array $extra = []): array
{
    return $extra + [
        'courts' => "زمین ۱\nزمین ۲",
        'start_date' => '2026-12-05',
        'day_start' => '09:00',
        'day_end' => '13:00',
        'match_minutes' => 60,
        'rest_minutes' => 15,
        'friday_off' => false,
    ];
}

function as_league(int $teams = 4): array
{
    $owner = cp_owner();
    $competition = cp_competition(tk_event($owner), $owner);
    cp_fill($competition, $owner, $teams);
    cp_draw($competition, $owner);
    app(CompetitionService::class)->markReady($competition->refresh(), $owner);

    return [$owner, $competition->refresh()];
}

it('previews without saving and applies a conflict-free schedule', function () {
    [$owner, $competition] = as_league(4);
    $service = app(MatchScheduleService::class);

    $plan = $service->preview($competition, as_input());
    expect($plan['assignments'])->toHaveCount(6)->and($plan['unscheduled'])->toBe([]);
    expect(SportMatch::query()->whereNotNull('scheduled_at')->count())->toBe(0);

    $service->apply($competition, $owner, as_input());

    $rows = $competition->firstStage()->matches()->get();
    expect($rows->whereNull('scheduled_at'))->toHaveCount(0);

    foreach ($rows->groupBy('court') as $court => $onCourt) {
        $sorted = $onCourt->sortBy('scheduled_at')->values();
        foreach ($sorted as $i => $m) {
            if ($i > 0) {
                expect($m->scheduled_at->getTimestamp())->toBeGreaterThanOrEqual($sorted[$i - 1]->scheduled_at->getTimestamp() + 3600);
            }
        }
    }

    // هیچ تیمی دو بازی هم‌زمان ندارد
    foreach ($rows as $m) {
        $clash = $rows->first(fn ($o) => $o->id !== $m->id
            && in_array($m->a_id, [$o->a_id, $o->b_id], true)
            && abs($o->scheduled_at->getTimestamp() - $m->scheduled_at->getTimestamp()) < 3600);
        expect($clash)->toBeNull();
    }
});

it('keeps already scheduled matches unless reschedule is requested', function () {
    [$owner, $competition] = as_league(4);
    $service = app(MatchScheduleService::class);
    $service->apply($competition, $owner, as_input());

    expect(fn () => $service->apply($competition, $owner, as_input()))->toThrow(InvalidArgumentException::class);

    $result = $service->apply($competition, $owner, as_input(['reschedule' => true, 'start_date' => '2026-12-06']));
    expect($result['scheduled'])->toBe(6);
});

it('schedules bracket matches after the ones that feed them', function () {
    $owner = cp_owner();
    $competition = cp_competition(tk_event($owner), $owner, 'double_knockout');
    cp_fill($competition, $owner, 5);
    cp_draw($competition, $owner);

    app(MatchScheduleService::class)->apply($competition->refresh(), $owner, as_input());

    $matches = $competition->firstStage()->matches()->get()->keyBy('number');
    foreach ($matches as $m) {
        foreach ([$m->a_source, $m->b_source] as $source) {
            foreach (['winner_of', 'loser_of', 'reset_of'] as $key) {
                if (isset($source[$key])) {
                    expect($m->scheduled_at->getTimestamp())->toBeGreaterThan($matches[$source[$key]]->scheduled_at->getTimestamp());
                }
            }
        }
    }
});

it('rejects invalid scheduling input', function () {
    [, $competition] = as_league(4);
    $service = app(MatchScheduleService::class);

    expect(fn () => $service->preview($competition, as_input(['courts' => '  '])))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->preview($competition, as_input(['start_date' => '2026-13-40'])))->toThrow(InvalidArgumentException::class);
    expect(fn () => $service->preview($competition, as_input(['day_end' => '09:30'])))->toThrow(InvalidArgumentException::class);
});

it('shows the bracket board to members and the auto-schedule panel only to managers', function () {
    [$owner, $competition] = as_league(4);
    $outsider = cp_owner();

    Livewire::actingAs($owner)->test(BracketBoard::class, ['competition' => $competition])->assertOk();
    Livewire::actingAs($owner)->test(AutoSchedulePanel::class, ['competition' => $competition])
        ->set('courts', 'زمین ۱')->set('startDate', '2026-12-05')
        ->call('previewPlan')->assertSet('error', null)
        ->call('apply')->assertSet('error', null);

    Livewire::actingAs($outsider)->test(BracketBoard::class, ['competition' => $competition])->assertForbidden();
    Livewire::actingAs($outsider)->test(AutoSchedulePanel::class, ['competition' => $competition])->assertForbidden();
});
