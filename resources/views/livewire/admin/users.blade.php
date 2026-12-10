<div class="space-y-6">
    @if (session('success'))
        <div class="rounded-lg border border-green-500/30 bg-green-500/10 px-4 py-3 text-sm text-green-300">{{ session('success') }}</div>
    @endif
    @if (session('error'))
        <div class="rounded-lg border border-signal-500/30 bg-signal-500/10 px-4 py-3 text-sm text-signal-300" role="alert">{{ session('error') }}</div>
    @endif
    @if ($flash)
        <div class="rounded-lg border border-white/10 bg-white/5 px-4 py-3 text-sm text-ink-200">{{ $flash }}</div>
    @endif

    <section class="rounded-2xl border border-white/10 bg-ink-900 p-5">
        <h2 class="text-sm font-bold text-white">{{ __('access.add_user') }}</h2>
        <p class="mt-1 text-xs text-ink-400">
            {{ config('access.registration_open') ? __('access.registration_open_note') : __('access.registration_closed_note') }}
        </p>

        <form wire:submit="addUser" class="mt-4 grid gap-3 md:grid-cols-5">
            <div class="md:col-span-1">
                <label class="mb-1 block text-xs text-ink-400">{{ __('ui.phone') }}</label>
                <input type="tel" dir="ltr" wire:model="phone" placeholder="09123456789" required
                       class="w-full rounded-lg border border-white/10 bg-ink-950 px-3 py-2 text-sm text-white">
                @error('phone') <p class="mt-1 text-xs text-signal-300">{{ $message }}</p> @enderror
            </div>
            <div class="md:col-span-1">
                <label class="mb-1 block text-xs text-ink-400">{{ __('access.name') }}</label>
                <input type="text" wire:model="name" maxlength="120"
                       class="w-full rounded-lg border border-white/10 bg-ink-950 px-3 py-2 text-sm text-white">
                @error('name') <p class="mt-1 text-xs text-signal-300">{{ $message }}</p> @enderror
            </div>
            <div class="md:col-span-1">
                <label class="mb-1 block text-xs text-ink-400">{{ __('access.account_type') }}</label>
                <select wire:model="accountType" class="w-full rounded-lg border border-white/10 bg-ink-950 px-3 py-2 text-sm text-white">
                    <option value="">{{ __('access.user_chooses') }}</option>
                    <option value="individual">{{ __('access.individual') }}</option>
                    <option value="organizational">{{ __('access.organizational') }}</option>
                </select>
            </div>
            <label class="flex items-center gap-2 pt-6 text-xs text-ink-200 md:col-span-1">
                <input type="checkbox" wire:model="canHost">
                {{ __('access.can_host') }}
            </label>
            <div class="flex items-end md:col-span-1">
                <button type="submit" class="w-full rounded-lg bg-signal-500 px-4 py-2 text-sm font-semibold text-white hover:bg-signal-600">
                    {{ __('access.add') }}
                </button>
            </div>
        </form>
    </section>

    <section class="rounded-2xl border border-white/10 bg-ink-900 p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-bold text-white">{{ __('access.users_title') }}</h2>
            <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('access.search') }}"
                   class="w-64 rounded-lg border border-white/10 bg-ink-950 px-3 py-2 text-sm text-white">
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full text-start text-xs">
                <thead class="text-ink-400">
                    <tr class="border-b border-white/10 text-start">
                        <th class="py-2 text-start font-medium">{{ __('access.name') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('ui.phone') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('access.account_type') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('access.status') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('access.can_host') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('access.last_login') }}</th>
                        <th class="py-2 text-start font-medium">{{ __('access.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr class="border-b border-white/5" wire:key="user-{{ $user->id }}">
                            <td class="py-2 text-white">
                                {{ $user->name ?: '—' }}
                                @if ($user->isSuperAdmin())
                                    <span class="ms-1 rounded-full bg-signal-500/20 px-2 py-0.5 text-[10px] text-signal-300">{{ __('access.admin') }}</span>
                                @endif
                            </td>
                            <td class="py-2 text-ink-300" dir="ltr">{{ $user->phone }}</td>
                            <td class="py-2 text-ink-300">{{ $user->account_type?->value ? __('access.' . $user->account_type->value) : '—' }}</td>
                            <td class="py-2">
                                <span class="rounded-full px-2 py-0.5 text-[10px] {{ $user->isActive() ? 'bg-green-500/15 text-green-300' : 'bg-signal-500/15 text-signal-300' }}">
                                    {{ $user->isActive() ? __('access.active') : __('access.suspended') }}
                                </span>
                            </td>
                            <td class="py-2 text-ink-300">{{ $user->canHostEvents() ? __('access.yes') : __('access.no') }}</td>
                            <td class="py-2 text-ink-400">{{ $user->last_login_at ? jalali_long($user->last_login_at) : '—' }}</td>
                            <td class="py-2">
                                @unless ($user->isSuperAdmin())
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" wire:click="toggleHost({{ $user->id }})" class="rounded bg-white/5 px-2 py-1 text-[11px] text-ink-200 hover:bg-white/10">
                                            {{ $user->canHostEvents() ? __('access.revoke_host') : __('access.grant_host') }}
                                        </button>
                                        <button type="button" wire:click="toggleStatus({{ $user->id }})" class="rounded bg-white/5 px-2 py-1 text-[11px] text-ink-200 hover:bg-white/10">
                                            {{ $user->isActive() ? __('access.suspend') : __('access.activate') }}
                                        </button>
                                        @if ($user->isActive())
                                            <form method="POST" action="{{ route('admin.impersonate.start', ['user' => $user->uuid]) }}">
                                                @csrf
                                                <button type="submit" class="rounded bg-flag-300/20 px-2 py-1 text-[11px] text-flag-300 hover:bg-flag-300/30">
                                                    {{ __('access.view_as') }}
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="mt-4">{{ $users->links() }}</div>
    </section>
</div>
