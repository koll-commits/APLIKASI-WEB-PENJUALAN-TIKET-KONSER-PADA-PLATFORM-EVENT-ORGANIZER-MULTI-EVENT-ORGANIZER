<x-layouts.public-portal title="StageTix — Beranda">
    <!-- Hero Banner -->
    <section class="relative mb-8 overflow-hidden rounded-2xl bg-gradient-to-r from-[#16388A] via-[#1B439E] to-[#2557D6] px-6 py-10 text-white shadow-md sm:px-10 sm:py-12">
        <div class="relative z-10 flex flex-col items-start justify-between gap-6 md:flex-row md:items-center">
            <div class="max-w-lg">
                <p class="text-sm font-medium text-blue-200">Welcome to StageTix</p>
                <h1 class="mt-2 text-2xl font-extrabold leading-tight tracking-tight sm:text-4xl">
                    Temukan Event Favoritmu di Platform ini !
                </h1>
                <p class="mt-3 text-xs text-white/80 sm:text-sm">
                    Pesan tiket konser &amp; festival resmi langsung dari penyelenggara acara terpercaya.
                </p>
                <div class="mt-5 flex flex-wrap gap-3">
                    <a href="{{ route('events.index') }}" class="rounded-xl bg-white px-5 py-2.5 text-xs font-bold text-[#16388A] shadow-sm transition hover:bg-zinc-100">
                        Jelajahi Semua Event
                    </a>
                </div>
            </div>

            <div class="hidden md:flex items-center gap-3 rounded-2xl border border-white/20 bg-white/10 px-6 py-5 backdrop-blur-sm">
                <svg class="size-10 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.6">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                </svg>
                <div>
                    <div class="text-xl font-extrabold">StageTix</div>
                    <div class="text-xs text-blue-200">E-Ticket Resmi &amp; Cepat</div>
                </div>
            </div>
        </div>
    </section>

    <!-- 3 Event Terbaru -->
    <section>
        <div class="mb-5 flex items-center justify-between">
            <h2 class="text-lg font-bold text-zinc-900">Event Terbaru</h2>
            <a href="{{ route('events.index') }}" class="text-sm font-semibold text-[#2557D6] hover:underline">
                Lihat Semua Event →
            </a>
        </div>

        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($events as $event)
                @include('partials.event-card', ['event' => $event])
            @empty
                <div class="col-span-full rounded-2xl border border-dashed border-zinc-300 bg-white p-12 text-center">
                    <p class="font-medium text-zinc-700">Belum ada event yang tersedia saat ini.</p>
                </div>
            @endforelse
        </div>
    </section>
</x-layouts.public-portal>
