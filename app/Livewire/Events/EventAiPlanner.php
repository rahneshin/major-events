<?php

declare(strict_types=1);

namespace App\Livewire\Events;

use App\Enums\AiModule;
use App\Exceptions\AiInputIncompleteException;
use App\Exceptions\AiNotAllowedException;
use App\Exceptions\LimitExceededException;
use App\Models\AiPlan;
use App\Models\Event;
use App\Services\Ai\AiPlanService;
use App\Services\Ai\AiQuota;
use App\Services\Ai\Contracts\LlmClient;
use App\Services\Knowledge\Retrieval\RetrievalRequest;
use App\Services\Knowledge\Retrieval\RetrievalService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * تب «برنامه‌ریز AI» هاب رویداد (Step 17): انتخاب ماژول‌ها، سؤال‌های تکمیلی (خلأها)، تولید در پس‌زمینه
 * و نمایش «فقط‌خواندنی» پیشنهادها با وضعیت شواهد. تأیید/رد و تبدیل به وظیفه در Step 18 است.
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

    public function render(AiQuota $quota, RetrievalService $retrieval, LlmClient $llm)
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
                ->with('recommendations')
                ->first();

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
        ]);
    }
}
