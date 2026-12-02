<?php

namespace Tests\Feature;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XmasCampaignTest extends TestCase
{
    use RefreshDatabase;

    private function combo(string $brand, array $items, float $price = 99, bool $active = true): Combo
    {
        return Combo::query()->create([
            'name' => 'Combo '.$items[0]['zazu'], 'brand' => $brand, 'price' => $price, 'imagen' => 'images/default-hero-banner.png',
            'items' => $items, 'status' => $active,
        ]);
    }

    private function product(string $name, ?int $company = 1): void
    {
        Producto::query()->create(['name' => $name, 'default_code' => $name.'-M', 'talla' => 'M', 'color' => 'NEGRO', 'stock' => 20, 'price' => 30, 'zazu_company_id' => $company]);
    }

    public function test_the_men_home_shows_the_christmas_carousel_linked_to_the_real_combos(): void
    {
        $this->product('SLIM FIT');
        $this->product('CLASICO');
        $slim = $this->combo('Overshark', [['zazu' => 'SLIM FIT', 'cantidad' => 5]], 95);
        $this->combo('Overshark', [['zazu' => 'CLASICO', 'cantidad' => 9]], 99, false);

        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertSee('class="os-xmas ', false)
            ->assertSee('images/navidad/fondo-5-slim-fit-escritorio.webp', false)
            ->assertSee('5 polos slim fit x')
            ->assertSee('S/ 95.00')
            ->assertSee('href="'.route('web.combos.show', $slim).'"', false)
            ->assertSee('Ver combo Slim Fit')
            // Combo inactivo o sin combo en la tienda: esa diapositiva no sale.
            ->assertDontSee('9 polos clásicos jersey x')
            ->assertDontSee('2 mom jeans + 2 slim fit x')
            ->assertDontSee('Black <span>Friday</span>', false);
    }

    public function test_girls_and_bravos_homes_use_their_own_christmas_colors(): void
    {
        $this->product('BABY TY');
        $this->product('POLERA NERU');
        Combo::query()->create([
            'name' => 'Elige 9', 'brand' => 'Girls', 'price' => 99, 'imagen' => 'images/default-hero-banner.png',
            'items' => [['zazu' => 'BABY TY', 'cantidad' => 1]], 'selection_mode' => 'choice', 'selection_limit' => 9, 'status' => true,
        ]);
        $this->combo('Bravos', [['zazu' => 'POLERA NERU', 'cantidad' => 3]]);

        $this->withSession(['storefront.line' => 'mujer'])->get('/')->assertOk()
            ->assertSee('os-xmas--light', false)
            ->assertSee('9 baby tees manga corta x');

        $this->get(route('web.brands.show', 'bravos'))->assertOk()
            ->assertSee('os-xmas--bravos', false)
            ->assertSee('3 poleras Neru x')
            ->assertDontSee('id="bravos-title"', false);
    }

    public function test_without_matching_combos_the_men_home_has_no_carousel(): void
    {
        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertDontSee('class="os-xmas ', false)
            ->assertDontSee('Black <span>Friday</span>', false)
            ->assertSee('Compra por prenda o en combo');
    }
}
