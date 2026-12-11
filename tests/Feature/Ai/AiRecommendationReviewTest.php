<?php

require_once __DIR__ . '/../../Support/AiReviewTestHelpers.php';

use App\Enums\AiApprovalStatus;
use App\Enums\AiFeedbackRating;
use App\Enums\BudgetCategory;
use App\Enums\EventRole;
use App\Enums\KpiMetric;
use App\Enums\MilestoneStatus;
use App\Enums\RiskCategory;
use App\Enums\TaskPriority;
use App\Enums\TaskSource;
use App\Exceptions\AiConversionException;
use App\Models\ActivityLog;
use App\Models\AiRecommendation;
use App\Models\AiRecommendationConversion;
use App\Models\AiRecommendationFeedback;
use App\Models\BudgetLine;
use App\Models\CampaignItem;
use App\Models\Milestone;
use App\Models\Risk;
use App\Models\Task;
use App\Models\User;
use App\Services\Ai\Conversion\AbstractConverter;
use App\Services\Ai\Conversion\ConversionPreview;
use App\Services\Ai\Conversion\ConverterRegistry;
use App\Services\Ai\RecommendationReviewService;
use App\Services\BudgetService;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->owner, $this->event] = ai_event();
    $this->plan = rv_plan($this->event, $this->owner);
    $this->review = app(RecommendationReviewService::class);
});

/** تأیید + تبدیل در یک گام (برای تست‌هایی که موضوعشان تبدیل است) */
function rv_convert(AiRecommendation $rec, User $owner, string $key, array $overrides = [])
{
    $review = app(RecommendationReviewService::class);
    $review->approve($rec->refresh(), $owner, true);

    return $review->convert($rec->refresh(), $owner, $key, $overrides);
}

// ------------------------------------------------------------------ وضعیت و تأیید

it('refuses to convert a recommendation that is not approved', function () {
    $rec = rv_rec($this->plan);

    expect(fn () => $this->review->convert($rec, $this->owner, 'task'))
        ->toThrow(AiConversionException::class);

    expect(Task::query()->count())->toBe(0)
        ->and(AiRecommendationConversion::query()->count())->toBe(0);
});

it('does not convert rejected or deferred recommendations either', function () {
    $rejected = rv_rec($this->plan);
    $deferred = rv_rec($this->plan);

    $this->review->reject($rejected, $this->owner);
    $this->review->defer($deferred, $this->owner);

    expect(fn () => $this->review->convert($rejected->refresh(), $this->owner, 'task'))->toThrow(AiConversionException::class)
        ->and(fn () => $this->review->convert($deferred->refresh(), $this->owner, 'task'))->toThrow(AiConversionException::class)
        ->and(Task::query()->count())->toBe(0);
});

it('records who reviewed and when, and can reopen a rejected recommendation', function () {
    $rec = rv_rec($this->plan);

    $this->review->reject($rec, $this->owner);
    $rec->refresh();

    expect($rec->approval_status)->toBe(AiApprovalStatus::Rejected)
        ->and($rec->reviewed_by)->toBe($this->owner->id)
        ->and($rec->reviewed_at)->not->toBeNull();

    $this->review->reopen($rec, $this->owner);
    expect($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Pending);

    $this->review->approve($rec, $this->owner);
    expect($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Approved)
        ->and(ActivityLog::query()->where('action', 'ai.recommendation.approved')->count())->toBe(1);
});

it('requires the expert tick before approving a needs_expert_review recommendation', function () {
    $rec = rv_rec($this->plan, ['needs_expert_review' => true, 'expert_review_reason' => 'ایمنی']);

    expect(fn () => $this->review->approve($rec, $this->owner))
        ->toThrow(AiConversionException::class);
    expect($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Pending);

    $this->review->approve($rec, $this->owner, expertConfirmed: true);
    $rec->refresh();

    expect($rec->approval_status)->toBe(AiApprovalStatus::Approved)
        ->and($rec->expert_confirmed_at)->not->toBeNull();
});

it('blocks conversion of an expert-review recommendation approved without the tick (defense in depth)', function () {
    $rec = rv_rec($this->plan, ['needs_expert_review' => true]);
    // وضعیت تأییدشده‌ی دستکاری‌شده (مثلاً از مسیر دیگر) بدون تیک متخصص
    $rec->forceFill(['approval_status' => AiApprovalStatus::Approved])->save();

    expect(fn () => $this->review->convert($rec->refresh(), $this->owner, 'task'))
        ->toThrow(AiConversionException::class);
    expect(Task::query()->count())->toBe(0);
});

// ------------------------------------------------------------------ تبدیل به وظیفه

it('converts an approved recommendation into a traceable task', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'operations',
        'phase' => 'during',
        'risk_level' => 'high',
        'title' => 'تعیین سرپرست ورزشگاه',
        'suggested_start' => '2027-03-01',
        'suggested_due' => '2027-03-05',
    ]);

    $conversion = rv_convert($rec, $this->owner, 'task');

    $task = Task::query()->firstOrFail();

    expect($task->title)->toBe('تعیین سرپرست ورزشگاه')
        ->and($task->event_id)->toBe($this->event->id)
        ->and($task->source)->toBe(TaskSource::Ai)
        ->and($task->ai_recommendation_id)->toBe($rec->id)
        ->and($task->priority)->toBe(TaskPriority::High)
        ->and($task->module->value)->toBe('operations')
        ->and($task->phase->value)->toBe('during')
        ->and($task->start_at->toDateString())->toBe('2027-03-01')
        ->and($task->due_at->toDateString())->toBe('2027-03-05')
        ->and($task->description)->toContain('اقدام آزمایشی')
        ->and($conversion->target_type)->toBe('task')
        ->and($conversion->target_id)->toBe($task->id)
        ->and($conversion->converted_by)->toBe($this->owner->id)
        ->and(ActivityLog::query()->where('action', 'ai.recommendation.converted')->count())->toBe(1);
});

it('maps the model risk level to task priority in code', function (string $level, TaskPriority $priority) {
    $rec = rv_rec($this->plan, ['risk_level' => $level]);

    rv_convert($rec, $this->owner, 'task');

    expect(Task::query()->firstOrFail()->priority)->toBe($priority);
})->with([
    ['low', TaskPriority::Low],
    ['medium', TaskPriority::Medium],
    ['high', TaskPriority::High],
    ['critical', TaskPriority::Urgent],
]);

it('is idempotent: the same recommendation cannot become the same target twice', function () {
    $rec = rv_rec($this->plan);

    rv_convert($rec, $this->owner, 'task');

    expect(fn () => $this->review->convert($rec->refresh(), $this->owner, 'task'))
        ->toThrow(AiConversionException::class);

    expect(Task::query()->count())->toBe(1)
        ->and(AiRecommendationConversion::query()->count())->toBe(1);
});

it('refuses when a conversion record already exists and creates nothing', function () {
    $rec = rv_rec($this->plan);
    $this->review->approve($rec, $this->owner);

    // رکورد تبدیل از قبل هست (مثلاً تبدیل هم‌زمان دیگر) ← هیچ شیئی ساخته نمی‌شود
    AiRecommendationConversion::query()->create([
        'ai_recommendation_id' => $rec->id,
        'event_id' => $rec->event_id,
        'target_type' => 'task',
        'target_id' => 999,
        'converted_by' => $this->owner->id,
        'converted_at' => now(),
    ]);

    expect(fn () => $this->review->convert($rec->refresh(), $this->owner, 'task'))
        ->toThrow(AiConversionException::class);

    expect(Task::query()->count())->toBe(0);
});

it('locks status changes and edits once a recommendation has been converted', function () {
    $rec = rv_rec($this->plan);
    rv_convert($rec, $this->owner, 'task');
    $rec->refresh();

    expect(fn () => $this->review->reject($rec, $this->owner))->toThrow(AiConversionException::class)
        ->and(fn () => $this->review->defer($rec, $this->owner))->toThrow(AiConversionException::class)
        ->and(fn () => $this->review->reopen($rec, $this->owner))->toThrow(AiConversionException::class)
        ->and(fn () => $this->review->edit($rec, $this->owner, ['title' => 'عنوان جدید']))->toThrow(AiConversionException::class);
});

it('rejects unknown converter keys', function () {
    $rec = rv_rec($this->plan);
    $this->review->approve($rec, $this->owner);

    expect(fn () => $this->review->convert($rec->refresh(), $this->owner, 'nope'))
        ->toThrow(AiConversionException::class);
});

// ------------------------------------------------------------------ ویرایش مدیر

it('stores edits separately and keeps the model text untouched', function () {
    $rec = rv_rec($this->plan, ['title' => 'عنوان مدل']);

    $this->review->edit($rec, $this->owner, [
        'title' => 'عنوان ویرایش‌شده',
        'estimated_cost' => 120_000_000,
        'suggested_due' => '2027-02-20',
    ]);
    $rec->refresh();

    expect($rec->title)->toBe('عنوان مدل')
        ->and($rec->effective('title'))->toBe('عنوان ویرایش‌شده')
        ->and($rec->effective('estimated_cost'))->toBe(120_000_000)
        ->and($rec->effective('suggested_due'))->toBe('2027-02-20')
        ->and($rec->isEdited('title'))->toBeTrue()
        ->and($rec->isEdited('phase'))->toBeFalse();
});

it('uses the edited values when converting', function () {
    $rec = rv_rec($this->plan, ['title' => 'عنوان مدل']);
    $this->review->edit($rec, $this->owner, ['title' => 'عنوان مدیر', 'suggested_due' => '2027-02-25', 'risk_level' => 'critical']);

    rv_convert($rec, $this->owner, 'task');
    $task = Task::query()->firstOrFail();

    expect($task->title)->toBe('عنوان مدیر')
        ->and($task->due_at->toDateString())->toBe('2027-02-25')
        ->and($task->priority)->toBe(TaskPriority::Urgent);
});

it('sends an approved recommendation back to pending when it is edited', function () {
    $rec = rv_rec($this->plan, ['needs_expert_review' => true]);
    $this->review->approve($rec, $this->owner, true);

    $this->review->edit($rec->refresh(), $this->owner, ['title' => 'تغییر بعد از تأیید']);
    $rec->refresh();

    expect($rec->approval_status)->toBe(AiApprovalStatus::Pending)
        ->and($rec->expert_confirmed_at)->toBeNull();
});

it('drops an edit that equals the original value', function () {
    $rec = rv_rec($this->plan, ['title' => 'عنوان مدل']);

    $this->review->edit($rec, $this->owner, ['title' => 'عنوان دیگر']);
    $this->review->edit($rec->refresh(), $this->owner, ['title' => 'عنوان مدل']);

    expect($rec->refresh()->edited_payload)->toBeNull();
});

it('validates edits', function (array $fields) {
    $rec = rv_rec($this->plan);

    expect(fn () => $this->review->edit($rec, $this->owner, $fields))
        ->toThrow(AiConversionException::class);
    expect($rec->refresh()->edited_payload)->toBeNull();
})->with([
    'not editable' => [['rationale' => 'دستکاری استدلال مدل']],
    'empty title' => [['title' => '   ']],
    'bad phase' => [['phase' => 'later']],
    'bad level' => [['risk_level' => 'extreme']],
    'bad date' => [['suggested_due' => 'not-a-date']],
    'due before start' => [['suggested_start' => '2027-03-10', 'suggested_due' => '2027-03-01']],
    'negative cost' => [['estimated_cost' => -5]],
    'cost not a number' => [['estimated_cost' => 'ده میلیون']],
]);

// ------------------------------------------------------------------ دسته‌ای

it('requires the explicit confirmation step for batch approval', function () {
    $recs = [rv_rec($this->plan), rv_rec($this->plan)];

    expect(fn () => $this->review->approveMany($recs, $this->owner, confirmed: false))
        ->toThrow(AiConversionException::class);

    expect(AiRecommendation::query()->where('approval_status', 'approved')->count())->toBe(0);
});

it('batch-approves, skipping expert-review items that have no individual tick', function () {
    $plain = rv_rec($this->plan);
    $risky = rv_rec($this->plan, ['needs_expert_review' => true]);
    $ticked = rv_rec($this->plan, ['needs_expert_review' => true]);

    $report = $this->review->approveMany([$plain, $risky, $ticked], $this->owner, true, [$ticked->uuid]);

    expect($report['approved'])->toEqualCanonicalizing([$plain->uuid, $ticked->uuid])
        ->and(array_keys($report['skipped']))->toBe([$risky->uuid])
        ->and($risky->refresh()->approval_status)->toBe(AiApprovalStatus::Pending);
});

it('reports partial results for batch conversion instead of failing everything', function () {
    $ok1 = rv_rec($this->plan);
    $ok2 = rv_rec($this->plan);
    $notApproved = rv_rec($this->plan);

    $this->review->approve($ok1, $this->owner);
    $this->review->approve($ok2, $this->owner);

    $report = $this->review->convertMany([$ok1->refresh(), $notApproved, $ok2->refresh()], $this->owner);

    expect(array_keys($report['converted']))->toEqualCanonicalizing([$ok1->uuid, $ok2->uuid])
        ->and(array_keys($report['failed']))->toBe([$notApproved->uuid])
        ->and(Task::query()->count())->toBe(2);
});

it('picks the first applicable converter that has not been applied yet', function () {
    $rec = rv_rec($this->plan, ['module' => 'strategy']);

    expect($this->review->defaultTargetKey($rec))->toBe('task');

    rv_convert($rec, $this->owner, 'task');

    expect($this->review->defaultTargetKey($rec->refresh()))->toBe('milestone');
});

// ------------------------------------------------------------------ وابستگی‌ها

it('maps dependencies from local ids whichever order the recommendations are converted in', function (bool $prerequisiteFirst) {
    $first = rv_rec($this->plan, ['module' => 'operations', 'local_id' => 'A1']);
    $second = rv_rec($this->plan, ['module' => 'operations', 'local_id' => 'A2', 'dependencies' => ['A1']]);

    $order = $prerequisiteFirst ? [$first, $second] : [$second, $first];
    foreach ($order as $rec) {
        rv_convert($rec, $this->owner, 'task');
    }

    $taskOf = fn (AiRecommendation $rec) => Task::query()->where('ai_recommendation_id', $rec->id)->firstOrFail();

    expect($taskOf($second)->prerequisites()->pluck('tasks.id')->all())->toBe([$taskOf($first)->id])
        ->and($taskOf($first)->prerequisites()->count())->toBe(0);
})->with([
    'prerequisite converted first' => [true],
    'dependent converted first' => [false],
]);

it('skips a dependency that would create a cycle instead of failing the conversion', function () {
    $a = rv_rec($this->plan, ['module' => 'operations', 'local_id' => 'C1', 'dependencies' => ['C2']]);
    $b = rv_rec($this->plan, ['module' => 'operations', 'local_id' => 'C2', 'dependencies' => ['C1']]);

    rv_convert($a, $this->owner, 'task');
    rv_convert($b, $this->owner, 'task');

    expect(Task::query()->count())->toBe(2)
        ->and(DB::table('task_dependencies')->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'ai.dependency_skipped')->count())->toBe(1);
});

it('does not link dependencies across modules or plans', function () {
    $other = rv_plan($this->event, $this->owner);
    $a = rv_rec($this->plan, ['module' => 'operations', 'local_id' => 'X1']);
    $b = rv_rec($other, ['module' => 'operations', 'local_id' => 'X2', 'dependencies' => ['X1']]);

    rv_convert($a, $this->owner, 'task');
    rv_convert($b, $this->owner, 'task');

    expect(DB::table('task_dependencies')->count())->toBe(0);
});

// ------------------------------------------------------------------ ریسک

it('converts a risk recommendation with likelihood and impact derived from its level', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'risk',
        'title' => 'خطر ازدحام و تخلیه',
        'risk_level' => 'critical',
        'action_description' => 'طراحی مسیر تخلیه',
    ]);

    rv_convert($rec, $this->owner, 'risk');
    $risk = Risk::query()->firstOrFail();

    expect($risk->title)->toBe('خطر ازدحام و تخلیه')
        ->and($risk->likelihood)->toBe(4)
        ->and($risk->impact)->toBe(4)
        ->and($risk->score)->toBe(16)
        ->and($risk->category)->toBe(RiskCategory::Safety)
        ->and($risk->control_actions)->toBe('طراحی مسیر تخلیه')
        ->and(AiRecommendationConversion::query()->where('target_type', 'risk')->value('target_id'))->toBe($risk->id);
});

it('lets the reviewer override category, likelihood and impact before converting', function () {
    $rec = rv_rec($this->plan, ['module' => 'risk', 'risk_level' => 'low']);

    rv_convert($rec, $this->owner, 'risk', ['category' => 'legal', 'likelihood' => '5', 'impact' => '3']);
    $risk = Risk::query()->firstOrFail();

    expect($risk->category)->toBe(RiskCategory::Legal)
        ->and($risk->likelihood)->toBe(5)
        ->and($risk->impact)->toBe(3);
});

it('ignores override values that are not allowed', function () {
    $rec = rv_rec($this->plan, ['module' => 'risk', 'risk_level' => 'medium']);

    rv_convert($rec, $this->owner, 'risk', ['category' => 'hacked', 'likelihood' => '99']);
    $risk = Risk::query()->firstOrFail();

    expect($risk->likelihood)->toBe(3)
        ->and(RiskCategory::tryFrom($risk->category->value))->not->toBeNull();
});

it('does not offer the risk converter for unrelated modules', function () {
    $rec = rv_rec($this->plan, ['module' => 'strategy']);
    $this->review->approve($rec, $this->owner);

    expect(array_keys(app(ConverterRegistry::class)->forRecommendation($rec)))->not->toContain('risk')
        ->and(fn () => $this->review->convert($rec->refresh(), $this->owner, 'risk'))->toThrow(AiConversionException::class);
});

// ------------------------------------------------------------------ بودجه

it('converts a costed recommendation into a budget line using the code-computed amount', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'marketing',
        'title' => 'چاپ بنر',
        'estimated_cost' => 80_000_000,
        'cost_basis' => 'ده بنر ۸ میلیونی',
    ]);

    rv_convert($rec, $this->owner, 'budget_line');
    $line = BudgetLine::query()->firstOrFail();

    expect($line->name)->toBe('چاپ بنر')
        ->and($line->category)->toBe(BudgetCategory::Marketing)
        ->and($line->planned_amount)->toBe(80_000_000)
        ->and($line->type->value)->toBe('expense');
});

it('derives the budget line type from the chosen category', function () {
    $rec = rv_rec($this->plan, ['module' => 'sponsorship', 'estimated_cost' => 500_000_000]);

    rv_convert($rec, $this->owner, 'budget_line', ['category' => 'sponsorship']);

    expect(BudgetLine::query()->firstOrFail()->type->value)->toBe('revenue');
});

it('does not offer a budget line for a recommendation without a cost estimate', function () {
    $rec = rv_rec($this->plan, ['module' => 'budget', 'estimated_cost' => null]);
    $this->review->approve($rec, $this->owner);

    expect(array_keys(app(ConverterRegistry::class)->forRecommendation($rec)))->not->toContain('budget_line');
});

it('blocks budget conversion while the budget is locked and leaves the recommendation convertible', function () {
    $service = app(BudgetService::class);
    $service->addLine($this->event, $this->owner, [
        'type' => 'expense', 'category' => 'venue', 'name' => 'اجاره', 'planned_amount' => 1_000_000,
    ]);
    $service->approve($this->event, $this->owner);

    $rec = rv_rec($this->plan, ['module' => 'logistics', 'estimated_cost' => 10_000_000]);
    $this->review->approve($rec, $this->owner);

    $preview = app(ConverterRegistry::class)->get('budget_line')->preview($rec->refresh());
    expect($preview->isBlocked())->toBeTrue();

    expect(fn () => $this->review->convert($rec->refresh(), $this->owner, 'budget_line'))
        ->toThrow(InvalidArgumentException::class);

    expect(AiRecommendationConversion::query()->count())->toBe(0)
        ->and(BudgetLine::query()->count())->toBe(1);
});

// ------------------------------------------------------------------ بازاریابی و نقطه‌ی عطف

it('converts a marketing recommendation into a campaign item, keeping KPI in notes when no metric is chosen', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'marketing',
        'title' => 'کمپین شبکه‌های اجتماعی',
        'kpi' => ['name' => 'بازدید', 'measure' => 'تعداد', 'target' => '1000'],
    ]);

    rv_convert($rec, $this->owner, 'campaign_item');
    $item = CampaignItem::query()->firstOrFail();

    expect($item->title)->toBe('کمپین شبکه‌های اجتماعی')
        ->and($item->kpi_metric)->toBeNull()
        ->and($item->kpi_target)->toBeNull()
        ->and($item->notes)->toContain('بازدید');
});

it('stores the KPI as a metric when the reviewer picks one and the target is a positive integer', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'marketing',
        'kpi' => ['name' => 'دسترسی', 'measure' => 'نفر', 'target' => '1000'],
    ]);

    rv_convert($rec, $this->owner, 'campaign_item', ['kpi_metric' => 'reach', 'channel' => 'social']);
    $item = CampaignItem::query()->firstOrFail();

    expect($item->kpi_metric)->toBe(KpiMetric::Reach)
        ->and($item->kpi_target)->toBe(1000)
        ->and($item->channel->value)->toBe('social');
});

it('converts strategy recommendations with a date into milestones', function () {
    $rec = rv_rec($this->plan, [
        'module' => 'strategy',
        'title' => 'نهایی‌شدن قرارداد سالن',
        'suggested_due' => '2027-01-15',
    ]);

    rv_convert($rec, $this->owner, 'milestone');
    $milestone = Milestone::query()->firstOrFail();

    expect($milestone->title)->toBe('نهایی‌شدن قرارداد سالن')
        ->and($milestone->due_at->toDateString())->toBe('2027-01-15')
        ->and($milestone->status)->toBe(MilestoneStatus::Pending);
});

it('does not offer a milestone when the recommendation has no date', function () {
    $rec = rv_rec($this->plan, ['module' => 'strategy', 'suggested_start' => null, 'suggested_due' => null]);

    expect(array_keys(app(ConverterRegistry::class)->forRecommendation($rec)))->not->toContain('milestone');
});

// ------------------------------------------------------------------ رجیستری

class RvFakeConverter extends AbstractConverter
{
    public function key(): string
    {
        return 'fake';
    }

    public function label(): string
    {
        return 'تبدیل‌گر آزمایشی';
    }

    public function tab(): string
    {
        return 'overview';
    }

    public function modules(): array
    {
        return [\App\Enums\AiModule::Strategy];
    }

    public function supports(AiRecommendation $rec): bool
    {
        return true;
    }

    public function preview(AiRecommendation $rec, array $overrides = []): ConversionPreview
    {
        return new ConversionPreview('fake', $this->label(), []);
    }

    public function convert(AiRecommendation $rec, User $actor, array $overrides = []): \Illuminate\Database\Eloquent\Model
    {
        return $rec->event->milestones()->create([
            'title' => 'ساخته‌شده توسط تبدیل‌گر آزمایشی',
            'status' => MilestoneStatus::Pending,
        ]);
    }
}

it('lets a new converter be added with just a class and a registry entry', function () {
    app()->instance(ConverterRegistry::class, new ConverterRegistry([RvFakeConverter::class]));
    $review = app(RecommendationReviewService::class);

    $rec = rv_rec($this->plan);
    $review->approve($rec, $this->owner);
    $conversion = $review->convert($rec->refresh(), $this->owner, 'fake');

    expect($conversion->target_type)->toBe('fake')
        ->and(Milestone::query()->where('title', 'ساخته‌شده توسط تبدیل‌گر آزمایشی')->exists())->toBeTrue()
        ->and(app(ConverterRegistry::class)->has('task'))->toBeFalse();
});

it('rejects invalid registry configuration', function () {
    expect(fn () => (new ConverterRegistry([RvFakeConverter::class, RvFakeConverter::class]))->all())
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => (new ConverterRegistry([stdClass::class]))->all())
        ->toThrow(InvalidArgumentException::class);
});

it('registers the five built-in converters from config in priority order', function () {
    expect(array_keys(app(ConverterRegistry::class)->all()))
        ->toBe(['task', 'risk', 'budget_line', 'campaign_item', 'milestone']);
});

// ------------------------------------------------------------------ بازخورد

it('keeps one feedback vote per user and recommendation and lets it be changed', function () {
    $rec = rv_rec($this->plan);
    $other = User::factory()->organizational()->create();
    tk_join($this->event, $other, EventRole::EventManager);

    $this->review->feedback($rec, $this->owner, AiFeedbackRating::Useful);
    $this->review->feedback($rec, $this->owner, AiFeedbackRating::Wrong, '  دقیق نبود  ');
    $this->review->feedback($rec, $other, AiFeedbackRating::Irrelevant);

    expect(AiRecommendationFeedback::query()->where('ai_recommendation_id', $rec->id)->count())->toBe(2)
        ->and(AiRecommendationFeedback::query()->where('user_id', $this->owner->id)->first()->rating)->toBe(AiFeedbackRating::Wrong)
        ->and(AiRecommendationFeedback::query()->where('user_id', $this->owner->id)->first()->comment)->toBe('دقیق نبود');
});
