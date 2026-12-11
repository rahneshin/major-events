<div class="space-y-5" @if ($polling) wire:poll.3s @endif>
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    @if ($reviewError)
        <div class="rounded-xl border border-signal-200 bg-signal-50 px-4 py-3 text-sm text-signal-700" role="alert">{{ $reviewError }}</div>
    @endif

    @foreach ($reviewNotices as $notice)
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800" wire:key="notice-{{ $loop->index }}">{{ $notice }}</div>
    @endforeach

    @if ($error)
        <div class="rounded-xl border border-signal-200 bg-signal-50 px-4 py-3 text-sm text-signal-700" role="alert">{{ $error }}</div>
    @endif

    @if ($driver === 'fake')
        <div class="rounded-xl border border-flag-300 bg-flag-100 px-4 py-3 text-xs text-ink-800">{{ __('ai.fake_banner') }}</div>
    @elseif (! $configured)
        <div class="rounded-xl border border-signal-200 bg-signal-50 px-4 py-3 text-xs text-signal-700">{{ __('ai.not_configured_banner') }}</div>
    @endif

    <section class="glass rounded-2xl p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h3 class="text-base font-bold text-ink-900">{{ __('ai.title') }}</h3>
                <p class="mt-1 text-xs text-ink-500">{{ __('ai.hint') }}</p>
            </div>
            <div class="text-xs text-ink-500">
                <div>{{ __('ai.sources_available', ['count' => \App\Support\PhoneNumber::toPersianDigits((string) $sourceCount)]) }}</div>
                <div>
                    {{ __('ai.quota', [
                        'used' => \App\Support\PhoneNumber::toPersianDigits((string) $used),
                        'limit' => $limit === null ? __('ai.unlimited') : \App\Support\PhoneNumber::toPersianDigits((string) $limit),
                    ]) }}
                </div>
            </div>
        </div>

        @if ($sourceCount === 0)
            <p class="mt-3 rounded-lg bg-flag-100 px-3 py-2 text-xs text-ink-800">{{ __('ai.no_sources_hint') }}</p>
        @endif

        <fieldset class="mt-5">
            <legend class="mb-2 text-xs font-semibold text-ink-600">{{ __('ai.choose_modules') }}</legend>
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($allModules as $module)
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition
                        {{ in_array($module->value, $modules, true) ? 'border-pool-600 bg-pool-50' : 'border-ink-200 bg-white hover:bg-ink-50' }}">
                        <input type="checkbox" wire:model.live="modules" value="{{ $module->value }}" class="mt-1">
                        <span>
                            <span class="block text-sm font-semibold text-ink-900">{{ $module->label() }}</span>
                            <span class="block text-[11px] text-ink-500">{{ $module->hint() }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        @if ($gaps !== [])
            <div class="mt-5 rounded-xl border border-flag-300 bg-flag-100/60 p-4">
                <h4 class="text-sm font-bold text-ink-900">{{ __('ai.gaps_title') }}</h4>
                <p class="mt-1 text-xs text-ink-600">{{ __('ai.gaps_hint') }}</p>
                <div class="mt-3 space-y-3">
                    @foreach ($gaps as $gap)
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink-700">
                                {{ $gap['question'] }}
                                <span class="ms-1 rounded-full px-2 py-0.5 text-[10px] {{ $gap['blocking'] ? 'bg-signal-50 text-signal-700' : 'bg-ink-100 text-ink-600' }}">
                                    {{ $gap['blocking'] ? __('ai.gap_required') : __('ai.gap_optional') }}
                                </span>
                            </label>
                            <input type="text" wire:model="answers.{{ $gap['key'] }}" maxlength="500"
                                   class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                        </div>
                    @endforeach
                </div>
                @unless ($blocking)
                    <label class="mt-3 flex items-center gap-2 text-xs text-ink-700">
                        <input type="checkbox" wire:model="acknowledge">
                        {{ __('ai.proceed_with_assumptions') }}
                    </label>
                @endunless
            </div>
        @endif

        <div class="mt-5 flex flex-wrap items-center gap-3">
            <button type="button" wire:click="start" wire:loading.attr="disabled" wire:target="start"
                    @disabled(! $configured || $modules === [])
                    class="inline-flex items-center rounded-xl bg-pool-600 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-pool-700 disabled:cursor-not-allowed disabled:opacity-50">
                <span wire:loading.remove wire:target="start">{{ $gaps !== [] ? __('ai.generate_again') : __('ai.generate') }}</span>
                <span wire:loading wire:target="start">{{ __('ai.generating') }}</span>
            </button>
            <span class="text-[11px] text-ink-500">{{ __('ai.disclaimer') }}</span>
        </div>
    </section>

    @if ($plans->isNotEmpty())
        <section class="glass rounded-2xl p-5">
            <h3 class="mb-3 text-sm font-bold text-ink-900">{{ __('ai.history') }}</h3>
            <div class="flex flex-wrap gap-2">
                @foreach ($plans as $plan)
                    <button type="button" wire:click="selectPlan('{{ $plan->uuid }}')" wire:key="plan-{{ $plan->uuid }}"
                            class="rounded-xl border px-3 py-2 text-xs transition
                            {{ $selectedUuid === $plan->uuid ? 'border-pool-600 bg-pool-50 font-semibold' : 'border-ink-200 bg-white hover:bg-ink-50' }}">
                        <span class="block">{{ __('ai.revision', ['n' => \App\Support\PhoneNumber::toPersianDigits((string) $plan->revision)]) }}</span>
                        <span class="mt-1 inline-flex rounded-full px-2 py-0.5 text-[10px] {{ $plan->status->badgeClasses() }}">{{ $plan->status->label() }}</span>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    @if ($selected)
        <section class="glass rounded-2xl p-5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-sm font-bold text-ink-900">
                    {{ __('ai.revision', ['n' => \App\Support\PhoneNumber::toPersianDigits((string) $selected->revision)]) }}
                    <span class="ms-2 inline-flex rounded-full px-2 py-0.5 text-[10px] {{ $selected->status->badgeClasses() }}">{{ $selected->status->label() }}</span>
                </h3>
                @if ($selected->finished_at)
                    <span class="text-[11px] text-ink-500">
                        {{ __('ai.tokens', ['n' => \App\Support\PhoneNumber::toPersianDigits((string) $selected->tokens)]) }}
                        @if ($selected->model) · {{ $selected->model }} @endif
                    </span>
                @endif
            </div>

            @if ($selected->status->isActive())
                <p class="mt-3 text-sm text-ink-600">{{ __('ai.running') }}</p>
            @endif

            @if ($selected->status === \App\Enums\AiPlanStatus::Failed)
                @php $errorKey = 'ai.error.' . ($selected->error ?? 'unknown'); @endphp
                <p class="mt-3 rounded-lg bg-signal-50 px-3 py-2 text-sm text-signal-700">
                    {{ \Illuminate\Support\Facades\Lang::has($errorKey) ? __($errorKey) : __('ai.error.unknown') }}
                </p>
            @endif

            @if (! empty($selected->warnings))
                <details class="mt-3 text-xs text-ink-600">
                    <summary class="cursor-pointer font-semibold">{{ __('ai.warnings') }}</summary>
                    <ul class="mt-2 list-disc space-y-1 ps-5">
                        @foreach ($selected->warnings as $warning)
                            <li dir="ltr" class="text-start">{{ $warning }}</li>
                        @endforeach
                    </ul>
                </details>
            @endif
        </section>

        @if ($selected->status === \App\Enums\AiPlanStatus::Completed && $selected->recommendations->isNotEmpty())
            <section class="glass rounded-2xl p-4" aria-label="{{ __('ai.review.batch_title') }}">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="text-xs font-semibold text-ink-700">
                        {{ __('ai.review.picked', ['n' => fa_num(count($picked))]) }}
                    </span>
                    <label class="flex items-center gap-2 text-xs text-ink-700">
                        <input type="checkbox" wire:model.live="batchConfirm">
                        {{ __('ai.review.batch_confirm') }}
                    </label>
                    <button type="button" wire:click="approveSelected" wire:loading.attr="disabled"
                            @disabled($picked === [] || ! $batchConfirm)
                            class="rounded-lg bg-pool-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-pool-700 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ __('ai.review.approve_selected') }}
                    </button>
                    <button type="button" wire:click="convertSelected" wire:loading.attr="disabled"
                            @disabled($picked === [])
                            class="rounded-lg border border-pool-600 px-3 py-1.5 text-xs font-semibold text-pool-700 transition hover:bg-pool-50 disabled:cursor-not-allowed disabled:opacity-50">
                        {{ __('ai.review.convert_selected') }}
                    </button>
                </div>
                <p class="mt-2 text-[11px] text-ink-500">{{ __('ai.review.batch_hint') }}</p>
            </section>
        @endif

        @foreach ($selected->moduleEnums() as $module)
            @php
                $items = $grouped->get($module->value, collect());
                $summary = $selected->module_summaries[$module->value] ?? null;
            @endphp
            <section class="glass rounded-2xl p-5" wire:key="module-{{ $selected->uuid }}-{{ $module->value }}">
                <h3 class="text-base font-bold text-ink-900">{{ $module->label() }}</h3>

                @if ($summary)
                    <p class="mt-2 text-sm text-ink-700">{{ $summary['summary'] }}</p>
                    <div class="mt-3 grid gap-3 text-xs text-ink-600 md:grid-cols-3">
                        @foreach (['known_facts' => 'ai.known_facts', 'assumptions' => 'ai.assumptions', 'information_gaps' => 'ai.information_gaps'] as $field => $label)
                            @if (! empty($summary[$field]))
                                <div>
                                    <h4 class="mb-1 font-semibold text-ink-700">{{ __($label) }}</h4>
                                    <ul class="list-disc space-y-1 ps-5">
                                        @foreach ($summary[$field] as $line)
                                            <li>{{ $line }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @elseif (! $selected->status->isActive())
                    <p class="mt-2 text-xs text-signal-700">{{ __('ai.module_failed') }}</p>
                @endif

                <div class="mt-4 space-y-3">
                    @forelse ($items as $rec)
                        <article class="rounded-xl border border-ink-200 bg-white p-4" wire:key="rec-{{ $rec->uuid }}">
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="flex items-center">
                                    <input type="checkbox" wire:model.live="picked" value="{{ $rec->uuid }}" class="me-2" aria-label="{{ __('ai.review.pick') }}">
                                </label>
                                <h4 class="text-sm font-bold text-ink-900">{{ $rec->effective('title') }}</h4>
                                <span class="rounded-full px-2 py-0.5 text-[10px] {{ $rec->approval_status->badgeClasses() }}">{{ $rec->approval_status->label() }}</span>
                                @if (! empty($rec->edited_payload))
                                    <span class="rounded-full bg-flag-100 px-2 py-0.5 text-[10px] text-ink-800">{{ __('ai.review.edited_badge') }}</span>
                                @endif
                                <span class="rounded-full px-2 py-0.5 text-[10px] {{ $rec->evidence_status->badgeClasses() }}">{{ $rec->evidence_status->label() }}</span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] {{ $rec->risk_level->badgeClasses() }}">{{ __('ai.risk') }}: {{ $rec->risk_level->label() }}</span>
                                @if ($rec->needs_expert_review)
                                    <span class="rounded-full bg-signal-500 px-2 py-0.5 text-[10px] text-white">{{ __('ai.needs_expert') }}</span>
                                @endif
                            </div>

                            <p class="mt-2 text-sm text-ink-700">{{ $rec->rationale }}</p>
                            <p class="mt-2 text-sm text-ink-900"><span class="font-semibold">{{ __('ai.action') }}:</span> {{ $rec->effective('action_description') }}</p>

                            @if ($rec->goal_link)
                                <p class="mt-1 text-xs text-ink-600"><span class="font-semibold">{{ __('ai.goal_link') }}:</span> {{ $rec->goal_link }}</p>
                            @endif

                            <dl class="mt-3 grid gap-2 text-xs text-ink-600 sm:grid-cols-2 lg:grid-cols-4">
                                @if ($rec->effective('phase'))
                                    <div><dt class="text-ink-400">{{ __('ai.phase') }}</dt><dd>{{ (\App\Enums\TaskPhase::tryFrom((string) $rec->effective('phase')) ?? \App\Enums\TaskPhase::Pre)->label() }}</dd></div>
                                @endif
                                @if ($rec->owner_role)
                                    <div><dt class="text-ink-400">{{ __('ai.owner_role') }}</dt><dd>{{ $rec->owner_role }}</dd></div>
                                @endif
                                @if ($rec->effective('suggested_start') || $rec->effective('suggested_due'))
                                    <div><dt class="text-ink-400">{{ __('ai.timing') }}</dt><dd>{{ \App\Support\Jalali::range($rec->effective('suggested_start'), $rec->effective('suggested_due')) }}</dd></div>
                                @elseif ($rec->start_offset_days !== null)
                                    <div><dt class="text-ink-400">{{ __('ai.timing') }}</dt>
                                        <dd>{{ __('ai.offset', ['start' => \App\Support\PhoneNumber::toPersianDigits((string) $rec->start_offset_days), 'due' => \App\Support\PhoneNumber::toPersianDigits((string) ($rec->due_offset_days ?? $rec->start_offset_days))]) }}</dd></div>
                                @endif
                                @if ($rec->effective('estimated_cost') !== null)
                                    <div><dt class="text-ink-400">{{ __('ai.estimated_cost') }}</dt><dd>{{ \App\Support\Money::format((int) $rec->effective('estimated_cost'), \App\Support\Money::TOMAN) }}</dd></div>
                                @endif
                                @if ($rec->target_group)
                                    <div><dt class="text-ink-400">{{ __('ai.target_group') }}</dt><dd>{{ $rec->target_group }}</dd></div>
                                @endif
                                @if (! empty($rec->kpi['name']))
                                    <div><dt class="text-ink-400">{{ __('ai.kpi') }}</dt><dd>{{ $rec->kpi['name'] }}@if (! empty($rec->kpi['target'])) — {{ $rec->kpi['target'] }}@endif</dd></div>
                                @endif
                            </dl>

                            @if ($rec->cost_basis)
                                <p class="mt-2 text-xs text-ink-500"><span class="font-semibold">{{ __('ai.cost_basis') }}:</span> {{ $rec->cost_basis }}</p>
                            @endif

                            @if ($rec->needs_expert_review && $rec->expert_review_reason)
                                <p class="mt-2 rounded-lg bg-signal-50 px-3 py-2 text-xs text-signal-700">{{ $rec->expert_review_reason }}</p>
                            @endif

                            @if (! empty($rec->evidence_refs))
                                <div class="mt-3 border-t border-ink-100 pt-2 text-[11px] text-ink-500">
                                    <span class="font-semibold">{{ __('ai.evidence_refs') }}:</span>
                                    @foreach ($rec->evidence_refs as $ref)
                                        <span class="ms-1 inline-block rounded bg-ink-50 px-2 py-0.5">
                                            {{ $ref['source_title'] }}@if (! empty($ref['year'])) ({{ \App\Support\PhoneNumber::toPersianDigits((string) $ref['year']) }})@endif
                                            — {{ __('ai.pages', ['from' => \App\Support\PhoneNumber::toPersianDigits((string) $ref['page_start']), 'to' => \App\Support\PhoneNumber::toPersianDigits((string) $ref['page_end'])]) }}
                                        </span>
                                    @endforeach
                                </div>
                            @endif

                            @include('livewire.events.partials.ai-recommendation-review', ['rec' => $rec])
                        </article>
                    @empty
                        @if ($summary)
                            <p class="text-xs text-ink-500">{{ __('ai.no_recommendations') }}</p>
                        @endif
                    @endforelse
                </div>
            </section>
        @endforeach

        @if ($selected->status === \App\Enums\AiPlanStatus::Completed)
            <p class="text-center text-[11px] text-ink-500">{{ __('ai.review.footer_hint') }}</p>
        @endif
    @endif
</div>
