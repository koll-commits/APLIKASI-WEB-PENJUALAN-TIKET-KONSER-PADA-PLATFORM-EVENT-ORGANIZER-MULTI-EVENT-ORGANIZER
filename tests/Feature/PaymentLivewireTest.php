<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CommissionScheme;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\Order;
use App\Models\Tenant;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\ResolveTrackedOrder;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentLivewireTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Event, 1: Order} */
    private function placeOrder(): array
    {
        $event = Event::factory()->create(['tax_rate' => 0.1000, 'service_fee_rate' => 0.0200]);
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        CommissionScheme::factory()->create([
            'tenant_id' => $tenant->id,
            'commission_rate' => 0.15,
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 20000, 'stock_qty' => 50]);

        $session = new CustomerSession;
        $session->forceFill([
            'event_id' => $event->id,
            'session_token_hash' => OpaqueToken::issue(32)['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        app(CartService::class)->add($session, $catalog->id, 1);
        $order = app(CheckoutService::class)->checkout($session, (string) Str::uuid())->order;

        return [$event, $order];
    }

    private function bindOrder(Order $order): void
    {
        $this->app->instance(ResolveTrackedOrder::class, new class($order->id) extends ResolveTrackedOrder
        {
            public function __construct(private int $id) {}

            public function current(Request $request): ?Order
            {
                return Order::query()->find($this->id);
            }
        });
    }

    protected function tearDown(): void
    {
        foreach (CustomerSession::query()->pluck('id') as $id) {
            Redis::del('cart:'.$id);
        }

        parent::tearDown();
    }

    public function test_initiate_then_simulate_pay_marks_order_paid(): void
    {
        [$event, $order] = $this->placeOrder();
        $this->bindOrder($order);

        Livewire::test('payments::order-payment', ['eventSlug' => $event->slug])
            ->assertSee('5303360')
            ->assertSee('Simulasi Bayar')
            ->call('simulatePay')
            ->assertSee('Pembayaran berhasil');

        $this->assertSame('paid', $order->fresh()->status);
    }
}
