<div class="space-y-5" @if ($polling) wire:poll.3s @endif>
    @if (session('success'))
        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('success') }}</div>
    @endif

    @if ($error)
        <div class="rounded-xl border border-signal-200 bg-signal-50 px-4 py-3 text-sm text-signal-700" role="alert">{{ $error }}</div>
    @endif

    <section class="glass rounded-2xl p-5">
        <h3 class="text-base font-bold text-ink-900">{{ __('export.title') }}</h3>
        <p class="mt-1 text-xs text-ink-500">{{ __('export.hint') }}</p>

        @if ($reports === [])
            <p class="mt-4 text-sm text-ink-500">{{ __('export.no_reports') }}</p>
        @else
            <div class="mt-5 grid gap-5 lg:grid-cols-2">
                {{-- گزارش --}}
                <fieldset>
                    <legend class="mb-2 text-xs font-semibold text-ink-600">{{ __('export.choose_report') }}</legend>
                    <div class="space-y-2">
                        @foreach ($reports as $type)
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3 transition
                                {{ $report === $type->value ? 'border-pool-600 bg-pool-50' : 'border-ink-200 bg-white hover:bg-ink-50' }}">
                                <input type="radio" wire:model.live="report" value="{{ $type->value }}" class="mt-1">
                                <span>
                                    <span class="block text-sm font-semibold text-ink-900">{{ $type->label() }}</span>
                                    <span class="block text-[11px] text-ink-500">{{ $type->hint() }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <div class="space-y-5">
                    {{-- قالب فایل --}}
                    <fieldset>
                        <legend class="mb-2 text-xs font-semibold text-ink-600">{{ __('export.choose_format') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($formats as $fmt)
                                @php $allowed = in_array($fmt->value, $allowedFormats, true); @endphp
                                <label @class([
                                    'flex items-center gap-2 rounded-xl border px-3 py-2 text-sm transition',
                                    'cursor-pointer border-pool-600 bg-pool-50 font-semibold' => $allowed && $format === $fmt->value,
                                    'cursor-pointer border-ink-200 bg-white hover:bg-ink-50' => $allowed && $format !== $fmt->value,
                                    'cursor-not-allowed border-ink-100 bg-ink-50 text-ink-400' => ! $allowed,
                                ])>
                                    <input type="radio" wire:model.live="format" value="{{ $fmt->value }}" @disabled(! $allowed)>
                                    {{ $fmt->label() }}
                                    @unless ($allowed)
                                        <span class="text-[10px]">{{ __('export.org_only') }}</span>
                                    @endunless
                                </label>
                            @endforeach
                        </div>
                    </fieldset>

                    {{-- گزینه‌های هر گزارش --}}
                    @if ($report === 'budget')
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink-600">{{ __('export.unit') }}</label>
                            <select wire:model="unit" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                                <option value="toman">{{ __('export.unit_toman') }}</option>
                                <option value="rial">{{ __('export.unit_rial') }}</option>
                            </select>
                        </div>
                    @elseif ($report === 'tasks')
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink-600">{{ __('export.tasks_scope') }}</label>
                            <select wire:model="tasksScope" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                                <option value="all">{{ __('export.scope_all') }}</option>
                                <option value="open">{{ __('export.scope_open') }}</option>
                            </select>
                        </div>
                    @elseif ($report === 'risks')
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink-600">{{ __('export.risks_scope') }}</label>
                            <select wire:model="risksScope" class="w-full rounded-lg border border-ink-300 bg-white px-3 py-2 text-sm">
                                <option value="active">{{ __('export.scope_active') }}</option>
                                <option value="all">{{ __('export.scope_all') }}</option>
                            </select>
                        </div>
                    @endif

                    <button type="button" wire:click="generate" wire:loading.attr="disabled" wire:target="generate"
                        class="inline-flex items-center justify-center rounded-xl bg-pool-700 px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-pool-700/25 transition hover:bg-pool-800 disabled:opacity-50">
                        <span wire:loading.remove wire:target="generate">{{ __('export.generate') }}</span>
                        <span wire:loading wire:target="generate">{{ __('export.generating') }}</span>
                    </button>
                </div>
            </div>
        @endif
    </section>

    <section class="glass rounded-2xl p-5">
        <h3 class="text-sm font-bold text-ink-900">{{ __('export.recent') }}</h3>

        @forelse ($exports as $export)
            <div class="mt-3 flex flex-col gap-2 rounded-xl border border-ink-100 bg-white p-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink-900">
                        {{ $export->report->label() }} · {{ $export->format->label() }}
                    </p>
                    <p class="text-[11px] text-ink-500">
                        {{ jalali_long($export->created_at) }} {{ fa_num($export->created_at->format('H:i')) }}
                        @if ($export->size) · {{ fa_num(number_format($export->size / 1024, 0)) }} {{ __('export.kb') }} @endif
                        @if ($export->status === \App\Enums\ExportStatus::Ready && $export->expires_at)
                            · {{ __('export.expires', ['when' => jalali_long($export->expires_at)]) }}
                        @endif
                    </p>
                    @if ($export->status === \App\Enums\ExportStatus::Failed)
                        <p class="text-[11px] text-signal-600">{{ $export->error }}</p>
                    @endif
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <span @class([
                        'rounded-full px-2.5 py-0.5 text-[11px] font-semibold',
                        'bg-ink-100 text-ink-600' => $export->status->isActive(),
                        'bg-green-100 text-green-700' => $export->status === \App\Enums\ExportStatus::Ready,
                        'bg-red-100 text-red-700' => $export->status === \App\Enums\ExportStatus::Failed,
                    ])>{{ $export->status->label() }}</span>

                    @if ($export->isDownloadable() && auth()->user()->can('download', $export))
                        <a href="{{ $service->downloadUrl($export) }}"
                            class="rounded-lg bg-pool-700 px-3 py-1.5 text-xs font-bold text-white hover:bg-pool-800">{{ __('export.download') }}</a>
                    @endif

                    @unless ($export->status->isActive())
                        <button type="button" wire:click="remove('{{ $export->uuid }}')" wire:confirm="{{ __('export.confirm_delete') }}"
                            class="rounded-lg border border-ink-200 px-3 py-1.5 text-xs font-semibold text-ink-600 hover:bg-ink-50">{{ __('export.delete') }}</button>
                    @endunless
                </div>
            </div>
        @empty
            <p class="mt-3 text-sm text-ink-500">{{ __('export.none_yet') }}</p>
        @endforelse
    </section>
</div>
