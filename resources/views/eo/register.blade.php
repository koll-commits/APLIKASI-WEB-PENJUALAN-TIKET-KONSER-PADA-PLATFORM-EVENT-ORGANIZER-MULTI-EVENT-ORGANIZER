<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    @include('partials.head')
    <title>Daftar sebagai EO / Tenant — StageTix</title>
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100">
    <header class="border-b border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <div class="mx-auto flex h-16 max-w-4xl items-center justify-between px-4 sm:px-6">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-lg bg-red-600 text-lg font-bold text-white">ST</span>
                <span class="text-xl font-bold tracking-tight">Stage<span class="text-red-600">Tix</span></span>
            </a>
            <div class="flex items-center gap-3 text-sm">
                <a href="{{ route('home') }}" class="text-zinc-600 hover:underline dark:text-zinc-400">← Kembali ke Katalog</a>
                @guest
                    <a href="{{ route('login') }}" class="rounded-lg border border-zinc-300 px-3 py-1.5 font-medium hover:bg-zinc-100 dark:border-zinc-700 dark:hover:bg-zinc-800">Masuk</a>
                @endguest
            </div>
        </div>
    </header>

    <main class="mx-auto max-w-4xl px-4 py-10 sm:px-6">
        <div class="mb-6">
            <span class="rounded-full bg-red-100 px-3 py-1 text-xs font-semibold text-red-700 dark:bg-red-950/60 dark:text-red-300">
                Pendaftaran Mitra Event Organizer
            </span>
            <h1 class="mt-3 text-2xl font-bold sm:text-3xl">Daftarkan EO &amp; Event Anda</h1>
            <p class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                Lengkapi profil tenant/EO dan pilih atau ajukan event yang ingin didaftarkan. Admin akan meninjau dan mengonfirmasi pengajuan Anda sebelum tampil di katalog publik.
            </p>
        </div>

        @if ($errors->any())
            <div class="mb-6 rounded-xl border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300">
                <p class="font-semibold">Mohon periksa kembali isian Anda:</p>
                <ul class="mt-1 list-disc ps-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('eo.register.store') }}" class="space-y-8 rounded-2xl border border-zinc-200 bg-white p-6 shadow-sm dark:border-zinc-800 dark:bg-zinc-900 sm:p-8">
            @csrf

            <!-- Bagian 1: Identitas Tenant / EO -->
            <section class="space-y-4">
                <h2 class="border-b border-zinc-200 pb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800">
                    1. Identitas Event Organizer (Tenant)
                </h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="display_name" id="display_name" label="Nama EO / Stand / Promotor" value="{{ old('display_name') }}" placeholder="Contoh: Indie Sound Promotor" required />
                    <x-input name="code" id="code" label="Kode Unik EO (tanpa spasi)" value="{{ old('code') }}" placeholder="Contoh: INDIE26" required />
                </div>
            </section>

            <!-- Bagian 2: Event yang Ingin Didaftarkan -->
            <section class="space-y-4">
                <h2 class="border-b border-zinc-200 pb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800">
                    2. Pilih Event yang Ingin Didaftarkan
                </h2>

                @php $regType = old('registration_type', 'new_event'); @endphp
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition {{ $regType === 'new_event' ? 'border-red-600 bg-red-50/40 dark:bg-red-950/20' : 'border-zinc-200 dark:border-zinc-700' }}" id="label-new-event">
                        <input type="radio" name="registration_type" value="new_event" @checked($regType === 'new_event') onchange="toggleEventMode('new_event')" class="mt-1 text-red-600">
                        <div>
                            <div class="text-sm font-semibold">Ajukan Event Baru</div>
                            <p class="text-xs text-zinc-500">Daftarkan konser/event baru milik EO Anda untuk tampil di katalog setelah disetujui Admin.</p>
                        </div>
                    </label>

                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition {{ $regType === 'existing_event' ? 'border-red-600 bg-red-50/40 dark:bg-red-950/20' : 'border-zinc-200 dark:border-zinc-700' }}" id="label-existing-event">
                        <input type="radio" name="registration_type" value="existing_event" @checked($regType === 'existing_event') onchange="toggleEventMode('existing_event')" class="mt-1 text-red-600">
                        <div>
                            <div class="text-sm font-semibold">Pilih Event yang Sudah Ada</div>
                            <p class="text-xs text-zinc-500">Bergabung sebagai booth/tenant pada salah satu event yang sudah tersedia di platform.</p>
                        </div>
                    </label>
                </div>

                <!-- Panel Event Baru -->
                <div id="panel-new-event" class="space-y-4 rounded-xl border border-zinc-200 bg-zinc-50/50 p-4 dark:border-zinc-800 dark:bg-zinc-950/40 {{ $regType !== 'new_event' ? 'hidden' : '' }}">
                    <x-input name="event_name" label="Nama Event / Konser" value="{{ old('event_name') }}" placeholder="Contoh: Senja Acoustic Festival 2026" />
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input name="event_venue" label="Lokasi / Venue" value="{{ old('event_venue') }}" placeholder="Contoh: GBK Basketball Hall" />
                        <x-input name="event_city" label="Kota" value="{{ old('event_city') }}" placeholder="Contoh: Jakarta" />
                    </div>
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input name="event_starts_at" label="Waktu Mulai" type="datetime-local" value="{{ old('event_starts_at') }}" />
                        <x-input name="event_ends_at" label="Waktu Selesai (opsional)" type="datetime-local" value="{{ old('event_ends_at') }}" />
                    </div>
                    <div class="flex flex-col gap-1">
                        <label for="event_description" class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Deskripsi Event (opsional)</label>
                        <textarea id="event_description" name="event_description" rows="3" placeholder="Jelaskan konsep acara, pengisi acara, atau detail penting lainnya..."
                            class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800">{{ old('event_description') }}</textarea>
                    </div>
                </div>

                <!-- Panel Pilih Event Existing -->
                <div id="panel-existing-event" class="space-y-2 rounded-xl border border-zinc-200 bg-zinc-50/50 p-4 dark:border-zinc-800 dark:bg-zinc-950/40 {{ $regType !== 'existing_event' ? 'hidden' : '' }}">
                    <label for="event_id" class="block text-sm font-medium text-zinc-700 dark:text-zinc-200">Pilih Event Tujuan</label>
                    <select id="event_id" name="event_id" class="min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                        <option value="">-- Pilih Event --</option>
                        @foreach ($events as $ev)
                            <option value="{{ $ev->id }}" @selected(old('event_id') == $ev->id)>
                                {{ $ev->name }}{{ $ev->city ? ' — '.$ev->city : '' }}{{ $ev->starts_at ? ' ('.$ev->starts_at->format('d M Y').')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </section>

            <!-- Bagian 3: Akun Penanggung Jawab -->
            <section class="space-y-4">
                <h2 class="border-b border-zinc-200 pb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800">
                    3. Akun Penanggung Jawab (PIC)
                </h2>
                @auth
                    <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 text-sm dark:border-zinc-700 dark:bg-zinc-800/50">
                        Mendaftar menggunakan akun aktif: <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->email }})
                    </div>
                @else
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input name="pic_name" label="Nama Lengkap Penanggung Jawab" value="{{ old('pic_name') }}" required />
                        <x-input name="pic_email" label="Email Login EO" type="email" value="{{ old('pic_email') }}" required />
                        <x-input name="password" label="Kata Sandi (min. 8 karakter)" type="password" required />
                        <x-input name="password_confirmation" label="Konfirmasi Kata Sandi" type="password" required />
                    </div>
                @endauth
            </section>

            <!-- Bagian 4: Rekening Bank (Opsional) -->
            <section class="space-y-4">
                <h2 class="border-b border-zinc-200 pb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500 dark:border-zinc-800">
                    4. Rekening Bank Pencairan (Opsional)
                </h2>
                <div class="grid gap-4 sm:grid-cols-3">
                    <x-input name="bank_code" label="Bank (mis. BCA, BRI)" value="{{ old('bank_code') }}" />
                    <x-input name="account_holder" label="Nama Pemilik Rekening" value="{{ old('account_holder') }}" />
                    <x-input name="account_number" label="Nomor Rekening" inputmode="numeric" value="{{ old('account_number') }}" />
                </div>
            </section>

            <div class="flex items-center justify-end gap-3 border-t border-zinc-200 pt-6 dark:border-zinc-800">
                <a href="{{ route('home') }}"><x-button variant="secondary">Batal</x-button></a>
                <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-xl bg-red-600 px-6 text-sm font-semibold text-white shadow transition hover:bg-red-700">
                    Kirim Pendaftaran EO →
                </button>
            </div>
        </form>
    </main>

    <script>
        function toggleEventMode(mode) {
            const newPanel = document.getElementById('panel-new-event');
            const existPanel = document.getElementById('panel-existing-event');
            if (mode === 'new_event') {
                newPanel.classList.remove('hidden');
                existPanel.classList.add('hidden');
            } else {
                newPanel.classList.add('hidden');
                existPanel.classList.remove('hidden');
            }
        }
    </script>
</body>
</html>

