<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\ModifierGroup;
use App\Models\Tenant;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Tests\TestCase;

class CartUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private function sessionFor(Event $event): CustomerSession
    {
        $session = new CustomerSession;
        $session->forceFill([
            'event_id' => $event->id,
            'session_token_hash' => OpaqueToken::issue(32)['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        return $session;
    }

    private function bindSession(?CustomerSession $session): void
    {
        $this->app->instance(ResolveCustomerSession::class, new class($session) extends ResolveCustomerSession
        {
            public function __construct(private ?CustomerSession $stub) {}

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

    public function test_cart_groups_lines_per_tenant_with_tax_and_service_fee(): void
    {
        $event = Event::factory()->create(['tax_rate' => 0.1000, 'service_fee_rate' => 0.0200]);
        $promotorA = Tenant::factory()->create(['event_id' => $event->id, 'display_name' => 'Soundwave Promotor']);
        $promotorB = Tenant::factory()->create(['event_id' => $event->id, 'display_name' => 'Merch Store']);
        $tiket = Catalog::factory()->create(['tenant_id' => $promotorA->id, 'base_price' => 18000, 'stock_qty' => 10]);
        $kaos = Catalog::factory()->create(['tenant_id' => $promotorB->id, 'base_price' => 18000, 'stock_qty' => 10]);

        $session = $this->sessionFor($event);
        app(CartService::class)->add($session, $tiket->id, 1);
        app(CartService::class)->add($session, $kaos->id, 2);

        $view = app(CartService::class)->view($session);
        $groups = $view->tenantGroups();
        $this->assertCount(2, $groups);
        $this->assertSame([18000, 36000], array_column($groups, 'subtotal'));
        $this->assertSame(54000, $view->subtotal);
        $this->assertSame(5400, $view->taxAmount);
        $this->assertSame(1080, $view->serviceFeeAmount);
        $this->assertSame(60480, $view->grandTotal());

        $this->bindSession($session);
        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->assertSeeInOrder(['Soundwave Promotor', 'Subtotal Rp18.000', 'Merch Store', 'Subtotal Rp36.000'])
            ->assertSeeInOrder(['Subtotal (2 tenant)', 'Rp54.000', 'Pajak', 'Rp5.400', 'Biaya layanan', 'Rp1.080', 'Total', 'Rp60.480']);
    }

    public function test_sold_out_catalog_is_rejected_with_message(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 0]);
        $session = $this->sessionFor($event);
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->call('add', $catalog->id)
            ->assertSee('Item telah habis.')
            ->assertSee('Keranjang kosong');
    }

    public function test_checkout_button_is_disabled_when_cart_becomes_empty(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 5]);
        $session = $this->sessionFor($event);
        app(CartService::class)->add($session, $catalog->id, 1);
        $lineKey = app(CartService::class)->view($session)->lines[0]->lineKey;
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->assertDontSeeHtml('disabled data-test="checkout-button"')
            ->call('decrement', $lineKey)
            ->assertSee('Keranjang kosong')
            ->assertSeeHtml('disabled data-test="checkout-button"');
    }

    public function test_cart_survives_reload_for_at_least_thirty_minutes(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 5]);
        $session = $this->sessionFor($event);
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])->call('add', $catalog->id);
        $this->assertGreaterThanOrEqual(1800, Redis::ttl('cart:'.$session->id));
        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])->assertSee($catalog->name);
    }

    public function test_catalog_with_active_modifier_group_opens_customization_form(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'stock_qty' => 5]);
        $group = ModifierGroup::factory()->create(['tenant_id' => $tenant->id, 'min_select' => 1]);
        $catalog->modifierGroups()->attach($group->id, ['tenant_id' => $tenant->id, 'sort_order' => 1]);
        $session = $this->sessionFor($event);
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->call('add', $catalog->id)
            ->assertDispatched('customize-item', catalogId: $catalog->id)
            ->assertSee('Keranjang kosong');
    }
}