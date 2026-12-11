{{--
    Step 18A — بازبینی یک پیشنهاد AI: تأیید / رد / ویرایش / به‌تعویق، تبدیل با پیش‌نمایش، بازخورد.
    داخل کارت پیشنهاد در `event-ai-planner` include می‌شود (متغیرها از آن صفحه می‌آیند).
--}}
@use('App\Enums\AiApprovalStatus')
@php
    $uuid = $rec->uuid;
    $isEditing = $editingUuid === $uuid;
    $isConverting = $convertingUuid === $uuid;
    $conversions = $rec->conversions;
    $isConverted = $conversions->isNotEmpty();
    $done = $conversions->pluck('target_type')->all();
    $remaining = array_filter($registry->forRecommendation($rec), fn ($c): bool => ! in_array($c->key(), $done, true));
    $status = $rec->approval_status;
    $myRating = $rec->feedback->first()?->rating;
@endphp

<div class="mt-3 space-y-3 border-t border-ink-100 pt-3" wire:key="review-{{ $uuid }}">
    @foreach ($conversions as $conversion)
        @php
            $known = $registry->has($conversion->target_type);
            $converter = $known ? $registry->get($conversion->target_type) : null;
        @endphp
        <p class="rounded-lg bg-pool-50 px-3 py-2 text-xs text-pool-800" wire:key="conv-{{ $conversion->id }}">
            {{ __('ai.review.converted_to', ['target' => $converter?->label() ?? $conversion->target_type]) }}
            @if ($converter)
                <a href="{{ route('events.show', ['event' => $event, 'tab' => $converter->tab()]) }}" wire:navigate class="ms-2 font-semibold underline">{{ __('ai.review.view_target') }}</a>
            @endif
        </p>
    @endforeach

    @if ($isEditing)
        <div class="space-y-3 rounded-xl border border-ink-200 bg-ink-50/50 p-3">
            <h5 class="text-xs font-bold text-ink-800">{{ __('ai.review.edit_title') }}</h5>
            <p class="text-[11px] text-ink-500">{{ __('ai.review.edit_hint') }}</p>

            <div>
                <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-title-{{ $uuid }}">{{ __('ai.review.field.title') }}</label>
                <input id="ed-title-{{ $uuid }}" type="text" wire:model="edit.title" maxlength="255" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
            </div>
            <div>
                <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-action-{{ $uuid }}">{{ __('ai.review.field.action_description') }}</label>
                <textarea id="ed-action-{{ $uuid }}" wire:model="edit.action_description" rows="3" maxlength="4000" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm"></textarea>
            </div>

            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-phase-{{ $uuid }}">{{ __('ai.review.field.phase') }}</label>
                    <select id="ed-phase-{{ $uuid }}" wire:model="edit.phase" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                        @foreach (\App\Enums\TaskPhase::cases() as $phase)
                            <option value="{{ $phase->value }}">{{ $phase->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-risk-{{ $uuid }}">{{ __('ai.review.field.risk_level') }}</label>
                    <select id="ed-risk-{{ $uuid }}" wire:model="edit.risk_level" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                        @foreach (\App\Enums\RiskLevel::cases() as $level)
                            <option value="{{ $level->value }}">{{ $level->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-cost-{{ $uuid }}">{{ __('ai.review.field.estimated_cost') }}</label>
                    <input id="ed-cost-{{ $uuid }}" type="text" inputmode="numeric" wire:model="edit.estimated_cost" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm" placeholder="{{ __('ai.review.cost_placeholder') }}">
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-start-{{ $uuid }}">{{ __('ai.review.field.suggested_start') }}</label>
                    <x-jalali-picker id="ed-start-{{ $uuid }}" wire:model="edit.suggested_start" />
                </div>
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="ed-due-{{ $uuid }}">{{ __('ai.review.field.suggested_due') }}</label>
                    <x-jalali-picker id="ed-due-{{ $uuid }}" wire:model="edit.suggested_due" />
                </div>
            </div>

            <div class="flex gap-2">
                <button type="button" wire:click="saveEdit" class="rounded-lg bg-pool-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-pool-700">{{ __('ai.review.save_edit') }}</button>
                <button type="button" wire:click="cancelEdit" class="rounded-lg border border-ink-300 px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50">{{ __('ai.review.cancel') }}</button>
            </div>
        </div>
    @endif

    @if ($isConverting && $convertRec)
        <div class="space-y-3 rounded-xl border border-pool-300 bg-pool-50/40 p-3">
            <h5 class="text-xs font-bold text-ink-800">{{ __('ai.review.convert_title') }}</h5>

            @if ($convertTargets === [])
                <p class="text-xs text-ink-600">{{ __('ai.review.no_targets') }}</p>
            @else
                <div>
                    <label class="mb-1 block text-xs font-semibold text-ink-700" for="cv-target-{{ $uuid }}">{{ __('ai.review.target_label') }}</label>
                    <select id="cv-target-{{ $uuid }}" wire:model.live="convertKey" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm sm:w-72">
                        @foreach ($convertTargets as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif

            @if ($preview)
                @if ($preview->isBlocked())
                    <p class="rounded-lg bg-signal-50 px-3 py-2 text-xs text-signal-700">{{ $preview->blockedReason }}</p>
                @endif

                <dl class="divide-y divide-ink-100 rounded-lg border border-ink-200 bg-white text-xs">
                    @foreach ($preview->fields as $field)
                        <div class="grid gap-1 px-3 py-2 sm:grid-cols-[10rem_1fr_auto] sm:items-center" wire:key="pf-{{ $uuid }}-{{ $field->name }}">
                            <dt class="font-semibold text-ink-600">{{ $field->label }}</dt>
                            <dd class="text-ink-900">
                                @if ($field->isChoice())
                                    <select wire:model.live="overrides.{{ $field->name }}" class="w-full rounded-md border border-ink-300 bg-white px-2 py-1 text-xs sm:w-64">
                                        @foreach ($field->options as $value => $label)
                                            <option value="{{ $value }}">{{ $label }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="whitespace-pre-line">{{ $field->display }}</span>
                                @endif
                            </dd>
                            <dd>
                                <span class="rounded-full bg-ink-100 px-2 py-0.5 text-[10px] text-ink-600">{{ $field->sourceLabel() }}</span>
                            </dd>
                        </div>
                    @endforeach
                </dl>

                @foreach ($preview->warnings as $warning)
                    <p class="rounded-lg bg-flag-100 px-3 py-2 text-xs text-ink-800">{{ $warning }}</p>
                @endforeach
            @endif

            <div class="flex gap-2">
                <button type="button" wire:click="confirmConvert" wire:loading.attr="disabled" wire:target="confirmConvert"
                        @disabled(! $preview || $preview->isBlocked())
                        class="rounded-lg bg-pool-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-pool-700 disabled:cursor-not-allowed disabled:opacity-50">
                    {{ __('ai.review.convert_confirm') }}
                </button>
                <button type="button" wire:click="cancelConvert" class="rounded-lg border border-ink-300 px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50">{{ __('ai.review.cancel') }}</button>
            </div>
        </div>
    @endif

    @unless ($isEditing || $isConverting)
        @if ($rec->needs_expert_review && $status !== AiApprovalStatus::Approved && ! $isConverted)
            <label class="flex items-start gap-2 rounded-lg bg-signal-50 px-3 py-2 text-xs text-signal-700">
                <input type="checkbox" wire:model="expertTicks.{{ $uuid }}" class="mt-0.5">
                <span>{{ __('ai.review.expert_tick') }}</span>
            </label>
        @endif

        <div class="flex flex-wrap items-center gap-2">
            @if (! $isConverted)
                @if ($status !== AiApprovalStatus::Approved)
                    <button type="button" wire:click="approve('{{ $uuid }}')" class="rounded-lg bg-pool-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-pool-700">{{ __('ai.review.approve') }}</button>
                @endif

                @if ($status === AiApprovalStatus::Pending)
                    <button type="button" wire:click="reject('{{ $uuid }}')" class="rounded-lg border border-signal-300 px-3 py-1.5 text-xs text-signal-700 hover:bg-signal-50">{{ __('ai.review.reject') }}</button>
                    <button type="button" wire:click="defer('{{ $uuid }}')" class="rounded-lg border border-ink-300 px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50">{{ __('ai.review.defer') }}</button>
                @endif

                @if ($status === AiApprovalStatus::Rejected || $status === AiApprovalStatus::Deferred || $status === AiApprovalStatus::Approved)
                    <button type="button" wire:click="reopen('{{ $uuid }}')" class="rounded-lg border border-ink-300 px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50">{{ __('ai.review.reopen') }}</button>
                @endif

                <button type="button" wire:click="startEdit('{{ $uuid }}')" class="rounded-lg border border-ink-300 px-3 py-1.5 text-xs text-ink-700 hover:bg-ink-50">{{ __('ai.review.edit') }}</button>
            @endif

            @if ($status === AiApprovalStatus::Approved && $remaining !== [])
                <button type="button" wire:click="startConvert('{{ $uuid }}')" class="rounded-lg border border-pool-600 px-3 py-1.5 text-xs font-semibold text-pool-700 hover:bg-pool-50">{{ __('ai.review.convert') }}</button>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2 text-[11px] text-ink-500">
            <span>{{ __('ai.review.feedback_prompt') }}</span>
            @foreach (\App\Enums\AiFeedbackRating::cases() as $rating)
                <button type="button" wire:click="feedback('{{ $uuid }}', '{{ $rating->value }}')"
                        aria-pressed="{{ $myRating === $rating ? 'true' : 'false' }}"
                        class="rounded-full border px-2 py-0.5 transition {{ $myRating === $rating ? 'border-pool-600 bg-pool-50 font-semibold text-pool-800' : 'border-ink-200 hover:bg-ink-50' }}">
                    {{ $rating->label() }}
                </button>
            @endforeach
        </div>
    @endunless
</div>
