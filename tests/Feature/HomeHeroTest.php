<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_men_hero_is_the_black_friday_campaign_and_its_button_goes_to_the_combos(): void
    {
        // Portada del prototipo «overshark-web-completa»: sin Black Friday; beneficios, perchero, categorías,
        // confianza y familia (el carrusel y los combos aparecen cuando la tienda tiene esos combos).
        $this->withSession(['storefront.line' => 'hombre'])->get('/')
            ->assertOk()
            ->assertDontSee('Black <span>Friday</span>', false)
            ->assertSeeInOrder(['Compra por prenda o en combo', 'Clásico Jersey', 'Categorías', 'categoria=camisas', 'categoria=polos', 'categoria=jeans', 'Compra con confianza', 'Otras tiendas de nuestra familia'], false);
    }

    public function test_the_men_categories_section_has_polos_camisas_and_jeans(): void
    {
        $this->assertSame('jeans', \App\Support\StorefrontCategories::slugFor('JEANS', null, 'hombre'));
        $this->assertSame('pantalones', \App\Support\StorefrontCategories::slugFor('PANTALON BRATZ', null, 'hombre'));

        $html = $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertSee('categoria=jeans', false)
            ->getContent();

        $section = substr($html, (int) strpos($html, 'id="bh-categories-title"'));
        $section = substr($section, 0, (int) strpos($section, '</section>'));
        $this->assertStringContainsString('Jeans', $section);
        $this->assertStringNotContainsString('Poleras', $section);
        $this->assertStringNotContainsString('Joggers', $section);
    }

    public function test_the_men_shop_filter_only_offers_polos_camisas_and_jeans(): void
    {
        $this->assertSame(['polos', 'camisas', 'jeans'], array_keys(\App\Support\StorefrontCategories::shop('hombre')));
        // Las demás siguen existiendo (Bravos, outfit, promociones) y su enlace directo funciona.
        $this->assertNotNull(\App\Support\StorefrontCategories::find('pantalones', 'hombre'));

        $html = $this->withSession(['storefront.line' => 'hombre'])->get(route('web.products.search'))->assertOk()->getContent();
        $this->assertStringContainsString('<summary>Categoría</summary>', $html);
        $filter = substr($html, (int) strpos($html, '<summary>Categoría</summary>'));
        $filter = substr($filter, 0, (int) strpos($filter, '</details>'));
        $this->assertStringContainsString('Jeans', $filter);
        $this->assertStringNotContainsString('Poleras', $filter);
        $this->assertStringNotContainsString('Pantalones', $filter);
        $this->assertStringNotContainsString('Accesorios', $filter);
    }

    public function test_the_women_shop_and_home_only_offer_baby_tees_and_tops(): void
    {
        $this->assertSame(['baby-tees', 'tops'], array_keys(\App\Support\StorefrontCategories::shop('mujer')));
        $this->assertNotNull(\App\Support\StorefrontCategories::find('joggers', 'mujer'));

        $html = $this->withSession(['storefront.line' => 'mujer'])->get(route('web.products.search'))->assertOk()->getContent();
        $filter = substr($html, (int) strpos($html, 'id="f-cat"'));
        $filter = substr($filter, 0, (int) strpos($filter, 'id="f-size"') ?: null);
        $this->assertStringContainsString('Baby tees', $filter);
        $this->assertStringContainsString('Tops', $filter);
        $this->assertStringNotContainsString('Poleras', $filter);
        $this->assertStringNotContainsString('Joggers', $filter);
        $this->assertStringNotContainsString('Sets', $filter);

        $home = $this->withSession(['storefront.line' => 'mujer'])->get('/')->assertOk()->getContent();
        $section = substr($home, (int) strpos($home, 'id="bh-categories-title"'));
        $section = substr($section, 0, (int) strpos($section, '</section>'));
        $this->assertStringContainsString('Baby tees', $section);
        $this->assertStringContainsString('Tops', $section);
        $this->assertStringNotContainsString('Poleras', $section);
        $this->assertStringNotContainsString('Joggers', $section);
    }
}
