@props(['title' => 'Event Organizer'])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <div x-data="{ open: false }" @keydown.escape.window="open = false" class="flex min-h-screen">
        <div x-show="open" x-transition.opacity @click="open = false"
            class="fixed inset-0 z-20 bg-black/40 lg:hidden" aria-hidden="true" style="display: none;"></div>

        <aside :class="open ? 'translate-x-0' : '-translate-x-full'"
            class="fixed inset-y-0 left-0 z-30 w-64 transform overflow-y-auto border-r border-zinc-200 bg-white p-4 transition-transform duration-200 lg:static lg:translate-x-0 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="mb-6 flex items-center justify-between gap-2">
                <div class="text-lg font-semibold">Event Organizer</div>
                <button type="button" @click="open = false"
                    class="inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 lg:hidden dark:hover:bg-zinc-800"
                    aria-label="Tutup menu">✕</button>
            </div>
            
            <nav class="flex flex-col gap-1 text-sm">
                @php
                    $routeTenant = request()->route('tenant');
                    $slug = $routeTenant instanceof \App\Models\Tenant ? $routeTenant->slug : $routeTenant;
                    $on = 'bg-[#2557D6]/10 text-[#16388A] dark:bg-[#2557D6]/20 dark:text-blue-300';
                    $off = 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-400 dark:hover:bg-zinc-800';
                @endphp
                <a href="{{ route('tenant.dashboard', ['tenant' => $slug]) }}"
                    class="rounded-lg px-3 py-2 font-medium {{ request()->routeIs('tenant.dashboard') ? $on : $off }}">Dashboard</a>
                <a href="{{ route('tenant.concerts.index', ['tenant' => $slug]) }}"
                    class="rounded-lg px-3 py-2 font-medium {{ request()->routeIs('tenant.concerts.*') ? $on : $off }}">Event</a>
                <span class="px-3 py-2 text-zinc-400">Pesanan / KDS (Modul 12)</span>
                <a href="{{ route('tenant.catalog-manager', ['tenant' => $slug]) }}"
                    class="rounded-lg px-3 py-2 font-medium {{ request()->routeIs('tenant.catalog-manager') ? $on : $off }}">Katalog &amp; Stok</a>
            </nav>
        </aside>
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex min-h-14 items-center gap-2 border-b border-zinc-200 bg-white px-4 py-2 lg:px-6 dark:border-zinc-800 dark:bg-zinc-900">
                <button type="button" @click="open = !open" class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center rounded-lg hover:bg-zinc-100 lg:hidden dark:hover:bg-zinc-800" aria-label="Toggle sidebar">☰</button>
                <span class="truncate font-semibold">{{ $title }}</span>
                @isset($headerRight)<div class="ms-auto shrink-0">{{ $headerRight }}</div>@endisset
            </header>
            <main class="flex-1 p-4 sm:p-6">{{ $slot }}</main>
        </div>
    </div>
    @fluxScripts
</body>
</html>
