<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
    <title>StageTix — Platform Tiket Konser & Event</title>
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100 flex flex-col justify-between">

    <!-- Header / Navbar -->
    <header class="sticky top-0 z-20 border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-900/90">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5">
                <span class="flex size-9 items-center justify-center rounded-lg bg-red-600 text-white font-bold text-lg">ST</span>
                <span class="text-xl font-bold tracking-tight">Stage<span class="text-red-600">Tix</span></span>
            </a>

            <div class="flex items-center gap-2.5">
                @auth
                    @if (auth()->user()->isAdmin() || auth()->user()->isTenantOperator())
                        <a href="{{ route('dashboard') }}" class="rounded-lg bg-zinc-900 px-3.5 py-2 text-sm font-medium text-white hover:bg-zinc-700 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-zinc-200">
                            Dashboard →
                        </a>
                    @endif
                    <a href="{{ route('profile.edit') }}" class="rounded-lg bg-zinc-100 px-3.5 py-2 text-sm font-medium hover:bg-zinc-200 dark:bg-zinc-800 dark:hover:bg-zinc-700">
                        Profil
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-zinc-200 px-3 py-2 text-sm font-medium text-red-600 hover:bg-red-50 dark:border-zinc-700 dark:text-red-400 dark:hover:bg-red-950/40">
                            Keluar
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="rounded-lg border border-zinc-300 px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">
                        Masuk
                    </a>
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">
                            Daftar
                        </a>
                    @endif
                @endauth
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="border-b border-zinc-200 bg-white py-10 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto max-w-6xl px-4 sm:px-6 text-center">
            <h1 class="text-3xl font-extrabold tracking-tight sm:text-4xl">
                Temukan Konser &amp; Event Favoritmu
            </h1>
            <p class="mx-auto mt-2.5 max-w-xl text-sm text-zinc-500 sm:text-base dark:text-zinc-400">
                Pesan tiket resmi langsung dari penyelenggara acara.
            </p>
        </div>
    </section>

    <!-- Katalog Event Grid -->
    <main class="mx-auto max-w-6xl flex-1 px-4 py-10 sm:px-6 w-full">
        <div class="mb-6 flex items-center justify-between">
            <h2 class="text-lg font-bold">Event Tersedia</h2>
            <span class="text-sm text-zinc-500">{{ $events->count() }} Event</span>
        </div>

        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                <div class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-sm transition hover:shadow-md dark:border-zinc-800 dark:bg-zinc-900">
                    <a href="{{ route('customer.home', ['event' => $event->slug]) }}" class="block aspect-video overflow-hidden bg-zinc-900" tabindex="-1" aria-hidden="true">
                        @if ($event->posterUrl())
                            <img src="{{ $event->posterUrl() }}" alt="Poster {{ $event->name }}" loading="lazy"
                                 class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
                        @else
                            <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-zinc-900 via-zinc-700 to-red-700">
                                <svg class="size-12 text-white/30" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 9 10.5-3m0 6.553v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 1 1-.99-3.467l2.31-.66a2.25 2.25 0 0 0 1.632-2.163Zm0 0V2.25L9 5.25v10.303m0 0v3.75a2.25 2.25 0 0 1-1.632 2.163l-1.32.377a1.803 1.803 0 0 1-.99-3.467l2.31-.66A2.25 2.25 0 0 0 9 15.553Z"/></svg>
                            </div>
                        @endif
                    </a>
                    <div class="p-6">
                        @if ($event->city || $event->category)
                            <div class="mb-3 flex flex-wrap items-center gap-1.5">
                                @if ($event->city)
                                    <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                        {{ $event->city }}
                                    </span>
                                @endif
                                @if ($event->category)
                                    <span class="rounded-md bg-red-50 px-2 py-0.5 text-xs font-medium text-red-700 dark:bg-red-950/50 dark:text-red-300">
                                        {{ \App\Models\Event::categoryLabel($event->category) }}
                                    </span>
                                @endif
                            </div>
                        @endif

                        <h3 class="text-lg font-bold group-hover:text-red-600 transition">
                            {{ $event->name }}
                        </h3>

                        @if ($event->tenant)
                            <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                oleh {{ $event->tenant->display_name }}
                            </p>
                        @endif

                        @if ($event->venue || $event->starts_at)
                            <p class="mt-2 text-xs text-zinc-500 line-clamp-2 dark:text-zinc-400">
                                {{ collect([$event->venue, $event->starts_at?->translatedFormat('d M Y, H:i')])->filter()->join(' · ') }}
                            </p>
                        @endif
                    </div>

                    <div class="border-t border-zinc-100 bg-zinc-50/50 p-4 dark:border-zinc-800 dark:bg-zinc-900/50">
                        <a href="{{ route('customer.home', ['event' => $event->slug]) }}"
                           class="flex w-full items-center justify-center rounded-xl bg-red-600 py-2.5 text-sm font-semibold text-white transition hover:bg-red-700">
                            Lihat Detail →
                        </a>
                    </div>
                </div>
            @empty
                <div class="col-span-full rounded-2xl border border-dashed border-zinc-300 p-12 text-center dark:border-zinc-700">
                    <p class="font-medium text-zinc-700 dark:text-zinc-300">Belum ada event yang tersedia saat ini.</p>
                    <a href="{{ route('login') }}" class="mt-4 inline-block rounded-lg bg-zinc-900 px-4 py-2 text-sm text-white dark:bg-zinc-100 dark:text-zinc-900">
                        Masuk
                    </a>
                </div>
            @endforelse
        </div>
    </main>

    <!-- Footer -->
    <footer class="border-t border-zinc-200 bg-white py-5 text-center text-xs text-zinc-500 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-400">
        &copy; {{ date('Y') }} StageTix
    </footer>

    @fluxScripts
</body>
</html>
