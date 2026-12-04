<?php

namespace Tests\Feature;

use App\Models\Admin\CartSuggestion;
use App\Models\Admin\CartTier;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Services\Crm\CrmSales;
use App\Support\CartPricing;
use App\Support\Checkout;
use App\Support\Shipping;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartPricingTest extends TestCase
{
    use RefreshDatabase;

    private int $sku = 0;

    private function variant(string $name, string $color, float $price, string $talla = 'M'): Producto
    {
        return Producto::query()->create([
            'name' => $name, 'default_code' => 'SKU-'.(++$this->sku), 'talla' => $talla, 'color' => $color,
            'stock' => 50, 'price' => $price, 'zazu_company_id' => 1, 'empresa_nombre' => 'OVERSHARK PERU S.A.C',
        ]);
    }

    private function line(Producto $variant, int $qty): array
    {
        return [(string) $variant->id => [
            'producto_id' => $variant->id, 'variant_id' => $variant->id, 'producto' => $variant->name, 'qty' => $qty,
            'price' => (float) $variant->price, 'color' => $variant->color, 'talla' => $variant->talla, 'image' => '',
        ]];
    }

    private function nineClassics(bool $auto = true): Combo
    {
        return Combo::query()->create([
            'name' => '9 clásicos jersey', 'brand' => 'Overshark', 'price' => 99, 'status' => true, 'auto_apply' => $auto,
            'items' => [['zazu' => 'CLASICO', 'cantidad' => 9]],
        ]);
    }

    public function test_loose_pieces_of_a_combo_are_charged_at_the_combo_price_and_lines_add_up(): void
    {
        $this->nineClassics();
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);
        $grey = $this->variant('CLASICO', 'GRIS', 17);
        $black = $this->variant('CLASICO', 'NEGRO', 17);
        $jeans = $this->variant('MOM JEANS', 'JEAN CLASICO', 69.90, '32');

        $pricing = CartPricing::price($this->line($navy, 3) + $this->line($grey, 3) + $this->line($black, 4) + $this->line($jeans, 1));

        // 10 clásicos: 9 a S/ 99 + 1 suelto a S/ 17; el jean a su precio.
        $this->assertSame(239.9, $pricing['gross']);
        $this->assertSame(54.0, $pricing['discount']);
        $this->assertSame(185.9, $pricing['net']);
        $this->assertSame('9 Clásicos Jersey × S/ 99', $pricing['adjustments'][0]['label']);
        $this->assertEqualsWithDelta($pricing['net'], array_sum($pricing['line_totals']), 0.001);
    }

    public function test_a_fixed_composition_combo_beats_a_single_garment_combo_when_the_mix_saves_more(): void
    {
        $bravos = fn (string $name, array $items, float $price) => Combo::query()->create([
            'name' => $name, 'brand' => 'Bravos', 'price' => $price, 'status' => true, 'auto_apply' => true, 'items' => $items,
        ]);
        $bravos('3 poleras neru', [['zazu' => 'POLERA NERU', 'cantidad' => 3]], 99);
        $bravos('2 neru + 2 boxy', [['zazu' => 'POLERA NERU', 'cantidad' => 2], ['zazu' => 'POLERA BOXYFIT', 'cantidad' => 2]], 119.6);
        $neru = $this->variant('POLERA NERU', 'NEGRO', 40);
        $boxy = $this->variant('POLERA BOXYFIT', 'VINO', 40);

        // QA DEV-06: 3 Neru + 2 Boxy. Lo mejor es el combo mixto (119.60) y 1 Neru suelta a 40 = 159.60, no 179.
        $pricing = CartPricing::price($this->line($neru, 3) + $this->line($boxy, 2));

        $this->assertSame(159.6, $pricing['net']);
        $this->assertEqualsWithDelta($pricing['net'], array_sum($pricing['line_totals']), 0.001);

        // Con solo 3 Neru sigue ganando el combo de una prenda; con las 4 del mixto, el mixto; y sin todas, ninguno.
        $this->assertSame(99.0, CartPricing::price($this->line($neru, 3))['net']);
        $this->assertSame(119.6, CartPricing::price($this->line($neru, 2) + $this->line($boxy, 2))['net']);
        $this->assertSame(120.0, CartPricing::price($this->line($neru, 2) + $this->line($boxy, 1))['net']);
    }

    public function test_the_cart_says_how_many_pieces_are_missing_and_respects_the_admin_switch(): void
    {
        $this->nineClassics();
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);

        $pricing = CartPricing::price($this->line($navy, 8));
        $this->assertSame(0.0, $pricing['discount']);
        $this->assertSame('Llevas 8 de 9 Clásicos Jersey', $pricing['nudges'][0]['title']);
        $this->assertSame(1, $pricing['nudges'][0]['missing']);
        $this->assertStringContainsString('pagas S/ 99 en total. Ahorras S/ 54', $pricing['nudges'][0]['text']);

        Combo::query()->update(['auto_apply' => false]);
        $pricing = CartPricing::price($this->line($navy, 9));
        $this->assertSame(0.0, $pricing['discount']);
        $this->assertSame([], $pricing['nudges']);
    }

    public function test_the_best_combo_wins_and_the_cart_still_suggests_completing_a_bigger_one(): void
    {
        $this->nineClassics();
        Combo::query()->create(['name' => '4 clásicos', 'brand' => 'Overshark', 'price' => 50, 'status' => true, 'items' => [['zazu' => 'CLASICO', 'cantidad' => 4]]]);
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);

        // 8 clásicos: dos veces «4 × S/ 50» (S/ 100 en vez de S/ 136)…
        $pricing = CartPricing::price($this->line($navy, 8));
        $this->assertSame(100.0, $pricing['net']);
        // …y aun así conviene avisar que con 1 más pagan S/ 99 por 9.
        $this->assertSame('Llevas 8 de 9 Clásicos Jersey', $pricing['nudges'][0]['title']);

        // Con 9, el carrito elige el combo grande.
        $this->assertSame(99.0, CartPricing::price($this->line($navy, 9))['net']);
    }

    public function test_a_cross_brand_offer_unlocks_with_the_trigger_and_is_offered_without_leaving_the_cart(): void
    {
        $polo = $this->variant('CLASICO', 'NEGRO', 17);
        $polera = $this->variant('POLERA NERU', 'NEGRO', 50);
        $polera->update(['empresa_nombre' => 'BRAVOS']);
        CartSuggestion::query()->create([
            'name' => 'Polos → polera Bravos', 'trigger_type' => CartSuggestion::TRIGGER_PRODUCT, 'trigger_value' => 'CLASICO',
            'products' => ['POLERA NERU'], 'title' => 'Polera Neru 20 % menos con tus polos', 'discount_type' => CartSuggestion::DISCOUNT_PERCENT,
            'discount_value' => 20, 'min_units' => 2, 'max_units' => 1, 'active' => true,
        ]);

        // Con un solo polo aún no se desbloquea.
        $this->assertSame([], CartPricing::price($this->line($polo, 1))['offers']);

        // Con dos polos se ofrece la polera (de otra marca) con su precio de oferta…
        $offers = CartPricing::price($this->line($polo, 2))['offers'];
        $this->assertSame('POLERA NERU', $offers[0]['product']->name);
        $this->assertSame(40.0, $offers[0]['offer_price']);

        // …y al agregarla se cobra con el descuento (solo 1 unidad, como dice la regla).
        $pricing = CartPricing::price($this->line($polo, 2) + $this->line($polera, 2));
        $this->assertSame(10.0, $pricing['discount']);
        $this->assertSame('Polera Neru 20 % menos con tus polos', $pricing['adjustments'][0]['label']);
        $this->assertSame([], $pricing['offers']);
    }

    public function test_amount_tiers_give_a_discount_free_shipping_and_say_what_is_missing(): void
    {
        $jeans = $this->variant('MOM JEANS', 'JEAN CLASICO', 50, '32');
        CartTier::query()->create(['min_amount' => 200, 'reward_type' => CartTier::FREE_SHIPPING, 'reward_value' => 0]);
        CartTier::query()->create(['min_amount' => 300, 'reward_type' => CartTier::PERCENT, 'reward_value' => 10]);

        $pricing = CartPricing::price($this->line($jeans, 3));
        $this->assertSame('Te faltan S/ 50 para envío gratis.', $pricing['next_tier']['text']);
        $this->assertGreaterThan(0, Shipping::costFor($pricing['net'], 'domicilio'));

        $pricing = CartPricing::price($this->line($jeans, 6));
        $this->assertSame(30.0, $pricing['discount']);
        $this->assertSame(270.0, $pricing['net']);
        $this->assertSame(0.0, Shipping::costFor($pricing['net'], 'domicilio'));
        $this->assertNull($pricing['next_tier']);
    }

    public function test_the_quick_sheet_adds_without_leaving_the_page_and_the_cart_page_shows_combo_and_nudge(): void
    {
        $this->nineClassics();
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);
        $this->variant('CLASICO', 'AZUL MARINO', 17, 'L');
        $grey = $this->variant('CLASICO', 'GRIS', 17);
        foreach (['AZUL MARINO', 'GRIS'] as $color) {
            \App\Models\Admin\ProductoColorImage::query()->create(['product_name' => 'CLASICO', 'color' => $color, 'images' => ['productos/colores/x.webp']]);
        }

        $this->getJson(route('web.products.quick', $navy))->assertOk()
            ->assertJsonPath('name', 'Clasico')
            ->assertJsonPath('combo', '9 por S/ 99')
            ->assertJsonPath('sizes', ['M', 'L']);

        // Agregar desde la hoja rápida responde el aviso y la barra de pedido («Llevas 8 de 9…»).
        $this->postJson(route('web.cart.store'), ['producto_id' => $navy->id, 'color' => 'AZUL MARINO', 'talla' => 'M', 'qty' => 8])->assertOk()
            ->assertJsonPath('cart.count', 8)
            ->assertJsonPath('cart.total_label', 'S/ 136.00')
            ->assertJsonPath('cart.text', 'Llevas 8 de 9 Clásicos Jersey. Agrega 1 prenda más y pagas S/ 99 en total. Ahorras S/ 54.');

        $this->get(route('web.cart.index'))->assertOk()->assertSee('Llevas 8 de 9 Clásicos Jersey')->assertSee('Quiero esta oferta');

        $this->postJson(route('web.cart.store'), ['producto_id' => $grey->id, 'color' => 'GRIS', 'talla' => 'M', 'qty' => 1])->assertOk()
            ->assertJsonPath('cart.total_label', 'S/ 99.00');
        $this->get(route('web.cart.index'))->assertOk()
            ->assertSee('Combo aplicado: 9 Clásicos Jersey × S/ 99')
            ->assertSee('Ahorras S/ 54.00', false);

        // Cambiar la talla de la línea la cambia por esa variante, en el mismo lugar.
        $this->patch(route('web.cart.variant', $navy->id), ['color' => 'AZUL MARINO', 'talla' => 'L'])->assertRedirect();
        $keys = array_keys(session('cart.items'));
        $this->assertNotContains((string) $navy->id, $keys);
        $this->assertSame('L', session('cart.items')[$keys[0]]['talla']);
    }

    public function test_fast_modal_add_confirms_the_item_before_loading_the_discounted_summary(): void
    {
        $this->nineClassics();
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);

        $this->postJson(route('web.cart.store'), [
            'producto_id' => $navy->id, 'color' => 'AZUL MARINO', 'talla' => 'M', 'qty' => 9, 'fast' => 1,
        ])->assertOk()->assertJsonPath('cart', null);

        $this->assertSame(9, session('cart.items')[(string) $navy->id]['qty']);
        $this->getJson(route('web.cart.summary'))->assertOk()
            ->assertJsonPath('count', 9)
            ->assertJsonPath('total_label', 'S/ 99.00');
    }

    public function test_the_admin_configures_tiers_and_cross_brand_offers_by_category(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\AuthenticateJwt::class)->actingAs(\App\Models\User::factory()->create());
        $this->variant('CLASICO', 'NEGRO', 17);
        $this->variant('POLERA NERU', 'NEGRO', 50);

        $this->post(route('admin.ofertas.store'), ['min_amount' => 200, 'reward_type' => CartTier::FREE_SHIPPING])->assertSessionHasNoErrors();
        $this->post(route('admin.ofertas.store'), ['min_amount' => 300, 'reward_type' => CartTier::PERCENT, 'reward_value' => 95])->assertSessionHasErrors('reward_value');

        $this->post(route('admin.sugerencias.store'), [
            'name' => 'Polos → polera', 'trigger_type' => 'categoria', 'trigger_category' => 'polos', 'products' => ['POLERA NERU'],
            'discount_type' => 'precio', 'discount_value' => 29, 'min_units' => 2, 'max_units' => 1,
        ])->assertSessionHasNoErrors();

        $rule = CartSuggestion::query()->sole();
        $this->assertSame('polos', $rule->trigger_value);
        $this->assertTrue($rule->isOffer());

        $this->get(route('admin.ofertas.index'))->assertOk()
            ->assertSee('S/ 200 → envío gratis')
            ->assertSee('Polos → polera');
        $this->get(route('admin.sugerencias.index'))->assertOk()->assertSee('Oferta: S/ 29.00 · con 2');
    }

    public function test_the_order_and_the_crm_sale_charge_exactly_the_cart_total(): void
    {
        $this->nineClassics();
        $navy = $this->variant('CLASICO', 'AZUL MARINO', 17);
        $grey = $this->variant('CLASICO', 'GRIS', 17);
        $items = $this->line($navy, 5) + $this->line($grey, 5);
        session(['cart.items' => $items]);

        $cart = Checkout::verifyCart();
        $this->assertNull($cart['error']);
        $this->assertSame(116.0, Checkout::linesSubtotal($cart['lines']));

        $order = Checkout::place(
            ['doc_type' => 'DNI', 'email' => 'ana@example.com', 'nombres' => 'Ana', 'apellidos' => 'Pérez', 'phone' => '987654321',
                'doc_number' => '12345678', 'delivery' => Shipping::PICKUP, 'invoice' => 'boleta'],
            ['id' => Checkout::CASH_ON_DELIVERY, 'name' => Checkout::COD_NAME], null, null, str_repeat('a', 40), $cart['lines'], null,
            $cart['pricing']['adjustments'],
        );

        $this->assertSame('116.00', (string) $order->subtotal);
        $this->assertSame('54.00', (string) $order->descuento);
        $this->assertSame('9 Clásicos Jersey × S/ 99', $order->ofertas[0]['label']);
        $this->assertEqualsWithDelta(116.0, collect($order->productos_json)->sum('total'), 0.001);

        $sale = app(CrmSales::class)->payload($order->fresh());
        $this->assertEqualsWithDelta(116.0, collect($sale['items'])->sum(fn (array $item) => $item['unit_price'] * $item['quantity']), 0.001);
    }
}
