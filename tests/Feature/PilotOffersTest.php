<?php

namespace Tests\Feature;

use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Support\CartPricing;
use App\Support\PilotOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PilotOffersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['offers.pilot.enabled' => true, 'offers.pilot.trigger' => ['WAFFLE'], 'offers.pilot.stages' => [
            'agregar' => ['product' => 'CUELLO CHINO', 'percent' => 15, 'mode' => 'auto'],
            'pago' => ['product' => 'SLIM FIT', 'percent' => 20, 'mode' => 'size'],
            'salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'choose'],
        ]]);
    }

    private function variant(string $name, string $color, string $size, int $stock = 5, float $price = 40): Producto
    {
        ProductoColorImage::query()->firstOrCreate(['product_name' => $name, 'color' => $color], ['images' => ['x/'.$name.'.jpg']]);

        return Producto::query()->create(['name' => $name, 'color' => $color, 'talla' => $size, 'stock' => $stock, 'price' => $price, 'imagen' => 'https://cdn.test/'.$name.'.jpg', 'zazu_company_id' => 1]);
    }

    private function seedCatalog(): Producto
    {
        $this->variant('CUELLO CHINO', 'NEGRO', 'S', 2);
        $this->variant('CUELLO CHINO', 'NEGRO', 'M', 9); // el color y la talla con más stock
        $this->variant('CUELLO CHINO', 'BLANCO', 'M', 1);
        $this->variant('SLIM FIT', 'AZUL', 'S', 3, 50);
        $this->variant('SLIM FIT', 'AZUL', 'M', 6, 50);
        $this->variant('CLASICO', 'NEGRO', 'M', 4, 100);
        $this->variant('CLASICO', 'ROJO', 'L', 4, 100);

        return $this->variant('WAFFLE', 'BEIGE', 'M', 5, 45.9);
    }

    private function addWaffle(Producto $waffle): void
    {
        $this->post(route('web.cart.store'), ['producto_id' => $waffle->id, 'color' => 'BEIGE', 'talla' => 'M', 'qty' => 1]);
    }

    public function test_a_combo_with_the_trigger_product_counts_as_in_the_cart(): void
    {
        $this->withSession(['cart.items' => ['combo-1' => [
            'kind' => 'combo', 'combo_id' => 1, 'producto' => '5 clásicos waffle', 'qty' => 1, 'price' => 99,
            'selections' => [['variant_id' => 1, 'producto' => 'WAFFLE', 'talla' => 'S', 'color' => 'NEGRO']],
        ]]]);

        $this->assertTrue(PilotOffers::cartHasTrigger());
    }

    public function test_a_gift_is_free_and_only_the_size_is_chosen(): void
    {
        config(['offers.pilot.stages.salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'choose', 'kind' => 'regalo']]);
        $waffle = $this->seedCatalog();
        $this->addWaffle($waffle);

        $offer = PilotOffers::offer('salida');
        $this->assertSame('regalo', $offer['kind']);
        $this->assertSame(100.0, $offer['percent']);
        $this->assertSame('size', $offer['mode']);

        $this->post(route('web.cart.offer'), ['stage' => 'salida', 'color' => 'IGNORADO', 'talla' => $offer['sizes'][0]])
            ->assertSessionHasNoErrors();

        $summary = \App\Support\Checkout::summary();
        // Solo se cobra el waffle: el regalo cuesta S/ 0 y así lo dice el carrito.
        $this->assertEquals(45.9, $summary['net']);
        $this->assertTrue(collect($summary['adjustments'])->contains(fn (array $adjustment) => str_starts_with($adjustment['label'], 'Regalo:')));
    }

    public function test_the_panel_color_is_used_while_it_has_stock(): void
    {
        config(['offers.pilot.stages.salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'size', 'color' => 'ROJO']]);
        $this->addWaffle($this->seedCatalog());

        $this->assertSame('ROJO', PilotOffers::offer('salida')['color']);
    }

    public function test_the_panel_color_falls_back_to_the_top_stock_when_it_runs_out(): void
    {
        config(['offers.pilot.stages.salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'size', 'color' => 'AZUL']]);
        $this->addWaffle($this->seedCatalog());

        $this->assertContains(PilotOffers::offer('salida')['color'], ['NEGRO', 'ROJO']);
    }

    public function test_a_chosen_combo_triggers_the_offers_only_when_it_is_in_the_cart(): void
    {
        config(['offers.pilot.trigger' => ['COMBO:14']]);

        $this->withSession(['cart.items' => ['combo-14-x' => [
            'kind' => 'combo', 'combo_id' => 14, 'producto' => '5 clásicos waffle', 'qty' => 1, 'price' => 99,
            'selections' => [['variant_id' => 1, 'producto' => 'CLASICO', 'talla' => 'M', 'color' => 'NEGRO']],
        ]]]);
        $this->assertTrue(PilotOffers::cartHasTrigger());

        $this->withSession(['cart.items' => ['combo-15-x' => [
            'kind' => 'combo', 'combo_id' => 15, 'producto' => 'otro combo', 'qty' => 1, 'price' => 99,
            'selections' => [['variant_id' => 1, 'producto' => 'CLASICO', 'talla' => 'M', 'color' => 'NEGRO']],
        ]]]);
        $this->assertFalse(PilotOffers::cartHasTrigger());
    }

    public function test_no_offers_without_the_pilot_product_in_the_cart(): void
    {
        $this->seedCatalog();

        $this->assertNull(PilotOffers::offer('pago'));
    }

    public function test_the_system_picks_the_color_and_size_with_most_stock_for_the_first_stage(): void
    {
        $this->addWaffle($this->seedCatalog());

        $offer = PilotOffers::offer('agregar');

        $this->assertSame('NEGRO', $offer['color']);
        $this->assertSame('M', $offer['size']);
        $this->assertSame(round(40 * 0.85, 2), $offer['offer_price']);
    }

    public function test_payment_stage_fixes_the_color_and_the_customer_only_picks_the_size(): void
    {
        $waffle = $this->seedCatalog();
        $this->addWaffle($waffle);

        $this->withSession(['checkout.customer' => ['name' => 'Ana', 'phone' => '987654321', 'delivery' => 'recojo']])
            ->get(route('web.checkout.personal'))->assertOk()->assertSee('Antes de pagar', false)->assertSee('Elige tu talla', false);

        // Aunque el formulario mande otro color, vale el que fijó el sistema.
        $this->post(route('web.cart.offer'), ['stage' => 'pago', 'color' => 'ROJO', 'talla' => 'S'])->assertSessionHasNoErrors();
        $line = collect(session('cart.items'))->firstWhere('producto', 'SLIM FIT');
        $this->assertSame('AZUL', $line['color']);
        $this->assertSame('S', $line['talla']);
        $this->assertSame(20.0, $line['offer']['percent']);
    }

    public function test_the_offer_price_is_charged_only_while_the_pilot_product_is_in_the_cart(): void
    {
        $waffle = $this->seedCatalog();
        $this->addWaffle($waffle);
        $this->post(route('web.cart.offer'), ['stage' => 'pago', 'color' => 'AZUL', 'talla' => 'M']);

        $pricing = CartPricing::price();
        $this->assertSame(round(45.9 + 50, 2), $pricing['gross']);
        $this->assertSame(round(45.9 + 50 * 0.8, 2), $pricing['net']);
        $this->assertStringContainsString('Oferta especial', collect($pricing['adjustments'])->pluck('label')->implode(' '));

        // Si quita la prenda piloto, la prenda ofrecida vuelve a su precio normal.
        $this->delete(route('web.cart.destroy', $waffle->id));
        $this->assertSame(50.0, CartPricing::price()['net']);
    }

    public function test_exit_offer_lets_the_customer_choose_color_and_size_and_renders_the_modal(): void
    {
        $this->addWaffle($this->seedCatalog());

        $this->get(route('web.cart.index'))->assertOk()->assertSee('data-exit-offer', false)->assertSee('Llévate una más', false);

        $this->post(route('web.cart.offer'), ['stage' => 'salida', 'color' => 'ROJO', 'talla' => 'L'])->assertSessionHasNoErrors();
        $line = collect(session('cart.items'))->firstWhere('producto', 'CLASICO');
        $this->assertSame('ROJO', $line['color']);
        $this->assertSame(30.0, $line['offer']['percent']);
    }

    public function test_the_pilot_is_off_by_default(): void
    {
        config(['offers.pilot.enabled' => false]);
        $this->addWaffle($this->seedCatalog());

        $this->assertNull(PilotOffers::offer('salida'));
        $this->get(route('web.cart.index'))->assertOk()->assertDontSee('data-exit-offer', false);
        $this->post(route('web.cart.offer'), ['stage' => 'salida', 'color' => 'ROJO', 'talla' => 'L'])->assertSessionHasErrors('cart');
    }
}
