<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Producto;
use App\Models\PageContent;
use App\Models\User;
use App\Support\CheckoutOffers;
use App\Support\PilotOffers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin → Ventas → Ofertas del checkout: lo que se guarda en el panel manda sobre config/offers.php. */
class CheckoutOffersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['offers.pilot.enabled' => false]);
        // Las prendas que activan la oferta se eligen del catálogo.
        $this->product('WAFFLE');
        $this->product('BOXY FIT');
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function product(string $name): void
    {
        Producto::query()->create(['name' => $name, 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 5, 'price' => 40, 'imagen' => 'https://cdn.test/x.jpg', 'zazu_company_id' => 1]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'enabled' => '1',
            'trigger' => ['waffle', 'boxy fit'],
            'stages' => [
                'agregar' => ['enabled' => '1', 'products' => ['CUELLO CHINO'], 'percent' => 15, 'mode' => 'auto'],
                'pago' => ['enabled' => '1', 'products' => ['SLIM FIT'], 'percent' => 20, 'mode' => 'size'],
                'salida' => ['enabled' => '1', 'products' => ['CLASICO'], 'percent' => 30, 'mode' => 'choose'],
            ],
        ], $overrides);
    }

    public function test_the_panel_saves_the_offers_and_they_replace_the_env_defaults(): void
    {
        config(['offers.pilot.enabled' => false]);
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }

        $this->admin()->put(route('admin.ofertas-checkout.update'), $this->payload())->assertSessionHasNoErrors();

        $settings = CheckoutOffers::settings();
        $this->assertTrue($settings['enabled']);
        $this->assertSame(['WAFFLE', 'BOXY FIT'], CheckoutOffers::triggers());
        $this->assertSame(['products' => ['SLIM FIT'], 'kind' => 'descuento', 'color' => null, 'percent' => 20.0, 'mode' => 'size'], CheckoutOffers::stage('pago'));
    }

    public function test_an_inactive_stage_is_not_offered(): void
    {
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }
        $this->admin()->put(route('admin.ofertas-checkout.update'), $this->payload(['stages' => ['pago' => ['enabled' => null]]]))->assertSessionHasNoErrors();

        $this->assertNull(CheckoutOffers::stage('pago'));
        $this->assertNotNull(CheckoutOffers::stage('salida'));
    }

    public function test_the_offered_product_must_exist_in_the_catalog(): void
    {
        $this->admin()->put(route('admin.ofertas-checkout.update'), $this->payload())
            ->assertSessionHasErrors('stages.agregar.products.0');

        $this->assertNull(PageContent::query()->where('slug', CheckoutOffers::SLUG)->first());
    }

    public function test_the_discount_cannot_exceed_the_maximum(): void
    {
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }

        $this->admin()->put(route('admin.ofertas-checkout.update'), $this->payload(['stages' => ['salida' => ['percent' => 95]]]))
            ->assertSessionHasErrors('stages.salida.percent');
    }

    public function test_active_offers_need_at_least_one_trigger_product(): void
    {
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }

        $this->admin()->put(route('admin.ofertas-checkout.update'), array_merge($this->payload(), ['trigger' => []]))
            ->assertSessionHasErrors('trigger');
    }

    public function test_the_panel_page_shows_the_three_moments(): void
    {
        $this->product('SLIM FIT');

        $this->admin()->get(route('admin.ofertas-checkout.index'))
            ->assertOk()
            ->assertSee('Al agregar el producto')
            ->assertSee('Antes de pagar')
            ->assertSee('Al salir del sitio');
    }

    public function test_the_panel_accepts_a_combo_as_trigger(): void
    {
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }
        $combo = \App\Models\Admin\Combo::query()->create(['name' => '5 clásicos waffle', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);

        $payload = $this->payload();
        $payload['trigger'] = ['COMBO:'.$combo->id];
        $this->admin()->put(route('admin.ofertas-checkout.update'), $payload)->assertSessionHasNoErrors();

        $this->assertSame(['COMBO:'.$combo->id], CheckoutOffers::triggers());
    }

    public function test_the_panel_rejects_a_combo_that_does_not_exist(): void
    {
        foreach (['CUELLO CHINO', 'SLIM FIT', 'CLASICO'] as $name) {
            $this->product($name);
        }

        $this->admin()->put(route('admin.ofertas-checkout.update'), $this->payload(['trigger' => ['COMBO:999']]))
            ->assertSessionHasErrors('trigger.0');
    }

    public function test_the_pilot_stays_off_until_the_panel_turns_it_on(): void
    {
        $this->assertFalse(PilotOffers::enabled());
        $this->assertNull(PilotOffers::offer('salida'));
    }
}
