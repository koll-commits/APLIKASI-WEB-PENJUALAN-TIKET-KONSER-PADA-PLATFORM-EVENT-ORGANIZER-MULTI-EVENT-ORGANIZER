<?php

namespace Tests\Feature;

use App\Models\Catalog;
use App\Models\CatalogCategory;
use App\Models\Event;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserTenantRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Halaman detail event publik + poster event (unggah/ganti/hapus oleh EO). */
class EventDetailPosterTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(): Tenant
    {
        return Tenant::factory()->create(['event_id' => Event::factory()->create()->id, 'status' => 'active']);
    }

    private function operatorOf(Tenant $tenant): User
    {
        $user = User::factory()->create(['role' => 'tenant', 'status' => 'active', 'email_verified_at' => now()]);
        UserTenantRole::create(['user_id' => $user->id, 'tenant_id' => $tenant->id, 'role' => 'operator']);

        return $user;
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Rock in Jakarta',
            'category' => 'musik',
            'venue' => 'Istora Senayan',
            'city' => 'Jakarta',
            'starts_at' => now()->addMonth()->format('Y-m-d\TH:i'),
            'ends_at' => now()->addMonth()->addHours(4)->format('Y-m-d\TH:i'),
            'description' => 'Festival rock tahunan.',
            'status' => 'draft',
        ], $override);
    }

    private function publishedEvent(array $attrs = []): Event
    {
        return Event::factory()->create(array_merge([
            'name' => 'Nusantara Rock Night',
            'slug' => 'nusantara-rock-night',
            'venue' => 'ICE BSD',
            'city' => 'Tangerang',
            'category' => 'musik',
            'description' => 'Malam konser rock terbesar akhir tahun.',
            'starts_at' => now()->addWeeks(3),
            'ends_at' => now()->addWeeks(3)->addHours(4),
            'status' => 'published',
        ], $attrs));
    }

    public function test_detail_page_shows_full_event_information_and_poster(): void
    {
        $this->publishedEvent(['poster_path' => 'posters/nrn.jpg']);

        $this->get(route('customer.home', ['event' => 'nusantara-rock-night']))
            ->assertOk()
            ->assertSee('Nusantara Rock Night')
            ->assertSee('ICE BSD')
            ->assertSee('Tangerang')
            ->assertSee('Musik')
            ->assertSee('Tentang Event')
            ->assertSee('Malam konser rock terbesar akhir tahun.')
            ->assertSee('storage/posters/nrn.jpg', false);
    }

    public function test_detail_page_lists_tickets_from_every_organizer_without_merchandise_labels(): void
    {
        $event = $this->publishedEvent();
        $eoA = Tenant::factory()->create(['event_id' => $event->id, 'status' => 'active', 'display_name' => 'Nusantara Live']);
        $eoB = Tenant::factory()->create(['event_id' => $event->id, 'status' => 'active', 'display_name' => 'Loket Dua']);
        $event->update(['tenant_id' => $eoA->id]);

        foreach ([[$eoA, 'Tiket Regular'], [$eoB, 'Tiket VIP']] as [$tenant, $name]) {
            $cat = CatalogCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tiket Konser']);
            Catalog::factory()->create(['tenant_id' => $tenant->id, 'category_id' => $cat->id, 'name' => $name, 'is_available' => true, 'stock_qty' => 50]);
        }

        $this->get(route('customer.home', ['event' => 'nusantara-rock-night']))
            ->assertOk()
            ->assertSee('Pilih Tiket')
            ->assertSee('Tiket Regular')
            ->assertSee('Tiket VIP')
            ->assertSee('Nusantara Live')
            ->assertSee('Loket Dua')
            ->assertDontSee('Merchandise')
            ->assertDontSee('Booth');
    }

    public function test_detail_page_shows_empty_ticket_state_when_no_tickets_yet(): void
    {
        $this->publishedEvent();

        $this->get(route('customer.home', ['event' => 'nusantara-rock-night']))
            ->assertOk()
            ->assertSee('Belum ada tiket');
    }

    public function test_detail_page_falls_back_to_gradient_without_poster(): void
    {
        $this->publishedEvent();

        $this->get(route('customer.home', ['event' => 'nusantara-rock-night']))
            ->assertOk()
            ->assertSee('Nusantara Rock Night')
            ->assertDontSee('data-test="event-poster"', false);
    }

    public function test_draft_event_is_not_visible_on_detail_page(): void
    {
        $this->publishedEvent(['name' => 'Event Rahasia', 'slug' => 'event-rahasia', 'status' => 'draft']);

        $this->get(route('customer.home', ['event' => 'event-rahasia']))
            ->assertOk()
            ->assertSee('Event tidak ditemukan')
            ->assertDontSee('Event Rahasia');
    }

    public function test_unknown_event_slug_still_responds_publicly(): void
    {
        $this->get(route('customer.home', ['event' => 'tidak-ada']))
            ->assertOk()
            ->assertSee('Event tidak ditemukan');
    }

    public function test_catalog_card_shows_poster_and_links_to_detail(): void
    {
        $this->publishedEvent(['poster_path' => 'posters/nrn.jpg']);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('storage/posters/nrn.jpg', false)
            ->assertSee(route('customer.home', ['event' => 'nusantara-rock-night']), false)
            ->assertSee('Lihat Detail');
    }

    public function test_operator_can_upload_poster_when_creating_event(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));

        $this->post(route('tenant.concerts.store', ['tenant' => $tenant->slug]), $this->payload([
            'poster' => UploadedFile::fake()->image('poster.jpg', 1200, 675)->size(500),
        ]))->assertRedirect(route('tenant.concerts.index', ['tenant' => $tenant->slug]));

        $event = Event::query()->where('slug', 'rock-in-jakarta')->firstOrFail();
        $this->assertNotNull($event->poster_path);
        Storage::disk('public')->assertExists($event->poster_path);
    }

    public function test_event_can_be_created_without_poster(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));

        $this->post(route('tenant.concerts.store', ['tenant' => $tenant->slug]), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertNull(Event::query()->where('slug', 'rock-in-jakarta')->firstOrFail()->poster_path);
    }

    public function test_poster_must_be_a_small_image(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));
        $url = route('tenant.concerts.store', ['tenant' => $tenant->slug]);

        $this->post($url, $this->payload(['poster' => UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf')]))
            ->assertSessionHasErrors('poster');

        $this->post($url, $this->payload(['poster' => UploadedFile::fake()->image('besar.jpg')->size(3000)]))
            ->assertSessionHasErrors('poster');

        $this->assertSame(0, Event::query()->where('tenant_id', $tenant->id)->count());
    }

    public function test_replacing_poster_deletes_the_old_file(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));

        Storage::disk('public')->put('posters/lama.jpg', 'x');
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id, 'status' => 'draft', 'poster_path' => 'posters/lama.jpg',
        ]);

        $this->patch(route('tenant.concerts.update', ['tenant' => $tenant->slug, 'concert' => $event->id]), $this->payload([
            'poster' => UploadedFile::fake()->image('baru.png', 800, 450),
        ]))->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertNotSame('posters/lama.jpg', $event->poster_path);
        Storage::disk('public')->assertMissing('posters/lama.jpg');
        Storage::disk('public')->assertExists($event->poster_path);
    }

    public function test_poster_can_be_removed_and_is_kept_when_not_touched(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));

        Storage::disk('public')->put('posters/ada.jpg', 'x');
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id, 'status' => 'draft', 'poster_path' => 'posters/ada.jpg',
        ]);
        $url = route('tenant.concerts.update', ['tenant' => $tenant->slug, 'concert' => $event->id]);

        // Simpan tanpa menyentuh poster -> poster tetap.
        $this->patch($url, $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('posters/ada.jpg', $event->fresh()->poster_path);
        Storage::disk('public')->assertExists('posters/ada.jpg');

        // Centang "hapus poster" -> file dan kolom hilang.
        $this->patch($url, $this->payload(['remove_poster' => '1']))->assertSessionHasNoErrors();
        $this->assertNull($event->fresh()->poster_path);
        Storage::disk('public')->assertMissing('posters/ada.jpg');
    }

    public function test_deleting_a_draft_event_also_deletes_its_poster(): void
    {
        Storage::fake('public');
        $tenant = $this->tenant();
        $this->actingAs($this->operatorOf($tenant));

        Storage::disk('public')->put('posters/hapus.jpg', 'x');
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id, 'status' => 'draft', 'poster_path' => 'posters/hapus.jpg',
        ]);

        $this->delete(route('tenant.concerts.destroy', ['tenant' => $tenant->slug, 'concert' => $event->id]))
            ->assertRedirect();

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        Storage::disk('public')->assertMissing('posters/hapus.jpg');
    }
}
