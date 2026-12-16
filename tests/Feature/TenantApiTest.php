<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_list_and_show_tenants_via_api(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create([
            'event_id' => $event->id,
            'display_name' => 'Alpha Promotor',
            'code' => 'ALPHA',
            'slug' => 'alpha-promotor',
        ]);
        $otherTenant = Tenant::factory()->create(['event_id' => $event->id]);

        $ownEvent = Event::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Konser Alpha']);
        Event::factory()->create(['tenant_id' => $otherTenant->id, 'name' => 'Konser Lain']);

        $this->getJson('/api/v1/admin/tenants')
            ->assertOk()
            ->assertJsonPath('data.0.id', $tenant->id)
            ->assertJsonPath('data.0.display_name', 'Alpha Promotor')
            ->assertJsonPath('data.0.events.0.id', $ownEvent->id)
            ->assertJsonPath('data.0.events.0.name', 'Konser Alpha')
            ->assertJsonCount(1, 'data.0.events');

        $this->getJson("/api/v1/admin/tenants/{$tenant->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $tenant->id)
            ->assertJsonMissingPath('data.event')
            ->assertJsonPath('data.events.0.id', $ownEvent->id)
            ->assertJsonCount(1, 'data.events');
    }

    public function test_can_create_tenant_via_api(): void
    {
        $event = Event::factory()->create();

        $this->postJson('/api/v1/admin/tenants', [
            'display_name' => 'Soundwave Live',
            'code' => 'SOUNDWAVE',
            'slug' => 'soundwave-live',
            'commission_rate' => 12.5,
            'pic_name' => 'Budi Santoso',
            'pic_email' => 'budi@soundwave.test',
            'bank_code' => 'BCA',
            'account_holder' => 'Budi Santoso',
            'account_number' => '1234567890',
        ])
            ->assertCreated()
            ->assertJsonPath('data.display_name', 'Soundwave Live')
            ->assertJsonPath('data.code', 'SOUNDWAVE')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('tenants', [
            'event_id' => $event->id,
            'code' => 'SOUNDWAVE',
            'slug' => 'soundwave-live',
        ]);
    }

    public function test_can_update_tenant_via_api(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create([
            'event_id' => $event->id,
            'display_name' => 'Nama Lama',
            'code' => 'LAMA',
            'slug' => 'nama-lama',
            'status' => 'active',
        ]);

        $this->patchJson("/api/v1/admin/tenants/{$tenant->id}", [
            'display_name' => 'Nama Baru',
            'code' => 'BARU',
            'slug' => 'nama-baru',
            'status' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Nama Baru')
            ->assertJsonPath('data.code', 'BARU')
            ->assertJsonPath('data.status', 'inactive');

        $this->assertTrue(
            AuditLog::query()->where('entity', 'tenant')->where('entity_id', (string) $tenant->id)->where('action', 'updated')->exists()
        );
    }

    public function test_can_delete_tenant_via_api(): void
    {
        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id]);

        $this->deleteJson("/api/v1/admin/tenants/{$tenant->id}")
            ->assertOk()
            ->assertJsonPath('message', 'Tenant berhasil dihapus.');

        $this->assertSoftDeleted('tenants', ['id' => $tenant->id]);
    }
}
