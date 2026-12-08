<?php

require_once __DIR__ . '/../../Support/CompetitionTestHelpers.php';

use App\Enums\CompetitionStatus;
use App\Enums\MatchStatus;
use App\Models\Competition;
use App\Models\SportMatch;
use App\Models\User;
use App\Services\CompetitionService;
use App\Services\MatchService;
use App\Services\RegistrationService;

/** @return array{0: User, 1: Competition} */
function de_ready(int $teams = 6): array
{
    $owner = cp_owner();
    $competition = cp_competition(tk_event($owner), $owner, 'double_knockout');
    cp_fill($competition, $owner, $teams);
    cp_draw($competition, $owner);
    app(CompetitionService::class)->markReady($competition->refresh(), $owner);

    return [$owner, $competition->refresh()];
}

function de_matches(Competition $competition)
{
    return $competition->firstStage()->matches()->orderBy('number')->get();
}

/** همه‌ی بازی‌های آماده را بازی می‌کند؛ $bWinsFinal: در بازی اول فینال سمت b ببرد. */
function de_play_all(Competition $competition, $owner, bool $bWinsFinal = false): void
{
    $service = app(MatchService::class);

    do {
        $ready = de_matches($competition)->first(fn (SportMatch $m) => $m->a_id && $m->b_id
            && $m->result_status === null && $m->status === MatchStatus::Scheduled);

        if ($ready === null) {
            break;
        }

        $bWins = $bWinsFinal && $ready->bracket === 'grand_final' && (int) $ready->round === 1;
        $service->enterResult($ready, $owner, $bWins ? ['score_a' => 0, 'score_b' => 1] : ['score_a' => 2, 'score_b' => 1], true);
    } while (true);
}

it('builds 2n-2 matches plus one conditional reset from the draw', function () {
    [, $competition] = de_ready(6);

    expect(de_matches($competition))->toHaveCount(11);
    expect(de_matches($competition)->where('bracket', 'grand_final'))->toHaveCount(2);
    expect($competition->firstStage()->config('bracket.size'))->toBe(8);
});

it('refuses double elimination with fewer than 3 competitors', function () {
    $owner = cp_owner();
    $competition = cp_competition(tk_event($owner), $owner, 'double_knockout');
    cp_fill($competition, $owner, 2);

    expect(fn () => cp_draw($competition, $owner))->toThrow(InvalidArgumentException::class);
});

it('plays a full bracket, cancels the unneeded reset and ranks everyone', function () {
    [$owner, $competition] = de_ready(6);

    de_play_all($competition, $owner);
    $competition->refresh();

    expect($competition->status)->toBe(CompetitionStatus::Finished);

    $reset = de_matches($competition)->first(fn ($m) => $m->bracket === 'grand_final' && (int) $m->round === 2);
    expect($reset->status)->toBe(MatchStatus::Cancelled);

    $ranks = $competition->competitors()->orderBy('final_rank')->pluck('final_rank')->all();
    expect($ranks[0])->toBe(1)->and($ranks[1])->toBe(2)->and($ranks[2])->toBe(3)->and($ranks[3])->toBe(4);
    expect($competition->competitors()->whereNull('final_rank')->count())->toBe(0);
});

it('plays the reset grand final when the losers-bracket champion wins the first one', function () {
    [$owner, $competition] = de_ready(5);

    de_play_all($competition, $owner, bWinsFinal: true);

    $reset = de_matches($competition)->first(fn ($m) => $m->bracket === 'grand_final' && (int) $m->round === 2);
    expect($reset->status)->toBe(MatchStatus::Finished)->and($reset->winner_id)->not->toBeNull();
    expect($competition->refresh()->status)->toBe(CompetitionStatus::Finished);
});

it('places winners and losers into the next matches when a result is confirmed', function () {
    [$owner, $competition] = de_ready(4);
    $first = de_matches($competition)->first();

    app(MatchService::class)->enterResult($first, $owner, ['score_a' => 3, 'score_b' => 0], true);

    expect(SportMatch::find($first->next_match_id)->{$first->next_slot . '_id'})->toBe($first->a_id);
    expect(SportMatch::find($first->loser_next_match_id)->{$first->loser_next_slot . '_id'})->toBe($first->b_id);
});

it('does not allow draws in a bracket', function () {
    [$owner, $competition] = de_ready(4);

    expect(fn () => app(MatchService::class)->enterResult(de_matches($competition)->first(), $owner, ['score_a' => 1, 'score_b' => 1], true))
        ->toThrow(InvalidArgumentException::class);
});

it('locks a result while the next match already has one, and releases it when that is cleared', function () {
    [$owner, $competition] = de_ready(4);
    $service = app(MatchService::class);
    [$m1, $m2] = [de_matches($competition)[0], de_matches($competition)[1]];

    $service->enterResult($m1, $owner, ['score_a' => 1, 'score_b' => 0], true);
    $service->enterResult($m2, $owner, ['score_a' => 1, 'score_b' => 0], true);

    $winnersFinal = SportMatch::find($m1->next_match_id);
    $service->enterResult($winnersFinal, $owner, ['score_a' => 2, 'score_b' => 0], true);

    expect(fn () => $service->clearResult($m1->refresh(), $owner))->toThrow(InvalidArgumentException::class);

    $service->clearResult($winnersFinal->refresh(), $owner);
    $service->clearResult($m1->refresh(), $owner);

    expect(SportMatch::find($m1->next_match_id)->{$m1->next_slot . '_id'})->toBeNull();
});

it('changes the advanced competitor when an unplayed-downstream result is corrected', function () {
    [$owner, $competition] = de_ready(4);
    $service = app(MatchService::class);
    $m1 = de_matches($competition)->first();

    $service->enterResult($m1, $owner, ['score_a' => 2, 'score_b' => 0], true);
    $service->enterResult($m1->refresh(), $owner, ['score_a' => 0, 'score_b' => 2], true);

    expect(SportMatch::find($m1->next_match_id)->{$m1->next_slot . '_id'})->toBe($m1->b_id);
    expect(SportMatch::find($m1->loser_next_match_id)->{$m1->loser_next_slot . '_id'})->toBe($m1->a_id);
});

it('awards a walkover to the opponent when a competitor withdraws', function () {
    [$owner, $competition] = de_ready(4);
    $first = de_matches($competition)->first();

    app(RegistrationService::class)->withdraw($first->a, $owner);

    $first->refresh();
    expect($first->status)->toBe(MatchStatus::Walkover)->and($first->winner_id)->toBe($first->b_id);
    expect(SportMatch::find($first->next_match_id)->{$first->next_slot . '_id'})->toBe($first->b_id);
});
