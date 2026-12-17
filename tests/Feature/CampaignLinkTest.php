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
        session([\App\Support\CampaignRemate::GIFT => ['until' => time() + 60, 'locked' => false, 'size' => 'M']]);
        $this->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => number_format($total, 2, '.', ''),
        ]))->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(1, Order::query()->count());
        $this->assertNotNull(\App\Support\CampaignRemate::active(), 'La campaña sigue activa tras crear el pedido');
        // El regalo ya va en ese pedido: se da por usado (una compra nueva no muestra «Regalo asegurado»).
        $this->assertFalse(session()->has(\App\Support\CampaignRemate::GIFT));
    }

    public function test_going_back_from_the_payment_restores_the_cart_and_cancels_the_unpaid_order(): void
    {
        $this->setUpShop();
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $this->combo()->id, 'active' => true]);
        $this->get('/c/meta');
        $this->addToCart();
        $total = $this->get(route('web.checkout.personal'))->viewData('total');

        $this->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => number_format($total, 2, '.', ''),
        ]))->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame([], session('cart.items', []));

        // «Atrás»: Finaliza vuelve con el carrito y los datos escritos; el pedido sin pagar queda cancelado.
        $this->get(route('web.checkout.personal'))->assertOk()
            ->assertSee($this->customerData()['email'], false);
        $this->assertNotEmpty(session('cart.items'));
        $this->assertSame(Checkout::STATUS_CANCELLED, $order->fresh()->statusName());

        // Se puede pagar otra vez: crea un pedido nuevo.
        $total = $this->get(route('web.checkout.personal'))->viewData('total');
        $this->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => number_format($total, 2, '.', ''),
        ]))->assertRedirect();
        $this->assertSame(2, Order::query()->count());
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

    public function test_the_back_arrow_never_leads_to_the_store(): void
    {
        $this->setUpShop();
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        // En la landing la flecha es un botón que abre la oferta de salida (sin dirección: no lleva a la tienda).
        $this->get('/c/meta')->assertOk()
            ->assertSee('<button type="button" data-campaign-leave', false)
            ->assertSee('data-campaign-back="back"', false)
            ->assertDontSee(route('web.campaign.exit'), false);

        $this->addToCart();
        // Fuera de la landing la flecha y «atrás» vuelven a la landing; nada lleva a la tienda.
        $this->get(route('web.checkout.personal'))->assertOk()
            ->assertSee('Volver a elegir mis prendas', false)
            ->assertSee('data-campaign-back="'.route('web.campaign', 'meta').'"', false)
            ->assertDontSee(route('web.campaign.exit'), false);
    }

    public function test_an_inactive_or_unknown_link_does_not_open(): void
    {
        $combo = $this->combo();
        CampaignLink::query()->create(['name' => 'Pausado', 'slug' => 'pausado', 'combo_id' => $combo->id, 'active' => false]);

        $this->get('/c/pausado')->assertNotFound();
        $this->get('/c/no-existe')->assertNotFound();
    }

    public function test_the_finalize_page_has_no_trust_card(): void
    {
        $this->setUpShop();
        CampaignLink::query()->create(['name' => 'Confianza', 'slug' => 'confianza', 'combo_id' => $this->combo()->id, 'active' => true]);
        $this->get('/c/confianza')->assertOk();
        $this->addToCart();

        // La tarjeta «10 años en el mercado» va en el pago, no en «Finaliza tu pedido».
        $this->get(route('web.checkout.personal'))->assertOk()->assertDontSee('10 años en el mercado');
    }

    public function test_the_pickup_box_shows_the_warehouse_map(): void
    {
        $this->setUpShop();
        CampaignLink::query()->create(['name' => 'Mapa', 'slug' => 'mapa', 'combo_id' => $this->combo()->id, 'active' => true]);
        $this->get('/c/mapa')->assertOk();
        $this->addToCart();

        $this->get(route('web.checkout.personal'))->assertOk()
            ->assertSee('tile.openstreetmap.org/17/', false)
            ->assertSee('query=-12.013053594513304,-76.9848763734444', false)
            ->assertSee('Abrir en Google Maps');
    }

    public function test_entering_the_store_closes_the_campaign_and_gives_back_the_store_cart(): void
    {
        $link = CampaignLink::query()->create(['name' => 'Activo', 'slug' => 'activo', 'combo_id' => $this->combo()->id, 'active' => true]);

        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id, \App\Support\CampaignRemate::STASH => ['tienda-1' => ['qty' => 1]]])
            ->get('/')->assertOk()
            ->assertDontSee('data-cp-header', false)
            ->assertSessionMissing(\App\Support\CampaignRemate::SESSION)
            ->assertSessionHas('cart.items', ['tienda-1' => ['qty' => 1]]);

        // La landing de campaña sí se queda en campaña.
        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id])->get('/c/activo')->assertOk()
            ->assertSessionHas(\App\Support\CampaignRemate::SESSION, $link->id);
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

    public function test_each_remate_unit_takes_the_color_and_size_the_customer_chose(): void
    {
        $negroM = $this->variant('NEGRO', 'M', 5);
        $blancoL = $this->variant('BLANCO', 'L', 1);
        $link = $this->linkWithRemate();
        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id]);

        // La oferta trae cada color y talla con sus unidades libres.
        $offer = \App\Support\CampaignRemate::offer()[0];
        $this->assertEqualsCanonicalizing([$negroM->id, $blancoL->id], collect($offer['variants'])->pluck('id')->all());

        $this->post(route('web.campaign.remate'), ['items' => [0 => ['units' => [$negroM->id, $blancoL->id, $negroM->id]]]])->assertSessionHasNoErrors();
        $line = collect(session('cart.items'))->first(fn ($item) => ($item['pack'] ?? false) === true);
        $this->assertSame([$negroM->id, $blancoL->id, $negroM->id], array_column($line['selections'], 'variant_id'));
        $this->assertSame(27.0, (float) $line['price']);
        $this->assertSame([$negroM->id, $blancoL->id, $negroM->id], \App\Support\CampaignRemate::offer()[0]['units']);

        // Más unidades que el stock de ese color y talla: se rechaza.
        $this->post(route('web.campaign.remate'), ['items' => [0 => ['units' => [$blancoL->id, $blancoL->id]]]])->assertSessionHasErrors('remate');
    }

    public function test_the_remate_only_takes_garments_of_the_campaign_company(): void
    {
        // La misma prenda cargada en OVERSHARK PERU (1) y en BRAVOS (2); la campaña es de Overshark.
        $overshark = $this->variant('AZUL', 'L', 5);
        $bravos = \App\Models\Admin\Producto::query()->create(['name' => 'POLO JERSEY', 'color' => 'AZUL', 'talla' => 'L', 'stock' => 50, 'price' => 40, 'zazu_company_id' => 2, 'empresa_nombre' => 'BRAVOS']);
        $link = $this->linkWithRemate();
        $base = \App\Models\Admin\Producto::query()->create(['name' => 'WAFFLE', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 5, 'price' => 30, 'zazu_company_id' => 1, 'empresa_nombre' => 'OVERSHARK PERU S.A.C']);
        $link->combo->productos()->attach($base->id, ['cantidad' => 5]);
        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id]);

        $this->assertSame([$overshark->id], collect(\App\Support\CampaignRemate::offer()[0]['variants'])->pluck('id')->all());
        $this->post(route('web.campaign.remate'), ['items' => [0 => ['units' => [$bravos->id]]]])->assertSessionHasErrors('remate');
        $this->post(route('web.campaign.remate'), ['items' => [0 => ['qty' => 2, 'talla' => 'L']]])->assertSessionHasNoErrors();
        $line = collect(session('cart.items'))->first(fn ($item) => ($item['pack'] ?? false) === true);
        $this->assertSame([$overshark->id, $overshark->id], array_column($line['selections'], 'variant_id'));
    }

    public function test_without_a_linked_product_the_combo_brand_picks_the_company(): void
    {
        \App\Models\Admin\Producto::query()->create(['name' => 'X', 'color' => 'A', 'talla' => 'M', 'stock' => 1, 'price' => 1, 'zazu_company_id' => 7, 'empresa_nombre' => 'OVERSHARK PERU S.A.C']);
        \App\Models\Admin\Producto::query()->create(['name' => 'X', 'color' => 'A', 'talla' => 'M', 'stock' => 1, 'price' => 1, 'zazu_company_id' => 8, 'empresa_nombre' => 'BRAVOS']);
        $link = $this->linkWithRemate();

        $this->assertSame(7, \App\Support\CampaignRemate::companyId($link));
        $link->combo->update(['brand' => 'Bravos']);
        $this->assertSame(8, \App\Support\CampaignRemate::companyId($link->refresh()));
    }

    public function test_the_remate_shows_the_product_photo_as_a_usable_url(): void
    {
        \App\Models\Admin\Producto::query()->create(['name' => 'POLO JERSEY', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 5, 'price' => 17, 'imagen' => 'productos/jersey.jpg', 'zazu_company_id' => 1]);
        $link = $this->linkWithRemate();

        $this->withSession([\App\Support\CampaignRemate::SESSION => $link->id]);
        $items = \App\Support\CampaignRemate::offer();
        $this->assertSame('/storage/productos/jersey.jpg', $items[0]['image']);
        $this->assertSame(17.0, $items[0]['regular']);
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

        // Sin medidas propias la guía sale con la tabla por defecto (S a XL, con cuello y abertura).
        $this->get('/c/meta')->assertOk()->assertSee('data-cp-guide-open', false)->assertSee('data-cp-guide-size="XL"', false)
            ->assertSee('CUELLO')->assertSee('ABERTURA');
        $this->assertSame(['largo' => 62.0, 'ancho' => 48.0, 'manga' => 16.0, 'cuello' => 23.0, 'abertura' => 16.0], $link->sizeChart()['S']);

        // Medidas guardadas con los campos antiguos (hombros): no forman una talla completa y vuelve la tabla por defecto.
        $link->update(['medidas' => ['M' => ['largo' => 70, 'ancho' => 52, 'manga' => 21, 'hombros' => 46]]]);
        $this->assertSame(CampaignLink::DEFAULT_MEDIDAS['M']['cuello'], (int) $link->refresh()->sizeChart()['M']['cuello']);

        $this->admin()->patch(route('admin.campanas.medidas', $link), ['medidas' => [
            'M' => ['largo' => '64', 'ancho' => '52', 'manga' => '17', 'cuello' => '24.5', 'abertura' => '17'],
            'L' => ['largo' => '66', 'ancho' => '', 'manga' => '', 'cuello' => '', 'abertura' => ''],
        ]])->assertSessionHasNoErrors()->assertSessionHas('status');

        // Solo sale la talla con todas sus medidas.
        $this->assertSame(['M' => ['largo' => 64.0, 'ancho' => 52.0, 'manga' => 17.0, 'cuello' => 24.5, 'abertura' => 17.0]], $link->refresh()->sizeChart());
        $this->get('/c/meta')->assertOk()
            ->assertSee('data-cp-guide-open', false)
            ->assertSee('data-cp-guide-size="M"', false)
            ->assertDontSee('data-cp-guide-size="L"', false)
            ->assertSee('24.5');
    }

    public function test_the_rating_row_shows_only_when_the_panel_fills_it(): void
    {
        $combo = $this->combo();
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        $this->get('/c/meta')->assertOk()->assertDontSee('Calificación de clientes', false);

        $this->admin()->patch(route('admin.campanas.update', $link), [
            'name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'rating' => '4.9', 'sold' => '900',
        ])->assertSessionHasNoErrors();

        $this->get('/c/meta')->assertOk()->assertSee('Calificación de clientes: 4.9 de 5', false)->assertSee('900 combos vendidos');

        $this->admin()->patch(route('admin.campanas.update', $link), ['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'rating' => '6'])
            ->assertSessionHasErrors('rating');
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
