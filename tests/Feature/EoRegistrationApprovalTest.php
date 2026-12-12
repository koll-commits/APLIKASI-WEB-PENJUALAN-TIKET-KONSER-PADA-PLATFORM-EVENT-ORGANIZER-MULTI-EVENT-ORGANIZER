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
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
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

    /** @return array<string, string> */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'display_name' => 'Indie Sound Promotor',
            'event_category' => 'musik',
            'event_description' => 'Rencana festival musik akustik.',
            'pic_name' => 'Bima Sakti',
            'pic_email' => 'bima@indiesound.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'bank_code' => 'BCA',
            'account_holder' => 'Bima Sakti',
            'account_number' => '1234567890',
        ], $overrides);
    }

    private function verifyPic(string $email): User
    {
        $user = User::query()->where('email', $email)->firstOrFail();
        $user->markEmailAsVerified();

        return $user->fresh();
    }

    public function test_eo_registers_tenant_only_with_category_and_admin_gets_notification(): void
    {
        $admin = $this->createAdmin();

        $response = $this->post(route('eo.register.store'), $this->payload());

        // PIC belum verifikasi email -> diarahkan ke halaman verifikasi.
        $response->assertRedirect(route('verification.notice'));

        $this->assertDatabaseHas('tenant_registrations', [
            'display_name' => 'Indie Sound Promotor',
            'registration_type' => 'tenant_only',
            'event_category' => 'musik',
            'status' => 'pending',
        ]);

        // Belum ada event/tenant sebelum Admin menyetujui.
        $this->assertDatabaseCount('tenants', 0);
        $this->assertSame(1, Event::query()->count()); // hanya event milik createAdmin()

        // Akun PIC dibuat tapi emailnya belum terverifikasi.
        $this->assertNull(User::query()->where('email', 'bima@indiesound.test')->firstOrFail()->email_verified_at);

        $this->assertSame(1, $admin->fresh()->unreadNotifications()->count());

        $this->actingAs($admin)
            ->get(route('admin.registrations.index'))
            ->assertOk()
            ->assertSee('Indie Sound Promotor')
            ->assertSee('Musik')
            ->assertSee('Email belum diverifikasi');
    }

    public function test_registration_sends_verification_email_to_pic(): void
    {
        $this->createAdmin();
        Notification::fake();

        $this->post(route('eo.register.store'), $this->payload());

        Notification::assertSentTo(
            User::query()->where('email', 'bima@indiesound.test')->firstOrFail(),
            VerifyEmail::class,
        );
    }

    public function test_registration_requires_a_valid_category_and_no_event_details(): void
    {
        $this->createAdmin();

        $this->post(route('eo.register.store'), $this->payload(['event_category' => 'olahraga-ekstrem']))
            ->assertSessionHasErrors('event_category');

        $this->post(route('eo.register.store'), $this->payload(['event_category' => '']))
            ->assertSessionHasErrors('event_category');

        $this->assertDatabaseCount('tenant_registrations', 0);

        // Tanpa isian event sama sekali (hanya kategori) pendaftaran valid.
        $this->post(route('eo.register.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('tenant_registrations', 1);
    }

    public function test_admin_cannot_approve_while_pic_email_is_unverified(): void
    {
        $admin = $this->createAdmin();
        $this->post(route('eo.register.store'), $this->payload(['display_name' => 'Nusantara Live', 'pic_email' => 'dina@nusalive.test']));

        $registration = TenantRegistration::query()->where('display_name', 'Nusantara Live')->firstOrFail();

        $this->actingAs($admin)
            ->from(route('admin.registrations.index'))
            ->post(route('admin.registrations.approve', $registration))
            ->assertSessionHasErrors('registration');

        $this->assertSame('pending', $registration->fresh()->status);
        $this->assertDatabaseCount('tenants', 0);
    }

    public function test_approving_without_chosen_event_creates_draft_event_hidden_from_catalog(): void
    {
        $admin = $this->createAdmin();
        $this->post(route('eo.register.store'), $this->payload(['display_name' => 'Banyuwangi Fest', 'pic_email' => 'zakky@bwi.test']));
        $this->verifyPic('zakky@bwi.test');

        $registration = TenantRegistration::query()->where('display_name', 'Banyuwangi Fest')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.registrations.approve', $registration), ['commission_rate' => '12'])
            ->assertRedirect(route('admin.registrations.index'));

        $registration->refresh();
        $this->assertSame('approved', $registration->status);

        $tenant = Tenant::query()->findOrFail($registration->tenant_id);
        $this->assertSame('active', $tenant->status);

        // Event kosong berstatus draft, dimiliki tenant, membawa kategori pilihan.
        $event = Event::query()->findOrFail($registration->event_id);
        $this->assertSame('draft', $event->status);
        $this->assertSame('musik', $event->category);
        $this->assertSame($tenant->id, $event->tenant_id);
        $this->assertSame($event->id, $tenant->event_id);

        // Pemilik mendapat role owner.
        $eoUser = User::query()->where('email', 'zakky@bwi.test')->firstOrFail();
        $this->assertTrue(UserTenantRole::query()->where(['user_id' => $eoUser->id, 'tenant_id' => $tenant->id, 'role' => 'owner'])->exists());

        // Draft tidak tampil di katalog publik.
        $this->get(route('home'))->assertOk()->assertDontSee('Banyuwangi Fest');
    }

    public function test_admin_can_assign_an_existing_event_to_the_tenant(): void
    {
        $admin = $this->createAdmin();
        $existing = Event::factory()->create(['name' => 'Festival Musik Raya', 'status' => 'active', 'tenant_id' => null]);

        $this->post(route('eo.register.store'), $this->payload(['display_name' => 'Merch Corner', 'pic_email' => 'rafi@merch.test']));
        $this->verifyPic('rafi@merch.test');

        $registration = TenantRegistration::query()->where('display_name', 'Merch Corner')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.registrations.approve', $registration), ['event_id' => $existing->id])
            ->assertRedirect(route('admin.registrations.index'));

        $tenant = Tenant::query()->findOrFail($registration->fresh()->tenant_id);
        $this->assertSame($existing->id, $tenant->event_id);
        $this->assertSame($tenant->id, $existing->fresh()->tenant_id);
        $this->assertDatabaseMissing('events', ['status' => 'draft']);
    }

    public function test_admin_can_reject_registration_and_eo_sees_reason(): void
    {
        $admin = $this->createAdmin();
        $this->post(route('eo.register.store'), $this->payload(['display_name' => 'EO Fiktif', 'pic_email' => 'anon@fiktif.test']));
        $eoRejected = $this->verifyPic('anon@fiktif.test');

        $registration = TenantRegistration::query()->where('display_name', 'EO Fiktif')->firstOrFail();

        $this->actingAs($admin)
            ->post(route('admin.registrations.reject', $registration), ['rejection_reason' => 'Dokumen EO belum lengkap.'])
            ->assertRedirect();

        $this->assertSame('rejected', $registration->fresh()->status);
        $this->assertDatabaseCount('tenants', 0);

        $this->actingAs($eoRejected)
            ->get(route('eo.status'))
            ->assertOk()
            ->assertSee('DITOLAK')
            ->assertSee('Dokumen EO belum lengkap.');
    }

    /** Pendaftaran lama (new_event) tetap bisa disetujui dan langsung tampil di katalog. */
    public function test_legacy_new_event_registration_still_publishes_event_to_catalog(): void
    {
        $admin = $this->createAdmin();
        $pic = User::factory()->create(['email' => 'dina@nusalive.test', 'role' => 'tenant', 'status' => 'active', 'email_verified_at' => now()]);

        $registration = TenantRegistration::create([
            'user_id' => $pic->id,
            'display_name' => 'Nusantara Live',
            'code' => 'NUSALIVE',
            'slug' => 'nusantara-live',
            'pic_name' => 'Dina',
            'pic_email' => 'dina@nusalive.test',
            'registration_type' => 'new_event',
            'event_name' => 'Nusantara Rock Night',
            'event_venue' => 'ICE BSD',
            'event_city' => 'Tangerang',
            'event_starts_at' => now()->addWeeks(3),
            'status' => 'pending',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.registrations.approve', $registration), ['commission_rate' => '12'])
            ->assertRedirect(route('admin.registrations.index'));

        $registration->refresh();
        $tenant = Tenant::query()->findOrFail($registration->tenant_id);
        $event = Event::query()->findOrFail($registration->event_id);

        $this->assertSame('published', $event->status);
        $this->assertSame($tenant->id, $event->tenant_id);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Nusantara Rock Night')
            ->assertSee('Nusantara Live');

        $category = CatalogCategory::factory()->create(['tenant_id' => $tenant->id]);
        $ticket = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'category_id' => $category->id,
            'name' => 'Tiket Festival Pass',
            'is_available' => true,
            'stock_qty' => 50,
        ]);

        $this->assertTrue(app(PublicCatalogQuery::class)->browseAll($event)->contains('id', $ticket->id));
    }

    public function test_non_admin_cannot_access_admin_registration_endpoints(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'status' => 'active', 'email_verified_at' => now()]);

        $this->actingAs($customer)
            ->get(route('admin.registrations.index'))
            ->assertForbidden();
    }
}
