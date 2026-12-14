<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class TenantCatalogManagerTest extends TestCase
{
    use RefreshDatabase;

    private function tenantWithMember(): array
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);
        $user = User::factory()->create(['role' => 'tenant', 'status' => 'active', 'email_verified_at' => now()]);
        UserTenantRole::create(['user_id' => $user->id, 'tenant_id' => $tenant->id, 'role' => 'operator']);

        return [$tenant, $user];
    }

    public function test_menu_manager_page_renders_catalog_component(): void
    {
        [$tenant, $user] = $this->tenantWithMember();

        $this->actingAs($user)
            ->get(route('tenant.catalog-manager', ['tenant' => $tenant->slug]))
            ->assertOk()
            ->assertSee('Kelola Katalog')
            ->assertSeeLivewire('catalog::catalog-manager');
    }

    private function eventFor(Tenant $tenant, array $attrs = []): Event
    {
        return Event::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'category' => 'musik',
            'status' => 'published',
        ], $attrs));
    }

    public function test_member_creates_catalog_with_tenant_id_from_context(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $event = $this->eventFor($tenant);

        Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->set('name', 'Tiket VIP Day 1')
            ->set('eventId', $event->id)
            ->set('ticketCategory', 'vip')
            ->set('basePrice', 150000)
            ->set('stockQty', 50)
            ->call('createCatalog')
            ->assertHasNoErrors();

        $catalog = Catalog::withoutGlobalScope('tenant')->where('name', 'Tiket VIP Day 1')->firstOrFail();
        $this->assertSame($tenant->id, $catalog->tenant_id);
        $this->assertSame($event->id, $catalog->event_id);
        $this->assertSame('VIP', $catalog->category->name);
    }

    public function test_item_only_goes_to_the_selected_event(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $eventA = $this->eventFor($tenant, ['name' => 'Event A']);
        $eventB = $this->eventFor($tenant, ['name' => 'Event B']);

        Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->set('name', 'Tiket A')
            ->set('eventId', $eventA->id)
            ->set('ticketCategory', 'reguler')
            ->call('createCatalog')
            ->assertHasNoErrors();

        $this->assertSame(1, Catalog::withoutGlobalScope('tenant')->where('event_id', $eventA->id)->count());
        $this->assertSame(0, Catalog::withoutGlobalScope('tenant')->where('event_id', $eventB->id)->count());
    }

    public function test_event_is_required_and_must_belong_to_the_tenant(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $otherTenant = Tenant::factory()->create(['event_id' => Event::factory()->create()->id]);
        $foreignEvent = $this->eventFor($otherTenant);
        $cancelled = $this->eventFor($tenant, ['status' => 'cancelled']);

        $component = Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->set('name', 'Tiket X')
            ->set('ticketCategory', 'vip');

        $component->call('createCatalog')->assertHasErrors(['eventId' => 'required']);
        $component->set('eventId', $foreignEvent->id)->call('createCatalog')->assertHasErrors(['eventId' => 'exists']);
        $component->set('eventId', $cancelled->id)->call('createCatalog')->assertHasErrors(['eventId' => 'exists']);

        $this->assertSame(0, Catalog::withoutGlobalScope('tenant')->where('name', 'Tiket X')->count());
    }

    public function test_ticket_category_must_be_one_of_the_defaults(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $event = $this->eventFor($tenant);

        Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->set('name', 'Tiket Y')
            ->set('eventId', $event->id)
            ->set('ticketCategory', 'platinum')
            ->call('createCatalog')
            ->assertHasErrors(['ticketCategory' => 'in']);
    }

    public function test_event_category_filter_limits_the_event_options(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $musik = $this->eventFor($tenant, ['category' => 'musik']);
        $seni = $this->eventFor($tenant, ['category' => 'seni']);

        $component = Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->set('eventId', $seni->id)
            ->call('selectEventCategory', 'musik');

        $component->assertSet('eventId', null);
        $this->assertSame([$musik->id], $component->instance()->events->pluck('id')->all());
    }

    public function test_public_catalog_shows_item_only_on_its_event(): void
    {
        [$tenant] = $this->tenantWithMember();
        $tenant->update(['status' => 'active']);
        $eventA = $this->eventFor($tenant);
        $eventB = $this->eventFor($tenant);
        $category = CatalogCategory::factory()->create(['tenant_id' => $tenant->id]);
        $item = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'event_id' => $eventA->id,
        ]);

        $query = app(\App\Modules\Catalog\Services\PublicCatalogQuery::class);

        $this->assertTrue($query->forEvent($eventA)->contains('id', $item->id));
        $this->assertFalse($query->forEvent($eventB)->contains('id', $item->id));
    }

    public function test_toggle_and_restock_are_atomic_and_audited(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $category = CatalogCategory::factory()->create(['tenant_id' => $tenant->id]);
        $catalog = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'stock_qty' => 5,
            'is_available' => true,
        ]);

        Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->call('toggle', $catalog->id)
            ->call('restock', $catalog->id, 10);

        $catalog->refresh();
        $this->assertFalse($catalog->is_available);
        $this->assertSame(15, $catalog->stock_qty);

        $this->assertSame(1, DB::table('catalog_stock_movements')->where('catalog_id', $catalog->id)->count());
        $this->assertTrue(DB::table('audit_logs')->where('entity', 'catalog')->where('action', 'toggle_availability')->exists());
    }

    public function test_non_member_cannot_access_other_tenant_catalog(): void
    {
        [$tenantA, $userA] = $this->tenantWithMember();
        $tenantB = Tenant::factory()->create(['event_id' => Event::factory()->create()->id]);

        Livewire::actingAs($userA)
            ->test('catalog::catalog-manager', ['tenantId' => $tenantB->id])
            ->assertForbidden();
    }

    public function test_member_can_delete_an_item_and_it_leaves_every_list(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $event = $this->eventFor($tenant);
        $category = CatalogCategory::factory()->create(['tenant_id' => $tenant->id]);
        $item = Catalog::factory()->create([
            'tenant_id' => $tenant->id, 'category_id' => $category->id, 'event_id' => $event->id, 'name' => 'Tiket Salah',
        ]);

        $component = Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->call('restock', $item->id, 10) // membuat riwayat stok (FK RESTRICT) sebelum dihapus
            ->call('deleteCatalog', $item->id)
            ->assertHasNoErrors();

        // Pesan status menyebut nama item, jadi cek daftar datanya, bukan teks halaman.
        $this->assertTrue($component->instance()->catalogs->isEmpty());

        $this->assertSoftDeleted('catalogs', ['id' => $item->id]);
        $this->assertDatabaseHas('catalog_stock_movements', ['catalog_id' => $item->id]);
        $this->assertDatabaseHas('audit_logs', ['entity' => 'catalog', 'entity_id' => (string) $item->id, 'action' => 'delete']);

        $tenant->update(['status' => 'active']);
        $query = app(\App\Modules\Catalog\Services\PublicCatalogQuery::class);
        $this->assertFalse($query->forEvent($event)->contains('id', $item->id));
    }

    public function test_member_cannot_delete_another_tenants_item(): void
    {
        [$tenant, $user] = $this->tenantWithMember();
        $otherTenant = Tenant::factory()->create(['event_id' => Event::factory()->create()->id]);
        $otherCategory = CatalogCategory::factory()->create(['tenant_id' => $otherTenant->id]);
        $foreign = Catalog::factory()->create(['tenant_id' => $otherTenant->id, 'category_id' => $otherCategory->id]);

        // Scope tenant membuat id milik EO lain tidak ditemukan -> 404, dan datanya tidak berubah.
        Livewire::actingAs($user)
            ->test('catalog::catalog-manager', ['tenantId' => $tenant->id])
            ->call('deleteCatalog', $foreign->id)
            ->assertStatus(404);

        $this->assertDatabaseHas('catalogs', ['id' => $foreign->id, 'deleted_at' => null]);
    }
}