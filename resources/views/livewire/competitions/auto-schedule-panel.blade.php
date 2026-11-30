<div class="space-y-4">
    @if ($notice)
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ $notice }}</div>
    @endif
    @if ($error)
        <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $error }}</div>
    @endif

    <form wire:submit="previewPlan" class="glass space-y-4 rounded-2xl p-5">
        <p class="text-sm font-bold text-slate-900">{{ __('bracket.ui.schedule_title') }}</p>
        <p class="text-xs text-slate-500">{{ __('bracket.ui.schedule_hint') }}</p>

        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-xs font-semibold text-slate-600">{{ __('bracket.ui.courts') }}
                <textarea wire:model="courts" rows="3" placeholder="{{ __('bracket.ui.courts_placeholder') }}" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></textarea>
            </label>
            <div class="space-y-1">
                <p class="text-xs font-semibold text-slate-600">{{ __('bracket.ui.start_date') }}</p>
                <x-jalali-picker id="as-date" wire:model="startDate" />
            </div>
        </div>

        <div class="grid gap-3 sm:grid-cols-4">
            <label class="block text-xs font-semibold text-slate-600">{{ __('bracket.ui.day_start') }}
                <input type="time" wire:model="dayStart" dir="ltr" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>
            <label class="block text-xs font-semibold text-slate-600">{{ __('bracket.ui.day_end') }}
                <input type="time" wire:model="dayEnd" dir="ltr" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>
            <label class="block text-xs font-semibold text-slate-600">{{ __('bracket.ui.match_minutes') }}
                <input type="number" wire:model="matchMinutes" min="10" max="480" dir="ltr" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>
            <label class="block text-xs font-semibold text-slate-600">{{ __('bracket.ui.rest_minutes') }}
                <input type="number" wire:model="restMinutes" min="0" max="720" dir="ltr" class="mt-1 w-full rounded-lg border-slate-300 text-sm">
            </label>
        </div>

        <div class="flex flex-wrap gap-4 text-xs text-slate-600">
            <label class="flex items-center gap-2"><input type="checkbox" wire:model="fridayOff" class="rounded border-slate-300"> {{ __('bracket.ui.friday_off') }}</label>
            <label class="flex items-center gap-2"><input type="checkbox" wire:model="reschedule" class="rounded border-slate-300"> {{ __('bracket.ui.reschedule') }}</label>
        </div>

        <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-bold text-white hover:bg-indigo-700">{{ __('bracket.ui.preview') }}</button>
    </form>

    @if ($preview)
        <div class="glass space-y-3 rounded-2xl p-5">
            <p class="text-sm text-slate-700">
                {{ __('bracket.ui.preview_summary', ['count' => fa_num($preview['count']), 'days' => fa_num($preview['days'])]) }}
                @if ($preview['finish']) — {{ __('bracket.ui.finish_at', ['at' => $preview['finish']]) }} @endif
            </p>
            @if ($preview['unscheduled'] > 0)
                <p class="text-xs font-semibold text-amber-700">{{ __('bracket.ui.unscheduled', ['count' => fa_num($preview['unscheduled'])]) }}</p>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-xs">
                    <tbody>
                        @foreach ($preview['rows'] as $row)
                            <tr class="border-t border-slate-100">
                                <td class="py-1.5 text-slate-400">{{ fa_num($row['number']) }}</td>
                                <td class="py-1.5">{{ $row['a'] }} <span class="text-slate-400">{{ __('competition.vs') }}</span> {{ $row['b'] }}</td>
                                <td class="py-1.5 tabular-nums">{{ $row['at'] }}</td>
                                <td class="py-1.5">{{ $row['court'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($preview['count'] > 0)
                <button type="button" wire:click="apply" wire:confirm="{{ __('bracket.ui.apply_confirm') }}" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-bold text-white hover:bg-emerald-700">{{ __('bracket.ui.apply') }}</button>
            @endif
        </div>
    @endif
</div>
