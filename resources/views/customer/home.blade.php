@php
    /** @var \App\Models\Event|null $eventModel */
    $e = $eventModel;
    $pageTitle = $e ? $e->name.' — StageTix' : 'Event tidak ditemukan — StageTix';
    $note = fn ($r) => rtrim(rtrim(number_format((float) $r * 100, 2, ',', ''), '0'), ',');
    $minPrice = $e
        ? \App\Models\Catalog::query()
            ->withoutGlobalScope('tenant')
            ->where('is_available', true)
            ->whereHas('tenant', fn ($q) => $q->where('event_id', $e->id)->where('status', 'active'))
            ->min('base_price')
        : null;
@endphp

<x-layouts.public-portal :title="$pageTitle">
    <div class="mb-5">
        <a href="{{ route('home') }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-zinc-500 transition hover:text-[#16388A]" data-test="back-to-catalog">
            <span aria-hidden="true">←</span>
            <span>Semua Event</span>
        </a>
    </div>

    @if (! $e)
        <div class="rounded-2xl border border-zinc-200 bg-white p-8 shadow-xs">
            <x-empty-state title="Event tidak ditemukan" description="Event ini belum terbit atau sudah tidak tersedia." />
        </div>
    @else
        @if ($e->posterUrl())
            <div class="mb-6 overflow-hidden rounded-2xl border border-zinc-200 bg-white shadow-xs">
                <img src="{{ $e->posterUrl() }}" alt="Poster {{ $e->name }}" data-test="event-poster"
                     class="aspect-[21/9] max-h-[360px] w-full object-cover">
            </div>
        @endif

        <div class="grid gap-8 lg:grid-cols-12">
            <!-- Kolom Kiri: Info Event, Tab Deskripsi/Ketentuan, & Pilihan Tiket -->
            <div class="space-y-6 lg:col-span-7">
                <section class="rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-xs sm:p-7">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($e->category)
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#2557D6]/10 px-3 py-1 text-xs font-semibold text-[#16388A]">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                                </svg>
                                {{ \App\Models\Event::categoryLabel($e->category) }}
                            </span>
                        @endif

                        @if ($e->starts_at && $e->starts_at->isPast() && (! $e->ends_at || $e->ends_at->isPast()))
                            <span class="rounded-full bg-zinc-100 px-3 py-1 text-xs font-semibold text-zinc-600">Sudah berakhir</span>
                        @else
                            <span class="rounded-full bg-emerald-50 px-3 py-1 text-xs font-semibold text-emerald-700">Penjualan dibuka</span>
                        @endif
                    </div>

                    <h1 class="mt-3 text-2xl font-extrabold uppercase tracking-tight text-zinc-900 sm:text-3xl" data-test="event-name">
                        {{ $e->name }}
                    </h1>

                    @if ($e->tenant)
                        <div class="mt-5">
                            <p class="text-xs font-medium text-zinc-500">Penyelenggara</p>
                            <div class="mt-2 flex items-center gap-3">
                                <span class="flex size-9 shrink-0 items-center justify-center rounded-full border border-[#2557D6]/20 bg-[#2557D6]/10 text-xs font-extrabold uppercase text-[#16388A]">
                                    {{ mb_substr($e->tenant->display_name, 0, 2) }}
                                </span>
                                <span class="text-sm font-bold uppercase tracking-wide text-zinc-800">
                                    {{ $e->tenant->display_name }}
                                </span>
                            </div>
                        </div>
                    @endif

                    <!-- Tabs Deskripsi & Syarat Ketentuan -->
                    <div x-data="{ tab: 'deskripsi' }" class="mt-6">
                        <div class="flex gap-6 border-b border-zinc-200 text-sm">
                            <button type="button" @click="tab = 'deskripsi'"
                                :class="tab === 'deskripsi' ? 'border-b-2 border-[#2557D6] font-semibold text-[#16388A]' : 'text-zinc-500 hover:text-zinc-800'"
                                class="-mb-px pb-2.5 transition">
                                Deskripsi
                            </button>
                            <button type="button" @click="tab = 'ketentuan'"
                                :class="tab === 'ketentuan' ? 'border-b-2 border-[#2557D6] font-semibold text-[#16388A]' : 'text-zinc-500 hover:text-zinc-800'"
                                class="-mb-px pb-2.5 transition">
                                Syarat &amp; Ketentuan
                            </button>
                        </div>

                        <div x-show="tab === 'deskripsi'" class="pt-5">
                            <h2 class="text-base font-bold text-zinc-900">Tentang Event</h2>
                            @if (filled($e->description))
                                <p class="mt-2 whitespace-pre-line text-sm leading-relaxed text-zinc-600" data-test="event-description">{{ $e->description }}</p>
                            @else
                                <p class="mt-2 text-sm text-zinc-500">Detail deskripsi acara akan segera diperbarui oleh penyelenggara.</p>
                            @endif
                        </div>

                        <div x-show="tab === 'ketentuan'" style="display: none;" class="pt-5">
                            <h2 class="text-base font-bold text-zinc-900">Syarat &amp; Ketentuan</h2>
                            <ol class="mt-2 list-decimal space-y-1.5 ps-5 text-sm leading-relaxed text-zinc-600">
                                <li>E-Ticket resmi hanya diterbitkan melalui platform StageTix setelah pembayaran terverifikasi.</li>
                                <li>Harga tiket yang tertera belum termasuk PPN ({{ $note($e->tax_rate) }}%) dan biaya layanan ({{ $note($e->service_fee_rate) }}%).</li>
                                <li>Harap menunjukkan E-Ticket yang valid saat memasuki area acara.</li>
                            </ol>
                        </div>
                    </div>
                </section>

                <!-- Pilih Tiket -->
                <section id="pilih-tiket" class="scroll-mt-24 rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-xs sm:p-7">
                    <h2 class="text-lg font-bold text-zinc-900">Pilih Tiket</h2>
                    <div class="mt-4">
                        <livewire:catalog::catalog-browser :event-slug="$event" />
                    </div>
                </section>
            </div>

            <!-- Kolom Kanan: Detail Acara, Harga Mulai Dari, & Keranjang -->
            <aside class="space-y-5 lg:col-span-5 lg:sticky lg:top-24 lg:self-start">
                <section class="rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-xs sm:p-6">
                    <h2 class="text-base font-bold text-zinc-900">Detail Acara</h2>
                    <ul class="mt-4 space-y-3.5 text-sm text-zinc-700">
                        <li class="flex items-start gap-3">
                            <svg class="mt-0.5 size-5 shrink-0 text-[#2557D6]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5" />
                            </svg>
                            <span>
                                @if ($e->starts_at)
                                    <span class="font-medium text-zinc-800">{{ $e->starts_at->translatedFormat('l, d F Y') }}</span>
                                @else
                                    <span class="font-medium text-zinc-800">Jadwal diumumkan segera</span>
                                @endif
                            </span>
                        </li>

                        @if ($e->starts_at)
                            <li class="flex items-start gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-[#2557D6]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                </svg>
                                <span class="font-medium text-zinc-800">
                                    {{ $e->starts_at->format('H:i') }}@if ($e->ends_at) – {{ $e->ends_at->format('H:i') }}@endif WIB
                                </span>
                            </li>
                        @endif

                        @if ($e->venue || $e->city)
                            <li class="flex items-start gap-3">
                                <svg class="mt-0.5 size-5 shrink-0 text-[#2557D6]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z" />
                                </svg>
                                <span>
                                    @if ($e->venue)<span class="block font-medium text-zinc-800">{{ $e->venue }}</span>@endif
                                    @if ($e->city)<span class="text-xs text-zinc-500">{{ $e->city }}</span>@endif
                                </span>
                            </li>
                        @endif
                    </ul>

                    <!-- Kartu Harga Mulai Dari + CTA -->
                    <div class="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-zinc-200/80 bg-white p-4 shadow-md shadow-blue-950/5">
                        <div>
                            <p class="text-xs text-zinc-500">Harga mulai dari</p>
                            <p class="mt-0.5 text-xl font-extrabold text-zinc-900">
                                {{ $minPrice ? 'Rp'.number_format((int) $minPrice, 0, ',', '.') : 'Tersedia' }}
                            </p>
                        </div>
                        <a href="#pilih-tiket"
                           class="inline-flex min-h-11 items-center gap-2 rounded-xl bg-[#2557D6] px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-[#16388A]">
                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 6v.75m0 3v.75m0 3v.75m0 3V18m-9-5.25h5.25M7.5 15h3M3.375 5.25c-.621 0-1.125.504-1.125 1.125v3.026a2.999 2.999 0 0 1 0 5.198v3.026c0 .621.504 1.125 1.125 1.125h17.25c.621 0 1.125-.504 1.125-1.125v-3.026a2.999 2.999 0 0 1 0-5.198V6.375c0-.621-.504-1.125-1.125-1.125H3.375Z" />
                            </svg>
                            <span>Lihat Tiket</span>
                        </a>
                    </div>
                </section>

                <!-- Keranjang Belanja -->
                <section id="keranjang" class="scroll-mt-24 rounded-2xl border border-zinc-200/80 bg-white p-5 shadow-xs">
                    <livewire:ordering::cart :event-slug="$event" />
                </section>
            </aside>
        </div>

        <livewire:ordering::item-customizer />
    @endif
</x-layouts.public-portal>
