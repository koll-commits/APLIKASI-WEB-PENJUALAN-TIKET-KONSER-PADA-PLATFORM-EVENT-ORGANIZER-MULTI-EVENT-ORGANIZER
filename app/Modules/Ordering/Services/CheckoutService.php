<?php

namespace App\Modules\Ordering\Services;

use App\Models\Catalog;
use App\Models\CommissionScheme;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Tenant;
use App\Models\TenantOrder;
use App\Modules\Admin\Services\AuditLogger;
use App\Modules\Catalog\Services\TenantOpeningHours;
use App\Modules\Ordering\Data\CartLine;
use App\Modules\Ordering\Data\CheckoutDetails;
use App\Modules\Ordering\Data\CheckoutResult;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Exceptions\PreOrderException;
use App\Support\Tokens\OpaqueToken;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Mengubah keranjang tiket (Redis) menjadi order terpersist secara ATOMIK (StageTIx Modul 9).
 */
final class CheckoutService
{
    public function __construct(
        private CartService $cart,
        private AuditLogger $audit,
        private TenantOpeningHours $hours,
        private PreOrderScheduler $preOrders,
    ) {}

    /**
     * @throws CheckoutException
     * @throws PreOrderException
     */
    public function checkout(
        CustomerSession $session,
        string $idempotencyKey,
        ?CarbonInterface $scheduledAt = null,
        ?CheckoutDetails $details = null,
    ): CheckoutResult {
        $existing = Order::query()->where('checkout_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return new CheckoutResult($existing, null, isReplay: true);
        }

        $view = $this->cart->view($session);
        if ($view->isEmpty()) {
            throw CheckoutException::emptyCart();
        }
        if ($view->hasBlockingIssues) {
            throw CheckoutException::cartNotOrderable();
        }

        /** @var Event $event */
        $event = Event::query()->findOrFail($session->event_id);
        $taxRate = (float) $event->tax_rate;
        $feeRate = (float) $event->service_fee_rate;

        /** @var array<int, list<CartLine>> $groups */
        $groups = [];
        foreach ($view->lines as $line) {
            $groups[$line->tenantId][] = $line;
        }

        $scheduledAt = $scheduledAt !== null ? $this->preOrders->storage($scheduledAt) : null;
        $serviceMode = $scheduledAt !== null ? CheckoutDetails::PICKUP : ($details?->serviceMode ?? CheckoutDetails::DINE_IN);
        if ($serviceMode === CheckoutDetails::PICKUP && $scheduledAt === null) {
            throw CheckoutException::pickupNeedsSchedule();
        }

        // UC-05 prasyarat 2: pesanan langsung hanya bila seluruh EO/loket terkait sedang buka.
        if ($scheduledAt === null) {
            foreach ($this->tenants(array_keys($groups)) as $tenant) {
                if (! $this->hours->isOpen($tenant)) {
                    throw CheckoutException::tenantClosed($tenant->display_name);
                }
            }
        }

        $tracking = OpaqueToken::issue(32);

        try {
            $order = DB::transaction(function () use ($session, $event, $groups, $idempotencyKey, $tracking, $taxRate, $feeRate, $scheduledAt, $serviceMode, $details): Order {
                if ($scheduledAt !== null) {
                    $this->preOrders->assertSchedulable($this->tenants(array_keys($groups), lock: true), $scheduledAt);
                }

                $order = new Order;
                $order->forceFill([
                    'public_id' => (string) Str::uuid(),
                    'order_number' => $this->orderNumber(),
                    'event_id' => $event->id,
                    'customer_session_id' => $session->id,
                    'checkout_key' => $idempotencyKey,
                    'tracking_token_hash' => $tracking['hash'],
                    'status' => 'awaiting_payment',
                    'service_mode' => $serviceMode,
                    'subtotal_amount' => 0,
                    'tax_amount' => 0,
                    'service_fee_amount' => 0,
                    'grand_total_amount' => 0,
                    'customer_snapshot' => array_filter([
                        'session_id' => $session->id,
                        'name' => $details?->customerName,
                        'whatsapp' => $details?->whatsapp,
                    ], fn ($value): bool => $value !== null && $value !== ''),
                    'seat_snapshot' => $this->seatSnapshot($session),
                    'placed_at' => now(),
                ])->save();

                $orderSubtotal = 0;
                $orderTax = 0;
                $orderFee = 0;

                foreach ($groups as $tenantId => $lines) {
                    $commission = $this->activeCommission($tenantId);
                    $rate = (float) $commission->commission_rate;

                    $tenantSubtotal = array_sum(array_map(static fn (CartLine $l): int => $l->lineTotal, $lines));
                    $tenantTax = (int) round($tenantSubtotal * $taxRate);
                    $tenantFee = (int) round($tenantSubtotal * $feeRate);
                    $commissionAmount = (int) round($tenantSubtotal * $rate);
                    $netAmount = $tenantSubtotal - $commissionAmount;

                    $tenantOrder = new TenantOrder;
                    $tenantOrder->forceFill([
                        'order_id' => $order->id,
                        'tenant_id' => $tenantId,
                        'commission_id' => $commission->id,
                        'status' => $scheduledAt !== null ? 'scheduled' : 'pending',
                        'scheduled_at' => $scheduledAt,
                        'release_at' => $scheduledAt !== null
                            ? $this->preOrders->releaseAt($scheduledAt, max(0, ...array_map(static fn (CartLine $l): int => $l->prepMinutes, $lines)))
                            : null,
                        'commission_rate_snapshot' => $commission->commission_rate,
                        'subtotal_amount' => $tenantSubtotal,
                        'tax_amount' => $tenantTax,
                        'service_fee_amount' => $tenantFee,
                        'commission_amount' => $commissionAmount,
                        'net_amount' => $netAmount,
                    ])->save();

                    foreach ($lines as $line) {
                        $this->reserveStock($tenantId, $line, $idempotencyKey);
                        $this->persistItem($tenantId, $tenantOrder->id, $line);
                    }

                    $this->audit->record('tenant_order', $tenantOrder->id, 'placed', null, [
                        'order_id' => $order->id,
                        'subtotal' => $tenantSubtotal,
                        'commission' => $commissionAmount,
                        'net' => $netAmount,
                    ], $tenantId, $event->id);

                    $orderSubtotal += $tenantSubtotal;
                    $orderTax += $tenantTax;
                    $orderFee += $tenantFee;
                }

                $order->forceFill([
                    'subtotal_amount' => $orderSubtotal,
                    'tax_amount' => $orderTax,
                    'service_fee_amount' => $orderFee,
                    'grand_total_amount' => $orderSubtotal + $orderTax + $orderFee,
                ])->save();

                return $order;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            $order = Order::query()->where('checkout_key', $idempotencyKey)->firstOrFail();

            return new CheckoutResult($order, null, isReplay: true);
        }

        $this->cart->clear($session);

        return new CheckoutResult($order, $tracking['plain']);
    }

    private function reserveStock(int $tenantId, CartLine $line, string $checkoutKey): void
    {
        $affected = Catalog::query()
            ->withoutGlobalScope('tenant')
            ->where('id', $line->catalogId)
            ->where('tenant_id', $tenantId)
            ->where('stock_qty', '>=', $line->quantity)
            ->decrement('stock_qty', $line->quantity);

        if ($affected === 0) {
            throw CheckoutException::insufficientStock();
        }

        DB::table('catalog_stock_movements')->insert([
            'tenant_id' => $tenantId,
            'catalog_id' => $line->catalogId,
            'idempotency_key' => sha1($checkoutKey.':'.$line->lineKey),
            'type' => 'sale',
            'quantity_delta' => -$line->quantity,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function persistItem(int $tenantId, int $tenantOrderId, CartLine $line): void
    {
        $item = new OrderItem;
        $item->forceFill([
            'tenant_id' => $tenantId,
            'tenant_order_id' => $tenantOrderId,
            'catalog_id' => $line->catalogId,
            'name_snapshot' => $line->name,
            'unit_price_snapshot' => $line->unitPrice,
            'prep_minutes_snapshot' => $line->prepMinutes,
            'quantity' => $line->quantity,
            'modifier_total' => $line->modifierTotal,
            'line_total' => $line->lineTotal,
            'note' => $line->note,
        ])->save();

        foreach ($line->modifiers as $modifier) {
            $snapshot = new OrderItemModifier;
            $snapshot->forceFill([
                'tenant_id' => $tenantId,
                'order_item_id' => $item->id,
                'modifier_group_id' => $modifier['group_id'],
                'modifier_option_id' => $modifier['id'],
                'group_name_snapshot' => $modifier['group_name'],
                'option_name_snapshot' => $modifier['name'],
                'price_delta_snapshot' => $modifier['price_delta'],
            ])->save();
        }
    }

    private function activeCommission(int $tenantId): CommissionScheme
    {
        $scheme = CommissionScheme::query()
            ->withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->effectiveAt(now())
            ->orderByDesc('valid_from')
            ->first();

        if ($scheme === null) {
            throw CheckoutException::commissionNotConfigured();
        }

        return $scheme;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Tenant>
     */
    private function tenants(array $ids, bool $lock = false): Collection
    {
        return Tenant::query()
            ->whereIn('id', $ids)
            ->with(['operatingHours' => fn ($q) => $q->withoutGlobalScope('tenant')])
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->orderBy('id')
            ->get();
    }

    /** @return array<string, mixed>|null */
    private function seatSnapshot(CustomerSession $session): ?array
    {
        $seat = $session->eventSeat;
        if ($seat === null) {
            return null;
        }

        return ['code' => $seat->code, 'label' => $seat->label, 'zone' => $seat->zone];
    }

    private function orderNumber(): string
    {
        return 'TIX-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
    }
}
