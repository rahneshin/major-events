<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Enums\AiApprovalStatus;
use App\Enums\AiFeedbackRating;
use App\Enums\AiModule;
use App\Exceptions\AiConversionException;
use App\Exceptions\AiInputIncompleteException;
use App\Exceptions\AiNotAllowedException;
use App\Exceptions\LimitExceededException;
use App\Models\AiPlan;
use App\Models\AiRecommendation;
use App\Models\Event;
use App\Services\Ai\AiPlanService;
use App\Services\Ai\AiQuota;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Ai\Conversion\ConverterRegistry;
use App\Services\Ai\RecommendationReviewService;
use App\Services\Knowledge\Retrieval\RetrievalRequest;
use App\Services\Knowledge\Retrieval\RetrievalService;
use App\Support\Money;
use Closure;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Livewire\Component;

/**
 * تب «برنامه‌ریز AI» هاب رویداد: انتخاب ماژول‌ها، سؤال‌های تکمیلی (خلأها)، تولید در پس‌زمینه (Step 17)
 * و بازبینی پیشنهادها: تأیید / رد / ویرایش / به‌تعویق، تبدیل با پیش‌نمایش و بازخورد (Step 18A).
 * هیچ شیء اجرایی بدون تأیید صریح انسان ساخته نمی‌شود؛ مجوز همه‌ی اکشن‌ها `useAiPlanner` است.
 */
class EventAiPlanner extends Component
{
    public Event $event;

    /** @var list<string> */
    public array $modules = [];

    /** @var array<string, string> */
    public array $answers = [];

    /** @var list<array{key: string, blocking: bool, question: string}> */
    public array $gaps = [];

    public bool $acknowledge = false;

    public ?string $error = null;

    public ?string $selectedUuid = null;

    // ---- بازبینی (Step 18A)

    public ?string $editingUuid = null;

    /** @var array<string, mixed> */
    public array $edit = [];

    public ?string $convertingUuid = null;

    public string $convertKey = '';

    /** @var array<string, mixed> */
    public array $overrides = [];

    /** پیشنهادهای انتخاب‌شده برای کار دسته‌ای (نه `selected` تا با متغیر view یکی نشود) @var list<string> */
    public array $picked = [];

    public bool $batchConfirm = false;

    /** تیک «تأیید متخصص» برای هر پیشنهاد: uuid ← bool @var array<string, bool> */
    public array $expertTicks = [];

    public ?string $reviewError = null;

    /** @var list<string> */
    public array $reviewNotices = [];

    public function mount(Event $event, AiPlanService $service): void
    {
        $this->authorize('useAiPlanner', $event);
        $this->event = $event;
        $this->modules = $service->defaultModules($event);
        $this->selectedUuid = AiPlan::query()
            ->where('event_id', $event->id)
            ->latest('id')
            ->value('uuid');
    }

    public function start(AiPlanService $service): void
    {
        $this->error = null;
        $this->authorize('useAiPlanner', $this->event);

        try {
            $plan = $service->request($this->event, Auth::user(), $this->modules, $this->answers, $this->acknowledge);

            $this->gaps = [];
            $this->answers = [];
            $this->acknowledge = false;
            $this->selectedUuid = $plan->uuid;
            session()->flash('success', __('ai.started'));
        } catch (AiInputIncompleteException $e) {
            $this->gaps = array_map(fn ($gap): array => [
                'key' => $gap->key,
                'blocking' => $gap->blocking,
                'question' => $gap->question(),
            ], $e->gaps);
        } catch (LimitExceededException|AiNotAllowedException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function selectPlan(string $uuid): void
    {
        $exists = AiPlan::query()
            ->where('event_id', $this->event->id)
            ->where('uuid', $uuid)
            ->exists();

        if ($exists) {
            $this->selectedUuid = $uuid;
        }
    }


    // ================================================================ بازبینی (Step 18A)

    public function approve(string $uuid, RecommendationReviewService $review): void
    {
        $this->review(function () use ($uuid, $review): void {
            $review->approve($this->recommendation($uuid), Auth::user(), (bool) ($this->expertTicks[$uuid] ?? false));
        });
    }

    public function reject(string $uuid, RecommendationReviewService $review): void
    {
        $this->review(fn () => $review->reject($this->recommendation($uuid), Auth::user()));
    }

    public function defer(string $uuid, RecommendationReviewService $review): void
    {
        $this->review(fn () => $review->defer($this->recommendation($uuid), Auth::user()));
    }

    public function reopen(string $uuid, RecommendationReviewService $review): void
    {
        $this->review(fn () => $review->reopen($this->recommendation($uuid), Auth::user()));
    }

    public function startEdit(string $uuid): void
    {
        $this->authorize('useAiPlanner', $this->event);
        $rec = $this->recommendation($uuid);

        $risk = $rec->effective('risk_level');

        $this->editingUuid = $uuid;
        $this->convertingUuid = null;
        $this->edit = [
            'title' => (string) $rec->effective('title'),
            'action_description' => (string) $rec->effective('action_description'),
            'phase' => (string) ($rec->effective('phase') ?? 'pre'),
            'suggested_start' => $this->dateString($rec->effective('suggested_start')),
            'suggested_due' => $this->dateString($rec->effective('suggested_due')),
            // نمایش و ورودی به تومان است؛ ذخیره به ریال (سازگار با بقیه‌ی برنامه)
            'estimated_cost' => $rec->effective('estimated_cost') === null
                ? ''
                : Money::format((int) $rec->effective('estimated_cost'), Money::TOMAN, false),
            'risk_level' => $risk instanceof \BackedEnum ? $risk->value : (string) $risk,
        ];
    }

    public function cancelEdit(): void
    {
        $this->editingUuid = null;
        $this->edit = [];
    }

    public function saveEdit(RecommendationReviewService $review): void
    {
        if ($this->editingUuid === null) {
            return;
        }

        $uuid = $this->editingUuid;

        $this->review(function () use ($uuid, $review): void {
            $cost = trim((string) ($this->edit['estimated_cost'] ?? ''));

            $review->edit($this->recommendation($uuid), Auth::user(), [
                'title' => $this->edit['title'] ?? '',
                'action_description' => $this->edit['action_description'] ?? '',
                'phase' => $this->edit['phase'] ?? '',
                'suggested_start' => $this->edit['suggested_start'] ?? null,
                'suggested_due' => $this->edit['suggested_due'] ?? null,
                'estimated_cost' => $cost === '' ? null : (Money::parse($cost, Money::TOMAN) ?? 'invalid'),
                'risk_level' => $this->edit['risk_level'] ?? '',
            ]);

            $this->editingUuid = null;
            $this->edit = [];
        });
    }

    public function startConvert(string $uuid, RecommendationReviewService $review): void
    {
        $this->authorize('useAiPlanner', $this->event);
        $rec = $this->recommendation($uuid);

        $this->convertingUuid = $uuid;
        $this->editingUuid = null;
        $this->convertKey = (string) $review->defaultTargetKey($rec);
        $this->seedOverrides($rec);
    }

    public function updatedConvertKey(): void
    {
        if ($this->convertingUuid === null) {
            return;
        }

        $this->seedOverrides($this->recommendation($this->convertingUuid));
    }

    /**
     * مقدار پیش‌فرض فیلدهای قابل‌انتخاب پیش‌نمایش را در `overrides` می‌نشاند تا select ها با مقدار واقعی شروع کنند.
     */
    private function seedOverrides(AiRecommendation $rec): void
    {
        $this->overrides = [];

        $registry = app(ConverterRegistry::class);

        if ($this->convertKey === '' || ! $registry->has($this->convertKey)) {
            return;
        }

        foreach ($registry->get($this->convertKey)->preview($rec)->fields as $field) {
            if ($field->isChoice()) {
                $this->overrides[$field->name] = (string) $field->value;
            }
        }
    }

    public function cancelConvert(): void
    {
        $this->convertingUuid = null;
        $this->convertKey = '';
        $this->overrides = [];
    }

    public function confirmConvert(RecommendationReviewService $review, ConverterRegistry $registry): void
    {
        if ($this->convertingUuid === null || $this->convertKey === '') {
            return;
        }

        $uuid = $this->convertingUuid;
        $key = $this->convertKey;

        $this->review(function () use ($uuid, $key, $review, $registry): void {
            $review->convert($this->recommendation($uuid), Auth::user(), $key, $this->overrides);

            $this->reviewNotices[] = __('ai.review.converted', ['target' => $registry->get($key)->label()]);
            $this->cancelConvert();
        });
    }

    public function approveSelected(RecommendationReviewService $review): void
    {
        $this->authorize('useAiPlanner', $this->event);

        $this->review(function () use ($review): void {
            $recs = $this->recommendations($this->picked);
            $ticked = array_keys(array_filter($this->expertTicks));

            $report = $review->approveMany($recs, Auth::user(), $this->batchConfirm, $ticked);

            $this->reviewNotices[] = __('ai.review.batch_approved', ['n' => fa_num(count($report['approved']))]);
            foreach ($report['skipped'] as $uuid => $message) {
                $this->reviewNotices[] = $this->titleOf($uuid) . ': ' . $message;
            }

            $this->picked = [];
            $this->batchConfirm = false;
        });
    }

    public function convertSelected(RecommendationReviewService $review): void
    {
        $this->authorize('useAiPlanner', $this->event);

        $this->review(function () use ($review): void {
            $recs = $this->recommendations($this->picked)
                ->sortBy(['module', 'position'])
                ->values();

            $report = $review->convertMany($recs, Auth::user());

            $this->reviewNotices[] = __('ai.review.batch_converted', ['n' => fa_num(count($report['converted']))]);
            foreach ($report['failed'] as $uuid => $message) {
                $this->reviewNotices[] = $this->titleOf($uuid) . ': ' . $message;
            }

            $this->picked = [];
        });
    }

    public function feedback(string $uuid, string $rating, RecommendationReviewService $review): void
    {
        $this->authorize('useAiPlanner', $this->event);

        $case = AiFeedbackRating::tryFrom($rating);
        if ($case === null) {
            return;
        }

        $review->feedback($this->recommendation($uuid), Auth::user(), $case);
    }

    /** اجرای یک اکشن بازبینی؛ خطاهای قابل‌نمایش به پیام تبدیل می‌شوند (نه ۵۰۰) */
    private function review(Closure $action): void
    {
        $this->reviewError = null;
        $this->reviewNotices = [];
        $this->authorize('useAiPlanner', $this->event);

        try {
            $action();
        } catch (AiConversionException|InvalidArgumentException|LimitExceededException $e) {
            $this->reviewError = $e->getMessage();
        }
    }

    /** پیشنهاد حتماً از همین رویداد خوانده می‌شود (tenant-safe)؛ غیر آن ۴۰۴ */
    private function recommendation(string $uuid): AiRecommendation
    {
        return AiRecommendation::query()
            ->where('event_id', $this->event->id)
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * @param  list<string>  $uuids
     * @return \Illuminate\Database\Eloquent\Collection<int, AiRecommendation>
     */
    private function recommendations(array $uuids): \Illuminate\Database\Eloquent\Collection
    {
        return AiRecommendation::query()
            ->where('event_id', $this->event->id)
            ->whereIn('uuid', $uuids)
            ->orderBy('module')
            ->orderBy('position')
            ->get();
    }

    private function titleOf(string $uuid): string
    {
        return (string) AiRecommendation::query()
            ->where('event_id', $this->event->id)
            ->where('uuid', $uuid)
            ->value('title');
    }

    private function dateString(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (string) $value;
    }

    public function render(AiQuota $quota, RetrievalService $retrieval, LlmClient $llm, ConverterRegistry $registry)
    {
        $user = Auth::user();

        $plans = AiPlan::query()
            ->where('event_id', $this->event->id)
            ->latest('id')
            ->limit((int) config('ai.plan.recent_plans_shown', 5))
            ->get();

        $selected = $this->selectedUuid === null
            ? null
            : AiPlan::query()
                ->where('event_id', $this->event->id)
                ->where('uuid', $this->selectedUuid)
                ->with(['recommendations.conversions', 'recommendations.feedback' => fn ($q) => $q->where('user_id', $user->id)])
                ->first();

        // پیش‌نمایش تبدیل (فقط وقتی پنل تبدیل باز است)
        $convertRec = null;
        $preview = null;
        $convertTargets = [];
        if ($this->convertingUuid !== null) {
            $convertRec = AiRecommendation::query()
                ->where('event_id', $this->event->id)
                ->where('uuid', $this->convertingUuid)
                ->with('conversions')
                ->first();

            if ($convertRec !== null) {
                $done = $registry->convertedKeys($convertRec);
                foreach ($registry->forRecommendation($convertRec) as $key => $converter) {
                    if (! in_array($key, $done, true)) {
                        $convertTargets[$key] = $converter->label();
                    }
                }

                if ($this->convertKey !== '' && isset($convertTargets[$this->convertKey])) {
                    $preview = $registry->get($this->convertKey)->preview($convertRec, $this->overrides);
                }
            }
        }

        return view('livewire.events.event-ai-planner', [
            'allModules' => AiModule::cases(),
            'plans' => $plans,
            'selected' => $selected,
            'grouped' => $selected?->recommendations->groupBy(fn ($rec) => $rec->module->value) ?? collect(),
            'polling' => $selected?->status->isActive() ?? false,
            'limit' => $quota->limit($user),
            'used' => $quota->used($user),
            'sourceCount' => count($retrieval->allowedSourceIds($user, new RetrievalRequest('x'))),
            'configured' => $llm->isConfigured(),
            'driver' => (string) config('ai.driver'),
            'blocking' => collect($this->gaps)->contains(fn (array $gap): bool => $gap['blocking']),
            'convertRec' => $convertRec,
            'convertTargets' => $convertTargets,
            'preview' => $preview,
            'registry' => $registry,
            'statuses' => AiApprovalStatus::cases(),
        ]);
    }
}
