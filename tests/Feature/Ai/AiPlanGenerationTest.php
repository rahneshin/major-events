<?php

require_once __DIR__ . '/../../Support/AiTestHelpers.php';

use App\Enums\AiPlanStatus;
use App\Models\AiCallLog;
use App\Models\AiPlan;
use App\Models\AiRecommendation;
use App\Models\User;
use App\Services\Ai\AiPlanService;
use App\Services\Ai\Llm\LlmException;
use App\Services\Ai\Llm\LlmRequest;
use App\Services\Ai\PlanGenerator;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    config(['knowledge.run_inline' => true, 'ai.run_inline' => true, 'ai.retry_delay_ms' => 0, 'ai.max_attempts' => 2]);
});

function pg_plan(array $modules = ['strategy'], ?User $owner = null): array
{
    [$owner, $event] = ai_event($owner);

    return [$owner, $event, fn () => app(AiPlanService::class)->request($event, $owner, $modules)];
}

it('generates a grounded plan: retrieval, prompt, validated output, logs and quota', function () {
    $owner = User::factory()->organizational()->create();
    $source = ai_ready_source($owner, kn_org($owner));
    $fake = ai_fake()->push(function (LlmRequest $request) {
        $ids = ai_prompt_chunk_ids($request->user);

        return ai_output([ai_rec(['evidence_status' => 'documented', 'evidence_refs' => [['chunk_id' => $ids[0], 'note' => 'بند مرتبط']]])]);
    });

    [, , $run] = pg_plan(['strategy'], $owner);
    $plan = $run();
    $rec = AiRecommendation::query()->where('ai_plan_id', $plan->id)->firstOrFail();
    $log = AiCallLog::query()->where('ai_plan_id', $plan->id)->firstOrFail();

    expect($plan->status)->toBe(AiPlanStatus::Completed)
        ->and($plan->tokens)->toBe(1500)
        ->and($plan->provider)->toBe('fake')
        ->and($plan->quota_consumed_at)->not->toBeNull()
        ->and($plan->prompt_version)->toStartWith('pc-')
        ->and($plan->module_summaries['strategy']['summary'])->toBe('خلاصه‌ی ماژول')
        ->and($rec->evidence_status->value)->toBe('documented')
        ->and($rec->evidence_refs[0]['source_title'])->toBe($source->title)
        ->and($rec->approval_status->value)->toBe('pending')
        ->and($rec->event_id)->toBe($plan->event_id)
        ->and($log->status)->toBe('success')
        ->and($log->module)->toBe('strategy')
        ->and($log->prompt_hash)->toHaveLength(40)
        ->and($log->evidence)->not->toBeEmpty()
        ->and($fake->requests[0]->user)->toContain('strategic planning')
        ->and($fake->requests[0]->system)->toContain('امنیت:');
});

it('rejects invented chunk references and downgrades the claim instead of storing it as documented', function () {
    $owner = User::factory()->organizational()->create();
    ai_ready_source($owner, kn_org($owner));
    ai_fake()->push(ai_output([ai_rec(['evidence_status' => 'documented', 'evidence_refs' => [['chunk_id' => 987654]]])]));

    [, , $run] = pg_plan(['strategy'], $owner);
    $plan = $run();
    $rec = $plan->recommendations->first();

    expect($rec->evidence_status->value)->toBe('needs_review')
        ->and($rec->evidence_refs)->toBe([])
        ->and($plan->warnings)->toContain('strategy:rejected_refs:1')
        ->and(AiCallLog::query()->where('ai_plan_id', $plan->id)->value('rejected_refs'))->toBe(1);
});

it('retries once with a corrective note when the output is invalid, then succeeds', function () {
    $fake = ai_fake()->push(['summary' => 'ناقص']);

    [, , $run] = pg_plan();
    $plan = $run();

    expect($plan->status)->toBe(AiPlanStatus::Completed)
        ->and($fake->requests)->toHaveCount(2)
        ->and($fake->requests[1]->user)->toContain('اصلاح لازم')
        ->and($plan->callLogs()->orderBy('id')->pluck('status')->all())->toBe(['invalid_output', 'success'])
        ->and($plan->tokens)->toBe(3000);
});

it('fails the plan when every attempt is invalid and still counts the spent quota', function () {
    ai_fake()->push(['summary' => 'ناقص'])->push(['summary' => 'ناقص'])->push(['summary' => 'ناقص']);

    [, , $run] = pg_plan();
    $plan = $run();

    expect($plan->status)->toBe(AiPlanStatus::Failed)
        ->and($plan->error)->toBe('invalid_output')
        ->and($plan->recommendations)->toHaveCount(0)
        ->and($plan->quota_consumed_at)->not->toBeNull()
        ->and($plan->finished_at)->not->toBeNull();
});

it('keeps the other modules when one module fails', function () {
    ai_fake()->push(['x' => 1])->push(['x' => 2]); // strategy: دو بار نامعتبر؛ risk: پاسخ پیش‌فرضِ معتبر

    [, , $run] = pg_plan(['strategy', 'risk']);
    $plan = $run();

    expect($plan->status)->toBe(AiPlanStatus::Completed)
        ->and($plan->warnings)->toContain('strategy:failed:invalid_output')
        ->and($plan->recommendations->pluck('module')->map(fn ($m) => $m->value)->all())->toBe(['risk'])
        ->and($plan->recommendations->first()->needs_expert_review)->toBeTrue()
        ->and(array_keys($plan->module_summaries))->toBe(['risk']);
});

it('does not consume quota or call the model when the provider is not configured', function () {
    $fake = ai_fake(false);

    [, , $run] = pg_plan();
    $plan = $run();

    expect($plan->status)->toBe(AiPlanStatus::Failed)
        ->and($plan->error)->toBe('ai_not_configured')
        ->and($plan->quota_consumed_at)->toBeNull()
        ->and($fake->requests)->toBeEmpty();
});

it('retries transient provider errors but stops at once on an auth error', function () {
    $transient = ai_fake()->push(new LlmException('http_failed', 'boom'));
    [, , $run] = pg_plan();
    $ok = $run();

    expect($ok->status)->toBe(AiPlanStatus::Completed)
        ->and($transient->requests)->toHaveCount(2)
        ->and($ok->callLogs()->orderBy('id')->pluck('status')->all())->toBe(['failed', 'success']);

    $auth = ai_fake()->push(new LlmException('unauthorized', 'bad key'));
    [, , $run2] = pg_plan();
    $bad = $run2();

    expect($bad->status)->toBe(AiPlanStatus::Failed)
        ->and($bad->error)->toBe('unauthorized')
        ->and($auth->requests)->toHaveCount(1);
});

it('records cost only when pricing is configured', function () {
    ai_fake();
    [, , $run] = pg_plan();
    expect($run()->cost)->toBeNull();

    config(['ai.pricing.input_per_mtok' => 3, 'ai.pricing.output_per_mtok' => 15]);
    ai_fake();
    [, , $run2] = pg_plan();

    // (1000×3 + 500×15) / 1e6
    expect((float) $run2()->cost)->toEqualWithDelta(0.0105, 0.00001);
});

it('does not run a finished plan twice', function () {
    $fake = ai_fake();
    [, , $run] = pg_plan();
    $plan = $run();

    app(PlanGenerator::class)->generate($plan);

    expect($fake->requests)->toHaveCount(1)
        ->and(AiRecommendation::query()->where('ai_plan_id', $plan->id)->count())->toBe(1);
});

it('numbers revisions per event and leaves older plans untouched', function () {
    ai_fake();
    [$owner, $event] = ai_event();

    $first = app(AiPlanService::class)->request($event, $owner, ['strategy']);
    $second = app(AiPlanService::class)->request($event, $owner, ['strategy']);

    expect($first->revision)->toBe(1)
        ->and($second->revision)->toBe(2)
        ->and(AiPlan::query()->where('event_id', $event->id)->count())->toBe(2)
        ->and($first->refresh()->recommendations)->toHaveCount(1);
});

it('sends no evidence note when the library has no approved source and marks claims accordingly', function () {
    $fake = ai_fake();
    [, , $run] = pg_plan();
    $plan = $run();

    expect($fake->requests[0]->user)->toContain('هیچ شاهدی از پایگاه دانش')
        ->and($plan->warnings)->toContain('strategy:no_evidence');
});
