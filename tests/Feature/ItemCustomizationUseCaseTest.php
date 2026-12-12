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
use App\Modules\Ordering\Services\ResolveCustomerSession;
use App\Support\Tokens\OpaqueToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Livewire\Livewire;
use Tests\TestCase;

class ItemCustomizationUseCaseTest extends TestCase
{
    use RefreshDatabase;

    private CustomerSession $session;
    private Catalog $catalog;
    private ModifierOption $regular;
    private ModifierOption $vip;
    private ModifierOption $backstage;
    private ModifierOption $merchBundle;

    protected function setUp(): void
    {
        parent::setUp();

        $event = Event::factory()->create();
        $tenant = Tenant::factory()->create(['event_id' => $event->id, 'display_name' => 'Soundwave Promotor']);
        $this->catalog = Catalog::factory()->create([
            'tenant_id' => $tenant->id,
            'name' => 'Festival Pass',
            'base_price' => 150000,
            'stock_qty' => 10,
        ]);

        $tier = ModifierGroup::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Tier', 'min_select' => 1, 'max_select' => 1]);
        $addon = ModifierGroup::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Add-on', 'min_select' => 0, 'max_select' => 2]);
        $this->catalog->modifierGroups()->attach([
            $tier->id => ['tenant_id' => $tenant->id, 'sort_order' => 1],
            $addon->id => ['tenant_id' => $tenant->id, 'sort_order' => 2],
        ]);

        $option = fn (ModifierGroup $group, string $name, int $delta, bool $available = true): ModifierOption => ModifierOption::factory()->create([
            'tenant_id' => $tenant->id,
            'group_id' => $group->id,
            'name' => $name,
            'price_delta' => $delta,
            'is_available' => $available,
        ]);

        $this->regular = $option($tier, 'Reguler', 0);
        $this->vip = $option($tier, 'VIP', 50000);
        $this->backstage = $option($addon, 'Backstage Pass', 30000);
        $this->merchBundle = $option($addon, 'Merch Bundle', 40000, false);

        $this->session = new CustomerSession;
        $this->session->forceFill([
            'event_id' => $event->id,
            'session_token_hash' => OpaqueToken::issue(32)['hash'],
            'status' => 'active',
            'expires_at' => now()->addHours(4),
        ])->save();

        $this->app->instance(ResolveCustomerSession::class, new class($this->session) extends ResolveCustomerSession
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
        Redis::del('cart:'.$this->session->id);
        parent::tearDown();
    }

    public function test_form_shows_required_and_optional_groups_with_sold_out_option_disabled(): void
    {
        Livewire::test('ordering::item-customizer')
            ->dispatch('customize-item', catalogId: $this->catalog->id)
            ->assertSee('Festival Pass')
            ->assertSee('WAJIB · PILIH 1')
            ->assertSee('opsional, maks 2')
            ->assertSet("multi.{$this->backstage->group_id}", [])
            ->assertSet("single.{$this->regular->group_id}", null)
            ->assertSeeInOrder(['Merch Bundle', 'HABIS'])
            ->assertSeeHtml('value="'.$this->merchBundle->id.'" disabled');
    }

    public function test_required_group_must_be_chosen_before_saving(): void
    {
        Livewire::test('ordering::item-customizer')
            ->dispatch('customize-item', catalogId: $this->catalog->id)
            ->call('confirm')
            ->assertSee('Pilih minimal 1 opsi Tier.')
            ->assertNotDispatched('cart-updated');

        $this->assertTrue(app(CartService::class)->view($this->session)->isEmpty());
    }

    public function test_final_price_is_base_plus_modifiers_and_configuration_is_saved(): void
    {
        Livewire::test('ordering::item-customizer')
            ->dispatch('customize-item', catalogId: $this->catalog->id)
            ->set("single.{$this->regular->group_id}", (string) $this->regular->id)
            ->set("multi.{$this->backstage->group_id}", [(string) $this->backstage->id])
            ->set('note', 'Kursi dekat panggung.')
            ->call('increment')
            ->assertSee('Rp360.000') // (150.000 + 0 + 30.000) × 2
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertDispatched('cart-updated');

        $line = app(CartService::class)->view($this->session)->lines[0];
        $this->assertSame(2, $line->quantity);
        $this->assertSame(30000, $line->modifierTotal);
        $this->assertSame(360000, $line->lineTotal);
        $this->assertSame('Kursi dekat panggung.', $line->note);
        $this->assertEqualsCanonicalizing(['Reguler', 'Backstage Pass'], array_column($line->modifiers, 'name'));
    }

    public function test_note_is_stripped_of_html_and_limited_to_200_characters(): void
    {
        app(CartService::class)->add($this->session, $this->catalog->id, 1, [$this->vip->id], '<script>alert(1)</script><b>Area tengah</b>');
        $this->assertSame('alert(1)Area tengah', app(CartService::class)->view($this->session)->lines[0]->note);

        Livewire::test('ordering::item-customizer')
            ->dispatch('customize-item', catalogId: $this->catalog->id)
            ->set("single.{$this->regular->group_id}", (string) $this->regular->id)
            ->set('note', str_repeat('a', 201))
            ->call('confirm')
            ->assertHasErrors(['note' => 'max']);
    }

    public function test_selection_rules_reject_too_many_sold_out_and_unattached_options(): void
    {
        $cart = app(CartService::class);
        $second = ModifierOption::factory()->create([
            'tenant_id' => $this->catalog->tenant_id,
            'group_id' => $this->regular->group_id,
            'name' => 'VVIP',
            'price_delta' => 100000,
        ]);

        foreach ([
            [[$this->regular->id, $second->id], 'Pilih maksimal 1 opsi Tier.'],
            [[$this->regular->id, $this->merchBundle->id], 'Pilihan tambahan tidak tersedia.'],
        ] as [$ids, $message]) {
            try {
                $cart->add($this->session, $this->catalog->id, 1, $ids);
                $this->fail('Pilihan seharusnya ditolak: '.$message);
            } catch (CartException $e) {
                $this->assertSame($message, $e->getMessage());
            }
        }

        $unattached = ModifierGroup::factory()->create(['tenant_id' => $this->catalog->tenant_id]);
        $stray = ModifierOption::factory()->create(['tenant_id' => $this->catalog->tenant_id, 'group_id' => $unattached->id]);
        $this->expectExceptionMessage('Pilihan tambahan tidak tersedia.');
        $cart->add($this->session, $this->catalog->id, 1, [$this->regular->id, $stray->id]);
    }
}