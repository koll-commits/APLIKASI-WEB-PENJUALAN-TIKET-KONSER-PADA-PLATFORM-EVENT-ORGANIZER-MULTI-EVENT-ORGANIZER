<?php

use App\Models\Event;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

new class extends Component
{
    public string $eventSlug = '';

    #[Url]
    public string $search = '';

    #[Url]
    public ?int $tenantId = null;

    #[Url]
    public ?string $category = null;

    public function mount(string $eventSlug): void
    {
        $this->eventSlug = $eventSlug;
    }

    public function filterCategory(?string $name): void
    {
        $this->category = $name;
    }

    #[Computed]
    public function event(): ?Event
    {
        return Event::query()
            ->where('slug', $this->eventSlug)
            ->whereIn('status', ['active', 'published'])
            ->first();
    }

    #[Computed]
    public function groups(): \Illuminate\Support\Collection
    {
        $event = $this->event();
        return $event
            ? app(PublicCatalogQuery::class)->browseAll($event, $this->search, $this->tenantId, $this->category)->groupBy('tenant_id')
            : collect();
    }

    #[Computed]
    public function tenants(): \Illuminate\Support\Collection
    {
        $event = $this->event();
        return $event ? app(PublicCatalogQuery::class)->activeTenants($event) : collect();
    }

    #[Computed]
    public function categories(): \Illuminate\Support\Collection
    {
        $event = $this->event();
        return $event ? app(PublicCatalogQuery::class)->categoryNames($event) : collect();
    }

    public function add(int $catalogId): void
    {
        $this->dispatch('cart-add', catalogId: $catalogId);
    }
};
?>

<div class="space-y-4" wire:poll.5s>
    @if (! $this->event)
        <x-empty-state title="Event tidak ditemukan" description="Pilih event yang valid untuk melihat katalog." />
    @else
        <div class="flex flex-col gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari tiket…"
                class="min-h-11 rounded-lg border border-zinc-300 bg-white px-3 text-sm text-zinc-900 placeholder-zinc-400 focus:border-[#2557D6] focus:outline-none" />

            @if ($this->tenants->count() > 1)
                <select wire:model.live="tenantId" aria-label="Saring penyelenggara"
                    class="min-h-11 rounded-lg border border-zinc-300 bg-white px-3 text-sm text-zinc-900 focus:border-[#2557D6] focus:outline-none">
                    <option value="">Semua Penyelenggara</option>
                    @foreach ($this->tenants as $tenant)
                        <option value="{{ $tenant->id }}" wire:key="tenant-{{ $tenant->id }}">{{ $tenant->display_name }}</option>
                    @endforeach
                </select>
            @endif

            <div class="flex gap-2 overflow-x-auto pb-1">
                <button type="button" wire:click="filterCategory(null)"
                    @class(['min-h-9 shrink-0 rounded-full border px-3 text-sm font-medium transition', 'border-[#2557D6] bg-[#2557D6] text-white' => ! $category, 'border-zinc-300 bg-white text-zinc-800 hover:border-[#2557D6]' => $category])>
                    Semua
                </button>
                @foreach ($this->categories as $name)
                    <button type="button" wire:key="chip-{{ $name }}" wire:click="filterCategory(@js($name))"
                        @class(['min-h-9 shrink-0 rounded-full border px-3 text-sm font-medium transition', 'border-[#2557D6] bg-[#2557D6] text-white' => $category === $name, 'border-zinc-300 bg-white text-zinc-800 hover:border-[#2557D6]' => $category !== $name])>
                        {{ $name }}
                    </button>
                @endforeach
            </div>
        </div>

        @forelse ($this->groups as $items)
            @php($tenant = $items->first()->tenant)
            <section wire:key="group-{{ $tenant->id }}" class="mt-4">
                <div class="flex items-baseline justify-between border-b-2 border-[#16388A] pb-1">
                    <h2 class="text-sm font-extrabold uppercase tracking-wide text-[#16388A]">{{ $tenant->display_name }}</h2>
                </div>
                <ul class="divide-y divide-zinc-200">
                    @foreach ($items as $item)
                        @php($sellable = $item->is_available && $item->stock_qty > 0)
                        <li wire:key="catalog-{{ $item->id }}" @class(['flex items-center justify-between gap-3 py-3', 'opacity-50' => ! $sellable])>
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-zinc-900">{{ $item->name }}</p>
                                <p class="text-xs text-zinc-500">{{ $item->category?->name }}</p>
                                <p class="text-sm font-semibold text-[#16388A]">Rp {{ number_format($item->base_price, 0, ',', '.') }}</p>
                            </div>
                            <div class="shrink-0">
                                @if ($sellable)
                                    @auth
                                        <button type="button" wire:click="add({{ $item->id }})" class="inline-flex min-h-10 items-center justify-center whitespace-nowrap rounded-lg bg-[#2557D6] px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-[#16388A]">
                                            + Tambah
                                        </button>
                                    @else
                                        <a href="{{ route('login') }}" class="inline-flex min-h-10 items-center justify-center whitespace-nowrap rounded-lg border border-[#2557D6] bg-white px-3 py-2 text-xs font-semibold text-[#2557D6] transition hover:bg-[#2557D6]/10">
                                            Login untuk Beli
                                        </a>
                                    @endauth
                                @else
                                    <span class="inline-flex rounded border border-zinc-300 px-2.5 py-1 text-xs font-bold text-zinc-600">HABIS</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <x-empty-state title="Belum ada tiket" description="Tiket untuk event ini belum tersedia, atau tidak ada yang cocok dengan pencarianmu." />
        @endforelse
    @endif
</div>