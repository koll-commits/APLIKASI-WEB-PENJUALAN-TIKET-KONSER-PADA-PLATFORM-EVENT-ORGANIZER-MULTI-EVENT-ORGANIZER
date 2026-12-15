<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
    <title>Status Pendaftaran EO — StageTix</title>
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto flex h-16 max-w-4xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-lg bg-[#16388A] text-lg font-bold text-white">ST</span>
                <span class="text-xl font-bold tracking-tight">Stage<span class="text-[#2557D6]">Tix</span></span>
            </a>
            <div class="flex items-center gap-3 text-sm">
                <a href="{{ route('home') }}" class="text-zinc-600 hover:underline dark:text-zinc-400">Katalog Publik</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="rounded-lg bg-zinc-100 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 dark:bg-zinc-800">Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6 space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Status Pendaftaran Event Organizer</h1>
                <p class="text-sm text-zinc-500">Halo, {{ auth()->user()->name }} ({{ auth()->user()->email }})</p>
            </div>
            @if ($activeTenant)
                <a href="{{ route('tenant.catalog-manager', ['tenant' => $activeTenant->slug]) }}"
                   class="rounded-xl bg-[#2557D6] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#16388A]">
                    Buka Dashboard EO ({{ $activeTenant->display_name }}) →
                </a>
            @else
                <a href="{{ route('eo.register') }}"
                   class="rounded-xl border border-zinc-300 px-4 py-2 text-sm font-medium hover:bg-zinc-100 dark:border-zinc-700">
                    + Ajukan Pendaftaran Baru
                </a>
            @endif
        </div>

        @if (session('status'))
            <div class="rounded-xl bg-green-100 px-4 py-3 text-sm text-green-800 dark:bg-green-900/40 dark:text-green-300">
                {{ session('status') }}
            </div>
        @endif

        @forelse ($registrations as $reg)
            <div class="rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 class="text-lg font-bold">{{ $reg->display_name }} <span class="font-mono text-xs text-zinc-500">{{ $reg->code }}</span></h2>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                            @if ($reg->registration_type === 'tenant_only')
                                Kategori:
                                <strong>{{ \App\Models\Event::categoryLabel($reg->event_category) }}</strong>
                                @if ($reg->event) · Event: <strong>{{ $reg->event->name }}</strong> @endif
                            @else
                                Event:
                                <strong>
                                    {{ $reg->registration_type === 'new_event' ? ($reg->event_name ?? 'Event Baru') : ($reg->event?->name ?? '—') }}
                                </strong>
                                @if ($reg->event_city) · {{ $reg->event_city }} @endif
                            @endif
                        </p>
                        <p class="mt-1 text-xs text-zinc-400">Diajukan pada {{ $reg->created_at?->translatedFormat('d M Y, H:i') }}</p>
                    </div>
                    <x-status-badge :status="$reg->status === 'approved' ? 'active' : ($reg->status === 'pending' ? 'pending' : 'suspended')">
                        {{ $reg->status === 'approved' ? 'DISETUJUI' : ($reg->status === 'pending' ? 'MENUNGGU KONFIRMASI' : 'DITOLAK') }}
                    </x-status-badge>
                </div>

                @if ($reg->status === 'pending')
                    <p class="mt-4 rounded-lg bg-amber-50 p-3 text-xs text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">
                        @if ($reg->registration_type === 'tenant_only')
                            Pendaftaran Anda sudah dikirim ke Admin. Setelah disetujui, Admin menentukan event untuk tenant Anda, lalu Anda dapat melengkapi detail event dan mengelola tiket/merchandise.
                        @else
                            Notifikasi pendaftaran Anda sudah dikirim ke Admin. Setelah disetujui, event akan otomatis dipublikasikan ke katalog dan Anda dapat mengelola tiket/merchandise.
                        @endif
                    </p>
                @elseif ($reg->status === 'approved' && $reg->tenant)
                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg bg-green-50 p-3 text-xs text-green-800 dark:bg-green-950/30 dark:text-green-300">
                        @if ($reg->registration_type === 'tenant_only')
                            <span>Pendaftaran disetujui! Lengkapi detail event Anda (lokasi, tanggal, deskripsi) lalu terbitkan agar tampil di katalog.</span>
                            <a href="{{ route('tenant.concerts.index', ['tenant' => $reg->tenant->slug]) }}" class="font-semibold underline">
                                Lengkapi Event →
                            </a>
                        @else
                            <span>Pendaftaran disetujui! Event Anda sudah masuk database dan tampil di katalog.</span>
                            <a href="{{ route('tenant.catalog-manager', ['tenant' => $reg->tenant->slug]) }}" class="font-semibold underline">
                                Kelola Katalog &amp; Tiket →
                            </a>
                        @endif
                    </div>
                @elseif ($reg->status === 'rejected')
                    <p class="mt-4 rounded-lg bg-red-50 p-3 text-xs text-red-800 dark:bg-red-950/30 dark:text-red-300">
                        Alasan penolakan: {{ $reg->rejection_reason ?? 'Tidak memenuhi syarat.' }}
                    </p>
                @endif
            </div>
        @empty
            <x-empty-state title="Belum ada pendaftaran EO" description="Daftarkan EO dan event Anda sekarang untuk mulai berjualan di StageTix." />
        @endforelse
    </main>
</body>
</html>

