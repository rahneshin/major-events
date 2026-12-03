<div>
    <x-page-header :title="__('knowledge.title')" :subtitle="__('knowledge.subtitle')">
        <x-slot:actions>
            @if ($targets !== [])
                <button type="button" wire:click="$toggle('showUpload')"
                        class="inline-flex items-center rounded-xl bg-pool-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-pool-700">
                    {{ $showUpload ? __('knowledge.upload.close') : __('knowledge.upload.button') }}
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>

    @if ($showUpload && $targets !== [])
        <x-card :title="__('knowledge.upload.title')" class="mb-6">
            @if ($errors->any())
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
                    <ul class="list-disc space-y-1 ps-5">
                        @foreach ($errors->all() as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form wire:submit="save" class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.upload.file') }}</label>
                    <input type="file" wire:model="file" accept=".pdf,.pptx,.docx,.xlsx,.txt,.md"
                           class="block w-full rounded-xl border border-ink-200 bg-white p-2 text-sm">
                    <p class="mt-1 text-xs text-ink-500">{{ __('knowledge.upload.file_hint', ['mb' => $maxMb]) }}</p>
                    <div wire:loading wire:target="file" class="mt-1 text-xs text-pool-700">{{ __('knowledge.upload.uploading') }}</div>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.upload.target') }}</label>
                    <select wire:model="target" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                        @foreach ($targets as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.title') }} *</label>
                    <input type="text" wire:model="title" maxlength="255" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                </div>

                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.author') }}</label>
                    <input type="text" wire:model="author" maxlength="255" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.publisher') }}</label>
                    <input type="text" wire:model="publisher" maxlength="255" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.year') }}</label>
                    <input type="text" inputmode="numeric" wire:model="year" maxlength="4" placeholder="2020" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.edition') }}</label>
                    <input type="text" wire:model="edition" maxlength="60" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.source_type') }}</label>
                    <select wire:model="sourceType" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                        @foreach (\App\Enums\KnowledgeSourceType::cases() as $type)
                            <option value="{{ $type->value }}">{{ $type->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.language') }}</label>
                    <select wire:model="language" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                        <option value="">{{ __('knowledge.unknown') }}</option>
                        <option value="fa">{{ __('knowledge.lang.fa') }}</option>
                        <option value="en">{{ __('knowledge.lang.en') }}</option>
                        <option value="ar">{{ __('knowledge.lang.ar') }}</option>
                        <option value="other">{{ __('knowledge.lang.other') }}</option>
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.jurisdiction') }}</label>
                    <input type="text" wire:model="jurisdiction" maxlength="16" placeholder="IR / US / INTL" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.authority_level') }}</label>
                    <select wire:model="authorityLevel" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                        <option value="">{{ __('knowledge.unknown') }}</option>
                        @foreach (\App\Enums\KnowledgeAuthorityLevel::cases() as $level)
                            <option value="{{ $level->value }}">{{ $level->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.license_status') }}</label>
                    <select wire:model="licenseStatus" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                        <option value="">{{ __('knowledge.unknown') }}</option>
                        @foreach (\App\Enums\KnowledgeLicenseStatus::cases() as $license)
                            <option value="{{ $license->value }}">{{ $license->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <label class="mb-1 block text-sm font-medium text-ink-700">{{ __('knowledge.field.domain_tags') }}</label>
                    <input type="text" wire:model="domainTags" maxlength="500" placeholder="sport_events, risk" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                    <p class="mt-1 text-xs text-ink-500">{{ __('knowledge.field.domain_tags_hint') }}</p>
                </div>

                <div class="sm:col-span-2 flex items-center gap-3">
                    <button type="submit" wire:loading.attr="disabled" wire:target="save,file"
                            class="inline-flex items-center rounded-xl bg-pool-600 px-5 py-2 text-sm font-semibold text-white transition hover:bg-pool-700 disabled:opacity-50">
                        {{ __('knowledge.upload.submit') }}
                    </button>
                    <span wire:loading wire:target="save" class="text-xs text-ink-500">{{ __('knowledge.upload.saving') }}</span>
                </div>
            </form>
        </x-card>
    @endif

    <div class="mb-4 grid gap-3 sm:grid-cols-3">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('knowledge.filter.search') }}"
               class="rounded-xl border border-ink-200 px-3 py-2 text-sm sm:col-span-1">
        <select wire:model.live="filterStatus" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
            <option value="">{{ __('knowledge.filter.all_statuses') }}</option>
            @foreach (\App\Enums\KnowledgeReviewStatus::cases() as $status)
                <option value="{{ $status->value }}">{{ $status->label() }}</option>
            @endforeach
        </select>
        <select wire:model.live="filterScope" class="rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
            <option value="">{{ __('knowledge.filter.all_scopes') }}</option>
            @foreach (\App\Enums\KnowledgeScope::cases() as $scope)
                <option value="{{ $scope->value }}">{{ $scope->label() }}</option>
            @endforeach
        </select>
    </div>

    @if ($sources->isEmpty())
        <x-empty-state :title="__('knowledge.empty.title')" :description="__('knowledge.empty.description')" />
    @else
        <div class="space-y-3">
            @foreach ($sources as $item)
                <a href="{{ route('knowledge.show', $item) }}" wire:navigate wire:key="source-{{ $item->id }}"
                   class="block rounded-xl border border-ink-200 bg-white p-4 shadow-sm transition hover:border-pool-300 hover:shadow">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="truncate text-base font-semibold text-ink-900">{{ $item->title }}</h3>
                            <p class="mt-0.5 text-xs text-ink-500">
                                {{ $item->author ?: __('knowledge.unknown') }}
                                @if ($item->year) · <span dir="ltr">{{ $item->year }}</span> @endif
                                · {{ $item->source_type->label() }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <x-badge :color="$item->isGlobal() ? 'primary' : 'gray'">
                                {{ $item->isGlobal() ? __('knowledge.scope.global') : ($item->organization?->name ?? __('knowledge.scope.organization')) }}
                            </x-badge>
                            <x-badge :color="$item->review_status->badgeColor()">{{ $item->review_status->label() }}</x-badge>
                            <x-badge :color="$item->processing_status->badgeColor()">{{ $item->processing_status->label() }}</x-badge>
                            @if ($item->flagged_page_count > 0)
                                <x-badge color="warning">{{ __('knowledge.flagged_count', ['count' => $item->flagged_page_count]) }}</x-badge>
                            @endif
                        </div>
                    </div>
                </a>
            @endforeach
        </div>

        <div class="mt-4">{{ $sources->links() }}</div>
    @endif
</div>
