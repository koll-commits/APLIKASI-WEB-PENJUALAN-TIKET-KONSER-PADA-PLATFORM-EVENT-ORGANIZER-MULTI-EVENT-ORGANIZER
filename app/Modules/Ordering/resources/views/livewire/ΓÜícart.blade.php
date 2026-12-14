<?php

use App\Models\CustomerSession;
use App\Modules\Ordering\Data\CartView;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public string $eventSlug = '';

    /** Idempotency stabil per muat komponen: klik ganda tidak membuat order dobel. */
    public string $idempotencyKey = '';

    public function mount(string $eventSlug): void
    {
        $this->eventSlug = $eventSlug;
        $this->idempotencyKey = (string) Str::uuid();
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

    #[On('cart-add')]
    public function add(int $catalogId): void
    {
        $session = $this->session();
        if ($session === null) {
            $this->addError('cart', 'Sesi kamu berakhir. Muat ulang halaman lalu coba lagi.');
            return;
        }

        if (app(CartService::class)->modifierGroupsFor($session, $catalogId)->isNotEmpty()) {
            $this->dispatch('customize-item', catalogId: $catalogId);
            return;
        }

        try {
            app(CartService::class)->add($session, $catalogId, 1);
            $this->resetErrorBag('cart');
            unset($this->cart);
        } catch (CartException $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    #[On('cart-updated')]
    public function refreshCart(): void
    {
        $this->resetErrorBag('cart');
        unset($this->cart);
    }

    #[Computed]
    public function seatLabel(): ?string
    {
        return $this->session()?->eventSeat?->label;
    }

    public function increment(string $lineKey): void { $this->changeBy($lineKey, 1); }
    public function decrement(string $lineKey): void { $this->changeBy($lineKey, -1); }

    private function changeBy(string $lineKey, int $delta): void
    {
        $session = $this->session();
        if ($session === null) {
            return;
        }

        $view = app(CartService::class)->view($session);
        foreach ($view->lines as $line) {
            if ($line->lineKey === $lineKey) {
                app(CartService::class)->setQuantity($session, $lineKey, $line->quantity + $delta);
                break;
            }
        }
        unset($this->cart);
    }

    public function remove(string $lineKey): void
    {
        $session = $this->session();
        if ($session === null) {
            return;
        }
        app(CartService::class)->remove($session, $lineKey);
        unset($this->cart);
    }

    public function checkout()
    {
        $session = $this->session();
        if ($session === null) {
            return null;
        }

        try {
            $result = app(CheckoutService::class)->checkout($session, $this->idempotencyKey);
        } catch (CheckoutException $e) {
            unset($this->cart);
            $this->addError('cart', $e->getMessage());

            return null;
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

<div class="rounded-2xl bg-[#F4F7FE] p-5 dark:bg-zinc-900" aria-label="Rincian Pesanan">
    <div class="mb-4 flex items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <svg class="size-5 shrink-0 text-[#2557D6]" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M7.5 6v.75H5.513c-.96 0-1.764.724-1.865 1.679l-1.263 12A1.875 1.875 0 0 0 4.25 22.5h15.5a1.875 1.875 0 0 0 1.865-2.071l-1.263-12a1.875 1.875 0 0 0-1.865-1.679H16.5V6a4.5 4.5 0 1 0-9 0ZM12 3a3 3 0 0 0-3 3v.75h6V6a3 3 0 0 0-3-3Zm-3 8.25a3 3 0 1 0 6 0v-.75a.75.75 0 0 1 1.5 0v.75a4.5 4.5 0 1 1-9 0v-.75a.75.75 0 0 1 1.5 0v.75Z" clip-rule="evenodd" />
            </svg>
            <h2 class="text-base font-bold text-zinc-900 dark:text-zinc-100">Rincian Pesanan</h2>
        </div>
        @if ($this->seatLabel)
            <span class="text-xs font-medium text-zinc-500">{{ $this->seatLabel }}</span>
        @endif
    </div>

    @if (session('checkout_error'))
        <div class="mb-4 rounded-xl bg-red-100 px-3 py-2 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert" data-test="checkout-error">{{ session('checkout_error') }}</div>
    @endif

    @error('cart')
        <div class="mb-4 rounded-xl bg-red-100 px-3 py-2 text-sm font-medium text-red-800 dark:bg-red-900/40 dark:text-red-300" role="alert">{{ $message }}</div>
    @enderror

    <div class="rounded-2xl bg-white p-4 shadow-xs dark:bg-zinc-800/80">
        @if (! $this->cart)
            <x-empty-state title="Belum ada sesi" description="Pindai QR atau mulai sesi untuk memesan." />
        @elseif ($this->cart->isEmpty())
            <x-empty-state title="Keranjang kosong" description="Tambahkan item dari katalog." />
        @else
            <div class="space-y-4">
                @foreach ($this->cart->tenantGroups() as $group)
                    <section wire:key="tenant-{{ $group['tenant_id'] }}" data-test="cart-tenant" class="space-y-2.5">
                        @if (count($this->cart->tenantGroups()) > 1)
                            <div class="flex items-center justify-between text-xs font-semibold text-zinc-400">
                                <span class="uppercase tracking-wide">{{ $group['tenant_name'] }}</span>
                                <span>Subtotal Rp{{ number_format($group['subtotal'], 0, ',', '.') }}</span>
                            </div>
                        @else
                            <span class="sr-only">{{ $group['tenant_name'] }} Subtotal Rp{{ number_format($group['subtotal'], 0, ',', '.') }}</span>
                        @endif

                        @foreach ($group['lines'] as $line)
                            <div wire:key="line-{{ $line->lineKey }}" @class(['space-y-1', 'opacity-60' => ! $line->available])>
                                <div class="flex items-start justify-between gap-2">
                                    <p class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $line->name }}</p>
                                    <button type="button" wire:click="remove('{{ $line->lineKey }}')" class="text-xs text-zinc-400 hover:text-red-600" aria-label="Hapus">✕</button>
                                </div>

                                @if ($line->modifiers !== [] || $line->note)
                                    <p class="text-xs text-zinc-500">
                                        {{ collect($line->modifiers)->map(fn ($m) => '+ '.$m['name'])->implode(' · ') }}
                                        @if ($line->note) {{ $line->modifiers !== [] ? '·' : '' }} "{{ $line->note }}" @endif
                                    </p>
                                @endif

                                <div class="flex items-center justify-between text-sm">
                                    <div class="flex items-center gap-2 text-zinc-500">
                                        <span>x{{ $line->quantity }}</span>
                                        <div class="inline-flex items-center rounded-md border border-zinc-200 dark:border-zinc-700">
                                            <button type="button" wire:click="decrement('{{ $line->lineKey }}')" class="px-1.5 py-0.5 text-xs font-semibold hover:bg-zinc-100 dark:hover:bg-zinc-700" aria-label="Kurangi">−</button>
                                            <button type="button" wire:click="increment('{{ $line->lineKey }}')" class="px-1.5 py-0.5 text-xs font-semibold hover:bg-zinc-100 dark:hover:bg-zinc-700" aria-label="Tambah">+</button>
                                        </div>
                                    </div>
                                    <span class="font-semibold text-zinc-900 dark:text-zinc-100">Rp{{ number_format($line->lineTotal, 0, ',', '.') }}</span>
                                </div>

                                @if (! $line->available)
                                    <p class="text-xs font-medium text-red-600">
                                        @if (in_array('catalog_unavailable', $line->issues, true)) Item telah habis. @endif
                                        @if (in_array('insufficient_stock', $line->issues, true)) Stok tidak mencukupi. @endif
                                        @if (in_array('modifier_unavailable', $line->issues, true)) Pilihan tambahan tidak tersedia. @endif
                                    </p>
                                @elseif ($line->priceChanged())
                                    <p class="text-xs font-medium text-amber-600">Harga diperbarui menjadi Rp{{ number_format($line->unitPrice + $line->modifierTotal, 0, ',', '.') }}.</p>
                                @endif
                            </div>
                        @endforeach
                    </section>
                @endforeach
            </div>

            <dl class="mt-4 space-y-2.5 border-t border-zinc-100 pt-3 text-sm dark:border-zinc-700" data-test="cart-summary">
                <div class="flex items-center justify-between">
                    <dt class="text-zinc-500">
                        Subtotal{{ count($this->cart->tenantGroups()) > 1 ? ' ('.count($this->cart->tenantGroups()).' tenant)' : '' }}
                    </dt>
                    <dd class="font-semibold text-zinc-900 dark:text-zinc-100">Rp{{ number_format($this->cart->subtotal, 0, ',', '.') }}</dd>
                </div>

                @if ($this->cart->taxAmount > 0)
                    <div class="flex items-center justify-between">
                        <dt class="text-zinc-500">Pajak</dt>
                        <dd class="font-semibold text-zinc-900 dark:text-zinc-100">Rp{{ number_format($this->cart->taxAmount, 0, ',', '.') }}</dd>
                    </div>
                @endif

                @if ($this->cart->serviceFeeAmount > 0)
                    <div class="flex items-center justify-between">
                        <dt class="text-zinc-500">Biaya layanan</dt>
                        <dd class="font-semibold text-zinc-900 dark:text-zinc-100">Rp{{ number_format($this->cart->serviceFeeAmount, 0, ',', '.') }}</dd>
                    </div>
                @endif

                <div class="flex items-center justify-between border-t border-zinc-100 pt-3 text-base font-bold text-zinc-900 dark:border-zinc-700 dark:text-zinc-100">
                    <dt>Total {{ $this->cart->totalQuantity }} Item</dt>
                    <dd>Rp{{ number_format($this->cart->grandTotal(), 0, ',', '.') }}</dd>
                </div>
            </dl>

            @if ($this->cart->hasBlockingIssues)
                <p class="mt-3 text-xs font-medium text-red-600">Perbaiki item bermasalah sebelum melanjutkan.</p>
            @endif
        @endif
    </div>

    <div class="mt-4">
        @if ($this->cart?->isOrderable())
            <a href="{{ route('customer.checkout', ['event' => $this->eventSlug]) }}" wire:navigate data-test="checkout-button"
                class="flex min-h-12 w-full items-center justify-center rounded-xl bg-[#2557D6] px-4 text-sm font-semibold text-white transition hover:bg-[#1e48b8]">
                Beli Sekarang
            </a>
        @else
            <button type="button" disabled data-test="checkout-button"
                class="flex min-h-12 w-full cursor-not-allowed items-center justify-center rounded-xl bg-zinc-300 px-4 text-sm font-semibold text-zinc-500">
                Beli Sekarang
            </button>
        @endif
    </div>
</div>