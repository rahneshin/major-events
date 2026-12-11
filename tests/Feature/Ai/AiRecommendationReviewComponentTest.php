<?php

require_once __DIR__ . '/../../Support/AiReviewTestHelpers.php';

use App\Enums\AiApprovalStatus;
use App\Enums\EventRole;
use App\Livewire\Events\EventAiPlanner;
use App\Models\AiRecommendation;
use App\Models\AiRecommendationConversion;
use App\Models\AiRecommendationFeedback;
use App\Models\Risk;
use App\Models\Task;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    ai_fake();
    [$this->owner, $this->event] = ai_event();
    $this->plan = rv_plan($this->event, $this->owner);
});

function rv_component(User $user, $event, $plan)
{
    return Livewire::actingAs($user)
        ->test(EventAiPlanner::class, ['event' => $event])
        ->set('selectedUuid', $plan->uuid);
}

it('shows the review controls for each recommendation', function () {
    rv_rec($this->plan, ['title' => 'پیشنهاد قابل بازبینی']);

    rv_component($this->owner, $this->event, $this->plan)
        ->assertSee('پیشنهاد قابل بازبینی')
        ->assertSee(__('ai.review.approve'))
        ->assertSee(__('ai.review.reject'))
        ->assertSee(__('ai.review.defer'))
        ->assertSee(__('ai.review.edit'))
        ->assertSee(AiApprovalStatus::Pending->label());
});

it('approves, then converts through the preview panel, creating a traceable task', function () {
    $rec = rv_rec($this->plan, ['title' => 'ثبت‌نام آنلاین']);

    rv_component($this->owner, $this->event, $this->plan)
        ->call('approve', $rec->uuid)
        ->assertSet('reviewError', null)
        ->call('startConvert', $rec->uuid)
        ->assertSet('convertingUuid', $rec->uuid)
        ->assertSet('convertKey', 'task')
        ->assertSee(__('ai.review.convert_title'))
        ->call('confirmConvert')
        ->assertSet('convertingUuid', null)
        ->assertSee(__('ai.review.converted_to', ['target' => __('ai.review.target.task')]));

    $task = Task::query()->firstOrFail();

    expect($task->title)->toBe('ثبت‌نام آنلاین')
        ->and($task->ai_recommendation_id)->toBe($rec->id)
        ->and($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Approved);
});

it('offers no conversion before approval', function () {
    $rec = rv_rec($this->plan);

    rv_component($this->owner, $this->event, $this->plan)
        ->assertDontSee(__('ai.review.convert'));

    expect(Task::query()->count())->toBe(0);
});

it('shows a friendly error instead of converting an unapproved recommendation directly', function () {
    $rec = rv_rec($this->plan);

    rv_component($this->owner, $this->event, $this->plan)
        ->call('startConvert', $rec->uuid)
        ->call('confirmConvert')
        ->assertSet('reviewError', __('ai.review.err_not_approved'));

    expect(Task::query()->count())->toBe(0);
});

it('needs the expert tick in the UI before approving a needs_expert_review recommendation', function () {
    $rec = rv_rec($this->plan, ['needs_expert_review' => true, 'expert_review_reason' => 'ایمنی']);

    rv_component($this->owner, $this->event, $this->plan)
        ->assertSee(__('ai.review.expert_tick'))
        ->call('approve', $rec->uuid)
        ->assertSet('reviewError', __('ai.review.err_expert_required'));

    expect($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Pending);

    rv_component($this->owner, $this->event, $this->plan)
        ->set('expertTicks.' . $rec->uuid, true)
        ->call('approve', $rec->uuid)
        ->assertSet('reviewError', null);

    expect($rec->refresh()->approval_status)->toBe(AiApprovalStatus::Approved);
});

it('edits a recommendation and reports invalid input without saving', function () {
    $rec = rv_rec($this->plan, ['title' => 'عنوان مدل']);

    $component = rv_component($this->owner, $this->event, $this->plan)
        ->call('startEdit', $rec->uuid)
        ->assertSet('editingUuid', $rec->uuid)
        ->assertSet('edit.title', 'عنوان مدل')
        ->set('edit.estimated_cost', 'ده میلیون')
        ->call('saveEdit');

    expect($component->get('reviewError'))->not->toBeNull()
        ->and($rec->refresh()->edited_payload)->toBeNull();

    $component
        ->set('edit.title', 'عنوان ویرایش‌شده')
        ->set('edit.estimated_cost', '5,000,000')
        ->call('saveEdit')
        ->assertSet('editingUuid', null);

    $rec->refresh();

    expect($rec->title)->toBe('عنوان مدل')
        ->and($rec->effective('title'))->toBe('عنوان ویرایش‌شده')
        // ورودی به تومان است؛ ذخیره به ریال
        ->and($rec->effective('estimated_cost'))->toBe(50_000_000);
});

it('applies reviewer overrides from the preview when converting a risk', function () {
    $rec = rv_rec($this->plan, ['module' => 'risk', 'risk_level' => 'medium']);

    rv_component($this->owner, $this->event, $this->plan)
        ->call('approve', $rec->uuid)
        ->call('startConvert', $rec->uuid)
        ->set('convertKey', 'risk')
        ->set('overrides.category', 'legal')
        ->call('confirmConvert');

    expect(Risk::query()->firstOrFail()->category->value)->toBe('legal');
});

it('batch-approves only after the explicit confirmation', function () {
    $a = rv_rec($this->plan);
    $b = rv_rec($this->plan);

    $component = rv_component($this->owner, $this->event, $this->plan)
        ->set('picked', [$a->uuid, $b->uuid])
        ->call('approveSelected')
        ->assertSet('reviewError', __('ai.review.err_batch_not_confirmed'));

    expect(AiRecommendation::query()->where('approval_status', 'approved')->count())->toBe(0);

    $component->set('batchConfirm', true)->call('approveSelected');

    expect(AiRecommendation::query()->where('approval_status', 'approved')->count())->toBe(2);
});

it('batch-converts approved recommendations and reports the ones that failed', function () {
    $ok = rv_rec($this->plan);
    $pending = rv_rec($this->plan);

    rv_component($this->owner, $this->event, $this->plan)
        ->call('approve', $ok->uuid)
        ->set('picked', [$ok->uuid, $pending->uuid])
        ->call('convertSelected');

    expect(Task::query()->count())->toBe(1)
        ->and(AiRecommendationConversion::query()->count())->toBe(1);
});

it('records feedback from the UI and ignores unknown ratings', function () {
    $rec = rv_rec($this->plan);

    rv_component($this->owner, $this->event, $this->plan)
        ->call('feedback', $rec->uuid, 'useful')
        ->call('feedback', $rec->uuid, 'bogus');

    expect(AiRecommendationFeedback::query()->count())->toBe(1)
        ->and(AiRecommendationFeedback::query()->first()->rating->value)->toBe('useful');
});

it('never touches a recommendation that belongs to another event', function () {
    [, $otherEvent] = ai_event();
    $foreignPlan = rv_plan($otherEvent, User::query()->find($otherEvent->created_by));
    $foreign = rv_rec($foreignPlan);

    try {
        rv_component($this->owner, $this->event, $this->plan)->call('approve', $foreign->uuid);
    } catch (Throwable) {
        // ۴۰۴ مورد انتظار است؛ مهم این است که چیزی تغییر نکند
    }

    expect($foreign->refresh()->approval_status)->toBe(AiApprovalStatus::Pending)
        ->and($foreign->reviewed_by)->toBeNull();
});

it('forbids event members who are not managers from using the review actions', function () {
    $member = User::factory()->organizational()->create();
    tk_join($this->event, $member, EventRole::Member);

    Livewire::actingAs($member)
        ->test(EventAiPlanner::class, ['event' => $this->event])
        ->assertForbidden();
});
