@props(['type' => 'button', 'variant' => 'primary'])
@php
$variants = [
    'primary' => 'bg-[#2557D6] text-white hover:bg-[#16388A]',
    'secondary' => 'border border-[#2557D6]/30 bg-white text-[#16388A] hover:bg-[#2557D6]/5 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-100 dark:hover:bg-zinc-800',
];
@endphp
<button type="{{ $type }}"
    {{ $attributes->class(['inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-[#2557D6]', $variants[$variant] ?? $variants['primary']]) }}>
    {{ $slot }}
</button>
