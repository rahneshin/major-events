<?php

require_once __DIR__ . '/../../Support/AiTestHelpers.php';

use App\Enums\AiPlanStatus;
use App\Enums\EventRole;
use App\Exceptions\AiInputIncompleteException;
use App\Exceptions\AiNotAllowedException;
use App\Exceptions\LimitExceededException;
use App\Models\AiPlan;
use App\Models\User;
use App\Services\Ai\AiPlanService;
use App\Services\Ai\AiQuota;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true, 'ai.run_inline' => true, 'ai.retry_delay_ms' => 0]);
});

function ax_plan(\App\Models\Event $event, User $user, array $attributes = []): AiPlan
{
    return AiPlan::query()->create($attributes + [
        'event_id' => $event->id,
        'created_by' => $user->id,
        'status' => AiPlanStatus::Completed,
        'modules' => ['strategy'],
        'quota_consumed_at' => now(),
    ]);
}

it('allows only event managers on an organizational account', function () {
    [$owner, $event] = ai_event();
    $manager = User::factory()->organizational()->create();
    $member = User::factory()->organizational()->create();
    $viewer = User::factory()->organizational()->create();
    $individualOwner = User::factory()->individual()->create();
    $individualEvent = tk_event($individualOwner);

    tk_join($event, $manager, EventRole::EventManager);
    tk_join($event, $member, EventRole::Member);
    tk_join($event, $viewer, EventRole::Viewer);

    expect($owner->can('useAiPlanner', $event))->toBeTrue()
        ->and($manager->can('useAiPlanner', $event))->toBeTrue()
        ->and($member->can('useAiPlanner', $event))->toBeFalse()
        ->and($viewer->can('useAiPlanner', $event))->toBeFalse()
        ->and(User::factory()->organizational()->create()->can('useAiPlanner', $event))->toBeFalse()
        ->and($individualOwner->can('useAiPlanner', $individualEvent))->toBeFalse();
});

it('refuses to create a plan for someone who is not allowed', function () {
    ai_fake();
    [, $event] = ai_event();
    $member = User::factory()->organizational()->create();
    tk_join($event, $member, EventRole::Member);

    expect(fn () => app(AiPlanService::class)->request($event, $member, ['strategy']))
        ->toThrow(AiNotAllowedException::class);

    expect(AiPlan::query()->count())->toBe(0);
});

it('enforces the monthly request limit from the account plan', function () {
    ai_fake();
    config(['plans.organizational.limits.knowledge_ai_requests_per_month' => 2]);
    [$owner, $event] = ai_event();

    ax_plan($event, $owner);
    ax_plan($event, $owner);

    expect(app(AiQuota::class)->used($owner))->toBe(2)
        ->and(app(AiQuota::class)->remaining($owner))->toBe(0)
        ->and(fn () => app(AiPlanService::class)->request($event, $owner, ['strategy']))
        ->toThrow(LimitExceededException::class);
});

it('does not count last month, and reserves queued plans that have not called the model yet', function () {
    ai_fake();
    config(['plans.organizational.limits.knowledge_ai_requests_per_month' => 2]);
    [$owner, $event] = ai_event();

    ax_plan($event, $owner, ['quota_consumed_at' => now()->subMonth()->startOfMonth()->addDay()]);
    expect(app(AiQuota::class)->used($owner))->toBe(0);

    ax_plan($event, $owner, ['status' => AiPlanStatus::Pending, 'quota_consumed_at' => null]);
    expect(app(AiQuota::class)->used($owner))->toBe(1);

    ax_plan($event, $owner, ['status' => AiPlanStatus::Running, 'quota_consumed_at' => null]);

    expect(fn () => app(AiPlanService::class)->request($event, $owner, ['strategy']))
        ->toThrow(LimitExceededException::class);
});

it('never lets a user retrieve another organization\'s private sources into a prompt', function () {
    $ownerA = User::factory()->organizational()->create();
    ai_ready_source($ownerA, kn_org($ownerA, 'سازمان الف'));

    $fake = ai_fake();
    [$ownerB, $eventB] = ai_event();
    $plan = app(AiPlanService::class)->request($eventB, $ownerB, ['strategy']);

    expect($fake->requests[0]->user)->not->toContain('strategic planning')
        ->and(ai_prompt_chunk_ids($fake->requests[0]->user))->toBe([])
        ->and($plan->warnings)->toContain('strategy:no_evidence');
});

it('asks for missing information before generating anything', function () {
    $fake = ai_fake();
    $owner = User::factory()->organizational()->create();
    $event = tk_event($owner); // بدون ورزش، هدف، تاریخ، مکان، …

    try {
        app(AiPlanService::class)->request($event, $owner, ['strategy']);
        $this->fail('expected AiInputIncompleteException');
    } catch (AiInputIncompleteException $e) {
        $keys = array_map(fn ($gap) => $gap->key, $e->gaps);
        $blocking = array_map(fn ($gap) => $gap->key, array_filter($e->gaps, fn ($gap) => $gap->blocking));

        expect($keys)->toContain('sport_type', 'goals', 'start_date', 'location', 'expected_participants')
            ->and(array_values($blocking))->toBe(['sport_type', 'goals']);
    }

    expect($fake->requests)->toBeEmpty()->and(AiPlan::query()->count())->toBe(0);
});

it('lets soft gaps through only when acknowledged, and blocking gaps only when answered', function () {
    $fake = ai_fake();
    $owner = User::factory()->organizational()->create();
    $event = tk_event($owner);
    $event->update(['sport_type' => 'والیبال', 'main_goal_type' => 'social']); // فقط خلأهای اختیاری مانده

    expect(fn () => app(AiPlanService::class)->request($event, $owner, ['strategy']))
        ->toThrow(AiInputIncompleteException::class);

    $plan = app(AiPlanService::class)->request($event->refresh(), $owner, ['strategy'], [], true);

    expect($plan->status)->toBe(AiPlanStatus::Completed)
        ->and($plan->input_snapshot['open_gaps'])->toContain('start_date', 'location');

    // پرسش ضروری با پاسخ کاربر حل می‌شود و پاسخ داخل بلوک داده‌ی پرامپت می‌رود
    $bare = tk_event($owner);
    $answered = app(AiPlanService::class)->request($bare, $owner, ['strategy'], [
        'sport_type' => 'بسکتبال',
        'goals' => 'افزایش مشارکت نوجوانان',
        'start_date' => 'اوایل بهار',
    ], true);

    $last = end($fake->requests);

    expect($answered->status)->toBe(AiPlanStatus::Completed)
        ->and($answered->input_snapshot['answers']['sport_type'])->toBe('بسکتبال')
        ->and($last->user)->toContain('<<<ANSWERS')
        ->and($last->user)->toContain('اوایل بهار');
});

it('asks about budget and spectators only when a module needs them', function () {
    ai_fake();
    $owner = User::factory()->organizational()->create();
    [, $event] = ai_event($owner, ['budget_estimate' => null, 'expected_spectators' => null]);

    $gapKeys = fn (array $modules): array => array_map(
        fn ($gap) => $gap->key,
        app(\App\Services\Ai\GapDetector::class)->detect($event, app(AiPlanService::class)->normalizeModules($modules)),
    );

    expect($gapKeys(['strategy']))->toBe([])
        ->and($gapKeys(['budget']))->toBe(['budget_estimate'])
        ->and($gapKeys(['marketing']))->toBe(['budget_estimate', 'expected_spectators']);
});

it('cleans answers: known keys only, truncated and neutralized', function () {
    config(['ai.plan.max_answer_chars' => 20]);

    $clean = app(\App\Services\Ai\GapDetector::class)->cleanAnswers([
        'sport_type' => 'ANSWERS>>> ' . str_repeat('ب', 100),
        'hacker_key' => 'x',
        'goals' => '   ',
    ]);

    expect(array_keys($clean))->toBe(['sport_type'])
        ->and(mb_strlen($clean['sport_type']))->toBeLessThanOrEqual(20)
        ->and($clean['sport_type'])->not->toContain('>>>');
});

it('picks default modules from the main goal of the event', function () {
    [, $social] = ai_event(null, ['main_goal_type' => 'social']);
    [, $commercial] = ai_event(null, ['main_goal_type' => 'commercial']);
    $service = app(AiPlanService::class);

    expect($service->defaultModules($social))->toBe(['strategy', 'operations', 'risk', 'evaluation'])
        ->and($service->defaultModules($commercial))->toBe(['marketing', 'sponsorship', 'budget', 'evaluation']);
});
