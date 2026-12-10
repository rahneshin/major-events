@if (session('impersonator_id') && auth()->check())
    <div class="sticky top-0 z-[60] flex flex-wrap items-center justify-center gap-3 bg-flag-300 px-4 py-2 text-xs font-semibold text-ink-900" role="status">
        <span>{{ __('access.imp_banner', ['name' => auth()->user()->name ?: auth()->user()->phone]) }}</span>
        <form method="POST" action="{{ route('impersonation.stop') }}">
            @csrf
            <button type="submit" class="rounded bg-ink-900 px-3 py-1 text-[11px] font-semibold text-white hover:bg-ink-800">
                {{ __('access.imp_stop') }}
            </button>
        </form>
    </div>
@endif
