<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\TenantRegistration;
use App\Models\User;
use App\Models\UserPlatformRole;
use App\Models\UserTenantRole;
use App\Modules\Catalog\Services\PublicCatalogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EoRegistrationApprovalTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $event = Event::factory()->create();
        $admin = User::factory()->create([
            'role' => 'admin',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        UserPlatformRole::create([
            'user_id' => $admin->id,
            'event_id' => $event->id,
            'role' => 'admin',
        ]);

        return $admin;
    }

    public function test_eo_can_submit_registration_with_new_event_and_admin_gets_notification(): void
    {
        $admin = $this->createAdmin();

        $response = $this->post(route('eo.register.store'), [
            'display_name' => 'Indie Sound Promotor',
            'code' => 'INDIE26',
            'registration_type' => 'new_event',
            'event_name' => 'Senja Acoustic Fest 2026',
            'event_venue' => 'GBK Basketball Hall',
            'event_city' => 'Jakarta',
            'event_starts_at' => now()->addMonth()->format('Y-m-d\TH:i'),
            'event_description' => 'Festival musik akustik tahunan.',
            'pic_name' => 'Bima Sakti',
            'pic_email' => 'bima@indiesound.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'bank_code' => 'BCA',
            'account_holder' => 'Bima Sakti',
            'account_number' => '1234567890',
        ]);

        $response->assertRedirect(route('eo.status'));

        $this->assertDatabaseHas('tenant_registrations', [
            'display_name' => 'Indie Sound Promotor',
            'code' => 'INDIE26',
            'event_name' => 'Senja Acoustic Fest 2026',
            'status' => 'pending',
        ]);

        // Event belum masuk ke tabel events sebelum disetujui admin
        $this->assertDatabaseMissing('events', [
            'name' => 'Senja Acoustic Fest 2026',
        ]);

        // Admin menerima notifikasi database
        $this->assertSame(1, $admin->fresh()->unreadNotifications()->count());

        // Admin dapat melihat notifikasi di halaman konfirmasi pendaftaran
        $this->actingAs($admin)
            ->get(route('admin.registrations.index'))
            ->assertOk()
            ->assertSee('Indie Sound Promotor')
            ->assertSee('Senja Acoustic Fest 2026');
    }

    public function test_admin_approving_new_event_saves_event_with_tenant_id_and_shows_in_catalog(): void
    {
        $admin = $this->createAdmin();

        $this->post(route('eo.register.store'), [
            'display_name' => 'Nusantara Live',
            'code' => 'NUSALIVE',
            'registration_type' => 'new_event',
            'event_name' => 'Nusantara Rock Night',
            'event_venue' => 'ICE BSD',
            'event_city' => 'Tangerang',
            'event_starts_at' => now()->addWeeks(3)->format('Y-m-d\TH:i'),
            'pic_name' => 'Dina',
            'pic_email' => 'dina@nusalive.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $registration = TenantRegistration::query()->where('code', 'NUSALIVE')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.registrations.approve', $registration), ['commission_rate' => '12'])
            ->assertRedirect(route('admin.registrations.index'));

        $registration->refresh();
        $this->assertSame('approved', $registration->status);

        $tenant = Tenant::query()->findOrFail($registration->tenant_id);
        $this->assertSame('active', $tenant->status);

        // Event masuk database dengan tenant_id sebagai penanda
        $event = Event::query()->findOrFail($registration->event_id);
        $this->assertSame($tenant->id, $event->tenant_id);
        $this->assertSame('published', $event->status);

        // Pemilik mendapat role owner di tenant
        $eoUser = User::query()->where('email', 'dina@nusalive.test')->firstOrFail();
        $this->assertTrue(UserTenantRole::query()->where(['user_id' => $eoUser->id, 'tenant_id' => $tenant->id, 'role' => 'owner'])->exists());

        // Tampil di katalog utama (/)
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Nusantara Rock Night')
            ->assertSee('Nusantara Live');

        // Jika EO menambah item tiket, langsung tampil di katalog event
        $category = CatalogCategory::factory()->create(['tenant_id' => $tenant->id]);
        $ticket = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'name' => 'Tiket Festival Pass',
            'is_available' => true,
            'stock_qty' => 50,
        ]);

        $this->assertTrue(app(PublicCatalogQuery::class)->browseAll($event)->contains('id', $ticket->id));
        $this->get(route('customer.home', ['event' => $event->slug]))
            ->assertOk()
            ->assertSee('Tiket Festival Pass');
    }

    public function test_eo_can_choose_existing_event_and_admin_can_reject_registration(): void
    {
        $admin = $this->createAdmin();
        $existingEvent = Event::factory()->create(['name' => 'Festival Musik Raya', 'status' => 'active', 'tenant_id' => null]);

        // 1. Pilih event yang sudah ada -> disetujui
        $this->post(route('eo.register.store'), [
            'display_name' => 'Merch Corner',
            'code' => 'MERCH01',
            'registration_type' => 'existing_event',
            'event_id' => $existingEvent->id,
            'pic_name' => 'Rafi',
            'pic_email' => 'rafi@merch.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $reg1 = TenantRegistration::query()->where('code', 'MERCH01')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.registrations.approve', $reg1))->assertRedirect();

        $tenant = Tenant::query()->where('code', 'MERCH01')->firstOrFail();
        $this->assertSame($existingEvent->id, $tenant->event_id);
        $this->assertSame($tenant->id, $existingEvent->fresh()->tenant_id);

        // 2. Pendaftaran lain -> ditolak admin
        $this->post(route('eo.register.store'), [
            'display_name' => 'EO Fiktif',
            'code' => 'FIKTIF',
            'registration_type' => 'new_event',
            'event_name' => 'Konser Fiktif',
            'event_venue' => 'Lapangan',
            'event_city' => 'Bandung',
            'event_starts_at' => now()->addMonth()->format('Y-m-d\TH:i'),
            'pic_name' => 'Anon',
            'pic_email' => 'anon@fiktif.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $reg2 = TenantRegistration::query()->where('code', 'FIKTIF')->firstOrFail();
        $this->actingAs($admin)
            ->post(route('admin.registrations.reject', $reg2), ['rejection_reason' => 'Dokumen EO belum lengkap.'])
            ->assertRedirect();

        $this->assertSame('rejected', $reg2->fresh()->status);
        $this->assertDatabaseMissing('events', ['name' => 'Konser Fiktif']);

        $eoRejected = User::query()->where('email', 'anon@fiktif.test')->firstOrFail();
        $this->actingAs($eoRejected)
            ->get(route('eo.status'))
            ->assertOk()
            ->assertSee('DITOLAK')
            ->assertSee('Dokumen EO belum lengkap.');
    }

    public function test_non_admin_cannot_access_admin_registration_endpoints(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active', 'email_verified_at' => now()]);

        $this->actingAs($customer)
            ->get(route('admin.registrations.index'))
            ->assertForbidden();
    }
}

