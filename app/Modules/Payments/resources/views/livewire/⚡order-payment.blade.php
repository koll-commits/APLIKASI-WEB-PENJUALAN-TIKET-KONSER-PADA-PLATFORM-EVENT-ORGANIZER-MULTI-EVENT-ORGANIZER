<?php

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\ResolveTrackedOrder;
use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Exceptions\PaymentException;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\QrisImage;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * UC-07 Bayar via QRIS Dinamis (di-include UC-05). Order diambil dari cookie pelacakan
 * tepercaya (ResolveTrackedOrder), bukan prop klien. QRIS dibangkitkan otomatis saat halaman
 * dibuka, ditampilkan sebagai gambar SVG dengan countdown, dan status dipantau (poll 3 detik).
 */
new class extends Component
{
    public string $eventSlug = '';

    /** Pesan gangguan gateway (alur 1a); disimpan sebagai state agar tidak hilang saat poll. */
    public string $paymentError = '';

    /** Status awal saat halaman dibuka: bila berubah (paid/cancelled), halaman dimuat ulang sekali. */
    public string $initialStatus = '';

    public function mount(string $eventSlug): void
    {
        $this->eventSlug = $eventSlug;
        $this->initialStatus = (string) $this->order?->status;

        $order = $this->order;
        if ($order !== null && $order->isAwaitingPayment() && $this->activeAttempt() === null && ! $this->expired()) {
            $this->initiate();
        }
    }

    #[Computed]
    public function order(): ?Order
    {
        $order = app(ResolveTrackedOrder::class)->current(request());

        return $order?->load(['payment.latestAttempt', 'event']);
    }

    #[Computed]
    public function sandbox(): bool
    {
        return app(PaymentGateway::class)->isSandbox();
    }

    private function attempt(): ?PaymentAttempt
    {
        return $this->order?->payment?->latestAttempt;
    }

    private function activeAttempt(): ?PaymentAttempt
    {
        $attempt = $this->attempt();

        return $attempt !== null && $attempt->status === 'pending' && ! $attempt->isExpired() ? $attempt : null;
    }

    public function expired(): bool
    {
        $attempt = $this->attempt();

        return $attempt !== null && ($attempt->status === 'expired' || ($attempt->status === 'pending' && $attempt->isExpired()));
    }

    #[Computed]
    public function qrSvg(): ?string
    {
        $payload = $this->activeAttempt()?->qris_payload;

        return $payload ? app(QrisImage::class)->svg($payload) : null;
    }

    #[Computed]
    public function maskedNmid(): string
    {
        return '•••'.substr((string) config('services.qris.merchant_nmid'), -4);
    }

    public function initiate(): void
    {
        $order = app(ResolveTrackedOrder::class)->current(request());
        if ($order === null) {
            return;
        }

        try {
            app(PaymentService::class)->initiate($order);
            $this->paymentError = '';
        } catch (PaymentException $e) {
            $this->paymentError = $e->getMessage();
        }

        unset($this->order, $this->qrSvg);
    }

    public function regenerate(): void
    {
        $this->initiate();
    }

    public function cancel(): void
    {
        $order = app(ResolveTrackedOrder::class)->current(request());
        if ($order === null) {
            return;
        }

        try {
            app(PaymentService::class)->cancelUnpaid($order);
            $this->paymentError = '';
        } catch (CheckoutException $e) {
            $this->paymentError = $e->getMessage();
        }

        unset($this->order, $this->qrSvg);
    }

    public function simulatePay(): void
    {
        $order = app(ResolveTrackedOrder::class)->current(request());
        $payment = $order?->payment;
        if ($payment === null) {
            return;
        }

        try {
            app(PaymentService::class)->confirmSandbox($payment);
            $this->paymentError = '';
        } catch (PaymentException $e) {
            $this->paymentError = $e->getMessage();
        }

        unset($this->order, $this->qrSvg);
    }
};
?>

@php($order = $this->order)
<section class="rounded-2xl border border-zinc-200/80 bg-white text-zinc-900 shadow-xs" aria-label="Pembayaran" data-test="payment"
    @if ($order?->isAwaitingPayment()) wire:poll.3s @endif>
    @if (! $order)
        <div class="p-4"><x-empty-state title="Pesanan tidak ditemukan" /></div>
    @else
        @php($payment = $order->payment)
        @php($attempt = $payment?->latestAttempt)
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-zinc-200 p-4 sm:p-5">
            <h2 class="text-xl font-extrabold">Pembayaran QRIS</h2>
            <span class="text-sm font-semibold text-zinc-500">#{{ $order->order_number }}</span>
        </div>

        <div class="space-y-4 p-4">
            @if ($paymentError !== '')
                <div class="rounded-lg border-l-4 border-red-600 bg-red-50 p-3 text-sm font-semibold text-red-700 dark:bg-red-950/40 dark:text-red-300" role="alert" data-test="payment-error">
                    {{ $paymentError }}
                </div>
            @endif

            @if ($initialStatus === 'awaiting_payment' && $order->status !== 'awaiting_payment')
                <span x-init="setTimeout(() => window.location.reload(), 1500)"></span>
            @endif

            @if ($order->status === 'paid')
                <div class="rounded-lg bg-green-100 px-4 py-3 text-sm font-semibold text-green-800 dark:bg-green-900/40 dark:text-green-300" role="status">
                    Pembayaran berhasil. Terima kasih!
                </div>
            @elseif ($order->status === 'cancelled')
                <div class="rounded-lg bg-zinc-100 px-4 py-3 text-sm font-semibold dark:bg-zinc-800" role="status" data-test="payment-cancelled">
                    Pesanan dibatalkan. Kuota/stok telah dikembalikan.
                </div>
            @else
                <div class="text-center">
                    <p class="text-sm text-zinc-500">Total pembayaran</p>
                    <p class="text-4xl font-extrabold" data-test="payment-amount">Rp{{ number_format($payment?->amount ?? $order->grand_total_amount, 0, ',', '.') }}</p>
                </div>

                @if ($this->qrSvg && $attempt)
                    @php($total = max(1, (int) config('services.qris.expiry_seconds', 900)))
                    <div class="rounded-xl border border-zinc-200 bg-[#F4F7FE]/60 p-4"
                        x-data="{
                            left: {{ max(0, (int) now()->diffInSeconds($attempt->expires_at, false)) }},
                            total: {{ $total }},
                            tick() { if (this.left > 0) { this.left--; if (this.left === 0) { $wire.$refresh() } } },
                            get label() { return String(Math.floor(this.left / 60)).padStart(2, '0') + ':' + String(this.left % 60).padStart(2, '0') }
                        }"
                        x-init="setInterval(() => tick(), 1000)">
                        <div class="flex items-baseline justify-between">
                            <span class="font-extrabold tracking-widest">QRIS</span>
                            <span class="text-xs font-semibold uppercase text-zinc-500">{{ $order->event?->name }} · NMID {{ $this->maskedNmid }}</span>
                        </div>
                        <div class="mx-auto my-3 w-fit rounded-lg bg-white p-2 [&>svg]:size-56" data-test="qris-image" role="img"
                            aria-label="Kode QRIS nominal Rp{{ number_format($payment?->amount ?? 0, 0, ',', '.') }}">{!! $this->qrSvg !!}</div>
                        <div class="flex items-baseline justify-between border-t border-zinc-300 pt-2 text-sm dark:border-zinc-700">
                            <span>Berlaku hingga</span>
                            <span class="text-xl font-extrabold text-[#16388A] dark:text-blue-400" x-text="label" data-test="countdown">
                                {{ $attempt->expires_at?->setTimezone((string) config('app.display_timezone', 'Asia/Jakarta'))->format('H.i') }}
                            </span>
                        </div>
                        <div class="mt-2 h-1.5 bg-zinc-200">
                            <div class="h-1.5 bg-[#2557D6] transition-all" :style="`width: ${Math.min(100, left / total * 100)}%`"></div>
                        </div>
                        <details class="mt-2 text-xs text-zinc-500">
                            <summary class="cursor-pointer">Referensi {{ $payment?->payment_reference }}</summary>
                            <p class="mt-1 break-all font-mono">{{ $attempt->qris_payload }}</p>
                        </details>
                    </div>

                    <p class="flex items-center justify-center gap-2 font-semibold" role="status">
                        <span class="size-2.5 animate-pulse rounded-full bg-[#2557D6]"></span> Menunggu pembayaran…
                    </p>
                    <ol class="list-decimal space-y-1 ps-5 text-xs text-zinc-600 dark:text-zinc-400">
                        <li>Buka aplikasi pembayaran (GoPay, OVO, DANA, BCA, dll.)</li>
                        <li>Pindai kode QRIS di atas — nominal sudah terkunci.</li>
                        <li>Status terverifikasi otomatis tanpa unggah bukti.</li>
                    </ol>

                    @if ($this->sandbox)
                        <button type="button" wire:click="simulatePay" wire:loading.attr="disabled" data-test="simulate-pay"
                            class="min-h-11 w-full rounded-xl border border-dashed border-zinc-400 text-sm font-semibold disabled:opacity-50">
                            Simulasi Bayar (sandbox)
                        </button>
                    @endif
                @elseif ($this->expired())
                    <div class="rounded-xl border-2 border-zinc-900 p-4 text-center dark:border-zinc-100" data-test="qris-expired">
                        <p class="font-bold">QRIS kedaluwarsa sebelum dibayar.</p>
                        <p class="mt-1 text-sm text-zinc-500">Transaksi QRIS dibatalkan; pesanan tetap menunggu pembayaran.</p>
                        <button type="button" wire:click="regenerate" wire:loading.attr="disabled" data-test="regenerate"
                            class="mt-3 min-h-11 w-full rounded-xl bg-[#2557D6] font-bold text-white transition hover:bg-[#16388A] disabled:opacity-50">
                            Buat QRIS baru
                        </button>
                    </div>
                @else
                    <button type="button" wire:click="initiate" wire:loading.attr="disabled" data-test="retry-payment"
                        class="min-h-11 w-full rounded-xl bg-[#2557D6] font-bold text-white transition hover:bg-[#16388A] disabled:opacity-50">
                        {{ $payment ? 'Coba lagi' : 'Bayar dengan QRIS' }}
                    </button>
                @endif

                <button type="button" wire:click="cancel" wire:confirm="Batalkan pesanan ini?" data-test="cancel-order"
                    class="min-h-11 w-full rounded-xl border border-zinc-300 bg-white font-bold text-zinc-800 transition hover:bg-zinc-50">
                    Batalkan pesanan
                </button>
            @endif
        </div>
    @endif
</section>
