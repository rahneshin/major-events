<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Enums\AiModule;
use App\Enums\AiPlanStatus;
use App\Exceptions\AiInputIncompleteException;
use App\Exceptions\AiNotAllowedException;
use App\Jobs\GenerateAiPlan;
use App\Models\AiPlan;
use App\Models\Event;
use App\Models\User;

/**
 * ورودی تولید برنامه‌ی AI: مجوز (نقش + طرح) ← سقف ماهانه ← خلأ اطلاعاتی ← ساخت AiPlan ← صف/اجرای هم‌زمان.
 * هر درخواست یک AiPlan جدید با شماره‌ی `revision` بعدیِ همان رویداد می‌سازد (طرح قبلی دست نمی‌خورد).
 */
final class AiPlanService
{
    public function __construct(
        private readonly AiQuota $quota,
        private readonly GapDetector $gaps,
        private readonly EventProfileBuilder $profiles,
    ) {}

    /**
     * @param  list<string>  $modules  مقدارهای AiModule
     * @param  array<string, mixed>  $answers  پاسخ به سؤال‌های تکمیلی (کلید ← متن)
     *
     * @throws AiNotAllowedException
     * @throws AiInputIncompleteException
     * @throws \App\Exceptions\LimitExceededException
     */
    public function request(Event $event, User $actor, array $modules, array $answers = [], bool $acknowledgeGaps = false): AiPlan
    {
        if (! $actor->can('useAiPlanner', $event)) {
            throw new AiNotAllowedException;
        }

        $enums = $this->normalizeModules($modules);

        if ($enums === []) {
            throw new AiNotAllowedException(__('ai.errors.no_module'));
        }

        $this->quota->assertAvailable($actor);

        $clean = $this->gaps->cleanAnswers($answers);
        $open = $this->gaps->detect($event, $enums, $clean);
        $blocking = array_values(array_filter($open, fn (Gap $gap): bool => $gap->blocking));

        if ($blocking !== [] || ($open !== [] && ! $acknowledgeGaps)) {
            throw new AiInputIncompleteException($open);
        }

        $plan = AiPlan::query()->create([
            'event_id' => $event->id,
            'created_by' => $actor->id,
            'status' => AiPlanStatus::Pending,
            'revision' => ((int) AiPlan::query()->where('event_id', $event->id)->max('revision')) + 1,
            'modules' => array_map(fn (AiModule $m): string => $m->value, $enums),
            'input_snapshot' => [
                'profile' => $this->profiles->build($event),
                'answers' => $clean,
                'open_gaps' => array_map(fn (Gap $gap): string => $gap->key, $open),
            ],
        ]);

        if (config('ai.run_inline')) {
            GenerateAiPlan::dispatchSync($plan);
        } else {
            GenerateAiPlan::dispatch($plan)->afterCommit();
        }

        return $plan->refresh();
    }

    /** ماژول‌های پیش‌فرض بر اساس هدف اصلی رویداد (حالت‌های هدف‌محور) */
    public function defaultModules(Event $event): array
    {
        $type = $event->main_goal_type?->value;
        $modules = (array) config('ai.goal_modes.' . ($type ?? 'mixed'), []);

        return array_values(array_filter($modules, fn ($value): bool => AiModule::tryFrom((string) $value) !== null));
    }

    /**
     * @param  list<string>  $modules
     * @return list<AiModule>
     */
    public function normalizeModules(array $modules): array
    {
        $seen = [];

        foreach ($modules as $value) {
            $module = AiModule::tryFrom((string) $value);

            if ($module !== null) {
                $seen[$module->value] = $module;
            }
        }

        return array_values($seen);
    }
}
