<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#071c3d">
    <title>@yield('title', config('app.name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen bg-ink-50 text-ink-900 antialiased">
    <x-impersonation-banner />

    <div class="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">

        {{-- ستون فرم --}}
        <div class="flex min-h-screen flex-col lg:min-h-0">
            {{-- هدر برند (فقط موبایل/تبلت) --}}
            <header class="ln-hero flex items-center gap-3 px-5 py-4 text-white lg:hidden">
                <x-lane-rope class="absolute inset-0 -z-10 h-full w-full text-white/15" />
                <a href="{{ url('/') }}" class="flex items-center gap-3">
                    <x-brand-mark />
                    <span class="text-sm font-bold">{{ config('app.name') }}</span>
                </a>
            </header>

            <main class="flex flex-1 flex-col items-center justify-center px-4 py-8 sm:px-8">
                <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-xl shadow-pool-900/5 ring-1 ring-ink-100 sm:p-9">
                    {{ $slot ?? '' }}
                    @yield('content')
                </div>

                <p class="mt-6 text-center text-xs text-ink-400">
                    {{ fa_num(fa_date(now(), 'Y')) }} — {{ config('app.name') }}
                </p>
            </main>
        </div>

        {{-- ستون برند (فقط دسکتاپ) --}}
        <aside class="ln-hero hidden flex-col justify-between p-12 text-white lg:flex">
            <x-lane-rope class="absolute inset-0 -z-10 h-full w-full text-white/15" />

            <a href="{{ url('/') }}" class="flex items-center gap-3">
                <x-brand-mark class="h-11 w-11" />
                <span class="text-lg font-bold">{{ config('app.name') }}</span>
            </a>

            <div class="max-w-md">
                <h2 class="text-4xl font-bold leading-[1.5]">
                    {{ __('guest.title_before') }}
                    <span class="ln-mark">{{ __('guest.title_mark') }}</span>
                    {{ __('guest.title_after') }}
                </h2>
                <p class="mt-5 text-base leading-8 text-white/70">{{ __('guest.text') }}</p>

                <ul class="mt-8 space-y-3 text-sm text-white/85">
                    @foreach (['tasks', 'competitions', 'exports'] as $point)
                        <li class="flex items-center gap-3">
                            <span class="h-2 w-2 shrink-0 rounded-full bg-flag-500 ring-4 ring-flag-500/20"></span>
                            {{ __('guest.points.'.$point) }}
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="text-xs text-white/40">{{ __('guest.tagline') }}</p>
        </aside>
    </div>

    @livewireScripts
    @stack('scripts')
</body>
</html>
