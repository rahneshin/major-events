<?php

require_once __DIR__ . '/../../Support/AiTestHelpers.php';

use App\Enums\EventRole;
use App\Livewire\Events\EventAiPlanner;
use App\Livewire\Events\EventShow;
use App\Models\AiPlan;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true, 'ai.run_inline' => true, 'ai.retry_delay_ms' => 0]);
});

it('forbids the planner tab to members and individual accounts', function () {
    [, $event] = ai_event();
    $member = User::factory()->organizational()->create();
    tk_join($event, $member, EventRole::Member);
    $individual = User::factory()->individual()->create();

    Livewire::actingAs($member)->test(EventAiPlanner::class, ['event' => $event])->assertForbidden();
    Livewire::actingAs($individual)->test(EventAiPlanner::class, ['event' => $event])->assertForbidden();
});

it('shows the tab in the event hub only to those who may use it', function () {
    [$owner, $event] = ai_event();
    $member = User::factory()->organizational()->create();
    tk_join($event, $member, EventRole::Member);

    Livewire::actingAs($owner)->test(EventShow::class, ['event' => $event])->assertSee(__('ai.tab'));
    Livewire::actingAs($member)->test(EventShow::class, ['event' => $event])->assertDontSee(__('ai.tab'));
});

it('preselects modules by the main goal and warns about the test driver', function () {
    ai_fake();
    [$owner, $event] = ai_event();

    Livewire::actingAs($owner)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->assertSet('modules', ['strategy', 'marketing', 'operations', 'evaluation'])
        ->assertSee(__('ai.title'))
        ->assertSee(__('ai.no_sources_hint'));
});

it('shows follow-up questions for missing information instead of generating', function () {
    $fake = ai_fake();
    $owner = User::factory()->organizational()->create();
    $event = tk_event($owner);

    Livewire::actingAs($owner)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->set('modules', ['strategy'])
        ->call('start')
        ->assertSee(__('ai.gap.sport_type'))
        ->assertSee(__('ai.gaps_title'));

    expect($fake->requests)->toBeEmpty()->and(AiPlan::query()->count())->toBe(0);
});

it('generates a plan and renders the recommendations read-only with status badges', function () {
    ai_fake();
    [$owner, $event] = ai_event();

    Livewire::actingAs($owner)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->set('modules', ['strategy'])
        ->call('start')
        ->assertSee('پیشنهاد آزمایشی strategy')
        ->assertSee(__('ai.evidence.design_suggestion'))
        ->assertSee(__('ai.status.completed'))
        ->assertSee(__('ai.review.footer_hint'));

    expect(AiPlan::query()->where('event_id', $event->id)->count())->toBe(1);
});

it('shows a friendly error instead of crashing when the monthly limit is reached', function () {
    ai_fake();
    config(['plans.organizational.limits.knowledge_ai_requests_per_month' => 0]);
    [$owner, $event] = ai_event();

    Livewire::actingAs($owner)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->set('modules', ['strategy'])
        ->call('start')
        ->assertSet('error', fn ($error) => filled($error));

    expect(AiPlan::query()->count())->toBe(0);
});

it('does not let one event select another event\'s plan', function () {
    ai_fake();
    [$owner, $event] = ai_event();
    [, $other] = ai_event($owner);
    $foreign = app(\App\Services\Ai\AiPlanService::class)->request($other, $owner, ['strategy']);

    Livewire::actingAs($owner)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->call('selectPlan', $foreign->uuid)
        ->assertSet('selectedUuid', null);
});
