<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CommissionScheme;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Order;
use App\Models\Tenant;
use App\Modules\Admin\Services\ChangeCommissionSchedule;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutServiceTest extends TestCase
{
    use RefreshDatabase;

    private function cart(): CartService
    {
        return app(CartService::class);
    }

    private function checkout(): CheckoutService
    {
        return app(CheckoutService::class);
    }

    private function sessionFor(Event $event): CustomerSession
    {
        $session = new CustomerSession;
        $session->forceFill([
            'event_id' => $event->id,
            'event_seat_id' => null,
            'session_token_hash' => OpaqueToken::issue(32)['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        return $session;
    }

    private function tenantWithCommission(Event $event, float $rate = 0.15): Tenant
    {
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        CommissionScheme::factory()->create([
            'tenant_id' => $tenant->id,
            'commission_rate' => $rate,
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);

        return $tenant;
    }

    protected function tearDown(): void
    {
        foreach (CustomerSession::query()->pluck('id') as $id) {
            Redis::del('cart:'.$id);
        }

        parent::tearDown();
    }

    public function test_checkout_creates_order_with_snapshots_totals_and_clears_cart(): void
    {
        $event = Event::factory()->create(['tax_rate' => 0.1000, 'service_fee_rate' => 0.0200]);
        $tenant = $this->tenantWithCommission($event, 0.15);
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 25000, 'stock_qty' => 10, 'prep_minutes' => 8]);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $ticket->id, 2); // subtotal 50000

        $result = $this->checkout()->checkout($session, (string) Str::uuid());
        $order = $result->order;

        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame(50000, $order->subtotal_amount);
        $this->assertSame(5000, $order->tax_amount);
        $this->assertSame(1000, $order->service_fee_amount);
        $this->assertSame(56000, $order->grand_total_amount);
        $this->assertNotNull($result->trackingToken);
        $this->assertFalse($result->isReplay);

        $tenantOrder = $order->tenantOrders()->firstOrFail();
        $this->assertSame(7500, $tenantOrder->commission_amount);
        $this->assertSame(42500, $tenantOrder->net_amount);
        $this->assertSame('0.1500', $tenantOrder->commission_rate_snapshot);

        $item = $tenantOrder->items()->firstOrFail();
        $this->assertSame($ticket->id, $item->catalog_id);
        $this->assertSame($ticket->name, $item->name_snapshot);
        $this->assertSame(25000, $item->unit_price_snapshot);
        $this->assertSame(8, $item->prep_minutes_snapshot);
        $this->assertSame(2, $item->quantity);
        $this->assertSame(50000, $item->line_total);

        $ticket->refresh();
        $this->assertSame(8, $ticket->stock_qty);
        $this->assertSame(0, Redis::exists('cart:'.$session->id));
        $this->assertSame(1, DB::table('catalog_stock_movements')->where('catalog_id', $ticket->id)->where('type', 'sale')->count());
    }

    public function test_checkout_splits_across_tenants(): void
    {
        $event = Event::factory()->create(['tax_rate' => 0.1000, 'service_fee_rate' => 0.0200]);
        $tenantA = $this->tenantWithCommission($event, 0.15);
        $tenantB = $this->tenantWithCommission($event, 0.20);
        $ticketA = Catalog::factory()->create(['tenant_id' => $tenantA->id, 'base_price' => 20000, 'stock_qty' => 10]);
        $ticketB = Catalog::factory()->create(['tenant_id' => $tenantB->id, 'base_price' => 30000, 'stock_qty' => 10]);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $ticketA->id, 1);
        $this->cart()->add($session, $ticketB->id, 1);

        $order = $this->checkout()->checkout($session, (string) Str::uuid())->order;

        $this->assertSame(2, $order->tenantOrders()->count());
        $this->assertSame(50000, $order->subtotal_amount);

        $toA = $order->tenantOrders()->where('tenant_id', $tenantA->id)->firstOrFail();
        $toB = $order->tenantOrders()->where('tenant_id', $tenantB->id)->firstOrFail();
        $this->assertSame(3000, $toA->commission_amount);
        $this->assertSame(6000, $toB->commission_amount);
    }

    public function test_checkout_is_idempotent(): void
    {
        $event = Event::factory()->create();
        $tenant = $this->tenantWithCommission($event);
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 10000, 'stock_qty' => 10]);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $ticket->id, 3);
        $key = (string) Str::uuid();

        $first = $this->checkout()->checkout($session, $key);
        $second = $this->checkout()->checkout($session, $key);

        $this->assertSame($first->order->id, $second->order->id);
        $this->assertTrue($second->isReplay);
        $this->assertSame(1, Order::query()->count());
        $ticket->refresh();
        $this->assertSame(7, $ticket->stock_qty);
    }

    public function test_checkout_atomic_rollback_when_combined_stock_exceeds_available(): void
    {
        $event = Event::factory()->create();
        $tenant = $this->tenantWithCommission($event);
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 10000, 'stock_qty' => 5]);
        $group = ModifierGroup::factory()->create(['tenant_id' => $tenant->id]);
        $ticket->modifierGroups()->attach($group->id, ['tenant_id' => $tenant->id, 'sort_order' => 1]);
        $optA = ModifierOption::factory()->create(['tenant_id' => $tenant->id, 'group_id' => $group->id, 'price_delta' => 0]);
        $optB = ModifierOption::factory()->create(['tenant_id' => $tenant->id, 'group_id' => $group->id, 'price_delta' => 0]);
        $session = $this->sessionFor($event);

        $this->cart()->add($session, $ticket->id, 3, [$optA->id]);
        $this->cart()->add($session, $ticket->id, 3, [$optB->id]);

        try {
            $this->checkout()->checkout($session, (string) Str::uuid());
            $this->fail('checkout seharusnya gagal karena stok gabungan melebihi tersedia');
        } catch (CheckoutException) {
            // diharapkan
        }

        $this->assertSame(0, Order::query()->count());
        $ticket->refresh();
        $this->assertSame(5, $ticket->stock_qty);
        $this->assertSame(0, DB::table('catalog_stock_movements')->count());
    }

    public function test_checkout_rejects_empty_and_blocking_cart(): void
    {
        $event = Event::factory()->create();
        $tenant = $this->tenantWithCommission($event);
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 5]);
        $session = $this->sessionFor($event);

        try {
            $this->checkout()->checkout($session, (string) Str::uuid());
            $this->fail('kosong harus ditolak');
        } catch (CheckoutException) {
            // diharapkan
        }

        $this->cart()->add($session, $ticket->id, 1);
        $ticket->update(['is_available' => false]);
        $this->expectException(CheckoutException::class);
        $this->checkout()->checkout($session, (string) Str::uuid());
    }

    public function test_checkout_at_commission_switch_boundary_never_lacks_a_scheme(): void
    {
        $event = Event::factory()->create();
        $tenant = $this->tenantWithCommission($event, 0.15);
        $switchAt = now()->addDay()->startOfSecond();
        app(ChangeCommissionSchedule::class)->handle($tenant, 0.20, $switchAt);
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 10000, 'stock_qty' => 10]);

        foreach ([[-1, 1500], [0, 2000]] as [$offsetSeconds, $expectedCommission]) {
            $this->travelTo($switchAt->copy()->addSeconds($offsetSeconds));
            $session = $this->sessionFor($event);
            $this->cart()->add($session, $ticket->id, 1);

            $tenantOrder = $this->checkout()->checkout($session, (string) Str::uuid())->order->tenantOrders()->firstOrFail();
            $this->assertSame($expectedCommission, $tenantOrder->commission_amount);
        }
    }

    public function test_checkout_pre_order_sets_scheduled_at(): void
    {
        $event = Event::factory()->create();
        $tenant = $this->tenantWithCommission($event);
        $tenant->forceFill(['pre_order_enabled' => true])->save();
        $ticket = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 5]);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $ticket->id, 1);
        $when = now()->addDay()->startOfHour();

        $order = $this->checkout()->checkout($session, (string) Str::uuid(), $when)->order;

        $tenantOrder = $order->tenantOrders()->firstOrFail();
        $this->assertNotNull($tenantOrder->scheduled_at);
        $this->assertSame($when->timestamp, $tenantOrder->scheduled_at->timestamp);
    }
}

