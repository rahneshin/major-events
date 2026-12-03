@props([
    'label' => null,
    'name' => null,
    'type' => 'text',
    'error' => null,
    'hint' => null,
    'required' => false,
])

<div class="space-y-1.5">
    @if ($label)
        <label for="{{ $name }}" class="block text-sm font-medium text-ink-700">
            {{ $label }}
            @if ($required)
                <span class="text-signal-500">*</span>
            @endif
        </label>
    @endif

    <input
        type="{{ $type }}"
        name="{{ $name }}"
        id="{{ $name }}"
        {{ $attributes->merge([
            'class' => 'block w-full rounded-xl border border-ink-200 bg-white px-3.5 py-2.5 text-sm shadow-sm
                        placeholder:text-ink-400
                        focus:border-pool-500 focus:outline-none focus:ring-4 focus:ring-pool-500/15
                        disabled:bg-ink-100 disabled:cursor-not-allowed
                        '.($error ? 'border-signal-500 focus:border-signal-500 focus:ring-signal-500/15' : '')
        ]) }}
        @if($required) required @endif
    >

    @if ($error)
        <p class="text-sm text-signal-600">{{ $error }}</p>
    @elseif ($hint)
        <p class="text-sm text-ink-500">{{ $hint }}</p>
    @endif
</div>
