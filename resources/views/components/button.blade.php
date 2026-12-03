@props([
    'type' => 'button',
    'variant' => 'primary', // primary, secondary, danger, ghost
    'size' => 'md',         // sm, md, lg
    'disabled' => false,
])

@php
$base = 'inline-flex items-center justify-center gap-2 rounded-xl font-semibold transition focus:outline-none focus:ring-2 focus:ring-offset-2 disabled:opacity-50 disabled:cursor-not-allowed';
$variants = [
    'primary'   => 'bg-pool-600 text-white hover:bg-pool-700 focus:ring-pool-500',
    'danger'    => 'bg-signal-600 text-white hover:bg-signal-700 focus:ring-signal-500',
'secondary' => 'bg-white text-ink-700 border border-ink-300 hover:bg-ink-50 focus:ring-pool-500',
'ghost'     => 'bg-transparent text-ink-700 hover:bg-ink-100 focus:ring-pool-500',];
$sizes = [
    'sm' => 'px-3 py-1.5 text-sm',
    'md' => 'px-4 py-2.5 text-sm',
    'lg' => 'px-5 py-2.5 text-base',
];
@endphp

<button
    type="{{ $type }}"
    {{ $attributes->merge(['class' => $base.' '.$variants[$variant].' '.$sizes[$size]]) }}
    @disabled($disabled)
>
    {{ $slot }}
</button>
