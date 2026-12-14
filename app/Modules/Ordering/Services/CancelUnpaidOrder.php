<?php

namespace App\Modules\Ordering\Services;

use App\Models\Catalog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\TenantOrder;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Ordering\Exceptions\CheckoutException;
use Illuminate\Support\Facades\DB;

/**
 * Pembatalan pesanan yang BELUM dibayar (tombol "Batalkan pesanan" pada layar QRIS UC-07).
 * Order + tenant_orders -> cancelled dan kuota/stok Catalog yang dipotong saat checkout
 * dikembalikan secara idempoten dalam satu transaksi. Pesanan yang sudah dibayar ditolak.
 */
final class CancelUnpaidOrder
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @throws CheckoutException
     */
    public function cancel(Order $order): void
    {
        DB::transaction(function () use ($order): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== 'awaiting_payment') {
                throw CheckoutException::notCancellable();
            }

            $locked->forceFill(['status' => 'cancelled'])->save();

            $tenantOrderIds = TenantOrder::query()->withoutGlobalScope('tenant')
                ->where('order_id', $locked->id)
                ->pluck('id');

            TenantOrder::query()->withoutGlobalScope('tenant')
                ->whereIn('id', $tenantOrderIds)
                ->update(['status' => 'cancelled']);

            $items = OrderItem::query()->withoutGlobalScope('tenant')
                ->whereIn('tenant_order_id', $tenantOrderIds)
                ->get();

            foreach ($items as $item) {
                Catalog::query()->withoutGlobalScope('tenant')
                    ->whereKey($item->catalog_id)
                    ->where('tenant_id', $item->tenant_id)
                    ->increment('stock_qty', $item->quantity);

                DB::table('catalog_stock_movements')->insertOrIgnore([
                    'tenant_id' => $item->tenant_id,
                    'catalog_id' => $item->catalog_id,
                    'order_item_id' => $item->id,
                    'idempotency_key' => 'cancel:'.$item->id,
                    'type' => 'adjustment',
                    'quantity_delta' => $item->quantity,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $this->audit->record('order', $locked->id, 'cancelled_unpaid', ['status' => 'awaiting_payment'], ['status' => 'cancelled'], null, $locked->event_id);
        });
    }
}
