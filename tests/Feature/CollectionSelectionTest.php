<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionSelectionTest extends TestCase
{
    use \Tests\Concerns\GivesProductsColorPhotos;
    use RefreshDatabase;

    public function test_first_visit_shows_the_collection_selector(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('¿Qué quieres explorar?')
            ->assertSee(route('web.home', ['linea' => 'hombre']), false)
            ->assertSee(route('web.home', ['linea' => 'mujer']), false)
            ->assertSee('Envíos a todo el Perú')
            ->assertDontSee('Compras en vivo')
            ->assertDontSee('Asesoría personalizada');
    }

    public function test_choosing_a_line_remembers_it_and_shows_the_store(): void
    {
        $this->get(route('web.home', ['linea' => 'hombre']))
            ->assertOk()
            ->assertSessionHas('storefront.line', 'hombre')
            ->assertSee('Compra por prenda o en combo')
            ->assertDontSee('Compras en vivo')
            ->assertDontSee('Asesoría personalizada')
            ->assertDontSee('Compra manual')
            ->assertDontSeeText('Arma tu outfit con IA');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('¿Qué quieres explorar?')
            ->assertDontSeeText('Arma tu outfit con IA');
    }

    public function test_women_products_page_keeps_the_girls_design(): void
    {
        $this->get(route('web.girls.products'))
            ->assertOk()
            ->assertSee('Overshark Girls · Productos')
            ->assertSee('images/girls/logo-girls.png', false)
            ->assertSessionHas('storefront.line', 'mujer');
    }

    public function test_women_line_uses_its_own_hero_copy(): void
    {
        $this->withSession(['storefront.line' => 'mujer'])
            ->get('/')
            ->assertOk()
            ->assertSee('data-theme="girls"', false)
            ->assertSeeInOrder(['Combos de baby tees desde S/ 99', 'Categorías', 'Baby tees', 'Compra con confianza', 'Otras tiendas'], false)
            ->assertDontSee('dominar');
    }

    public function test_women_home_lists_only_girls_best_sellers(): void
    {
        foreach (['BABY TY' => 'BABY-1', 'WAFFLE' => 'WAF-1'] as $name => $code) {
            \App\Models\Admin\Producto::query()->create([
                'name' => $name, 'default_code' => $code, 'talla' => 'M', 'color' => 'ROSA', 'stock' => 5, 'price' => 17, 'zazu_company_id' => 1,
            ]);
        }
        $babyTee = \App\Models\Admin\Producto::query()->where('name', 'BABY TY')->firstOrFail();

        // El perchero de Girls solo cuelga prendas Girls (el waffle es de hombre).
        $this->withSession(['storefront.line' => 'mujer'])
            ->get('/')
            ->assertOk()
            // Al tocar la prenda se abre su ficha (resources/js/brand-home.js) con el producto real.
            ->assertSee('data-rack-info="{&quot;id&quot;:'.$babyTee->id.',', false)
            ->assertSee('Baby Tee')
            ->assertDontSee('Clásico Waffle');
    }

    public function test_unknown_line_still_shows_the_selector(): void
    {
        $this->get('/?linea=ninos')
            ->assertOk()
            ->assertSee('¿Qué quieres explorar?')
            ->assertSessionMissing('storefront.line');
    }

    public function test_selector_stays_available_after_choosing(): void
    {
        $this->withSession(['storefront.line' => 'hombre'])
            ->get(route('web.explore'))
            ->assertOk()
            ->assertSee('¿Qué quieres explorar?');
    }

    public function test_outfit_builder_lists_outfit_combos_with_their_garments(): void
    {
        // Sin stock de sus prendas no hay looks.
        $this->withSession(['storefront.line' => 'hombre'])->get(route('web.outfit'))->assertOk()->assertSee('Los looks vuelven pronto');

        $polo = \App\Models\Admin\Producto::query()->create(['name' => 'CLASICO', 'default_code' => 'CL-N-M', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 4, 'price' => 17, 'zazu_company_id' => 1]);
        $jean = \App\Models\Admin\Producto::query()->create(['name' => 'JEANS', 'default_code' => 'JE-C-32', 'color' => 'CELESTE', 'talla' => '32', 'stock' => 3, 'price' => 80, 'zazu_company_id' => 1]);

        // Look «Básico negro» del prototipo: polo clásico negro + mom jeans celeste, a su precio (S/ 17 + S/ 80).
        $this->withSession(['storefront.line' => 'hombre'])->get(route('web.outfit'))
            ->assertOk()
            ->assertSee('data-theme="os"', false)
            ->assertSee('Básico negro')
            ->assertSee('Polo Clásico Jersey')
            ->assertSee('Mom Jeans Clásico')
            // Cada talla de cada color lleva la variante que se agrega a la bolsa.
            ->assertSee('&quot;M&quot;:'.$polo->id, false)
            ->assertSee('&quot;32&quot;:'.$jean->id, false)
            ->assertDontSee('Denim oscuro'); // sus prendas (slim fit, jean madera) no tienen stock
    }

    public function test_outfit_builder_shows_only_the_looks_of_the_chosen_line(): void
    {
        $make = fn (string $name, string $color, string $size) => \App\Models\Admin\Producto::query()->create(['name' => $name, 'default_code' => "{$name}-{$color}-{$size}", 'color' => $color, 'talla' => $size, 'stock' => 4, 'price' => 30, 'zazu_company_id' => 1]);
        $make('BABY TY ESCOTE', 'NEGRO', 'S');
        $make('PANTALONES CATANIA', 'BEIGE', 'M');
        $make('CLASICO', 'NEGRO', 'M');
        $make('JEANS', 'CELESTE', '32');

        $this->withSession(['storefront.line' => 'mujer'])->get(route('web.outfit'))
            ->assertOk()
            ->assertSee('data-theme="girls"', false)
            ->assertSee('Escote y beige')
            ->assertDontSee('Mom Jeans Clásico');

        $this->get(route('web.outfit', ['linea' => 'hombre']))
            ->assertOk()
            ->assertSee('data-theme="os"', false)
            ->assertSee('Básico negro')
            ->assertDontSee('Escote y beige');
    }

    public function test_baby_ty_from_zazu_is_shown_and_found_as_baby_tee(): void
    {
        $this->assertSame('BABY TEE MANGA', \App\Support\ProductName::display('BABY TY MANGA'));
        $this->assertSame('Baby Tee', \App\Support\ProductName::title('BABY TY'));
        $this->assertSame('Top Rib', \App\Support\ProductName::title('TOP RIB'));

        \App\Models\Admin\Producto::query()->create([
            'name' => 'BABY TY', 'default_code' => 'BT-N-M', 'talla' => 'M', 'color' => 'NEGRO', 'stock' => 5, 'price' => 17, 'zazu_company_id' => 1,
        ]);

        $this->withSession(['storefront.line' => 'mujer'])
            ->get(route('web.products.search', ['q' => 'baby tee']))
            ->assertOk()
            ->assertSee('Resultados para «baby tee»')
            ->assertSee('<p class="card-name">Baby Tee</p>', false)
            ->assertDontSee('Baby Ty');
    }
}
