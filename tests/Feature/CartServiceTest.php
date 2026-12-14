<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CustomerSession;
use App\Models\Event;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Tenant;
use App\Modules\Ordering\Exceptions\CartException;
use App\Modules\Ordering\Services\CartService;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class CartServiceTest extends TestCase
{
    use RefreshDatabase;

    private function cart(): CartService
    {
        return app(CartService::class);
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

    /** @return array{0: Event, 1: Tenant, 2: Catalog} */
    private function eventWithCatalog(int $price = 10000, int $stock = 50): array
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $catalog = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'base_price' => $price,
            'stock_qty' => $stock,
            'is_available' => true,
        ]);

        return [$event, $tenant, $catalog];
    }

    protected function tearDown(): void
    {
        foreach (CustomerSession::query()->pluck('id') as $id) {
            Redis::del('cart:'.$id);
        }
        parent::tearDown();
    }

    public function test_add_stores_line_in_redis_and_merges_identical_config(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog();
        $session = $this->sessionFor($event);

        $this->cart()->add($session, $catalog->id, 2);
        $this->cart()->add($session, $catalog->id, 3);

        $this->assertSame(1, Redis::exists('cart:'.$session->id));

        $view = $this->cart()->view($session);
        $this->assertCount(1, $view->lines);
        $this->assertSame(5, $view->lines[0]->quantity);
        $this->assertSame(50000, $view->subtotal);
    }

    public function test_add_rejects_catalog_from_another_event(): void
    {
        [, , $catalogA] = $this->eventWithCatalog();
        $otherEvent = Event::factory()->create();
        $sessionOther = $this->sessionFor($otherEvent);

        $this->expectException(CartException::class);
        $this->cart()->add($sessionOther, $catalogA->id, 1);
    }

    public function test_add_rejects_unavailable_or_out_of_stock_catalog(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog();
        $session = $this->sessionFor($event);

        $catalog->update(['is_available' => false]);
        try {
            $this->cart()->add($session, $catalog->id, 1);
            $this->fail('item tidak tersedia seharusnya ditolak');
        } catch (CartException) {
            // diharapkan
        }

        $catalog->update(['is_available' => true, 'stock_qty' => 0]);
        $this->expectException(CartException::class);
        $this->cart()->add($session, $catalog->id, 1);
    }

    public function test_view_recomputes_price_from_database_and_flags_change(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog(price: 10000);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $catalog->id, 2);

        $catalog->update(['base_price' => 15000]);

        $view = $this->cart()->view($session);
        $line = $view->lines[0];
        $this->assertTrue($line->available);
        $this->assertTrue($line->priceChanged());
        $this->assertSame(15000, $line->unitPrice);
        $this->assertSame(30000, $view->subtotal);
    }

    public function test_view_flags_insufficient_stock_and_excludes_from_subtotal(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog(stock: 10);
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $catalog->id, 3);

        $catalog->update(['stock_qty' => 1]);

        $view = $this->cart()->view($session);
        $this->assertFalse($view->lines[0]->available);
        $this->assertContains('insufficient_stock', $view->lines[0]->issues);
        $this->assertSame(0, $view->subtotal);
        $this->assertTrue($view->hasBlockingIssues);
        $this->assertFalse($view->isOrderable());
    }

    public function test_view_flags_catalog_unavailable_when_tenant_suspended(): void
    {
        [$event, $tenant, $catalog] = $this->eventWithCatalog();
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $catalog->id, 1);

        $tenant->update(['status' => 'suspended']);

        $view = $this->cart()->view($session);
        $this->assertFalse($view->lines[0]->available);
        $this->assertContains('catalog_unavailable', $view->lines[0]->issues);
    }

    public function test_set_quantity_zero_removes_and_clear_empties(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog();
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $catalog->id, 2);
        $lineKey = $this->cart()->view($session)->lines[0]->lineKey;

        $this->cart()->setQuantity($session, $lineKey, 0);
        $this->assertTrue($this->cart()->view($session)->isEmpty());
        $this->assertSame(0, Redis::exists('cart:'.$session->id));

        $this->cart()->add($session, $catalog->id, 1);
        $this->cart()->clear($session);
        $this->assertTrue($this->cart()->view($session)->isEmpty());
    }

    public function test_cart_is_isolated_per_session(): void
    {
        [$event, , $catalog] = $this->eventWithCatalog();
        $sessionA = $this->sessionFor($event);
        $sessionB = $this->sessionFor($event);

        $this->cart()->add($sessionA, $catalog->id, 2);

        $this->assertCount(1, $this->cart()->view($sessionA)->lines);
        $this->assertTrue($this->cart()->view($sessionB)->isEmpty());
    }

    public function test_valid_modifier_prices_line_and_cross_tenant_modifier_rejected(): void
    {
        [$event, $tenant, $catalog] = $this->eventWithCatalog(price: 12000);
        $session = $this->sessionFor($event);

        $group = ModifierGroup::factory()->create(['tenant_id' => $tenant->id]);
        $catalog->modifierGroups()->attach($group->id, ['tenant_id' => $tenant->id, 'sort_order' => 1]);
        $option = ModifierOption::factory()->create([
            'tenant_id' => $tenant->id,
            'group_id' => $group->id,
            'price_delta' => 3000,
            'is_available' => true,
        ]);

        $this->cart()->add($session, $catalog->id, 1, [$option->id]);
        $line = $this->cart()->view($session)->lines[0];
        $this->assertSame(3000, $line->modifierTotal);
        $this->assertSame(15000, $line->lineTotal);

        $otherTenant = Tenant::factory()->create(['event_id' => $event->id]);
        $foreignOption = ModifierOption::factory()->create(['tenant_id' => $otherTenant->id]);

        $this->expectException(CartException::class);
        $this->cart()->add($session, $catalog->id, 1, [$foreignOption->id]);
    }

    public function test_adds_item_of_an_event_created_by_the_organizer(): void
    {
        // Event buatan EO: events.tenant_id terisi, sedangkan tenants.event_id menunjuk event platform.
        $platformEvent = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $platformEvent->id]);
        $concert = Event::factory()->create(['tenant_id' => $tenant->id, 'status' => 'published']);
        $catalog = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'event_id' => $concert->id,
            'base_price' => 100000,
            'stock_qty' => 10,
            'is_available' => true,
        ]);
        $session = $this->sessionFor($concert);

        $this->cart()->add($session, $catalog->id, 2);

        $view = $this->cart()->view($session);
        $this->assertSame(2, $view->totalQuantity);
        $this->assertFalse($view->hasBlockingIssues);
    }

    public function test_item_of_another_event_cannot_be_added(): void
    {
        $platformEvent = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $platformEvent->id]);
        $concertA = Event::factory()->create(['tenant_id' => $tenant->id, 'status' => 'published']);
        $concertB = Event::factory()->create(['tenant_id' => $tenant->id, 'status' => 'published']);
        $catalog = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'event_id' => $concertA->id,
            'stock_qty' => 10,
            'is_available' => true,
        ]);

        $this->expectException(CartException::class);
        $this->cart()->add($this->sessionFor($concertB), $catalog->id, 1);
    }

    public function test_deleted_item_blocks_the_cart_line(): void
    {
        [$event, $tenant, $catalog] = $this->eventWithCatalog();
        $session = $this->sessionFor($event);
        $this->cart()->add($session, $catalog->id, 1);

        $catalog->delete(); // soft delete oleh EO

        $view = $this->cart()->view($session);
        $this->assertTrue($view->hasBlockingIssues);
        $this->expectException(CartException::class);
        $this->cart()->add($session, $catalog->id, 1);
    }
}