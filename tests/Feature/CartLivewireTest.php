<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\Tenant;
use App\Modules\Ordering\Services\CartService;
use App\Modules\Ordering\Services\ResolveCustomerSession;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Tests\TestCase;

class CartLivewireTest extends TestCase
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

    public function test_customer_landing_renders_catalog_and_cart_module_components(): void
    {
        $event = Event::factory()->create();

        $this->get(route('customer.home', ['event' => $event->slug]))
            ->assertOk()
            ->assertSeeLivewire('catalog::catalog-browser')
            ->assertSeeLivewire('ordering::cart');
    }

    public function test_cart_without_session_shows_empty_state_and_add_is_noop(): void
    {
        $event = Event::factory()->create();
        $this->bindSession(null);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->call('add', 999)
            ->assertSee('Belum ada sesi');
    }

    public function test_add_event_adds_line_and_renders_subtotal(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 12000, 'stock_qty' => 5]);
        $session = $this->sessionFor($event);
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->call('add', $catalog->id)
            ->assertSee($catalog->name)
            ->assertSee('12.000');

        $this->assertSame(1, Redis::exists('cart:'.$session->id));
    }

    public function test_increment_and_remove_update_cart(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id, 'base_price' => 10000, 'stock_qty' => 20]);
        $session = $this->sessionFor($event);
        app(CartService::class)->add($session, $catalog->id, 1);
        $lineKey = app(CartService::class)->view($session)->lines[0]->lineKey;
        $this->bindSession($session);

        Livewire::test('ordering::cart', ['eventSlug' => $event->slug])
            ->call('increment', $lineKey)
            ->assertSee('20.000')
            ->call('remove', $lineKey)
            ->assertSee('Keranjang kosong');
    }

    public function test_catalog_add_button_dispatches_cart_event(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create(['tenant_id' => $tenant->id]);

        Livewire::test('catalog::catalog-browser', ['eventSlug' => $event->slug])
            ->call('add', $catalog->id)
            ->assertDispatched('cart-add', catalogId: $catalog->id);
    }
}