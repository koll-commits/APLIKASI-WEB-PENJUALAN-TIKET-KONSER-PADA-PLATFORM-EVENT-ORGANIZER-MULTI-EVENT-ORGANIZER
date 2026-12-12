<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CommissionScheme;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\EventSeat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Tenant;
use App\Models\TenantOperatingHour;
use App\Modules\Ordering\Data\CheckoutDetails;
use App\Modules\Ordering\Exceptions\CheckoutException;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\CheckoutService;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use App\Support\Tokens\OpaqueToken;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * UC-05 Checkout Tiket: ringkasan + zona/kursi + mode pengambilan + identitas (nama, WhatsApp),
 * order induk awaiting_payment dengan tenant_orders & snapshot (termasuk catatan item),
 * batal & kembali ke keranjang bila item bermasalah (alur 4a), loket EO wajib buka.
 */
class CheckoutUseCaseTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Event, 1: Catalog, 2: Catalog, 3: CustomerSession} */
    private function scenario(): array
    {
        $event = Event::factory()->create(['tax_rate' => 0.1000, 'service_fee_rate' => 0.0200]);
        $eoA = $this->tenant($event, 'Soundwave Promotor');
        $eoB = $this->tenant($event, 'StageArt Theater');
        $tiketA = Catalog::factory()->create(['tenant_id' => $eoA->id, 'name' => 'Festival Day 1', 'base_price' => 18000, 'stock_qty' => 10]);
        $tiketB = Catalog::factory()->create(['tenant_id' => $eoB->id, 'name' => 'VIP Balkon', 'base_price' => 18000, 'stock_qty' => 10]);

        $seat = EventSeat::factory()->create(['event_id' => $event->id, 'label' => 'VIP Zone A', 'zone' => 'VIP']);
        $session = new CustomerSession;
        $session->forceFill([
            'event_id' => $event->id,
            'event_seat_id' => $seat->id,
            'session_token_hash' => OpaqueToken::issue(32)['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        return [$event, $tiketA, $tiketB, $session];
    }

    private function tenant(Event $event, string $name): Tenant
    {
        $tenant = Tenant::factory()->create(['event_id' => $event->id, 'display_name' => $name]);
        CommissionScheme::factory()->create([
            'tenant_id' => $tenant->id,
            'commission_rate' => 0.15,
            'valid_from' => now()->subMonth(),
            'valid_to' => null,
        ]);

        return $tenant;
    }

    private function bindSession(CustomerSession $session): void
    {
        $this->app->instance(ResolveCustomerSession::class, new class($session) extends ResolveCustomerSession
        {
            public function __construct(private CustomerSession $stub) {}

            public function current(Request $request): ?CustomerSession
            {
                return $this->stub;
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

    public function test_checkout_page_shows_summary_seat_mode_and_identity_fields(): void
    {
        [$event, $tiketA, $tiketB, $session] = $this->scenario();
        app(CartService::class)->add($session, $tiketA->id, 1);
        app(CartService::class)->add($session, $tiketB->id, 2);
        $this->bindSession($session);

        Livewire::test('ordering::checkout', ['eventSlug' => $event->slug])
            ->assertSee('3 tiket · 2 EO')
            ->assertSee('Langsung / E-Ticket')
            ->assertSee('Zona: VIP Zone A')
            ->assertSee('Penukaran Terjadwal')
            ->assertSee('Nomor WhatsApp')
            ->assertSeeInOrder(['Soundwave Promotor · 1 tiket', 'Rp18.000', 'StageArt Theater · 2 tiket', 'Rp36.000'])
            ->assertSeeInOrder(['Pajak + layanan', 'Rp6.480', 'Total', 'Rp60.480']);
    }

    public function test_confirm_creates_order_awaiting_payment_with_snapshots_identity_and_note(): void
    {
        [$event, $tiketA, $tiketB, $session] = $this->scenario();
        app(CartService::class)->add($session, $tiketA->id, 1, [], 'Dekat panggung');
        app(CartService::class)->add($session, $tiketB->id, 2);
        $this->bindSession($session);

        Livewire::test('ordering::checkout', ['eventSlug' => $event->slug])
            ->set('customerName', 'Dewi Lestari')
            ->set('whatsapp', '0812-3456-7890')
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertRedirect(route('customer.order.show', ['event' => $event->slug], false));

        $order = Order::query()->with('tenantOrders')->sole();
        $this->assertSame('awaiting_payment', $order->status);
        $this->assertSame('dine_in', $order->service_mode);
        $this->assertSame('Dewi Lestari', $order->customer_snapshot['name']);
        $this->assertSame('6281234567890', $order->customer_snapshot['whatsapp']);
        $this->assertSame('VIP Zone A', $order->seat_snapshot['label']);
        $this->assertSame(60480, $order->grand_total_amount);
        $this->assertCount(2, $order->tenantOrders);
        $this->assertSame(['pending', 'pending'], $order->tenantOrders->pluck('status')->all());
        $this->assertSame('Dekat panggung', OrderItem::query()->withoutGlobalScope('tenant')->where('catalog_id', $tiketA->id)->value('note'));
        $this->assertSame(0, Redis::exists('cart:'.$session->id));
    }

    public function test_identity_is_required_and_whatsapp_must_be_valid(): void
    {
        [$event, $tiketA, , $session] = $this->scenario();
        app(CartService::class)->add($session, $tiketA->id, 1);
        $this->bindSession($session);

        Livewire::test('ordering::checkout', ['eventSlug' => $event->slug])
            ->call('confirm')
            ->assertHasErrors(['customerName' => 'required', 'whatsapp' => 'required'])
            ->set('customerName', 'Dewi')
            ->set('whatsapp', '12345')
            ->call('confirm')
            ->assertHasErrors(['whatsapp' => 'regex']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_unavailable_item_cancels_checkout_and_returns_to_cart(): void
    {
        [$event, $tiketA, $tiketB, $session] = $this->scenario();
        app(CartService::class)->add($session, $tiketA->id, 1);
        app(CartService::class)->add($session, $tiketB->id, 1);
        $this->bindSession($session);

        $component = Livewire::test('ordering::checkout', ['eventSlug' => $event->slug])
            ->set('customerName', 'Dewi')
            ->set('whatsapp', '081234567890');

        Catalog::query()->withoutGlobalScope('tenant')->whereKey($tiketB->id)->update(['is_available' => false]);

        $component->call('confirm')
            ->assertRedirect(route('customer.home', ['event' => $event->slug], false));

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(10, $tiketA->refresh()->stock_qty);
        $this->assertSame('Ada tiket yang tidak dapat dipesan. Perbarui keranjang lalu coba lagi.', session('checkout_error'));

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->assertSee('Item telah habis.');
    }

    public function test_direct_checkout_rejected_while_a_tenant_is_closed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-07-18 09:00', 'Asia/Jakarta'));
        [, $tiketA, , $session] = $this->scenario();
        foreach (range(0, 6) as $day) {
            (new TenantOperatingHour)->forceFill([
                'tenant_id' => $tiketA->tenant_id,
                'day_of_week' => $day,
                'opens_at' => '10:00:00',
                'closes_at' => '21:00:00',
            ])->save();
        }
        app(CartService::class)->add($session, $tiketA->id, 1);

        try {
            app(CheckoutService::class)->checkout($session, 'uc05-closed', null, new CheckoutDetails('dine_in', 'Dewi', '6281234567890'));
            $this->fail('checkout harus ditolak saat loket EO tutup');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('Soundwave Promotor sedang tutup', $e->getMessage());
        }

        $this->assertSame(0, Order::query()->count());
    }

    public function test_checkout_page_redirects_back_when_cart_is_empty(): void
    {
        [$event, , , $session] = $this->scenario();
        $this->bindSession($session);

        Livewire::test('ordering::checkout', ['eventSlug' => $event->slug])
            ->assertRedirect(route('customer.home', ['event' => $event->slug], false));
    }
}

