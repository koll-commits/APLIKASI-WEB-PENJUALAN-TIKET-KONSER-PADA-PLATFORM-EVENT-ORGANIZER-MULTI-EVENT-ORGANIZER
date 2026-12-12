<?php

namespace App\Modules\Ordering;

use App\Modules\ModuleServiceProvider;
use App\Modules\Ordering\Console\ReleaseScheduledOrders;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Cookie\Middleware\EncryptCookies;

/**
 * Modul: Ordering (alias `ordering`).
 * Tanggung jawab: Keranjang (Redis), checkout atomik, order induk, snapshot, pre-order (Modul 8-9).
 */
final class OrderingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        // Binding kontrak -> implementasi ditambahkan saat modul diimplementasikan.
    }

    public function boot(): void
    {
        parent::boot();

        // Token pelacakan pesanan = opaque 256-bit (disimpan sebagai hash SHA-256).
        EncryptCookies::except('order_tracking');

        // UC-06: pelepasan pre-order terjadwal dicek setiap menit.
        if ($this->app->runningInConsole()) {
            $this->commands([ReleaseScheduledOrders::class]);
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
            $schedule->command('ordering:release-scheduled')->everyMinute()->withoutOverlapping();
        });
    }

    protected function moduleAlias(): string
    {
        return 'ordering';
    }
}
