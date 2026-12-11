<?php

require_once __DIR__ . '/AiTestHelpers.php';

use App\Enums\AiPlanStatus;
use App\Models\AiPlan;
use App\Models\AiRecommendation;
use App\Models\Event;
use App\Models\User;

/**
 * Helper های تست Step 18A (پیشوند `rv_`). هر فایل تست آن را `require_once` می‌کند.
 */
function rv_plan(Event $event, User $user, array $attributes = []): AiPlan
{
    return AiPlan::query()->create($attributes + [
        'event_id' => $event->id,
        'created_by' => $user->id,
        'status' => AiPlanStatus::Completed,
        'modules' => ['strategy', 'risk', 'marketing', 'budget'],
        'quota_consumed_at' => now(),
    ]);
}

/**
 * پیشنهاد AI آماده‌ی بازبینی (pending). `local_id` به‌صورت خودکار یکتا می‌شود.
 *
 * @param  array<string, mixed>  $overrides
 */
function rv_rec(AiPlan $plan, array $overrides = []): AiRecommendation
{
    static $counter = 0;
    $counter++;

    return AiRecommendation::query()->create($overrides + [
        'ai_plan_id' => $plan->id,
        'event_id' => $plan->event_id,
        'module' => 'strategy',
        'local_id' => 'R' . $counter,
        'position' => $counter,
        'title' => 'پیشنهاد آزمایشی ' . $counter,
        'rationale' => 'چون هدف رویداد این را می‌طلبد.',
        'action_description' => 'اقدام آزمایشی شماره ' . $counter,
        'phase' => 'pre',
        'risk_level' => 'medium',
        'suggested_start' => '2027-02-01',
        'suggested_due' => '2027-02-10',
        'evidence_status' => 'design_suggestion',
        'needs_expert_review' => false,
        'approval_status' => 'pending',
    ]);
}
