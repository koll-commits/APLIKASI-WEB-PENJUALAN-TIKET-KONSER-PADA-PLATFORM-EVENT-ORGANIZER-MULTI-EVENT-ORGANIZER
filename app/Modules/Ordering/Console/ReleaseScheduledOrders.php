<?php

namespace App\Modules\Ordering\Console;

use App\Modules\Ordering\Services\PreOrderScheduler;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * UC-06 alur 5: dijalankan penjadwal setiap menit (toleransi ± 1 menit). Melepas pesanan
 * terjadwal yang SUDAH DIBAYAR ke antrean loket saat release_at tiba.
 */
#[Signature('ordering:release-scheduled')]
#[Description('Lepaskan pesanan pre-order terjadwal ke antrean loket.')]
class ReleaseScheduledOrders extends Command
{
    public function handle(PreOrderScheduler $scheduler): int
    {
        $released = $scheduler->releaseDue();

        $this->components->info("{$released} pesanan terjadwal dilepas ke antrean loket.");

        return self::SUCCESS;
    }
}

