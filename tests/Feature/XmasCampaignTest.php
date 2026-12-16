<?php

namespace Tests\Feature;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class XmasCampaignTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_home_shows_the_santa_christmas_banner_with_its_own_video_and_theme(): void
    {
        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertSee('class="os-xmas santa"', false)
            ->assertSee('images/navidad/papa-noel/overshark.mp4', false)
            ->assertSee('images/navidad/papa-noel/luces-de-diciembre.mp3', false)
            ->assertSee('Regala')
            ->assertSee('Ir a tienda')
            ->assertSee('data-theme="os"', false)
            ->assertDontSee('data-xmas-slide', false);

        $this->withSession(['storefront.line' => 'mujer'])->get('/')->assertOk()
            ->assertSee('images/navidad/papa-noel/girls.mp4', false)
            ->assertSee('data-theme="girls"', false);

        $this->get(route('web.brands.show', 'bravos'))->assertOk()
            ->assertSee('images/navidad/papa-noel/bravos.mp4', false)
            ->assertSee('data-theme="bravos"', false);
    }

    public function test_the_santa_banner_disappears_when_the_season_is_turned_off(): void
    {
        $content = \App\Support\StorePages::content('portada-os');
        $content['temporada']['activo'] = false;
        \App\Models\PageContent::query()->updateOrCreate(['slug' => 'portada-os'], ['content' => $content]);

        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertDontSee('class="os-xmas santa"', false);
    }

    public function test_the_offer_line_only_shows_once_it_is_written_in_the_admin(): void
    {
        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertDontSee('santa-oferta', false)
            ->assertDontSee('% de descuento');

        $content = \App\Support\StorePages::content('portada-os');
        $content['temporada']['oferta'] = 'Hasta 50% de descuento';
        \App\Models\PageContent::query()->updateOrCreate(['slug' => 'portada-os'], ['content' => $content]);

        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertSee('santa-oferta', false)
            ->assertSee('Hasta 50% de descuento');
    }
}
