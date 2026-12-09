<?php

declare(strict_types=1);

namespace App\Services\Ai;

use App\Models\Event;

/**
 * جزء B/C: پروفایل رویداد برای مدل. فقط داده‌ی رویداد؛ نام، موبایل و مشخصات اعضا و افراد هرگز نمی‌رود.
 * همه‌ی متن‌های آزاد خنثی‌سازی می‌شوند (جداکننده‌ها) چون به‌عنوان «داده» وارد پرامپت می‌شوند.
 */
final class EventProfileBuilder
{
    /** @return array<string, mixed> */
    public function build(Event $event): array
    {
        $event->loadMissing(['goals', 'organization', 'committees']);

        $start = $event->start_date;
        $end = $event->end_date;
        $today = today();

        $goals = [];

        foreach ($event->goals as $goal) {
            $goals[] = array_filter([
                'kind' => $goal->kind?->value,
                'title' => $goal->title,
                'description' => $goal->description,
                'priority' => $goal->priority,
                'smart_measure' => $goal->smart_measure,
                'target_value' => $goal->target_value,
                'unit' => $goal->unit,
            ], fn ($value) => $value !== null && $value !== '');
        }

        $profile = [
            'today' => $today->toDateString(),
            'country' => 'ایران',
            'title' => $event->title,
            'sport' => $event->sport_type,
            'event_type' => $event->event_type?->label(),
            'scale' => $event->scale?->label(),
            'organizer' => $event->organization?->name,
            'province' => $event->province,
            'city' => $event->city,
            'venue' => $event->venue_name,
            'start_date' => $start?->toDateString(),
            'end_date' => $end?->toDateString(),
            'duration_days' => ($start !== null && $end !== null) ? max(1, (int) $start->diffInDays($end) + 1) : null,
            'days_until_start' => $start !== null ? (int) $today->diffInDays($start, false) : null,
            'expected_participants' => $event->expected_participants,
            'expected_spectators' => $event->expected_spectators,
            'budget_estimate_rial' => $event->budget_estimate,
            'main_goal' => $event->main_goal_type === null
                ? null
                : ['type' => $event->main_goal_type->value, 'label' => $event->main_goal_type->label()],
            'description' => $event->description !== null ? mb_substr($event->description, 0, 1500) : null,
            'goals' => $goals,
            'existing_committees' => $event->committees->pluck('name')->filter()->values()->all(),
        ];

        $profile = array_filter(
            $profile,
            fn ($value) => $value !== null && $value !== '' && $value !== [],
        );

        return $this->clean($profile);
    }

    private function clean(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn ($item) => $this->clean($item), $value);
        }

        return is_string($value) ? InjectionGuard::neutralize($value) : $value;
    }
}
