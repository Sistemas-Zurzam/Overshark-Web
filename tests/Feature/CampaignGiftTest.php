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
            ->assertSee('ESPERA, ANTES DE IRTE', false)
            ->assertSee('3 PRENDAS', false)
            ->assertSee('data-gift-chip', false);
    }

    public function test_accepting_the_gift_starts_five_minutes_and_the_combo_carries_the_gift(): void
    {
        [$combo, $waffle] = $this->campaign();
        $this->get('/c/meta');

        $this->postJson(route('web.campaign.gift'), ['talla' => 'L'])->assertOk()->assertJson(['ok' => true, 'size' => 'L'])->assertJsonPath('seconds', fn ($s) => $s > 295 && $s <= 300);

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

    public function test_the_gift_is_removed_when_the_time_runs_out_and_kept_once_payment_is_reached(): void
    {
        [$combo, $waffle] = $this->campaign();
        $this->get('/c/meta');
        $this->postJson(route('web.campaign.gift'), ['talla' => 'M'])->assertOk();
        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$waffle[0]->id, $waffle[1]->id]]);
        $this->assertNotNull(collect(session('cart.items'))->firstWhere('producto', 'CLASICO'));

        // Asegurado: el reloj no vence aunque pase el tiempo.
        $this->withSession(['campaign.gift.locked' => true, 'campaign.gift.until' => time() - 10]);
        $this->assertSame(CampaignRemate::GIFT_SECONDS, CampaignRemate::giftSecondsLeft());
        CampaignRemate::syncGift();
        $this->assertNotNull(collect(session('cart.items'))->firstWhere('producto', 'CLASICO'));

        // Sin asegurar: vence y la prenda sale del carrito.
        $this->withSession(['campaign.gift.locked' => false]);
        $this->get(route('web.cart.index'))->assertRedirect(route('web.checkout.personal'));
        $this->assertNull(collect(session('cart.items'))->firstWhere('producto', 'CLASICO'));
        $this->assertFalse(CampaignRemate::giftActive());
    }

    public function test_the_gift_needs_an_active_campaign(): void
    {
        $this->campaign();

        $this->postJson(route('web.campaign.gift'))->assertNotFound();
    }
}
