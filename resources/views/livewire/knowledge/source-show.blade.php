<div @if ($source->processing_status->isActive()) wire:poll.5s @endif>
    <x-page-header :title="$source->title" :subtitle="$source->author ?: __('knowledge.unknown')">
        <x-slot:actions>
            <x-badge :color="$source->isGlobal() ? 'primary' : 'gray'">
                {{ $source->isGlobal() ? __('knowledge.scope.global') : ($source->organization?->name ?? __('knowledge.scope.organization')) }}
            </x-badge>
            <x-badge :color="$source->review_status->badgeColor()">{{ $source->review_status->label() }}</x-badge>
            <x-badge :color="$source->processing_status->badgeColor()">{{ $source->processing_status->label() }}</x-badge>
            <a href="{{ route('knowledge.index') }}" wire:navigate class="text-sm text-pool-700 hover:underline">{{ __('knowledge.back') }}</a>
        </x-slot:actions>
    </x-page-header>

    @if ($errors->any())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-disc space-y-1 ps-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($source->processing_status === \App\Enums\KnowledgeProcessingStatus::Failed)
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            {{ __('knowledge.processing_failed') }}: {{ $source->processing_error }}
        </div>
    @elseif ($source->processing_status->isActive())
        <div class="mb-4 rounded-xl border border-ink-200 bg-white p-3 text-sm text-ink-600">{{ __('knowledge.processing_wait') }}</div>
    @endif

    <div class="mb-4 flex flex-wrap gap-1 border-b border-ink-200">
        @foreach (['overview', 'pages', 'topics', 'versions'] as $name)
            <button type="button" wire:click="$set('tab', '{{ $name }}')"
                    @class([
                        'rounded-t-lg px-4 py-2 text-sm font-medium',
                        'border-b-2 border-pool-600 text-pool-700' => $tab === $name,
                        'text-ink-500 hover:text-ink-800' => $tab !== $name,
                    ])>
                {{ __('knowledge.tab.'.$name) }}
            </button>
        @endforeach
    </div>

    {{-- ===================== نمای کلی ===================== --}}
    @if ($tab === 'overview')
        <div class="grid gap-4 lg:grid-cols-3">
            <x-card :title="__('knowledge.section.metadata')" class="lg:col-span-2">
                @if ($editingMeta && $canManage)
                    <form wire:submit="saveMetadata" class="grid gap-3 sm:grid-cols-2">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.title') }} *</label>
                            <input type="text" wire:model="form.title" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.author') }}</label>
                            <input type="text" wire:model="form.author" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.publisher') }}</label>
                            <input type="text" wire:model="form.publisher" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.year') }}</label>
                            <input type="text" inputmode="numeric" wire:model="form.year" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.edition') }}</label>
                            <input type="text" wire:model="form.edition" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.source_type') }}</label>
                            <select wire:model="form.source_type" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                                @foreach ($sourceTypes as $type)
                                    <option value="{{ $type->value }}">{{ $type->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.language') }}</label>
                            <select wire:model="form.language" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                                <option value="">{{ __('knowledge.unknown') }}</option>
                                @foreach (['fa', 'en', 'ar', 'other'] as $code)
                                    <option value="{{ $code }}">{{ __('knowledge.lang.'.$code) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.jurisdiction') }}</label>
                            <input type="text" wire:model="form.jurisdiction" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.authority_level') }}</label>
                            <select wire:model="form.authority_level" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                                <option value="">{{ __('knowledge.unknown') }}</option>
                                @foreach ($authorityLevels as $level)
                                    <option value="{{ $level->value }}">{{ $level->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.license_status') }}</label>
                            <select wire:model="form.license_status" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2 text-sm">
                                <option value="">{{ __('knowledge.unknown') }}</option>
                                @foreach ($licenseStatuses as $license)
                                    <option value="{{ $license->value }}">{{ $license->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.valid_from') }}</label>
                            <input type="date" wire:model="form.valid_from" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.valid_until') }}</label>
                            <input type="date" wire:model="form.valid_until" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-medium text-ink-600">{{ __('knowledge.field.domain_tags') }}</label>
                            <input type="text" wire:model="form.domain_tags" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm" dir="ltr">
                        </div>
                        <div class="sm:col-span-2 flex gap-2">
                            <button type="submit" class="rounded-xl bg-pool-600 px-4 py-2 text-sm font-semibold text-white hover:bg-pool-700">{{ __('knowledge.action.save') }}</button>
                            <button type="button" wire:click="$set('editingMeta', false)" class="rounded-xl px-4 py-2 text-sm text-ink-600 hover:bg-ink-100">{{ __('knowledge.action.cancel') }}</button>
                        </div>
                    </form>
                @else
                    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                        @php
                            $rows = [
                                'publisher' => $source->publisher,
                                'year' => $source->year,
                                'edition' => $source->edition,
                                'source_type' => $source->source_type->label(),
                                'language' => $source->language ? __('knowledge.lang.'.$source->language) : null,
                                'jurisdiction' => $source->jurisdiction,
                                'authority_level' => $source->authority_level?->label(),
                                'license_status' => $source->license_status?->label(),
                                'valid_from' => $source->valid_from?->format('Y-m-d'),
                                'valid_until' => $source->valid_until?->format('Y-m-d'),
                                'domain_tags' => $source->domain_tags ? implode('، ', $source->domain_tags) : null,
                            ];
                        @endphp
                        @foreach ($rows as $key => $value)
                            <div>
                                <dt class="text-xs text-ink-500">{{ __('knowledge.field.'.$key) }}</dt>
                                <dd class="font-medium text-ink-900">{{ filled($value) ? $value : __('knowledge.unknown') }}</dd>
                            </div>
                        @endforeach
                    </dl>

                    @if ($canManage)
                        <button type="button" wire:click="$set('editingMeta', true)" class="mt-4 text-sm text-pool-700 hover:underline">{{ __('knowledge.action.edit_metadata') }}</button>
                    @endif
                @endif

                @if ($version && ($version->extracted_meta['core'] ?? []) !== [])
                    <div class="mt-4 rounded-xl bg-ink-50 p-3 text-xs text-ink-600">
                        <p class="mb-1 font-semibold">{{ __('knowledge.file_meta_hint') }}</p>
                        @foreach ((array) $version->extracted_meta['core'] as $k => $v)
                            <p>{{ __('knowledge.core.'.$k) }}: <span dir="auto">{{ $v }}</span></p>
                        @endforeach
                    </div>
                @endif
            </x-card>

            <div class="space-y-4">
                <x-card :title="__('knowledge.section.status')">
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-500">{{ __('knowledge.stat.pages') }}</dt><dd class="font-medium">{{ $source->page_count }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-500">{{ __('knowledge.stat.flagged') }}</dt><dd class="font-medium">{{ $source->flagged_page_count }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-500">{{ __('knowledge.stat.chars') }}</dt><dd class="font-medium">{{ number_format($source->char_count) }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-500">{{ __('knowledge.stat.version') }}</dt><dd class="font-medium">{{ $source->current_version }}</dd></div>
                        @if ($source->reviewed_at)
                            <div class="flex justify-between"><dt class="text-ink-500">{{ __('knowledge.stat.reviewed_at') }}</dt><dd class="font-medium"><span dir="ltr">{{ $source->reviewed_at->format('Y-m-d H:i') }}</span></dd></div>
                        @endif
                    </dl>
                    @if ($source->review_note)
                        <p class="mt-3 rounded-lg bg-red-50 p-2 text-xs text-red-700">{{ $source->review_note }}</p>
                    @endif
                    @if ($canDownload && $version)
                        <a href="{{ route('knowledge.download', $source) }}" class="mt-3 inline-block text-sm text-pool-700 hover:underline">{{ __('knowledge.action.download') }}</a>
                    @endif
                </x-card>

                <x-card :title="__('knowledge.section.checklist')">
                    <ul class="space-y-2 text-sm">
                        @foreach ($checklistState as $key => $ok)
                            @php $mode = $checklistModes[$key] ?? 'manual'; @endphp
                            <li class="flex items-start gap-2">
                                @if ($mode === 'manual' && $canManage)
                                    <input type="checkbox" class="mt-1 rounded border-ink-300" @checked($ok)
                                           wire:change="toggleChecklist('{{ $key }}', $event.target.checked)">
                                @else
                                    <span class="mt-0.5 {{ $ok ? 'text-green-600' : ($mode === 'deferred' ? 'text-ink-300' : 'text-red-500') }}">{{ $ok ? '✓' : ($mode === 'deferred' ? '–' : '✗') }}</span>
                                @endif
                                <span class="{{ $mode === 'deferred' ? 'text-ink-400' : 'text-ink-700' }}">
                                    {{ __('knowledge.checklist.'.$key) }}
                                    @if ($mode === 'deferred') <span class="text-xs">({{ __('knowledge.checklist_deferred') }})</span> @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>

                @if ($canManage)
                    <x-card :title="__('knowledge.section.actions')">
                        <div class="space-y-3">
                            @if ($source->review_status !== \App\Enums\KnowledgeReviewStatus::Approved)
                                <button type="button" wire:click="approve" wire:loading.attr="disabled"
                                        @disabled($blockers !== [])
                                        class="w-full rounded-xl bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-40">
                                    {{ __('knowledge.action.approve') }}
                                </button>
                                @if ($blockers !== [])
                                    <p class="text-xs text-ink-500">{{ __('knowledge.approve_blocked_hint', ['count' => count($blockers)]) }}</p>
                                @endif

                                <div>
                                    <textarea wire:model="rejectNote" rows="2" placeholder="{{ __('knowledge.reject_note') }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                                    <button type="button" wire:click="reject" class="mt-1 w-full rounded-xl border border-red-200 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">{{ __('knowledge.action.reject') }}</button>
                                </div>
                            @endif

                            @if ($source->review_status !== \App\Enums\KnowledgeReviewStatus::Pending)
                                <button type="button" wire:click="reopen" class="w-full rounded-xl border border-ink-200 px-4 py-2 text-sm hover:bg-ink-50">{{ __('knowledge.action.reopen') }}</button>
                            @endif

                            <button type="button" wire:click="reprocess" wire:confirm="{{ __('knowledge.confirm.reprocess') }}" class="w-full rounded-xl border border-ink-200 px-4 py-2 text-sm hover:bg-ink-50">{{ __('knowledge.action.reprocess') }}</button>

                            <button type="button" wire:click="deleteSource" wire:confirm="{{ __('knowledge.confirm.delete') }}" class="w-full rounded-xl px-4 py-2 text-sm text-red-600 hover:bg-red-50">{{ __('knowledge.action.delete') }}</button>
                        </div>
                    </x-card>
                @endif
            </div>
        </div>
    @endif

    {{-- ===================== صفحه‌ها ===================== --}}
    @if ($tab === 'pages')
        <div class="mb-3 flex flex-wrap items-center gap-2">
            @foreach (['review', 'flagged', 'excluded', 'all'] as $filter)
                <button type="button" wire:click="$set('pageFilter', '{{ $filter }}')"
                        @class([
                            'rounded-full px-3 py-1 text-xs font-medium',
                            'bg-pool-600 text-white' => $pageFilter === $filter,
                            'bg-ink-100 text-ink-700 hover:bg-ink-200' => $pageFilter !== $filter,
                        ])>
                    {{ __('knowledge.page_filter.'.$filter) }}
                </button>
            @endforeach
        </div>

        @if ($pages->isEmpty())
            <x-empty-state :title="__('knowledge.pages.empty_title')" :description="__('knowledge.pages.empty_description')" />
        @else
            <div class="space-y-3">
                @foreach ($pages as $page)
                    <div wire:key="page-{{ $page->id }}" class="rounded-xl border border-ink-200 bg-white p-4 {{ $page->is_excluded ? 'opacity-60' : '' }}">
                        <div class="flex flex-wrap items-center gap-2">
                            <x-badge>{{ $page->kind->label() }} {{ $page->number }}</x-badge>
                            @foreach ($page->flagEnums() as $flag)
                                <x-badge :color="$flag->badgeColor()">{{ $flag->label() }}</x-badge>
                            @endforeach
                            @if ($page->is_excluded) <x-badge color="danger">{{ __('knowledge.page.excluded') }}</x-badge> @endif
                            @if ($page->is_edited) <x-badge color="primary">{{ __('knowledge.page.edited') }}</x-badge> @endif
                            @if ($page->reviewed_at) <x-badge color="success">{{ __('knowledge.page.reviewed') }}</x-badge> @endif
                        </div>

                        @if ($page->chapter || $page->title)
                            <p class="mt-2 text-sm font-semibold text-ink-900">
                                {{ $page->title }}
                                @if ($page->chapter && $page->chapter !== $page->title)
                                    <span class="text-xs font-normal text-ink-500">— {{ $page->chapter }}</span>
                                @endif
                            </p>
                        @endif

                        @if ($page->has_flags)
                            <ul class="mt-2 space-y-0.5 text-xs text-ink-500">
                                @foreach ((array) $page->flags as $flagKey => $detail)
                                    <li>
                                        {{ __('knowledge.flag.'.$flagKey) }}:
                                        @if (! empty($detail['matches'])) <span dir="auto">{{ implode('، ', (array) $detail['matches']) }}</span> @endif
                                        @if (! empty($detail['years'])) <span dir="ltr">{{ implode(', ', (array) $detail['years']) }}</span> @endif
                                        @if (! empty($detail['reason'])) {{ __('knowledge.flag_reason.'.$detail['reason']) }} @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif

                        @if ($editingPageId === $page->id && $canManage)
                            <div class="mt-3 space-y-2">
                                <input type="text" wire:model="pageTitle" placeholder="{{ __('knowledge.field.page_title') }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                                <input type="text" wire:model="pageChapter" placeholder="{{ __('knowledge.field.page_chapter') }}" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm">
                                <textarea wire:model="pageText" rows="10" class="w-full rounded-xl border border-ink-200 px-3 py-2 text-sm"></textarea>
                                <div class="flex gap-2">
                                    <button type="button" wire:click="savePage" class="rounded-xl bg-pool-600 px-4 py-1.5 text-sm font-semibold text-white hover:bg-pool-700">{{ __('knowledge.action.save') }}</button>
                                    <button type="button" wire:click="cancelEditPage" class="rounded-xl px-4 py-1.5 text-sm text-ink-600 hover:bg-ink-100">{{ __('knowledge.action.cancel') }}</button>
                                </div>
                            </div>
                        @else
                            <details class="mt-2">
                                <summary class="cursor-pointer text-sm text-ink-600">{{ \Illuminate\Support\Str::limit($page->text, 220) ?: __('knowledge.page.no_text') }}</summary>
                                <pre class="mt-2 max-h-80 overflow-auto whitespace-pre-wrap rounded-lg bg-ink-50 p-3 text-xs text-ink-800" dir="auto">{{ $page->text }}</pre>
                                @if ($page->notes)
                                    <p class="mt-2 text-xs font-semibold text-ink-600">{{ __('knowledge.page.notes') }}</p>
                                    <pre class="max-h-40 overflow-auto whitespace-pre-wrap rounded-lg bg-ink-50 p-3 text-xs text-ink-800" dir="auto">{{ $page->notes }}</pre>
                                @endif
                            </details>
                        @endif

                        @if (! empty($page->suggested_topics))
                            <p class="mt-2 text-xs text-ink-500">
                                {{ __('knowledge.page.suggested_topics') }}:
                                {{ $topics->whereIn('key', $page->suggested_topics)->pluck('title_fa')->implode('، ') }}
                            </p>
                        @endif

                        @if (! empty($page->ai_suggestions) && ($page->ai_suggestions['status'] ?? 'pending') === 'pending')
                            <div class="mt-3 rounded-xl border border-pool-200 bg-pool-50 p-3 text-xs text-ink-700">
                                <p class="mb-1 font-semibold text-pool-700">{{ __('knowledge.ai.title') }}</p>
                                @if (! empty($page->ai_suggestions['summary']))
                                    <p dir="auto">{{ $page->ai_suggestions['summary'] }}</p>
                                @endif
                                @if ($canManage)
                                    <div class="mt-2 flex gap-2">
                                        <button type="button" wire:click="resolveSuggestion({{ $page->id }}, 'accept')" class="rounded-lg bg-pool-600 px-3 py-1 text-white hover:bg-pool-700">{{ __('knowledge.ai.accept') }}</button>
                                        <button type="button" wire:click="resolveSuggestion({{ $page->id }}, 'reject')" class="rounded-lg px-3 py-1 text-ink-600 hover:bg-white">{{ __('knowledge.ai.reject') }}</button>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if ($canManage && $editingPageId !== $page->id)
                            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                                @if ($page->has_flags && ! $page->reviewed_at && ! $page->is_excluded)
                                    <button type="button" wire:click="markReviewed({{ $page->id }})" class="rounded-lg bg-green-50 px-3 py-1 font-medium text-green-700 hover:bg-green-100">{{ __('knowledge.action.keep_page') }}</button>
                                @endif
                                @if ($page->is_excluded)
                                    <button type="button" wire:click="includePage({{ $page->id }})" class="rounded-lg bg-ink-100 px-3 py-1 font-medium text-ink-700 hover:bg-ink-200">{{ __('knowledge.action.include_page') }}</button>
                                @else
                                    <button type="button" wire:click="excludePage({{ $page->id }})" class="rounded-lg bg-red-50 px-3 py-1 font-medium text-red-700 hover:bg-red-100">{{ __('knowledge.action.exclude_page') }}</button>
                                @endif
                                <button type="button" wire:click="startEditPage({{ $page->id }})" class="rounded-lg bg-ink-100 px-3 py-1 font-medium text-ink-700 hover:bg-ink-200">{{ __('knowledge.action.edit_page') }}</button>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="mt-4">{{ $pages->links() }}</div>
        @endif
    @endif

    {{-- ===================== موضوع‌ها ===================== --}}
    @if ($tab === 'topics')
        <x-card :title="__('knowledge.section.topics')">
            <p class="mb-3 text-sm text-ink-500">{{ __('knowledge.topics_hint') }}</p>
            <div class="grid gap-2 sm:grid-cols-2">
                @foreach ($topics as $topic)
                    <label class="flex items-start gap-2 rounded-lg border border-ink-100 p-2 text-sm">
                        <input type="checkbox" value="{{ $topic->id }}" wire:model="topicIds" @disabled(! $canManage) class="mt-1 rounded border-ink-300">
                        <span>
                            <span class="font-medium text-ink-900">{{ $topic->chapter }}. {{ $topic->title_fa }}</span>
                            <span class="block text-xs text-ink-400" dir="ltr">{{ $topic->title_en }}</span>
                        </span>
                    </label>
                @endforeach
            </div>
            @if ($canManage)
                <button type="button" wire:click="saveTopics" class="mt-4 rounded-xl bg-pool-600 px-4 py-2 text-sm font-semibold text-white hover:bg-pool-700">{{ __('knowledge.action.save') }}</button>
            @endif
        </x-card>
    @endif

    {{-- ===================== نسخه‌ها ===================== --}}
    @if ($tab === 'versions')
        <x-card :title="__('knowledge.section.versions')">
            <ul class="divide-y divide-ink-100 text-sm">
                @foreach ($versions as $item)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span>
                            <span class="font-semibold">v{{ $item->version }}</span>
                            <span class="text-ink-500" dir="auto">{{ $item->original_name }}</span>
                            <span class="text-xs text-ink-400">({{ number_format($item->size / 1024) }} KB)</span>
                        </span>
                        <span class="flex items-center gap-2">
                            @if ($item->version === $source->current_version) <x-badge color="primary">{{ __('knowledge.version.current') }}</x-badge> @endif
                            <x-badge :color="$item->processing_status->badgeColor()">{{ $item->processing_status->label() }}</x-badge>
                        </span>
                    </li>
                @endforeach
            </ul>

            @if ($canManage)
                <div class="mt-4 border-t border-ink-100 pt-4">
                    <p class="mb-2 text-sm font-medium text-ink-800">{{ __('knowledge.version.upload_new') }}</p>
                    <p class="mb-2 text-xs text-ink-500">{{ __('knowledge.version.upload_warning') }}</p>
                    <input type="file" wire:model="newVersionFile" accept=".pdf,.pptx,.docx,.xlsx,.txt,.md" class="block w-full rounded-xl border border-ink-200 bg-white p-2 text-sm">
                    <button type="button" wire:click="uploadVersion" wire:loading.attr="disabled" wire:target="newVersionFile,uploadVersion"
                            class="mt-2 rounded-xl bg-pool-600 px-4 py-2 text-sm font-semibold text-white hover:bg-pool-700 disabled:opacity-50">{{ __('knowledge.version.upload_button') }}</button>
                </div>
            @endif
        </x-card>
    @endif
</div>
