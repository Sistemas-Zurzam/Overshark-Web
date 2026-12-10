<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Models\PageContent;
use App\Models\User;
use App\Support\PackOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Remate de pack («3 por S/ 20»): margen por talla y color, reparto entre colores y un pack por pedido. */
class PackOffersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['offers.pilot.enabled' => false]);
        $this->variant('NEGRO', 'M', 1, 'WAFFLE');
    }

    private function variant(string $color, string $size, int $stock, string $name = 'POLO CLASICO'): Producto
    {
        ProductoColorImage::query()->firstOrCreate(['product_name' => $name, 'color' => $color], ['images' => ['x/'.$color.'.jpg']]);

        return Producto::query()->create(['name' => $name, 'color' => $color, 'talla' => $size, 'stock' => $stock, 'price' => 40, 'imagen' => 'https://cdn.test/'.$color.'.jpg', 'zazu_company_id' => 1]);
    }

    private function enablePack(array $overrides = []): void
    {
        PageContent::query()->create(['slug' => 'ofertas-checkout', 'content' => ['pack' => array_merge([
            'enabled' => true, 'product' => 'POLO CLASICO', 'qty' => 3, 'price' => 20, 'margin' => 2,
        ], $overrides)]]);
    }

    /** Las tres etapas de la oferta por porcentaje (el panel las pide siempre), apagadas. */
    private function stages(): array
    {
        $stage = ['enabled' => null, 'products' => ['POLO CLASICO'], 'percent' => 10, 'mode' => 'choose'];

        return ['agregar' => $stage, 'pago' => $stage, 'salida' => $stage];
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    public function test_the_pack_is_off_until_it_is_enabled_in_the_panel(): void
    {
        $this->variant('NEGRO', 'M', 9);

        $this->assertNull(PackOffers::offer());
    }

    public function test_only_sizes_with_units_above_the_margin_are_offered(): void
    {
        $this->enablePack();
        $this->variant('NEGRO', 'M', 5);   // 3 libres sobre el margen de 2
        $this->variant('AZUL', 'M', 2);    // 0 libres
        $this->variant('NEGRO', 'L', 4);   // 2 libres: no alcanzan para 3

        $offer = PackOffers::offer();

        $this->assertSame(['M'], $offer['sizes']);
        $this->assertSame(20.0, $offer['price']);
        $this->assertSame(6.67, $offer['unit_price']);
    }

    public function test_the_pack_spreads_its_units_across_colors_and_keeps_the_margin(): void
    {
        $this->enablePack();
        $negro = $this->variant('NEGRO', 'M', 5);
        $azul = $this->variant('AZUL', 'M', 5);

        $this->post(route('web.cart.pack'), ['talla' => 'M'])->assertSessionHasNoErrors();

        $item = collect(session('cart.items'))->first(fn (array $line) => ($line['pack'] ?? false) === true);
        $this->assertNotNull($item);
        $this->assertSame(20.0, (float) $item['price']);
        $this->assertCount(3, $item['selections']);
        // Los colores salen surtidos, no tres de un solo color.
        $colors = collect($item['selections'])->pluck('color')->countBy();
        $this->assertSame(2, max($colors->all()));
        $this->assertSame(2, $colors->count());
        $this->assertEqualsCanonicalizing([$negro->id, $azul->id], collect($item['selections'])->pluck('variant_id')->unique()->values()->all());
    }

    public function test_the_campaign_offers_the_pack_when_paying_even_with_its_own_remate_in_the_cart(): void
    {
        $this->enablePack();
        foreach (['NEGRO', 'BLANCO', 'VINO'] as $color) {
            $this->variant($color, 'M', 10);
        }
        $combo = \App\Models\Admin\Combo::query()->create(['name' => '5 waffle', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = \App\Models\CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        $this->get('/c/meta');

        // Una línea del remate de campaña (también marcada como pack) no cuenta como el remate de pack.
        session(['cart.items' => ['remate-campaign-'.$link->id.'-0' => ['kind' => 'combo', 'pack' => true, 'qty' => 1, 'price' => 9, 'selections' => []]]]);
        $this->assertFalse(\App\Support\PackOffers::cartHasPack());

        $offer = \App\Support\PackOffers::offer();
        $this->assertSame(120.0, $offer['regular']);
        $this->assertCount(3, $offer['colors']);

        $this->post(route('web.cart.pack'), ['talla' => 'M'])->assertSessionHasNoErrors();
        $this->assertTrue(\App\Support\PackOffers::cartHasPack());
        $this->assertNull(\App\Support\PackOffers::offer());
    }

    public function test_only_one_pack_per_order(): void
    {
        $this->enablePack();
        $this->variant('NEGRO', 'M', 9);

        $this->post(route('web.cart.pack'), ['talla' => 'M']);
        $this->post(route('web.cart.pack'), ['talla' => 'M'])->assertSessionHasErrors('pack');

        $this->assertSame(1, collect(session('cart.items'))->where('pack', true)->count());
        $this->assertNull(PackOffers::offer());
    }

    public function test_the_pack_costs_its_price_and_keeps_the_margin_at_checkout(): void
    {
        $this->enablePack();
        $negro = $this->variant('NEGRO', 'M', 5);
        $azul = $this->variant('AZUL', 'M', 5);

        $this->post(route('web.cart.pack'), ['talla' => 'M']);

        // Tres polos de S/ 40 se cobran por el pack: S/ 20 netos (el envío se suma aparte).
        $this->assertSame(20.0, (float) \App\Support\Checkout::summary()['net']);
        $this->assertNull(\App\Support\Checkout::verifyCart()['error']);

        // Si otra venta deja menos stock que el margen más las unidades del pack, el pedido se detiene.
        $negro->update(['stock' => 2]);
        $azul->update(['stock' => 2]);
        $this->assertNotNull(\App\Support\Checkout::verifyCart()['error']);
    }

    public function test_the_pack_is_a_hidden_combo_so_it_never_shows_in_the_menu_or_auto_applies(): void
    {
        $this->enablePack();
        $this->variant('NEGRO', 'M', 9);

        $this->post(route('web.cart.pack'), ['talla' => 'M']);

        $combo = Combo::query()->where('source_key', PackOffers::SOURCE)->firstOrFail();
        $this->assertSame(20.0, (float) $combo->price);
        $this->assertTrue($combo->is_draft);
        $this->assertFalse($combo->auto_apply);
        $this->assertNull($combo->imagen);
        $this->assertFalse(Combo::activeForMenu()->contains('id', $combo->id));
    }

    public function test_the_panel_saves_the_pack_and_disabling_it_turns_the_combo_off(): void
    {
        $this->variant('POLO CLASICO', 'M', 9);

        $this->admin()->put(route('admin.ofertas-checkout.update'), [
            'trigger' => ['WAFFLE'],
            'stages' => $this->stages(),
            'pack' => ['enabled' => '1', 'product' => 'POLO CLASICO', 'qty' => 3, 'price' => 20, 'margin' => 2],
        ])->assertSessionHasNoErrors();

        $this->assertSame(true, Combo::query()->where('source_key', PackOffers::SOURCE)->value('status'));

        $this->admin()->put(route('admin.ofertas-checkout.update'), [
            'trigger' => ['WAFFLE'],
            'stages' => $this->stages(),
            'pack' => ['qty' => 3, 'price' => 20, 'margin' => 2],
        ])->assertSessionHasNoErrors();

        $this->assertFalse((bool) Combo::query()->where('source_key', PackOffers::SOURCE)->value('status'));
    }

    public function test_an_enabled_pack_needs_a_product(): void
    {
        $this->variant('POLO CLASICO', 'M', 9);
        $this->admin()->put(route('admin.ofertas-checkout.update'), [
            'trigger' => ['WAFFLE'],
            'stages' => $this->stages(),
            'pack' => ['enabled' => '1', 'product' => '', 'qty' => 3, 'price' => 20, 'margin' => 2],
        ])->assertSessionHasErrors('pack.product');
    }
}
