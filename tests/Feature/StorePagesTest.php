<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use App\Models\PageContent;
use App\Models\User;
use App\Support\StorePages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Admin → Tienda online: portadas de las marcas y looks de «Arma tu outfit» editables sección por sección. */
class StorePagesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function product(string $name, string $color = 'NEGRO', string $size = 'M'): Producto
    {
        return Producto::query()->create(['name' => $name, 'default_code' => "{$name}-{$color}-{$size}", 'color' => $color, 'talla' => $size, 'stock' => 9, 'price' => 30, 'zazu_company_id' => 1]);
    }

    /** El formulario como lo envía el panel: lo guardado (o lo original) con los cambios encima. */
    private function form(string $page, callable $change): array
    {
        $content = StorePages::content($page);
        $change($content);

        // Las listas llegan con claves propias, en el orden de la página.
        $keyed = function ($value) use (&$keyed) {
            if (! is_array($value)) {
                return $value;
            }

            return array_is_list($value) && $value !== [] && is_array($value[0])
                ? collect($value)->mapWithKeys(fn ($item, $i) => ['k'.$i => $keyed($item)])->all()
                : array_map($keyed, $value);
        };

        return ['c' => $keyed($content)];
    }

    public function test_the_editor_shows_every_section_with_its_brand_tabs_and_the_menu_entry(): void
    {
        $this->admin()->get(route('admin.portadas.edit'))->assertOk()
            ->assertSee('Portada Overshark')
            ->assertSeeInOrder(['Carrusel de temporada', 'Franja de beneficios', 'Perchero', 'Categorías', 'Arma tu combo', 'Bloque «Arma tu outfit»', 'Prendas destacadas', 'Compra con confianza', 'Otras tiendas de la familia'])
            ->assertSee(route('admin.portadas.edit', ['brand' => 'girls']), false)
            ->assertSee(route('admin.portadas.edit', ['brand' => 'bravos']), false)
            ->assertSee('TIENDA ONLINE')->assertSee('Portadas')->assertSee('Textos, envíos y legales')
            ->assertSee('Diapositiva 1')->assertSee('images/navidad/fondo-5-slim-fit-escritorio.webp', false);

        $this->admin()->get(route('admin.portadas.edit', ['brand' => 'bravos']))->assertOk()->assertSee('Portada Bravos')->assertSee('Polera Neru');
        $this->admin()->get(route('admin.outfits.index', ['line' => 'girls']))->assertOk()->assertSee('Arma tu outfit · Girls')->assertSee('Look 1')->assertSee('Básico negro');
        $this->admin()->get('/admin/portadas/otra')->assertNotFound();
    }

    public function test_texts_order_and_new_items_with_their_photo_reach_the_home(): void
    {
        Storage::fake('public');
        $this->product('WAFFLE');
        $this->product('CLASICO');
        $waffle = Combo::query()->create(['name' => 'Cinco waffle', 'brand' => 'Overshark', 'price' => 89, 'imagen' => 'images/default-hero-banner.png', 'items' => [['zazu' => 'WAFFLE', 'cantidad' => 5]], 'status' => true]);
        $clasico = Combo::query()->create(['name' => 'Nueve clásicos', 'brand' => 'Overshark', 'price' => 99, 'imagen' => 'images/default-hero-banner.png', 'items' => [['zazu' => 'CLASICO', 'cantidad' => 9]], 'status' => true]);

        $form = $this->form('portada-os', function (array &$c) use ($waffle) {
            $c['temporada']['saludo'] = 'Felices Fiestas';
            // Se deja solo la diapositiva de clásicos jersey, más una nueva (con su foto) apuntando al combo por id.
            $c['temporada']['slides'] = [$c['temporada']['slides'][3]];
            $c['temporada']['slides'][] = ['imagen_escritorio' => '', 'imagen_celular' => '', 'grande' => 'Waffle', 'sello' => 'Max', 'descripcion' => '5 waffle por', 'boton' => 'Lo quiero', 'ajuste' => 0.9, 'combo' => (string) $waffle->id];
            $c['beneficios']['texto_2'] = 'Devoluciones fáciles';
            $c['categorias']['items'][0]['titulo'] = 'Camisas de lino';
        });
        $form['c']['temporada']['slides']['k1']['imagen_escritorio__file'] = UploadedFile::fake()->image('fondo.jpg', 1600, 533);

        $this->admin()->put(route('admin.paginas.update', 'portada-os'), $form)->assertSessionHasNoErrors()->assertRedirect();

        $saved = PageContent::contentFor('portada-os');
        $this->assertCount(2, $saved['temporada']['slides']);
        $uploaded = $saved['temporada']['slides'][1]['imagen_escritorio'];
        $this->assertStringStartsWith('tienda/', $uploaded);
        Storage::disk('public')->assertExists($uploaded);

        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertSee('Felices Fiestas')
            ->assertSeeInOrder(['9 polos clásicos jersey x', '5 waffle por'])
            ->assertSee('href="'.route('web.combos.show', $clasico).'"', false)
            ->assertSee('href="'.route('web.combos.show', $waffle).'"', false)
            ->assertSee('/storage/'.$uploaded, false)
            ->assertSee('S/ 89.00')
            ->assertSee('Devoluciones fáciles')
            ->assertSee('Camisas de lino')
            ->assertDontSee('5 polos slim fit x');
    }

    public function test_sections_can_be_turned_off_and_trust_texts_use_the_shipping_prices(): void
    {
        $this->product('CLASICO');

        $form = $this->form('portada-os', function (array &$c) {
            $c['perchero']['activo'] = false;
            $c['temporada']['activo'] = false;
            $c['confianza']['items'][0]['texto'] = 'Lima {lima} y agencia {agencia}.';
            $c['confianza']['items'][0]['boton'] = 'Ver envíos';
            $c['familia']['items'] = [];
        });

        $this->admin()->put(route('admin.paginas.update', 'portada-os'), $form)->assertSessionHasNoErrors();

        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()
            ->assertDontSee('data-os-rack', false)
            ->assertDontSee('class="os-xmas ', false)
            ->assertSee('Lima S/ 15 y agencia S/ 14.')
            ->assertSee('Ver envíos')
            ->assertDontSee('Otras tiendas de nuestra familia');
    }

    public function test_outfit_looks_are_edited_with_their_garments(): void
    {
        $this->product('BABY TY', 'NEGRO', 'S');
        $this->product('PANTALON BRATZ', 'AZUL', 'M');

        $form = $this->form('outfit-girls', function (array &$c) {
            $c['textos']['titulo'] = 'Crea tu';
            $c['looks']['items'] = [[
                'nombre' => 'Look de prueba',
                'foto' => 'images/inicio/outfit/girls/look-g01.webp',
                'foto_celular' => 'images/inicio/outfit/girls/look-g01-sm.webp',
                'prendas' => [
                    ['producto' => 'BABY TY', 'nombre' => 'Baby Tee Negro', 'color' => 'negro', 'miniatura' => 'images/inicio/outfit/girls/prenda-g01-top.webp'],
                    ['producto' => 'PANTALON BRATZ', 'nombre' => '', 'color' => 'AZUL', 'miniatura' => 'images/inicio/outfit/girls/prenda-g01-pant.webp'],
                ],
            ]];
        });

        $this->admin()->put(route('admin.paginas.update', 'outfit-girls'), $form)->assertSessionHasNoErrors();

        $this->assertSame('NEGRO', PageContent::contentFor('outfit-girls')['looks']['items'][0]['prendas'][0]['color']);
        $this->withSession(['storefront.line' => 'mujer'])->get(route('web.outfit'))->assertOk()
            ->assertSee('Crea tu')
            ->assertSee('Look de prueba')
            ->assertSee('Baby Tee Negro')
            ->assertSee('Pantalon Bratz')
            ->assertDontSee('Escote y beige');
    }

    public function test_a_wrong_photo_is_rejected_and_restoring_deletes_the_uploads(): void
    {
        Storage::fake('public');

        $form = $this->form('portada-bravos', fn () => null);
        $form['c']['perchero']['prendas']['k0']['foto_colgada__file'] = UploadedFile::fake()->create('virus.exe', 10);
        $this->admin()->put(route('admin.paginas.update', 'portada-bravos'), $form)->assertSessionHasErrors('images');
        $this->assertFalse(PageContent::query()->where('slug', 'portada-bravos')->exists());

        $form = $this->form('portada-bravos', fn () => null);
        $form['c']['perchero']['prendas']['k0']['foto_colgada__file'] = UploadedFile::fake()->image('neru.png', 320, 340);
        $this->admin()->put(route('admin.paginas.update', 'portada-bravos'), $form)->assertSessionHasNoErrors();
        $uploaded = PageContent::contentFor('portada-bravos')['perchero']['prendas'][0]['foto_colgada'];
        Storage::disk('public')->assertExists($uploaded);

        // Las rutas que no son de la tienda no se aceptan.
        $form = $this->form('portada-bravos', fn (array &$c) => $c['perchero']['prendas'][1]['foto_lateral'] = '../.env');
        $this->admin()->put(route('admin.paginas.update', 'portada-bravos'), $form);
        $this->assertSame('', PageContent::contentFor('portada-bravos')['perchero']['prendas'][1]['foto_lateral']);

        $this->admin()->post(route('admin.paginas.reset', 'portada-bravos'))->assertRedirect();
        $this->assertFalse(PageContent::query()->where('slug', 'portada-bravos')->exists());
        Storage::disk('public')->assertMissing($uploaded);
        $this->assertSame('images/inicio/perchero-bravos/bravos-colgado-neru-negro.webp', StorePages::content('portada-bravos')['perchero']['prendas'][0]['foto_colgada']);
    }
}
