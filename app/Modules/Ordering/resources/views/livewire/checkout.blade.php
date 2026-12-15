<?php

use App\Models\CustomerSession;
use App\Models\Tenant;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Data\CheckoutDetails;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Exceptions\PreOrderException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\PreOrderScheduler;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * UC-05 Checkout Tiket (+ extend UC-06 Jadwalkan Penukaran / Pre-Order) untuk StageTIx.
 */
new class extends Component
{
    public string $eventSlug = '';

    public string $serviceMode = CheckoutDetails::DINE_IN;

    public string $customerName = '';

    public string $whatsapp = '';

    public string $pickupDate = '';

    /** Waktu slot ISO-8601; divalidasi ulang di server dalam transaksi. */
    public string $pickupSlot = '';

    public bool $showAllSlots = false;

    /** @var list<string> */
    public array $alternatives = [];

    /** Idempotency stabil per muat halaman: klik ganda tidak membuat order dobel. */
    public string $idempotencyKey = '';

    public function mount(string $eventSlug): void
    {
        $this->eventSlug = $eventSlug;
        $this->idempotencyKey = (string) Str::uuid();

        if ($this->cart === null || ! $this->cart->isOrderable()) {
            $this->redirectRoute('customer.home', ['event' => $eventSlug], navigate: true);
        }
    }

    private function session(): ?CustomerSession
    {
        return app(ResolveCustomerSession::class)->current(request());
    }

    #[Computed]
    public function cart(): ?CartView
    {
        $session = $this->session();

        return $session ? app(CartService::class)->view($session) : null;
    }

    #[Computed]
    public function seatLabel(): ?string
    {
        return $this->session()?->eventSeat?->label;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Tenant> */
    #[Computed]
    public function tenants(): \Illuminate\Database\Eloquent\Collection
    {
        $ids = collect($this->cart?->lines ?? [])->pluck('tenantId')->unique()->values()->all();

        return Tenant::query()->whereIn('id', $ids)
            ->with(['operatingHours' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->orderBy('display_name')->get();
    }

    #[Computed]
    public function preOrderAvailable(): bool
    {
        return $this->tenants->isNotEmpty() && $this->tenants->every(fn (Tenant $tenant): bool => $tenant->pre_order_enabled);
    }

    /** @return list<array{date: string, label: string}> */
    #[Computed]
    public function days(): array
    {
        return $this->preOrderAvailable ? app(PreOrderScheduler::class)->days($this->tenants) : [];
    }

    /** @return list<array{time: CarbonImmutable, label: string, state: string}> */
    #[Computed]
    public function pickupSlots(): array
    {
        if ($this->pickupDate === '' || ! $this->preOrderAvailable) {
            return [];
        }

        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');
        $slots = app(PreOrderScheduler::class)->slots($this->tenants, CarbonImmutable::parse($this->pickupDate, $tz));

        $past = array_keys(array_filter($slots, fn (array $slot): bool => $slot['state'] === 'past'));
        $slots = array_values(array_filter($slots, fn (array $slot, int $index): bool => $slot['state'] !== 'past' || $index >= (end($past) ?: 0) - 1, ARRAY_FILTER_USE_BOTH));

        return $this->showAllSlots ? $slots : array_slice($slots, 0, 12);
    }

    #[Computed]
    public function releaseLabel(): ?string
    {
        $slot = $this->selectedSlot();
        if ($slot === null) {
            return null;
        }

        $prep = (int) collect($this->cart?->lines ?? [])->max('prepMinutes');
        $tz = (string) config('app.display_timezone', 'Asia/Jakarta');

        return app(PreOrderScheduler::class)->releaseAt($slot, $prep)->setTimezone($tz)->format('H.i');
    }

    public function chooseMode(string $mode): void
    {
        if ($mode === CheckoutDetails::PICKUP && ! $this->preOrderAvailable) {
            return;
        }

        $this->serviceMode = $mode === CheckoutDetails::PICKUP ? CheckoutDetails::PICKUP : CheckoutDetails::DINE_IN;
        if ($this->serviceMode === CheckoutDetails::PICKUP && $this->pickupDate === '') {
            $this->pickupDate = $this->days[0]['date'] ?? '';
        }
    }

    public function chooseDay(string $date): void
    {
        $this->pickupDate = $date;
        $this->pickupSlot = '';
        $this->alternatives = [];
        $this->showAllSlots = false;
    }

    public function showAll(): void
    {
        $this->showAllSlots = true;
    }

    public function chooseSlot(string $iso): void
    {
        $this->pickupSlot = $iso;
        $this->alternatives = [];
        $this->resetErrorBag('pickupSlot');
    }

    private function selectedSlot(): ?CarbonImmutable
    {
        if ($this->pickupSlot === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($this->pickupSlot);
        } catch (\Throwable) {
            return null;
        }
    }

    public function confirm()
    {
        $session = $this->session();
        if ($session === null) {
            return $this->redirectRoute('customer.home', ['event' => $this->eventSlug], navigate: true);
        }

        $this->validate([
            'serviceMode' => ['required', 'in:dine_in,pickup'],
            'customerName' => ['required', 'string', 'max:60'],
            'whatsapp' => ['required', 'string', 'regex:/^(\+?62|0)8[\d\s\-]{7,14}$/'],
            'pickupSlot' => ['required_if:serviceMode,pickup', 'nullable', 'date'],
        ], [
            'whatsapp.regex' => 'Nomor WhatsApp tidak valid (contoh: 0812-3456-7890).',
            'pickupSlot.required_if' => 'Pilih waktu penukaran/pengambilan tiket.',
        ], ['customerName' => 'nama', 'whatsapp' => 'nomor WhatsApp', 'pickupSlot' => 'waktu ambil']);

        $details = new CheckoutDetails($this->serviceMode, trim(strip_tags($this->customerName)), CheckoutDetails::normalizeWhatsapp($this->whatsapp));
        $scheduledAt = $details->isPickup() ? $this->selectedSlot() : null;

        try {
            $result = app(CheckoutService::class)->checkout($session, $this->idempotencyKey, $scheduledAt, $details);
        } catch (PreOrderException $e) {
            $this->alternatives = array_map(fn (CarbonImmutable $slot): string => $slot->toIso8601String(), $e->alternatives);
            $this->addError('pickupSlot', $e->getMessage());
            unset($this->pickupSlots);

            return null;
        } catch (CheckoutException $e) {
            session()->flash('checkout_error', $e->getMessage());

            return $this->redirectRoute('customer.home', ['event' => $this->eventSlug], navigate: false);
        }

        if ($result->trackingToken !== null) {
            Cookie::queue(cookie(
                name: 'order_tracking',
                value: $result->trackingToken,
                minutes: 240,
                path: '/',
                domain: null,
                secure: request()->isSecure() || app()->isProduction(),
                httpOnly: true,
                raw: false,
                sameSite: 'lax',
            ));
        }

        return $this->redirectRoute('customer.order.show', ['event' => $this->eventSlug], navigate: false);
    }
};
?>

@php($rupiah = fn (int $n) => 'Rp'.number_format($n, 0, ',', '.'))
@php($tz = (string) config('app.display_timezone', 'Asia/Jakarta'))
<div aria-label="Checkout" class="rounded-2xl border border-zinc-200/80 bg-white text-zinc-900 shadow-xs">
    <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-zinc-200 p-4 sm:p-6">
        <h2 class="text-xl font-extrabold text-zinc-900 sm:text-2xl">{{ $serviceMode === 'pickup' ? 'Penukaran Terjadwal' : 'Checkout Tiket' }}</h2>
        @if ($serviceMode === 'pickup')
            <span class="rounded-full bg-[#2557D6]/10 px-3 py-1 text-xs font-bold uppercase text-[#16388A]">Pre-Order</span>
        @elseif ($this->cart)
            <span class="text-sm font-semibold text-zinc-500">{{ $this->cart->totalQuantity }} tiket · {{ count($this->cart->tenantGroups()) }} EO</span>
        @endif
    </div>

    @if ($this->cart && ! $this->cart->isEmpty())
        <div class="space-y-6 p-4 sm:p-6">
            <section>
                <h3 class="mb-2.5 text-xs font-extrabold uppercase tracking-widest text-zinc-500">Mode Pengambilan</h3>
                <div class="grid grid-cols-1 divide-y divide-zinc-200 overflow-hidden rounded-xl border border-zinc-300 sm:grid-cols-2 sm:divide-x sm:divide-y-0" role="radiogroup">
                    <button type="button" wire:click="chooseMode('dine_in')" role="radio" aria-checked="{{ $serviceMode === 'dine_in' ? 'true' : 'false' }}" data-test="mode-dine-in"
                        @class(['p-3.5 text-left transition', 'bg-[#16388A] text-white' => $serviceMode === 'dine_in', 'bg-white text-zinc-900 hover:bg-zinc-50' => $serviceMode !== 'dine_in'])>
                        <span class="block font-bold">Langsung / E-Ticket</span>
                        <span class="block text-xs opacity-80">{{ $this->seatLabel ? 'Zona: '.$this->seatLabel : 'Tiket aktif segera' }}</span>
                    </button>
                    <button type="button" wire:click="chooseMode('pickup')" role="radio" aria-checked="{{ $serviceMode === 'pickup' ? 'true' : 'false' }}" data-test="mode-pickup"
                        @disabled(! $this->preOrderAvailable)
                        @class(['p-3.5 text-left transition disabled:cursor-not-allowed disabled:opacity-50', 'bg-[#16388A] text-white' => $serviceMode === 'pickup', 'bg-white text-zinc-900 hover:bg-zinc-50' => $serviceMode !== 'pickup'])>
                        <span class="block font-bold">Penukaran Terjadwal</span>
                        <span class="block text-xs opacity-80">{{ $this->preOrderAvailable ? 'Jadwalkan waktu ambil' : 'Belum didukung semua EO' }}</span>
                    </button>
                </div>
            </section>

            @if ($serviceMode === 'pickup')
                <section data-test="pre-order">
                    <h3 class="mb-2 text-xs font-extrabold uppercase tracking-widest text-zinc-500">Hari Pengambilan / Penukaran</h3>
                    <div class="flex flex-wrap gap-2">
                        @forelse ($this->days as $day)
                            <button type="button" wire:key="day-{{ $day['date'] }}" wire:click="chooseDay('{{ $day['date'] }}')"
                                @class(['rounded-xl border px-3.5 py-2 text-sm font-bold transition', 'border-[#16388A] bg-[#16388A] text-white' => $pickupDate === $day['date'], 'border-zinc-300 bg-white text-zinc-900 hover:border-[#2557D6]' => $pickupDate !== $day['date']])>{{ $day['label'] }}</button>
                        @empty
                            <p class="text-sm text-zinc-500">Belum ada slot penukaran yang tersedia.</p>
                        @endforelse
                    </div>

                    <div class="mb-2 mt-4 flex flex-wrap items-baseline justify-between gap-2">
                        <h3 class="text-xs font-extrabold uppercase tracking-widest text-zinc-500">Slot Waktu Ambil</h3>
                        <span class="text-xs text-zinc-500">min. 15 mnt dari sekarang</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4" data-test="slots">
                        @foreach ($this->pickupSlots as $slot)
                            @php($iso = $slot['time']->toIso8601String())
                            <button type="button" wire:key="slot-{{ $iso }}" wire:click="chooseSlot('{{ $iso }}')" @disabled($slot['state'] !== 'available')
                                @class([
                                    'min-h-11 rounded-xl border text-sm font-bold transition',
                                    'border-zinc-200 bg-zinc-50 text-zinc-400 line-through' => $slot['state'] === 'past',
                                    'border-zinc-200 bg-zinc-50 text-zinc-400' => $slot['state'] === 'full',
                                    'border-[#2557D6] bg-[#2557D6] text-white' => $slot['state'] === 'available' && $pickupSlot === $iso,
                                    'border-zinc-300 bg-white text-zinc-900 hover:border-[#2557D6]' => $slot['state'] === 'available' && $pickupSlot !== $iso,
                                ])>
                                {{ $slot['label'] }}
                                @if ($slot['state'] === 'full')<span class="block text-[10px] tracking-widest no-underline">PENUH</span>@endif
                            </button>
                        @endforeach
                    </div>
                    @if (! $showAllSlots && count($this->pickupSlots) === 12)
                        <button type="button" wire:click="showAll" class="mt-2 text-sm underline">Tampilkan semua slot</button>
                    @endif

                    @if ($this->releaseLabel)
                        <div class="mt-4 rounded-xl border border-zinc-200 bg-[#F4F7FE] p-3 text-sm text-zinc-900" data-test="release-info">
                            <div class="flex justify-between"><span>Waktu ambil dipilih</span><span class="font-bold">{{ \Carbon\CarbonImmutable::parse($pickupSlot)->setTimezone($tz)->format('H.i') }} WIB</span></div>
                            <div class="flex justify-between"><span>Disiapkan otomatis</span><span class="font-bold">± {{ $this->releaseLabel }}</span></div>
                            <p class="mt-1 text-xs text-zinc-500">Pesanan ditahan berstatus "terjadwal" setelah dibayar, lalu dilepas ke antrean loket sesuai jadwal.</p>
                        </div>
                    @endif

                    @error('pickupSlot')
                        <div class="mt-3 rounded-lg border-l-4 border-red-600 bg-red-50 p-3 text-sm text-red-800" role="alert" data-test="slot-error">
                            <span class="font-bold">{{ $message }}</span>
                            @if ($alternatives !== [])
                                — slot terdekat yang tersedia:
                                @foreach ($alternatives as $alternative)
                                    <button type="button" wire:click="chooseSlot('{{ $alternative }}')" class="font-bold underline">{{ \Carbon\CarbonImmutable::parse($alternative)->setTimezone($tz)->format('H.i') }}</button>@if (! $loop->last) / @endif
                                @endforeach
                            @endif
                        </div>
                    @enderror
                </section>
            @endif

            <section>
                <h3 class="mb-2.5 text-xs font-extrabold uppercase tracking-widest text-zinc-500">Identitas Pembeli</h3>
                <label for="customerName" class="text-sm font-semibold text-zinc-700">Nama Lengkap</label>
                <input id="customerName" type="text" wire:model="customerName" maxlength="60" autocomplete="name"
                    class="mt-1 block min-h-11 w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2 text-sm font-semibold text-zinc-900 placeholder-zinc-400 focus:border-[#2557D6] focus:outline-none" />
                @error('customerName')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror

                <label for="whatsapp" class="mt-3 block text-sm font-semibold text-zinc-700">Nomor WhatsApp <span class="font-normal text-zinc-500">(untuk notifikasi e-ticket)</span></label>
                <input id="whatsapp" type="tel" wire:model="whatsapp" inputmode="tel" autocomplete="tel" placeholder="0812-3456-7890"
                    class="mt-1 block min-h-11 w-full rounded-xl border border-zinc-300 bg-white px-3.5 py-2 text-sm font-semibold text-zinc-900 placeholder-zinc-400 focus:border-[#2557D6] focus:outline-none" />
                @error('whatsapp')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </section>

            <section>
                <h3 class="mb-2.5 text-xs font-extrabold uppercase tracking-widest text-zinc-500">Ringkasan</h3>
                <dl class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 bg-[#F4F7FE]/60 text-sm text-zinc-900" data-test="checkout-summary">
                    @foreach ($this->cart->tenantGroups() as $group)
                        <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-zinc-600">{{ $group['tenant_name'] }} · {{ collect($group['lines'])->sum('quantity') }} tiket</dt><dd class="shrink-0 font-semibold text-zinc-900">{{ $rupiah($group['subtotal']) }}</dd></div>
                    @endforeach
                    <div class="flex justify-between gap-3 px-4 py-2.5"><dt class="text-zinc-600">Pajak + layanan</dt><dd class="shrink-0 font-semibold text-zinc-900">{{ $rupiah($this->cart->taxAmount + $this->cart->serviceFeeAmount) }}</dd></div>
                    <div class="flex justify-between gap-3 border-t border-zinc-200 px-4 py-3 text-base font-extrabold text-zinc-900"><dt>Total</dt><dd class="text-[#16388A]">{{ $rupiah($this->cart->grandTotal()) }}</dd></div>
                </dl>
                <p class="mt-2 text-xs text-zinc-500">Sistem memvalidasi ulang kuota tiket &amp; harga saat konfirmasi. Pesanan dibuat atomik — tidak ada pesanan parsial.</p>
            </section>
        </div>

        <div class="border-t border-zinc-200 p-4 sm:p-6">
            <button type="button" wire:click="confirm" wire:loading.attr="disabled" data-test="confirm-checkout"
                class="min-h-12 w-full rounded-xl bg-[#2557D6] font-bold text-white transition hover:bg-[#16388A] disabled:opacity-60">
                {{ $serviceMode === 'pickup' ? 'Konfirmasi jadwal & lanjut bayar →' : 'Buat pesanan & bayar via QRIS →' }}
            </button>
            <a href="{{ route('customer.home', ['event' => $eventSlug]) }}#keranjang" class="mt-3 block text-center text-sm font-medium text-[#2557D6] hover:underline">← Kembali ke keranjang</a>
        </div>
    @endif
</div>

