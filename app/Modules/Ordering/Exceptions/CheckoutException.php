<?php

namespace App\Modules\Ordering\Exceptions;

use RuntimeException;

final class CheckoutException extends RuntimeException
{
    public static function emptyCart(): self
    {
        return new self('Keranjang tiket kosong.');
    }

    public static function cartNotOrderable(): self
    {
        return new self('Ada tiket yang tidak dapat dipesan. Perbarui keranjang lalu coba lagi.');
    }

    public static function insufficientStock(): self
    {
        return new self('Kuota tiket berubah saat checkout. Perbarui keranjang lalu coba lagi.');
    }

    public static function tenantClosed(string $tenantName): self
    {
        return new self("Loket {$tenantName} sedang tutup. Hapus tiketnya atau pilih Penukaran Terjadwal.");
    }

    public static function pickupNeedsSchedule(): self
    {
        return new self('Pilih waktu penukaran/pengambilan tiket untuk mode Pre-Order.');
    }

    public static function commissionNotConfigured(): self
    {
        return new self('Konfigurasi komisi EO/tenant belum tersedia.');
    }

    public static function notCancellable(): self
    {
        return new self('Pesanan sudah dibayar atau dibatalkan sehingga tidak dapat dibatalkan.');
    }
}
