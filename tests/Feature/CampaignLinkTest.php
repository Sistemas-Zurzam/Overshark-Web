<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Order;
use App\Models\CampaignLink;
use App\Models\User;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlacesWebOrders;
use Tests\TestCase;

/** Enlaces de campaña: «/c/{slug}» lleva al combo, conserva los UTM y cuenta las visitas. */
class CampaignLinkTest extends TestCase
{
    use PlacesWebOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function combo(string $name = '5 clásicos waffle'): Combo
    {
        return Combo::query()->create(['name' => $name, 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
    }

    public function test_the_campaign_details_page_takes_the_payment_and_places_the_order_in_one_request(): void
    {
        $this->setUpShop();
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        $this->get('/c/meta');
        $this->addToCart();

        // Datos y pago en la misma pantalla.
        $page = $this->get(route('web.checkout.personal'))->assertOk()->assertSee('name="method"', false)->assertSee('name="pay_now"', false);
        $total = $page->viewData('total');

        // Al enviar, el pedido se crea en la misma petición (no pasa por la pantalla de pago).
        $this->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => number_format($total, 2, '.', ''),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, Order::query()->count());
    }

    public function test_the_panel_creates_a_link_with_a_readable_slug(): void
    {
        $combo = $this->combo();

        $this->admin()->post(route('admin.campanas.store'), ['name' => 'Meta mayo', 'combo_id' => $combo->id])
            ->assertSessionHas('status');

        $link = CampaignLink::query()->firstOrFail();
        $this->assertSame('meta-mayo', $link->slug);
        $this->assertSame($combo->id, $link->combo_id);
        $this->assertTrue($link->active);
    }

    public function test_the_link_opens_a_landing_for_the_combo_without_redirect_and_keeps_the_utm(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta mayo', 'slug' => 'meta-mayo', 'combo_id' => $combo->id, 'active' => true]);

        $this->get('/c/meta-mayo?utm_source=meta&utm_campaign=mayo')
            ->assertOk()
            ->assertSee($combo->name)
            ->assertSee('noindex', false)
            ->assertDontSee('Seguir comprando')
            ->assertDontSee('Todos los combos');

        $this->assertSame(1, CampaignLink::query()->where('slug', 'meta-mayo')->value('clicks'));
    }

    public function test_the_landing_has_no_store_menu(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->get('/c/meta')->assertOk()->assertDontSee('os-mnav', false)->assertDontSee('Nuestras marcas', false);
    }

    public function test_an_inactive_or_unknown_link_does_not_open(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Pausado', 'slug' => 'pausado', 'combo_id' => $combo->id, 'active' => false]);

        $this->get('/c/pausado')->assertNotFound();
        $this->get('/c/no-existe')->assertNotFound();
    }

    public function test_repeated_names_get_a_new_slug(): void
    {
        $combo = $this->combo();
        $this->admin()->post(route('admin.campanas.store'), ['name' => 'Meta', 'combo_id' => $combo->id]);
        $this->admin()->post(route('admin.campanas.store'), ['name' => 'Meta', 'combo_id' => $combo->id]);

        $this->assertSame(['meta', 'meta-2'], CampaignLink::query()->orderBy('id')->pluck('slug')->all());
    }

    public function test_the_panel_page_lists_the_links(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta mayo', 'slug' => 'meta-mayo', 'combo_id' => $combo->id, 'active' => true]);

        $this->admin()->get(route('admin.campanas.index'))
            ->assertOk()
            ->assertSee('Meta mayo')
            ->assertSee('/c/meta-mayo');
    }

    private function variant(string $color, string $size, int $stock, string $name = 'POLO JERSEY'): \App\Models\Admin\Producto
    {
        return \App\Models\Admin\Producto::query()->create(['name' => $name, 'color' => $color, 'talla' => $size, 'stock' => $stock, 'price' => 40, 'imagen' => 'https://cdn.test/'.$color.'.jpg', 'zazu_company_id' => 1]);
    }

    private function linkWithRemate(): CampaignLink
    {
        return CampaignLink::query()->create([
            'name' => 'Meta', 'slug' => 'meta', 'combo_id' => $this->combo()->id, 'active' => true,
            'remate' => [['product' => 'POLO JERSEY', 'price' => 9]],
        ]);
    }

    public function test_the_remate_only_shows_for_the_visitor_who_came_through_the_link(): void
    {
        $this->variant('NEGRO', 'M', 5);
        $link = $this->linkWithRemate();

        $this->assertNull(\App\Support\CampaignRemate::offer());

        $this->get('/c/'.$link->slug);
        $this->assertSame($link->id, session(\App\Support\CampaignRemate::SESSION));
    }

    public function test_the_remate_adds_the_chosen_units_at_the_remate_price(): void
    {
        $this->variant('NEGRO', 'M', 5);
        $this->variant('BLANCO', 'M', 5);
        $link = $this->linkWithRemate();

        $response = $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id])
            ->post(route('web.campaign.remate'), ['items' => [0 => ['qty' => 3, 'talla' => 'M']]]);
        $response->assertSessionHasNoErrors();
        $line = collect(session('cart.items'))->first(fn ($item) => ($item['pack'] ?? false) === true);
        $this->assertSame(27.0, (float) $line['price']);
        $this->assertCount(3, $line['selections']);
    }

    public function test_the_remate_keeps_its_full_price_in_the_cart_and_at_checkout(): void
    {
        $this->variant('NEGRO', 'M', 5);
        $this->variant('BLANCO', 'M', 5);
        $link = $this->linkWithRemate();

        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id])
            ->post(route('web.campaign.remate'), ['items' => [0 => ['qty' => 3, 'talla' => 'M']]])
            ->assertSessionHasNoErrors();

        // El combo del remate guarda S/ 9 por prenda: el resumen no debe «corregir» la línea de 3 prendas a S/ 9.
        $summary = Checkout::summary();
        $this->assertSame([], $summary['priceChanges']);
        $this->assertSame(27.0, $summary['net']);
        $line = collect(session('cart.items'))->first(fn ($item) => ($item['pack'] ?? false) === true);
        $this->assertSame(27.0, (float) $line['price']);

        $cart = Checkout::verifyCart();
        $this->assertNull($cart['error']);
        $this->assertSame(27.0, (float) $cart['lines']->first()['price']);
        $this->assertSame(27.0, (float) $cart['lines']->first()['total']);
    }

    public function test_the_remate_refuses_more_units_than_the_stock(): void
    {
        $this->variant('NEGRO', 'M', 1);
        $link = $this->linkWithRemate();

        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id])
            ->post(route('web.campaign.remate'), ['items' => [0 => ['qty' => 2, 'talla' => 'M']]])
            ->assertSessionHasErrors('remate');
    }

    public function test_the_panel_saves_the_remate_items(): void
    {
        $combo = $this->combo();
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->admin()->patch(route('admin.campanas.remate', $link), ['items' => [
            0 => ['product' => 'POLO JERSEY', 'price' => '9'],
            1 => ['product' => '', 'price' => ''],
        ]])->assertSessionHas('status');

        $this->assertSame([['product' => 'POLO JERSEY', 'price' => 9.0]], $link->refresh()->remateItems());
    }

    public function test_the_panel_saves_the_size_chart_and_the_landing_shows_it(): void
    {
        $combo = $this->combo();
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->get('/c/meta')->assertOk()->assertDontSee('data-cp-guide-open', false);

        $this->admin()->patch(route('admin.campanas.medidas', $link), ['medidas' => [
            'M' => ['largo' => '70', 'ancho' => '52', 'manga' => '21', 'hombros' => '46.5'],
            'L' => ['largo' => '72', 'ancho' => '', 'manga' => '', 'hombros' => ''],
        ]])->assertSessionHasNoErrors()->assertSessionHas('status');

        // Solo sale la talla con sus cuatro medidas.
        $this->assertSame(['M' => ['largo' => 70.0, 'ancho' => 52.0, 'manga' => 21.0, 'hombros' => 46.5]], $link->refresh()->sizeChart());
        $this->get('/c/meta')->assertOk()
            ->assertSee('data-cp-guide-open', false)
            ->assertSee('data-cp-guide-size="M"', false)
            ->assertDontSee('data-cp-guide-size="L"', false)
            ->assertSee('46.5');
    }

    public function test_the_panel_edits_name_address_combo_and_landing_copy(): void
    {
        $combo = $this->combo();
        $other = $this->combo('Otro combo');
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->admin()->patch(route('admin.campanas.update', $link), [
            'name' => 'Meta junio', 'slug' => 'meta-junio', 'combo_id' => $other->id,
            'headline' => 'Llévate 5 polos', 'intro' => 'Solo por este enlace.',
        ])->assertSessionHas('status');

        $link->refresh();
        $this->assertSame('meta-junio', $link->slug);
        $this->assertSame($other->id, $link->combo_id);
        $this->assertSame('Llévate 5 polos', $link->headline);

        $this->get('/c/meta-junio')->assertOk()->assertSee('Llévate 5 polos')->assertSee('Solo por este enlace.');
    }

    public function test_the_panel_rejects_a_duplicate_or_invalid_address(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'A', 'slug' => 'a', 'combo_id' => $combo->id, 'active' => true]);
        $link = CampaignLink::query()->create(['name' => 'B', 'slug' => 'b', 'combo_id' => $combo->id, 'active' => true]);

        $this->admin()->patch(route('admin.campanas.update', $link), ['name' => 'B', 'slug' => 'a', 'combo_id' => $combo->id])
            ->assertSessionHasErrors('slug');
        $this->admin()->patch(route('admin.campanas.update', $link), ['name' => 'B', 'slug' => 'Mal Slug', 'combo_id' => $combo->id])
            ->assertSessionHasErrors('slug');
    }

    public function test_the_campaign_has_its_own_cart_and_the_store_cart_comes_back_on_exit(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        $storeCart = ['999' => ['producto' => 'Polo tienda', 'qty' => 1, 'price' => 40]];

        $this->withSession(['cart.items' => $storeCart])->get('/c/meta')->assertOk();
        $this->assertSame([], session('cart.items'));
        $this->assertSame($storeCart, session(\App\Support\CampaignRemate::STASH));

        $this->get('/carrito')->assertOk()->assertDontSee('Nuestras marcas', false);

        $this->get('/c/_salir')->assertRedirect(route('web.home'));
        $this->assertSame($storeCart, session('cart.items'));
        $this->assertNull(session(\App\Support\CampaignRemate::SESSION));
    }

    public function test_toggle_turns_the_link_off_and_on(): void
    {
        $combo = $this->combo();
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->admin()->patch(route('admin.campanas.toggle', $link));
        $this->assertFalse($link->refresh()->active);

        $this->admin()->patch(route('admin.campanas.toggle', $link));
        $this->assertTrue($link->refresh()->active);
    }
}
