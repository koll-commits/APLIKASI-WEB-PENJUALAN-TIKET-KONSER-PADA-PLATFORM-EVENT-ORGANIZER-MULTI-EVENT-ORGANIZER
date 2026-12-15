@php $c = $concert ?? null; @endphp
@if ($errors->any())
    <div class="mb-4 rounded-lg bg-red-100 px-4 py-2 text-sm text-red-800 dark:bg-red-900/40 dark:text-red-300">
        <ul class="list-disc ps-4">@foreach ($errors->all() as $err)<li>{{ $err }}</li>@endforeach</ul>
    </div>
@endif
<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="grid max-w-3xl gap-6 md:grid-cols-2">
    @csrf
    @if ($c) @method('PATCH') @endif
    <fieldset class="space-y-4">
        <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500">Informasi event</legend>
        <x-input name="name" label="Nama event / konser" value="{{ old('name', $c?->name) }}" required />
        <div class="flex flex-col gap-1">
            <label for="category" class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Kategori event</label>
            <select id="category" name="category" required class="min-h-11 rounded-lg border border-zinc-300 bg-white px-3 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                <option value="">Pilih kategori</option>
                @foreach (\App\Models\Event::CATEGORIES as $key => $meta)
                    <option value="{{ $key }}" @selected(old('category', $c?->category) === $key)>{{ $meta['label'] }}</option>
                @endforeach
            </select>
            <p class="text-xs text-zinc-500">Pilihan ditetapkan Admin. Dipakai untuk menyaring event di Kelola Katalog.</p>
        </div>
        <x-input name="venue" label="Lokasi / venue" value="{{ old('venue', $c?->venue) }}" required />
        <x-input name="city" label="Kota" value="{{ old('city', $c?->city) }}" required />
        <div class="flex flex-col gap-1">
            <label for="description" class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Deskripsi</label>
            <textarea id="description" name="description" rows="5"
                class="rounded-lg border border-zinc-300 bg-white px-3 py-2 text-sm dark:border-zinc-600 dark:bg-zinc-800">{{ old('description', $c?->description) }}</textarea>
        </div>
    </fieldset>
    <fieldset class="space-y-4">
        <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500">Jadwal &amp; status</legend>
        <x-input name="starts_at" label="Waktu mulai" type="datetime-local" value="{{ old('starts_at', $c?->starts_at?->format('Y-m-d\TH:i')) }}" required />
        <x-input name="ends_at" label="Waktu selesai (opsional)" type="datetime-local" value="{{ old('ends_at', $c?->ends_at?->format('Y-m-d\TH:i')) }}" />
        <div class="flex flex-col gap-1">
            <label for="status" class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Status</label>
            <select id="status" name="status" class="min-h-11 rounded-lg border border-zinc-300 bg-white px-3 text-sm dark:border-zinc-600 dark:bg-zinc-800">
                @foreach (\App\Models\Event::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(old('status', $c?->status ?? 'draft') === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <p class="text-xs text-zinc-500">Draf tidak tampil ke pembeli. Terbit tampil di katalog event.</p>
        </div>
    </fieldset>
    <fieldset class="space-y-3 md:col-span-2">
        <legend class="mb-2 text-sm font-semibold uppercase tracking-wide text-zinc-500">Poster event</legend>
        @if ($c?->posterUrl())
            <img src="{{ $c->posterUrl() }}" alt="Poster {{ $c->name }}" class="h-40 w-auto rounded-lg border border-zinc-200 object-cover dark:border-zinc-700">
            <label class="flex items-center gap-2 text-sm text-zinc-600 dark:text-zinc-300">
                <input type="checkbox" name="remove_poster" value="1" class="rounded border-zinc-300">
                Hapus poster saat ini
            </label>
        @endif
        <div class="flex flex-col gap-1">
            <input id="poster" name="poster" type="file" accept="image/jpeg,image/png,image/webp"
                class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-4 file:py-2 file:text-sm file:font-medium hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-800">
            <p class="text-xs text-zinc-500">Opsional. JPG, PNG, atau WebP, maksimal 10 MB. Rasio 16:9 atau 4:3 paling pas.</p>
        </div>
    </fieldset>
    <div class="flex gap-2 md:col-span-2">
        <x-button type="submit">Simpan</x-button>
        <a href="{{ route('tenant.concerts.index', ['tenant' => $tenant->slug]) }}"><x-button variant="secondary">Batal</x-button></a>
    </div>
</form>
