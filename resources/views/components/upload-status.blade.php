@props(['status'])

@php
    $classes = match ($status) {
        'completed' => 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
        'failed' => 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
        default => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300',
    };
@endphp

<span {{ $attributes->merge(['class' => "inline-flex rounded-full px-2 py-0.5 text-xs font-medium {$classes}"]) }}>
    {{ ucfirst($status) }}
</span>
