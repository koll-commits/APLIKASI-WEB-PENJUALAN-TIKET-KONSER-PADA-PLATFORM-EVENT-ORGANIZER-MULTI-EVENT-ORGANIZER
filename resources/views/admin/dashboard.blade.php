<x-layouts.admin title="Ringkasan">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">Dashboard Pengelola</h1>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.registrations.index') }}">
                <x-button variant="secondary">Notifikasi Pendaftaran ({{ $stats['pending_registrations'] }})</x-button>
            </a>
            <a href="{{ route('admin.tenants.index') }}">
                <x-button>Kelola Tenant &amp; Komisi →</x-button>
            </a>
        </div>
    </div>

    <!-- Statistik -->
    <div class="mt-6 grid gap-4 sm:grid-cols-3">
        <a href="{{ route('admin.registrations.index') }}" class="rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-amber-400 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-sm text-zinc-500">Menunggu Konfirmasi EO</div>
            <div class="mt-1 text-2xl font-bold {{ $stats['pending_registrations'] > 0 ? 'text-amber-600' : '' }}">{{ $stats['pending_registrations'] }}</div>
        </a>
        <a href="{{ route('admin.tenants.index') }}" class="rounded-xl border border-zinc-200 bg-white p-4 transition hover:border-zinc-400 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-sm text-zinc-500">Tenant / EO Aktif</div>
            <div class="mt-1 text-2xl font-bold">{{ $stats['active_tenants'] }}</div>
        </a>
        <div class="rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="text-sm text-zinc-500">Event Tayang di Katalog</div>
            <div class="mt-1 text-2xl font-bold">{{ $stats['active_events'] }}</div>
        </div>
    </div>

    <!-- Notifikasi Pendaftaran EO Pending -->
    @if ($pendingRegistrations->isNotEmpty())
        <div class="mt-6 rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-800 dark:bg-amber-950/30">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="font-semibold text-amber-900 dark:text-amber-200">
                        🔔 {{ $pendingRegistrations->count() }} Pendaftaran EO Menunggu Konfirmasi Anda
                    </h2>
                    <p class="text-xs text-amber-700 dark:text-amber-300">Setujui agar tenant dan event masuk database serta tampil di katalog.</p>
                </div>
                <a href="{{ route('admin.registrations.index') }}" class="text-sm font-semibold text-amber-900 underline dark:text-amber-200">
                    Buka Halaman Konfirmasi →
                </a>
            </div>
            <ul class="mt-3 space-y-2">
                @foreach ($pendingRegistrations->take(5) as $reg)
                    <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-white px-3 py-2 text-sm dark:bg-zinc-900">
                        <div>
                            <strong>{{ $reg->display_name }}</strong>
                            <span class="text-xs text-zinc-500">· {{ match ($reg->registration_type) { 'new_event' => $reg->event_name, 'existing_event' => $reg->event?->name ?? '—', default => 'Kategori '.\App\Models\Event::categoryLabel($reg->event_category) } }}</span>
                        </div>
                        <a href="{{ route('admin.registrations.index') }}" class="text-xs font-semibold text-red-600 hover:underline">Tinjau &amp; Konfirmasi →</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Daftar Tenant Terbaru -->
    <div class="mt-6 overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                <tr><th class="px-4 py-2">Event Organizer</th><th class="px-4 py-2">Event</th><th class="px-4 py-2">Operator</th><th class="px-4 py-2">Status</th></tr>
            </thead>
            <tbody>
                @forelse ($tenants as $tenant)
                    <tr class="border-t border-zinc-200 dark:border-zinc-800">
                        <td class="px-4 py-3 font-medium">{{ $tenant->display_name }}</td>
                        <td class="px-4 py-3 text-zinc-500">{{ $tenant->event?->name ?? '—' }}</td>
                        <td class="px-4 py-3 text-zinc-500">{{ $tenant->tenantRoles->first()?->user?->email ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <x-status-badge :status="$tenant->status === 'active' ? 'active' : 'default'">
                                {{ strtoupper($tenant->status) }}
                            </x-status-badge>
                        </td>
                    </tr>
                @empty
                    <tr class="border-t border-zinc-200 dark:border-zinc-800">
                        <td class="px-4 py-3" colspan="4">
                            <x-empty-state title="Belum ada Event Organizer" description="Kelola tenant melalui menu Tenant & Komisi di sidebar." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-layouts.admin>
