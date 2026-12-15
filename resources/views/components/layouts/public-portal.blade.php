@props(['title' => 'StageTix — Platform Tiket Konser & Event'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased scroll-smooth">
<head>
    @include('partials.head')
    <title>{{ $title }}</title>
</head>
<body class="min-h-screen bg-[#F5F7FB] text-zinc-900 flex flex-col justify-between">

    <!-- Navbar -->
    <header class="sticky top-0 z-30 bg-[#16388A] text-white shadow-sm">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
            <!-- Logo -->
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 shrink-0">
                <span class="flex size-9 items-center justify-center rounded-lg border border-white/25 bg-white/10">
                    <svg class="size-5 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                    </svg>
                </span>
                <span class="text-lg font-extrabold tracking-tight">StageTix</span>
            </a>

            <!-- Center Pill Nav -->
            <nav aria-label="Navigasi utama" class="hidden md:flex items-center gap-1 rounded-full bg-[#2463EB] px-4 py-1.5 text-sm font-medium shadow-inner">
                <a href="{{ route('home') }}"
                   @class(['px-3 py-1 rounded-full transition', 'border-b-2 border-white font-semibold' => request()->routeIs('home'), 'text-white/85 hover:text-white' => ! request()->routeIs('home')])>
                    Beranda
                </a>
                <a href="{{ route('events.index') }}"
                   @class(['px-3 py-1 rounded-full transition', 'border-b-2 border-white font-semibold' => request()->routeIs('events.index'), 'text-white/85 hover:text-white' => ! request()->routeIs('events.index')])>
                    Event
                </a>
                <a href="#tentang" class="px-3 py-1 text-white/85 transition hover:text-white">
                    Tentang
                </a>
                <a href="#hubungi-kami" class="px-3 py-1 text-white/85 transition hover:text-white">
                    Hubungi Kami
                </a>
            </nav>

            <!-- Right Actions -->
            <div class="flex shrink-0 items-center gap-1.5 sm:gap-2.5">
                <a href="{{ route('events.index') }}" title="Cari Event" aria-label="Cari Event" class="flex size-9 items-center justify-center rounded-full text-white/90 transition hover:bg-white/15">
                    <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z" />
                    </svg>
                </a>

                @auth
                    @if (auth()->user()->isAdmin() || auth()->user()->isTenantOperator())
                        <a href="{{ route('dashboard') }}" class="rounded-lg bg-white px-2.5 py-1.5 text-xs font-bold text-[#16388A] transition hover:bg-zinc-100 sm:px-3">
                            Dashboard
                        </a>
                    @endif
                    <a href="{{ route('profile.edit') }}" title="Profil" aria-label="Profil" class="flex size-9 items-center justify-center rounded-full text-white/90 transition hover:bg-white/15">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                    </a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="rounded-lg border border-white/30 px-2.5 py-1.5 text-xs font-medium text-white transition hover:bg-white/10">
                            Keluar
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}" title="Masuk" class="flex items-center gap-1.5 rounded-full border border-white/30 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-white/15">
                        <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                        <span>Masuk</span>
                    </a>
                @endauth
            </div>
        </div>

        <!-- Mobile Nav -->
        <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1.5 border-t border-white/10 bg-[#1B439E] px-4 py-2 text-xs font-medium md:hidden">
            <a href="{{ route('home') }}" @class(['pb-0.5', 'border-b-2 border-white font-semibold' => request()->routeIs('home')])>Beranda</a>
            <a href="{{ route('events.index') }}" @class(['pb-0.5', 'border-b-2 border-white font-semibold' => request()->routeIs('events.index')])>Event</a>
            <a href="#tentang">Tentang</a>
            <a href="#hubungi-kami">Hubungi Kami</a>
        </div>
    </header>

    <!-- Main Content -->
    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-8 sm:px-6">
        {{ $slot }}
    </main>

    <!-- Footer -->
    <footer id="tentang" class="mt-12 bg-[#0F172A] text-zinc-300">
        <div class="mx-auto grid max-w-6xl gap-8 px-4 py-10 sm:px-6 md:grid-cols-3">
            <div>
                <div class="flex items-center gap-2.5 text-white">
                    <span class="flex size-9 items-center justify-center rounded-lg border border-white/20 bg-white/5">
                        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                        </svg>
                    </span>
                    <div>
                        <div class="text-lg font-extrabold leading-none">StageTix</div>
                        <div class="mt-0.5 text-[10px] tracking-widest text-zinc-400">TIKET KONSER TERPERCAYA</div>
                    </div>
                </div>
            </div>

            <div>
                <h3 class="text-xs font-bold uppercase tracking-wider text-white">Tentang Kami</h3>
                <p class="mt-2 text-xs leading-relaxed text-zinc-400">
                    Platform pemesanan tiket konser dan event resmi langsung dari penyelenggara acara terpercaya.
                </p>
            </div>

            <div id="hubungi-kami">
                <h3 class="text-xs font-bold uppercase tracking-wider text-white">Hubungi Kami</h3>
                <p class="mt-2 text-xs text-zinc-400">Email: noreply@stagetix.shop</p>
                <p class="mt-1 text-xs text-zinc-400">&copy; {{ date('Y') }} StageTix. All rights reserved.</p>
            </div>
        </div>
    </footer>

    @fluxScripts
</body>
</html>
