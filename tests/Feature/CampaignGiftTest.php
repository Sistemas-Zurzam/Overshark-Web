<?php

namespace Tests\Feature;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Models\CampaignLink;
use App\Support\CampaignRemate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Landing de campaña (diseño DEMO4.0): hoja de salida, regalo de 5 minutos y cuenta regresiva. */
class CampaignGiftTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['offers.pilot.enabled' => true, 'offers.pilot.trigger' => ['COMBO:1'], 'offers.pilot.stages' => [
            'agregar' => ['product' => 'CUELLO CHINO', 'percent' => 15, 'mode' => 'auto'],
            'pago' => ['product' => 'SLIM FIT', 'percent' => 20, 'mode' => 'size'],
            'salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'choose'],
        ]]);
    }

    private function variant(string $name, string $color, string $size, float $price = 40): Producto
    {
        ProductoColorImage::query()->firstOrCreate(['product_name' => $name, 'color' => $color], ['images' => ['x/'.$name.'.jpg']]);

        return Producto::query()->create(['name' => $name, 'color' => $color, 'talla' => $size, 'stock' => 9, 'price' => $price, 'imagen' => 'https://cdn.test/'.$name.'.jpg', 'zazu_company_id' => 1]);
    }

    private function campaign(): array
    {
        $waffle = [$this->variant('WAFFLE', 'BEIGE', 'M', 45), $this->variant('WAFFLE', 'NEGRO', 'M', 45)];
        $this->variant('CLASICO', 'NEGRO', 'M');
        $this->variant('CLASICO', 'NEGRO', 'L');
        $combo = Combo::query()->create(['id' => 1, 'name' => '2 waffle', 'price' => 70, 'status' => true, 'is_draft' => false, 'items' => [['zazu' => 'WAFFLE', 'cantidad' => 2]]]);
        CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        return [$combo, $waffle];
    }

    public function test_the_landing_renders_the_new_design_with_the_exit_sheet(): void
    {
        $this->campaign();

        $this->get('/c/meta')->assertOk()
            ->assertSee('data-campaign-landing', false)
            ->assertSee('data-cp-slot="1"', false)
            ->assertSee('NO TE VAYAS SIN TU REGALO', false)
            ->assertSee('LLEVA 3,', false)
            ->assertSee('data-gift-chip', false);
    }

    public function test_accepting_the_gift_starts_five_minutes_and_the_combo_carries_the_gift(): void
    {
        [$combo, $waffle] = $this->campaign();
        $this->get('/c/meta');

        $this->postJson(route('web.campaign.gift'), ['talla' => 'L'])->assertOk()->assertJson(['ok' => true, 'size' => 'L'])->assertJsonPath('seconds', fn ($s) => $s > 475 && $s <= 480); // 5 min + 3 finales

        // La landing ya muestra el regalo y no vuelve a ofrecer la hoja de salida.
        $this->get('/c/meta')->assertOk()->assertDontSee('ESPERA, ANTES DE IRTE', false)->assertSee('Regalo activado', false);

        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$waffle[0]->id, $waffle[1]->id], 'gift_size' => 'L']);
        $gift = collect(session('cart.items'))->firstWhere('producto', 'CLASICO');
        $this->assertNotNull($gift);
        $this->assertSame('L', $gift['talla']);
        $this->assertSame(100.0, (float) $gift['offer']['percent']);
    }

    public function test_the_gift_color_is_a_surprise_chosen_among_colors_with_stock_in_that_size(): void
    {
        [$combo, $waffle] = $this->campaign();
        $this->variant('CLASICO', 'VINO', 'S');
        Producto::query()->create(['name' => 'CLASICO', 'color' => 'PERLA', 'talla' => 'S', 'stock' => 0, 'price' => 40, 'imagen' => 'https://cdn.test/x.jpg', 'zazu_company_id' => 1]);
        $this->get('/c/meta');
        $this->postJson(route('web.campaign.gift'), ['talla' => 'S'])->assertOk();

        // La landing ofrece todas las tallas con stock (de cualquier color) y no dice el color.
        $page = $this->get('/c/meta')->assertOk()->assertSee('El color es sorpresa', false);
        $gift = json_decode(html_entity_decode((string) str($page->getContent())->match("/data-gift='([^']*)'/")), true);
        $this->assertEqualsCanonicalizing(['L', 'M', 'S'], $gift['sizes']);
        $this->assertArrayNotHasKey('color', $gift);

        // Talla S: solo VINO tiene stock (PERLA está en 0).
        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$waffle[0]->id, $waffle[1]->id], 'gift_size' => 'S']);
        $line = collect(session('cart.items'))->firstWhere('producto', 'CLASICO');
        $this->assertSame('VINO', $line['color']);
        $this->assertSame('S', $line['talla']);

        // El resumen del pedido no revela el color.
        $this->get(route('web.checkout.personal'))->assertOk()->assertSee('(color sorpresa)', false)->assertDontSee('Vino S', false);
    }

    public function test_the_gift_is_never_lost_when_the_time_runs_out_and_ends_once_the_order_is_placed(): void
    {
        [$combo, $waffle] = $this->campaign();
        $this->get('/c/meta');
        $this->postJson(route('web.campaign.gift'), ['talla' => 'M'])->assertOk();
        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$waffle[0]->id, $waffle[1]->id]]);
        $this->assertNotNull(collect(session('cart.items'))->firstWhere('producto', 'CLASICO'));

        // Pasaron los 5 minutos y los 3 finales: el reloj llega a 0, pero el regalo sigue (es solo presión).
        $this->withSession(['campaign.gift.until' => time() - CampaignRemate::GIFT_EXTRA_SECONDS - 10]);
        $this->assertSame(0, CampaignRemate::giftSecondsLeft());
        $this->get(route('web.checkout.personal'))->assertOk();
        $this->assertNotNull(collect(session('cart.items'))->firstWhere('producto', 'CLASICO'));
        $this->assertTrue(CampaignRemate::giftActive());
        $this->get('/c/meta')->assertOk()->assertSee('data-gift-on="1"', false)->assertSee('Regalo activado', false);

        // Con el pedido creado el regalo se da por usado: una compra nueva no arranca con «Regalo asegurado».
        CampaignRemate::lockGift();
        CampaignRemate::finishGift();
        $this->assertFalse(CampaignRemate::giftActive());
        $this->get('/c/meta')->assertOk()->assertSee('data-gift-on="0"', false);
    }

    public function test_the_gift_needs_an_active_campaign(): void
    {
        $this->campaign();

        $this->postJson(route('web.campaign.gift'))->assertNotFound();
    }
}
