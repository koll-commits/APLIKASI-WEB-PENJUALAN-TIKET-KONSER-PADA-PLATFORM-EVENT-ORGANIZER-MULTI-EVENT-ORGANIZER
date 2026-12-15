<?php

use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\UserTenantRole;
use App\Modules\Catalog\Services\CatalogStockService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component
{
    /** Dikunci: browser tidak boleh mengganti tenant lewat request Livewire. */
    #[Locked]
    public int $tenantId = 0;
    public string $name = '';
    public ?int $eventId = null;
    public string $ticketCategory = '';
    public int $basePrice = 0;
    public int $prepMinutes = 10;
    public int $stockQty = 0;
    public string $search = '';
    /** Kategori event (bawaan Admin) yang sedang dipilih: menyaring event di form dan daftar. */
    public ?string $eventCategory = null;
    public ?int $filterEvent = null;
    public string $filterTicketCategory = '';

    public function mount(int $tenantId): void
    {
        $this->tenantId = $tenantId;
    }

    public function booted(): void
    {
        $user = Auth::user();
        $isMember = $user !== null && UserTenantRole::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $this->tenantId)
            ->exists();
        abort_unless($isMember, 403);
        app(TenantContext::class)->set(Tenant::query()->findOrFail($this->tenantId));
    }

    /** Semua event milik tenant ini yang belum dibatalkan. */
    #[Computed]
    public function allEvents(): Collection
    {
        return Event::query()
            ->where('tenant_id', $this->tenantId)
            ->where('status', '!=', 'cancelled')
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'status']);
    }

    /** Event yang ditawarkan di dropdown: mengikuti kategori event yang dipilih. */
    #[Computed]
    public function events(): \Illuminate\Support\Collection
    {
        return $this->allEvents
            ->when($this->eventCategory, fn ($c) => $c->where('category', $this->eventCategory))
            ->values();
    }

    #[Computed]
    public function tenantSlug(): ?string
    {
        return Tenant::query()->whereKey($this->tenantId)->value('slug');
    }

    #[Computed]
    public function catalogs(): Collection
    {
        return Catalog::query()->with(['category:id,name', 'event:id,name,category'])
            ->when($this->search !== '', fn ($q) => $q->where('name', 'like', '%'.$this->search.'%'))
            ->when($this->filterEvent !== null, fn ($q) => $q->where('event_id', $this->filterEvent))
            ->when($this->eventCategory, fn ($q) => $q->whereHas('event', fn ($e) => $e->where('category', $this->eventCategory)))
            ->when(isset(Catalog::TICKET_CATEGORIES[$this->filterTicketCategory]),
                fn ($q) => $q->whereHas('category', fn ($c) => $c->where('name', Catalog::TICKET_CATEGORIES[$this->filterTicketCategory])))
            ->orderBy('name')->get();
    }

    public function updatedEventCategory(?string $value): void
    {
        $this->selectEventCategory($value);
    }

    public function selectEventCategory(?string $key): void
    {
        $this->eventCategory = ($key !== null && isset(Event::CATEGORIES[$key])) ? $key : null;

        // Event yang sudah terpilih harus tetap sesuai kategori; kalau tidak, kosongkan.
        unset($this->events);
        if ($this->eventId !== null && ! $this->events->contains('id', $this->eventId)) {
            $this->eventId = null;
        }
        if ($this->filterEvent !== null && ! $this->events->contains('id', $this->filterEvent)) {
            $this->filterEvent = null;
        }
        unset($this->catalogs);
    }

    public function createCatalog(): void
    {
        $data = $this->validate([
            'eventId' => ['required', 'integer', Rule::exists('events', 'id')->where(
                fn ($q) => $q->where('tenant_id', $this->tenantId)->where('status', '!=', 'cancelled')
            )],
            'ticketCategory' => ['required', Rule::in(array_keys(Catalog::TICKET_CATEGORIES))],
            'name' => ['required', 'string', 'max:120'],
            'basePrice' => ['required', 'integer', 'min:0'],
            'prepMinutes' => ['required', 'integer', 'min:0', 'max:240'],
            'stockQty' => ['required', 'integer', 'min:0'],
        ], [
            'eventId.required' => 'Pilih event tujuan dulu.',
            'eventId.exists' => 'Event tidak ditemukan di akun ini.',
            'ticketCategory.required' => 'Pilih kategori tiket dulu.',
            'ticketCategory.in' => 'Kategori tiket tidak valid.',
            'name.required' => 'Isi nama item dulu.',
        ]);

        // Event harus milik tenant ini (sudah divalidasi); ambil ulang tanpa menebak dari input lain.
        $event = Event::query()->where('tenant_id', $this->tenantId)->findOrFail($data['eventId']);
        // Kategori tiket bawaan dibuat per tenant saat pertama dipakai.
        $category = CatalogCategory::query()->firstOrCreate(['name' => Catalog::TICKET_CATEGORIES[$data['ticketCategory']]]);

        $catalog = new Catalog;
        $catalog->forceFill([
            'category_id' => $category->id,
            'event_id' => $event->id,
            'name' => $data['name'],
            'base_price' => $data['basePrice'],
            'prep_minutes' => $data['prepMinutes'],
            'stock_qty' => $data['stockQty'],
            'is_available' => true,
        ]);
        $catalog->save();

        $this->reset(['name', 'basePrice', 'prepMinutes', 'stockQty', 'eventId', 'ticketCategory']);
        unset($this->catalogs);
        session()->flash('status', "Item ditambahkan ke event {$event->name}.");
    }

    public function toggle(int $catalogId): void
    {
        $catalog = Catalog::query()->findOrFail($catalogId);
        app(CatalogStockService::class)->toggleAvailability($catalog);
        unset($this->catalogs);
    }

    public function deleteCatalog(int $catalogId): void
    {
        // Scope tenant membuat id milik EO lain tidak ditemukan (404); policy jadi lapisan kedua.
        $catalog = Catalog::query()->findOrFail($catalogId);
        Gate::authorize('delete', $catalog);

        app(CatalogStockService::class)->delete($catalog);
        unset($this->catalogs);
        session()->flash('status', "Item {$catalog->name} dihapus.");
    }

    public function restock(int $catalogId, int $delta): void
    {
        $catalog = Catalog::query()->findOrFail($catalogId);
        app(CatalogStockService::class)->adjust($catalog, $delta, 'restock', (string) Str::uuid(), 'manual restock');
        unset($this->catalogs);
    }
};
?>

@php
    $field = 'min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm dark:border-zinc-600 dark:bg-zinc-800';
@endphp
<div class="space-y-6">
    @if (session('status'))
        <div class="rounded-lg bg-green-100 px-4 py-2 text-sm text-green-800 dark:bg-green-900/40 dark:text-green-300">
            {{ session('status') }}
        </div>
    @endif

    {{-- Kategori event: opsi bawaan Admin, EO hanya memilih (tanpa tambah) --}}
    <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
        <h2 class="font-semibold text-lg">Kategori Event</h2>
        <div class="mt-2 flex flex-col gap-1">
            <label class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Kategori</label>
            <select wire:model.live="eventCategory" class="{{ $field }}">
                <option value="">Semua Kategori</option>
                @foreach (\App\Models\Event::CATEGORIES as $key => $meta)
                    <option value="{{ $key }}" wire:key="evcat-{{ $key }}">{{ $meta['label'] }} ({{ $this->allEvents->where('category', $key)->count() }} event)</option>
                @endforeach
            </select>
            <p class="text-sm text-zinc-500">Ditetapkan Admin. Pilih untuk menyaring event di form dan daftar item.</p>
        </div>
    </section>

    {{-- Form Tambah Item --}}
    <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-800">
        <h2 class="font-semibold text-lg">Tambah Item Katalog</h2>
        <div class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
            <div class="flex flex-col gap-1 sm:col-span-2">
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Event Tujuan</label>
                <select wire:model="eventId" class="{{ $field }}">
                    <option value="">{{ $this->events->isEmpty() ? 'Belum ada event' : 'Pilih Event' }}</option>
                    @foreach ($this->events as $event)
                        <option value="{{ $event->id }}" wire:key="ev-{{ $event->id }}">{{ $event->name }} ({{ \App\Models\Event::categoryLabel($event->category) }})</option>
                    @endforeach
                </select>
                @error('eventId') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                @if ($this->allEvents->isEmpty() && $this->tenantSlug)
                    <p class="text-sm text-zinc-500">
                        Kamu belum punya event. <a class="underline" href="{{ route('tenant.concerts.create', ['tenant' => $this->tenantSlug]) }}">Buat event dulu</a>.
                    </p>
                @else
                    <p class="text-sm text-zinc-500">Item hanya ditambahkan ke event yang dipilih.</p>
                @endif
            </div>
            <x-input name="name" label="Nama Item" wire:model="name" />
            <div class="flex flex-col gap-1">
                <label class="text-sm font-medium text-zinc-700 dark:text-zinc-200">Kategori Tiket</label>
                <select wire:model="ticketCategory" class="{{ $field }}">
                    <option value="">Pilih Kategori Tiket</option>
                    @foreach (\App\Models\Catalog::TICKET_CATEGORIES as $key => $label)
                        <option value="{{ $key }}" wire:key="tc-{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('ticketCategory') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
            <x-input name="basePrice" label="Harga (Rp)" type="number" wire:model="basePrice" />
            <x-input name="stockQty" label="Stok" type="number" wire:model="stockQty" />
        </div>
        @error('name') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
        <x-button type="button" wire:click="createCatalog" class="mt-4">Simpan Item</x-button>
    </section>

    {{-- Tabel Daftar Item & Stok --}}
    <section>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <h2 class="font-semibold text-lg">Daftar Item & Stok</h2>
            <div class="grid grid-cols-1 gap-2 sm:flex sm:flex-wrap">
                <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari item…"
                    class="min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm sm:w-auto dark:border-zinc-600 dark:bg-zinc-800" />
                <select wire:model.live="filterEvent" class="min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm sm:w-auto dark:border-zinc-600 dark:bg-zinc-800">
                    <option value="">Event: Semua</option>
                    @foreach ($this->events as $event)
                        <option value="{{ $event->id }}" wire:key="fev-{{ $event->id }}">{{ $event->name }}</option>
                    @endforeach
                </select>
                <select wire:model.live="filterTicketCategory" class="min-h-11 w-full rounded-lg border border-zinc-300 bg-white px-3 text-sm sm:w-auto dark:border-zinc-600 dark:bg-zinc-800">
                    <option value="">Tiket: Semua</option>
                    @foreach (\App\Models\Catalog::TICKET_CATEGORIES as $key => $label)
                        <option value="{{ $key }}" wire:key="ftc-{{ $key }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="mt-2 overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-800">
            <table class="w-full min-w-[48rem] text-left text-sm">
                <thead class="bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                    <tr>
                        <th class="px-4 py-2">Nama</th>
                        <th class="px-4 py-2">Event</th>
                        <th class="px-4 py-2">Kategori Tiket</th>
                        <th class="px-4 py-2">Harga</th>
                        <th class="px-4 py-2">Stok</th>
                        <th class="px-4 py-2">Status</th>
                        <th class="px-4 py-2 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->catalogs as $item)
                        <tr wire:key="catalog-{{ $item->id }}" class="border-t border-zinc-200 dark:border-zinc-800">
                            <td class="px-4 py-3 font-medium">{{ $item->name }}</td>
                            <td class="px-4 py-3">
                                @if ($item->event)
                                    {{ $item->event->name }}
                                    <span class="block text-xs text-zinc-500">{{ \App\Models\Event::categoryLabel($item->event->category) }}</span>
                                @else
                                    <span class="text-zinc-500">Belum dipilih</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $item->category?->name }}</td>
                            <td class="px-4 py-3">Rp {{ number_format($item->base_price, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 {{ $item->stock_qty <= 5 ? 'font-semibold text-amber-600' : '' }}">{{ $item->stock_qty }}</td>
                            <td class="px-4 py-3">
                                <x-status-badge :status="$item->is_available ? 'active' : 'suspended'">
                                    {{ $item->is_available ? 'Tersedia' : 'Habis' }}
                                </x-status-badge>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">
                                <button type="button" wire:click="toggle({{ $item->id }})" class="me-2 text-sm underline">
                                    {{ $item->is_available ? 'Tandai Habis' : 'Aktifkan' }}
                                </button>
                                <button type="button" wire:click="restock({{ $item->id }}, 10)" class="me-2 text-sm underline">+10 Stok</button>
                                <button type="button" wire:click="deleteCatalog({{ $item->id }})"
                                    wire:confirm="Hapus item {{ $item->name }}? Pesanan yang sudah ada tetap tersimpan, tetapi item ini tidak bisa dipesan lagi."
                                    class="text-sm text-red-600 underline">Hapus</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-3" colspan="7"><x-empty-state title="Belum ada item katalog" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
