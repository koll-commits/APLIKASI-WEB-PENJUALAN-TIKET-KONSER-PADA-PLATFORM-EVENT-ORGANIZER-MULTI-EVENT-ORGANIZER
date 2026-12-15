<x-layouts.public-portal title="Semua Event — StageTix">
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-extrabold text-zinc-900">Semua Event</h1>
            <p class="mt-1 text-sm text-zinc-500">Menampilkan {{ $events->count() }} event yang tersedia.</p>
        </div>

        <form method="GET" action="{{ route('events.index') }}" class="flex w-full max-w-sm gap-2">
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari nama event, kota, venue..."
                class="min-h-10 flex-1 rounded-xl border border-zinc-300 bg-white px-3.5 text-sm focus:border-[#2557D6] focus:outline-none">
            <button type="submit" class="rounded-xl bg-[#2557D6] px-4 text-sm font-semibold text-white transition hover:bg-[#1e48b8]">
                Cari
            </button>
        </form>
    </div>

    <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($events as $event)
            @include('partials.event-card', ['event' => $event])
        @empty
            <div class="col-span-full rounded-2xl border border-dashed border-zinc-300 bg-white p-12 text-center">
                <p class="font-medium text-zinc-700">Event tidak ditemukan.</p>
                @if ($search !== '')
                    <a href="{{ route('events.index') }}" class="mt-3 inline-block text-sm font-semibold text-[#2557D6] hover:underline">
                        Tampilkan semua event
                    </a>
                @endif
            </div>
        @endforelse
    </div>
</x-layouts.public-portal>
