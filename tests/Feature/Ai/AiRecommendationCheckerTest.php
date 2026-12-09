<?php

require_once __DIR__ . '/../../Support/AiTestHelpers.php';

use App\Enums\AiModule;
use App\Models\Event;
use App\Services\Ai\OutputSchema;
use App\Services\Ai\RecommendationChecker;
use App\Services\Knowledge\Retrieval\Evidence;

function rc_check(array $recs, AiModule $module = AiModule::Strategy, array $evidence = [], ?string $start = '2027-03-21')
{
    $event = new Event(['start_date' => $start]);

    return app(RecommendationChecker::class)->check(ai_output($recs), $module, $event, $evidence);
}

function rc_evidence(int $chunkId = 5): Evidence
{
    return new Evidence(
        chunkId: $chunkId,
        sourceId: 9,
        sourceUuid: 'uuid-9',
        sourceTitle: 'راهنمای رویداد',
        author: null,
        year: 2020,
        edition: null,
        authority: 'A',
        heading: 'Chapter 2',
        pageStart: 10,
        pageEnd: 11,
        text: 'متن',
        topics: [],
        score: 1.0,
        vectorRank: 1,
        textRank: 1,
    );
}

it('rejects references to chunks that were never retrieved and downgrades the claim', function () {
    $out = rc_check([ai_rec(['evidence_status' => 'documented', 'evidence_refs' => [['chunk_id' => 999]]])]);

    expect($out->rejectedRefs)->toBe(1)
        ->and($out->recommendations[0]['evidence_status'])->toBe('needs_review')
        ->and($out->recommendations[0]['evidence_refs'])->toBe([])
        ->and($out->warnings)->toContain('rejected_refs:1')
        ->and($out->warnings)->toContain('downgraded:1');
});

it('keeps valid references with a snapshot of the source and drops duplicates', function () {
    $out = rc_check(
        [ai_rec(['evidence_status' => 'documented', 'evidence_refs' => [['chunk_id' => 5, 'note' => 'بند ۲'], ['chunk_id' => 5]]])],
        AiModule::Strategy,
        [5 => rc_evidence(5)],
    );

    $refs = $out->recommendations[0]['evidence_refs'];

    expect($out->recommendations[0]['evidence_status'])->toBe('documented')
        ->and($out->rejectedRefs)->toBe(0)
        ->and($refs)->toHaveCount(1)
        ->and($refs[0]['source_title'])->toBe('راهنمای رویداد')
        ->and($refs[0]['page_start'])->toBe(10)
        ->and($refs[0]['year'])->toBe(2020)
        ->and($refs[0]['note'])->toBe('بند ۲');
});

it('downgrades inferred claims without references to design suggestions', function () {
    $out = rc_check([ai_rec(['evidence_status' => 'inferred'])]);

    expect($out->recommendations[0]['evidence_status'])->toBe('design_suggestion');
});

it('always flags budget and risk modules for expert review', function () {
    $budget = rc_check([ai_rec()], AiModule::Budget);
    $risk = rc_check([ai_rec()], AiModule::Risk);
    $strategy = rc_check([ai_rec()], AiModule::Strategy);

    expect($budget->recommendations[0]['needs_expert_review'])->toBeTrue()
        ->and($budget->recommendations[0]['expert_review_reason'])->not->toBeEmpty()
        ->and($risk->recommendations[0]['needs_expert_review'])->toBeTrue()
        ->and($strategy->recommendations[0]['needs_expert_review'])->toBeFalse()
        ->and($strategy->recommendations[0]['expert_review_reason'])->toBeNull();
});

it('flags medical, legal and safety wording deterministically even if the model did not', function () {
    $medical = rc_check([ai_rec(['action_description' => 'استقرار آمبولانس و تیم پزشکی در محل'])], AiModule::Operations);
    $legal = rc_check([ai_rec(['action_description' => 'بستن قرارداد با حامی مالی'])], AiModule::Operations);

    expect($medical->recommendations[0]['needs_expert_review'])->toBeTrue()
        ->and($medical->recommendations[0]['expert_review_reason'])->toContain('پزشکی')
        ->and($legal->recommendations[0]['needs_expert_review'])->toBeTrue()
        ->and($legal->recommendations[0]['expert_review_reason'])->toContain('حقوقی');
});

it('keeps the model flag and gives it a reason when it supplied none', function () {
    $out = rc_check([ai_rec(['needs_expert_review' => true])]);

    expect($out->recommendations[0]['needs_expert_review'])->toBeTrue()
        ->and($out->recommendations[0]['expert_review_reason'])->not->toBeEmpty();
});

it('drops a cost estimate that has no stated basis and keeps one that has', function () {
    $dropped = rc_check([ai_rec(['estimated_cost_rial' => 1_000_000_000])]);
    $kept = rc_check([ai_rec(['estimated_cost_rial' => 1_000_000_000, 'cost_basis' => '۲۰۰ نفر × ۵ میلیون ریال'])]);

    expect($dropped->recommendations[0]['estimated_cost'])->toBeNull()
        ->and($dropped->warnings)->toContain('cost_without_basis:1')
        ->and($kept->recommendations[0]['estimated_cost'])->toBe(1_000_000_000)
        ->and($kept->recommendations[0]['needs_expert_review'])->toBeTrue();
});

it('computes calendar dates from offsets and the event start date', function () {
    $out = rc_check([ai_rec(['start_offset_days' => -60, 'due_offset_days' => -30])]);
    $none = rc_check([ai_rec()], AiModule::Strategy, [], null);
    $swapped = rc_check([ai_rec(['start_offset_days' => 10, 'due_offset_days' => 5])]);

    expect($out->recommendations[0]['suggested_start'])->toBe('2027-01-20')
        ->and($out->recommendations[0]['suggested_due'])->toBe('2027-02-19')
        ->and($none->recommendations[0]['suggested_start'])->toBeNull()
        ->and($none->recommendations[0]['start_offset_days'])->toBe(-60)
        ->and($swapped->recommendations[0]['due_offset_days'])->toBe(10);
});

it('cleans dependencies and renames duplicate local ids', function () {
    $out = rc_check([
        ai_rec(['local_id' => 'R1']),
        ai_rec(['local_id' => 'R1', 'title' => 'دوم']),
        ai_rec(['local_id' => 'R3', 'title' => 'سوم', 'depends_on' => ['R1', 'R9', 'R3']]),
    ]);

    expect(array_column($out->recommendations, 'local_id'))->toBe(['R1', 'R1-2', 'R3'])
        ->and($out->recommendations[2]['dependencies'])->toBe(['R1'])
        ->and($out->warnings)->toContain('dropped_dependencies:2');
});

it('truncates the list to the configured maximum', function () {
    config(['ai.plan.max_recommendations_per_module' => 2]);

    $out = rc_check([
        ai_rec(['local_id' => 'A']),
        ai_rec(['local_id' => 'B']),
        ai_rec(['local_id' => 'C']),
    ]);

    expect($out->recommendations)->toHaveCount(2)
        ->and($out->warnings)->toContain('truncated:1');
});

it('strips markup from text and normalizes the kpi', function () {
    $out = rc_check([ai_rec(['title' => '<b>عنوان</b><script>x</script>', 'kpi' => ['name' => '', 'measure' => '', 'target' => ''], 'phase' => 'during'])]);

    expect($out->recommendations[0]['title'])->not->toContain('<')
        ->and($out->recommendations[0]['kpi'])->toBeNull()
        ->and($out->recommendations[0]['phase'])->toBe('during')
        ->and($out->recommendations[0]['approval_status'])->toBe('pending');
});

it('validates the output schema on the server side', function () {
    expect(OutputSchema::errors(ai_output()))->toBe([])
        ->and(OutputSchema::errors(['summary' => 'x']))->not->toBeEmpty()
        ->and(OutputSchema::errors(ai_output([ai_rec(['phase' => 'later'])])))->not->toBeEmpty()
        ->and(OutputSchema::errors(ai_output([ai_rec(['evidence_status' => 'certain'])])))->not->toBeEmpty()
        ->and(OutputSchema::errors(ai_output([ai_rec(['risk_level' => 'extreme'])])))->not->toBeEmpty()
        ->and(OutputSchema::errors(ai_output([ai_rec(['evidence_refs' => [['note' => 'بدون شناسه']]])])))->not->toBeEmpty()
        ->and(OutputSchema::errors(ai_output([])))->toBe([]);
});
