<x-layouts.admin title="Notifikasi & Pendaftaran EO">
    @if (session('status'))
        <div class="mb-4 rounded-lg bg-green-100 px-4 py-3 text-sm text-green-800 dark:bg-green-900/40 dark:text-green-300">
            {{ session('status') }}
        </div>
    @endif
    @if ($errors->any())
        <div class="mb-4 rounded-lg bg-red-100 px-4 py-3 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-300">
            {{ $errors->first() }}
        </div>
    @endif

    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold">Notifikasi &amp; Konfirmasi Pendaftaran EO</h1>
            <p class="text-sm text-zinc-500">Tinjau pengajuan tenant EO baru dan tentukan event-nya. Event berstatus Draf baru tampil di katalog setelah EO melengkapi dan menerbitkannya.</p>
        </div>
        @if ($unreadNotifications->isNotEmpty())
            <form method="POST" action="{{ route('admin.notifications.read-all') }}">
                @csrf
                <x-button type="submit" variant="secondary">Tandai Semua Dibaca ({{ $unreadNotifications->count() }})</x-button>
            </form>
        @endif
    </div>

    <!-- Daftar Menunggu Konfirmasi -->
    <section class="mb-10 space-y-4">
        <h2 class="text-sm font-semibold uppercase tracking-wide text-zinc-500">
            Menunggu Persetujuan ({{ $pending->count() }})
        </h2>

        @forelse ($pending as $reg)
            <div class="rounded-2xl border border-amber-200 bg-white p-5 shadow-sm dark:border-amber-900/50 dark:bg-zinc-900" data-test="pending-registration-{{ $reg->id }}">
                <div class="grid gap-6 lg:grid-cols-3">
                    <!-- Info Tenant & PIC -->
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <span class="text-base font-bold">{{ $reg->display_name }}</span>
                            <span class="rounded bg-zinc-100 px-2 py-0.5 font-mono text-xs text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $reg->code }}</span>
                        </div>
                        <p class="text-sm text-zinc-600 dark:text-zinc-400">PIC: <strong>{{ $reg->pic_name }}</strong> ({{ $reg->pic_email }})</p>
                        @php $picVerified = (bool) $reg->user?->hasVerifiedEmail(); @endphp
                        <p>
                            <span class="rounded px-2 py-0.5 text-xs font-medium {{ $picVerified ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700' }}">
                                {{ $picVerified ? 'Email terverifikasi' : 'Email belum diverifikasi' }}
                            </span>
                        </p>
                        @if ($reg->bank_code)
                            <p class="text-xs text-zinc-500">Rekening: {{ $reg->bank_code }} ••{{ $reg->account_last4 }} ({{ $reg->account_holder }})</p>
                        @endif
                        <p class="text-xs text-zinc-400">Mendaftar: {{ $reg->created_at?->diffForHumans() }}</p>
                    </div>

                    <!-- Info Event yang Didaftarkan -->
                    <div class="rounded-xl bg-zinc-50 p-3 text-sm dark:bg-zinc-800/60">
                        <p class="text-xs font-semibold uppercase text-zinc-500">
                            @if ($reg->registration_type === 'tenant_only')
                                Kategori Event Pilihan
                            @else
                                {{ $reg->registration_type === 'new_event' ? 'Pengajuan Event Baru' : 'Gabung Event Tersedia' }}
                            @endif
                        </p>
                        @if ($reg->registration_type === 'tenant_only')
                            <p class="mt-1 font-semibold">{{ \App\Models\Event::categoryLabel($reg->event_category) }}</p>
                            @if ($reg->event_description)
                                <p class="mt-1 text-xs text-zinc-500">{{ $reg->event_description }}</p>
                            @endif
                        @elseif ($reg->registration_type === 'new_event')
                            <p class="mt-1 font-semibold">{{ $reg->event_name }}</p>
                            <p class="text-xs text-zinc-500">{{ $reg->event_venue }}, {{ $reg->event_city }}</p>
                            @if ($reg->event_starts_at)
                                <p class="text-xs text-zinc-500">Mulai: {{ $reg->event_starts_at->translatedFormat('d M Y, H:i') }}</p>
                            @endif
                        @else
                            <p class="mt-1 font-semibold">{{ $reg->event?->name ?? '—' }}</p>
                            <p class="text-xs text-zinc-500">{{ $reg->event?->venue }} {{ $reg->event?->city }}</p>
                        @endif
                    </div>

                    <!-- Tombol Konfirmasi Setuju / Tolak -->
                    <div class="flex flex-col justify-center gap-3">
                        <form method="POST" action="{{ route('admin.registrations.approve', $reg) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            @if ($reg->registration_type === 'tenant_only')
                                <div class="w-full">
                                    <label for="event_id_{{ $reg->id }}" class="text-xs text-zinc-500">Event untuk tenant ini</label>
                                    <select id="event_id_{{ $reg->id }}" name="event_id"
                                        class="mt-1 w-full rounded-lg border border-zinc-300 bg-white px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                                        <option value="">— Buat event draft ({{ \App\Models\Event::categoryLabel($reg->event_category) }}) —</option>
                                        @foreach ($events->sortByDesc(fn ($e) => $e->category === $reg->event_category ? 1 : 0)->values() as $ev)
                                            <option value="{{ $ev->id }}">
                                                {{ $ev->name }}{{ $ev->city ? ' — '.$ev->city : '' }}{{ $ev->category ? ' ['.\App\Models\Event::categoryLabel($ev->category).']' : '' }} ({{ $ev->status }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <label class="text-xs text-zinc-500">Komisi (%)</label>
                            <input type="number" name="commission_rate" value="10" min="0" max="100" step="0.5"
                                class="w-20 rounded-lg border border-zinc-300 bg-white px-2 py-1.5 text-sm dark:border-zinc-600 dark:bg-zinc-800" />
                            <button type="submit" @disabled(! $picVerified)
                                @if (! $picVerified) title="Email PIC belum diverifikasi" @endif
                                class="flex-1 rounded-lg bg-green-600 px-4 py-2 text-sm font-semibold text-white hover:bg-green-700 disabled:cursor-not-allowed disabled:opacity-50">
                                ✓ Setujui &amp; Aktifkan
                            </button>
                        </form>

                        <form method="POST" action="{{ route('admin.registrations.reject', $reg) }}" class="flex items-center gap-2">
                            @csrf
                            <input type="text" name="rejection_reason" placeholder="Alasan penolakan (opsional)"
                                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-2.5 py-1.5 text-xs dark:border-zinc-600 dark:bg-zinc-800" />
                            <button type="submit"
                                class="rounded-lg border border-red-300 px-3 py-1.5 text-xs font-semibold text-red-700 hover:bg-red-50 dark:border-red-800 dark:text-red-400">
                                ✕ Tolak
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        @empty
            <x-empty-state title="Tidak ada pendaftaran menunggu" description="Semua pendaftaran EO telah diproses." />
        @endforelse
    </section>

    <!-- Riwayat Persetujuan -->
    <section>
        <h2 class="mb-3 text-sm font-semibold uppercase tracking-wide text-zinc-500">Riwayat Konfirmasi Terakhir</h2>
        <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
            <table class="w-full min-w-[42rem] text-left text-sm">
                <thead class="bg-zinc-100 text-xs uppercase text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    <tr>
                        <th class="px-4 py-2">EO / Tenant</th>
                        <th class="px-4 py-2">Event</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2">Dikonfirmasi oleh</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history as $item)
                        <tr class="border-t border-zinc-200 dark:border-zinc-800">
                            <td class="px-4 py-3 font-medium">{{ $item->display_name }} <span class="text-xs text-zinc-400">({{ $item->pic_email }})</span></td>
                            <td class="px-4 py-3">{{ $item->event?->name ?? $item->event_name ?? '—' }}</td>
                            <td class="px-4 py-3">
                                <x-status-badge :status="$item->status === 'approved' ? 'active' : 'suspended'">
                                    {{ $item->status === 'approved' ? 'DISETUJUI' : 'DITOLAK' }}
                                </x-status-badge>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-500">
                                {{ $item->reviewer?->name ?? '—' }} · {{ $item->reviewed_at?->translatedFormat('d M Y H:i') }}
                            </td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-3 text-zinc-500" colspan="4">Belum ada riwayat konfirmasi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>

