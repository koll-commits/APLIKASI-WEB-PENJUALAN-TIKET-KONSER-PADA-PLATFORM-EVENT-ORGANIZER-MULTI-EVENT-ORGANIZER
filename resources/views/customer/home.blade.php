@php
    /** @var \App\Models\Event|null $eventModel */
    $e = $eventModel;
    $pageTitle = $e ? $e->name : 'Event tidak ditemukan';
    $note = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2, ',', ''), '0'), ',');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head', ['title' => $pageTitle])
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">

    <!-- Header -->
    <header class="sticky top-0 z-20 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="flex size-9 items-center justify-center rounded-lg bg-red-600 text-lg font-bold text-white">ST</span>
                <span class="text-xl font-bold tracking-tight">Stage<span class="text-red-600">Tix</span></span>
            </a>
            <div class="flex items-center gap-2.5">
                @auth
                    <a href="{{ route('profile.edit') }}" class="rounded-lg bg-zinc-100 px-3.5 py-2 text-sm font-medium hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700">Profil</a>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">Masuk</a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">Daftar</a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-6xl px-4 py-6 sm:px-6">
        <a href="{{ route('home') }}" class="text-sm font-medium text-zinc-500 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white" data-test="back-to-catalog">← Semua Event</a>

        @if (! $e)
            <div class="mt-6">
                <x-empty-state title="Event tidak ditemukan" description="Event ini belum terbit atau sudah tidak tersedia." />
            </div>
        @else
            <!-- Hero: poster + info utama -->
            <section class="mt-4 overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm md:grid md:grid-cols-5 dark:border-zinc-800 dark:bg-zinc-900">
                <div class="relative bg-zinc-900 md:col-span-2">
                    @if ($e->posterUrl())
                        <img src="{{ $e->posterUrl() }}" alt="Poster {{ $e->name }}" data-test="event-poster"
                             class="aspect-video h-full w-full object-cover md:aspect-auto md:min-h-[280px]">
                    @else
                        <div class="flex aspect-video h-full w-full items-center justify-center bg-gradient-to-br from-zinc-900 via-zinc-700 to-red-700 md:aspect-auto md:min-h-[280px]">
                            <svg class="size-16 text-white/30" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 9 10.5-3m0 6.553v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 1 1-.99-3.467l2.31-.66a2.25 2.25 0 0 0 1.632-2.163Zm0 0V2.25L9 5.25v10.303m0 0v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 0 1-.99-3.467l2.31-.66A2.25 2.25 0 0 0 9 15.553Z"/></svg>
                        </div>
                    @endif
                </div>

                <div class="p-6 md:col-span-3 md:p-8">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($e->category)
                            <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700 dark:bg-red-950/60 dark:text-red-300">{{ \App\Models\Event::categoryLabel($e->category) }}</span>
                        @endif
                        @if ($e->starts_at && $e->starts_at->isPast() && (! $e->ends_at || $e->ends_at->isPast()))
                            <span class="rounded-full bg-zinc-200 px-3 py-1 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">Sudah berakhir</span>
                        @else
                            <span class="rounded-full bg-green-100 px-3 py-1 text-xs font-semibold text-green-700 dark:bg-green-950/50 dark:text-green-300">Penjualan dibuka</span>
                        @endif
                    </div>

                    <h1 class="mt-3 text-2xl font-extrabold tracking-tight sm:text-3xl" data-test="event-name">{{ $e->name }}</h1>

                    <ul class="mt-5 space-y-3 text-sm text-zinc-700 dark:text-zinc-300">
                        <li class="flex gap-3">
                            <svg class="mt-0.5 size-5 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5"/></svg>
                            <span>
                                @if ($e->starts_at)
                                    <span class="block font-semibold">{{ $e->starts_at->translatedFormat('l, d F Y') }}</span>
                                    <span class="text-zinc-500 dark:text-zinc-400">
                                        {{ $e->starts_at->format('H.i') }}@if ($e->ends_at) – {{ $e->ends_at->format('H.i') }}@endif WIB
                                    </span>
                                @else
                                    <span class="block font-semibold">Jadwal diumumkan segera</span>
                                @endif
                            </span>
                        </li>
                        @if ($e->venue || $e->city)
                            <li class="flex gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z"/></svg>
                                <span>
                                    @if ($e->venue)<span class="block font-semibold">{{ $e->venue }}</span>@endif
                                    @if ($e->city)<span class="text-zinc-500 dark:text-zinc-400">{{ $e->city }}</span>@endif
                                </span>
                            </li>
                        @endif
                        @if ($e->tenant)
                            <li class="flex gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21"/></svg>
                                <span>
                                    <span class="block font-semibold">{{ $e->tenant->display_name }}</span>
                                    <span class="text-zinc-500 dark:text-zinc-400">Penyelenggara</span>
                                </span>
                            </li>
                        @endif
                    </ul>
                </div>
            </section>

            <div class="mt-6 grid gap-6 lg:grid-cols-3">
                <div class="space-y-6 lg:col-span-2">
                    @if (filled($e->description))
                        <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                            <h2 class="text-lg font-bold">Tentang Event</h2>
                            <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-zinc-600 dark:text-zinc-300" data-test="event-description">{{ $e->description }}</p>
                        </section>
                    @endif

                    <section class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                        <h2 class="text-lg font-bold">Pilih Tiket</h2>
                        <div class="mt-3">
                            <livewire:catalog::catalog-browser :event-slug="$event" />
                        </div>
                    </section>

                    <section id="keranjang" class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                        <livewire:ordering::cart :event-slug="$event" />
                    </section>
                </div>

                <aside class="space-y-6 lg:sticky lg:top-24 lg:self-start">
                    <section class="rounded-2xl border border-zinc-200 bg-white p-5 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                        <h3 class="text-sm font-bold">Informasi Harga</h3>
                        <dl class="mt-3 space-y-2 text-sm">
                            <div class="flex justify-between"><dt class="text-zinc-500">PPN</dt><dd>{{ $note($e->tax_rate) }}%</dd></div>
                            <div class="flex justify-between"><dt class="text-zinc-500">Biaya layanan</dt><dd>{{ $note($e->service_fee_rate) }}%</dd></div>
                        </dl>
                        <p class="mt-3 text-xs text-zinc-500">Harga yang tampil belum termasuk PPN dan biaya layanan.</p>
                    </section>

                </aside>
            </div>

            <livewire:ordering::item-customizer />
        @endif
    </main>

    <footer class="mt-10 border-t border-zinc-200 bg-white py-5 text-center text-xs text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400">
        &copy; {{ date('Y') }} StageTix
    </footer>

    @fluxScripts
</body>
</html>