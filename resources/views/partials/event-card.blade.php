<div class="group flex flex-col justify-between overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs transition hover:-translate-y-0.5 hover:shadow-md">
    <a href="{{ route('customer.home', ['event' => $event->slug]) }}" class="block p-3 pb-0" tabindex="-1" aria-hidden="true">
        <div class="aspect-video overflow-hidden rounded-xl bg-zinc-900">
            @if ($event->posterUrl())
                <img src="{{ $event->posterUrl() }}" alt="Poster {{ $event->name }}" loading="lazy"
                     class="h-full w-full object-cover transition duration-300 group-hover:scale-105">
            @else
                <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#16388A] to-[#2557D6]">
                    <span class="text-lg font-extrabold tracking-widest text-white uppercase px-4 text-center">{{ $event->name }}</span>
                </div>
            @endif
        </div>
    </a>

    <div class="flex flex-1 flex-col justify-between p-4 pt-3">
        <div>
            <h3 class="line-clamp-1 text-base font-bold text-zinc-900 transition group-hover:text-[#16388A]">
                {{ $event->name }}
            </h3>
            <p class="mt-1 text-xs text-zinc-500">
                {{ $event->starts_at ? $event->starts_at->translatedFormat('d F Y') : ($event->venue ?: 'Segera hadir') }}
            </p>
        </div>

        <div class="mt-3 flex items-center justify-between gap-2">
            @php
                $minPrice = \App\Models\Catalog::query()
                    ->withoutGlobalScope('tenant')
                    ->where('is_available', true)
                    ->whereHas('tenant', fn ($q) => $q->where('event_id', $event->id)->where('status', 'active'))
                    ->min('base_price');
            @endphp
            <span class="text-sm font-extrabold text-zinc-900">
                {{ $minPrice ? 'Rp'.number_format((int) $minPrice, 0, ',', '.') : 'Tersedia' }}
            </span>
            <a href="{{ route('customer.home', ['event' => $event->slug]) }}"
               class="text-xs font-semibold text-[#2557D6] hover:underline">
                Lihat Detail →
            </a>
        </div>
    </div>
</div>
