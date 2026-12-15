<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Producto;
use App\Models\PageContent;
use App\Models\User;
use App\Support\Checkout;
use App\Support\LegalDocuments;
use App\Support\Shipping;
use App\Support\SiteContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function save(array $content, array $extra = [])
    {
        return $this->admin()->put(route('admin.contenido.update'), ['c' => $content] + $extra);
    }

    public function test_an_unchecked_toggle_stays_off_after_saving(): void
    {
        // Por defecto la contraentrega sin adelanto está encendida; apagarla y guardar debe dejarla apagada.
        $this->assertTrue(SiteContent::get('envio.cod_sin_adelanto'));

        $this->save(['envio' => ['cod_sin_adelanto' => null]])->assertSessionHasNoErrors();

        $this->assertFalse((bool) SiteContent::get('envio.cod_sin_adelanto'));
        $this->assertNotContains(Checkout::PAY_COD, array_keys(Checkout::payNowOptions('domicilio', 80)));
    }

    public function test_without_edits_the_store_shows_the_original_texts_and_prices(): void
    {
        $this->assertSame(15.0, Shipping::rate('domicilio'));
        $this->assertSame(14.0, Shipping::rate('agencia'));
        $this->assertSame(30.0, Checkout::depositFor('agencia'));

        $this->get(route('web.contact'))
            ->assertOk()
            ->assertSee('atencioncliente@livex-agency.com.pe')
            ->assertSee('9am a 6pm L-V')
            ->assertSee('<dt>Delivery en Lima</dt><dd>S/ 15</dd>', false)
            ->assertSee('<dt>Envío por agencia Shalom</dt><dd>S/ 14</dd>', false)
            ->assertSee('¿Cuánto cuesta el envío?')
            ->assertSee('cuesta S/ 15');
        $this->assertSame('3 × S/ 50', SiteContent::combo());
    }

    public function test_admin_prices_change_what_is_charged_and_what_every_page_says(): void
    {
        $this->save(['envio' => ['home' => '18', 'agency' => '12', 'deposit_home' => '20', 'deposit_agency' => '25']])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame(18.0, Shipping::rate('domicilio'));
        $this->assertSame(12.0, Shipping::rate('agencia'));
        $this->assertSame(12.0, Shipping::cheapest());
        $this->assertSame(25.0, Checkout::depositFor('agencia'));
        $this->assertSame(20.0, Checkout::depositFor('domicilio'));

        $this->get(route('web.contact'))
            ->assertSee('<dt>Delivery en Lima</dt><dd>S/ 18</dd>', false)
            ->assertSee('<dt>Envío por agencia Shalom</dt><dd>S/ 12</dd>', false)
            ->assertSee('cuesta S/ 18')
            ->assertDontSee('Shalom S/ 14');

        $polo = Producto::query()->create(['name' => 'CLASICO', 'color' => null, 'talla' => 'M', 'stock' => 5, 'price' => 40, 'zazu_company_id' => 1]);
        $this->get(route('web.products.show', $polo->id))->assertSee('Envío a todo el Perú desde S/ 12');
    }

    public function test_free_shipping_is_a_valid_price_and_an_empty_field_goes_back_to_the_default(): void
    {
        $this->save(['envio' => ['home' => '0', 'agency' => '9']]);
        $this->assertSame(0.0, Shipping::rate('domicilio'));
        $this->assertSame(9.0, Shipping::cheapest(), 'el envío gratis no cuenta como el más barato');

        $this->save(['envio' => ['home' => '', 'agency' => '']]);
        $this->assertSame(15.0, Shipping::rate('domicilio'));
        $this->assertSame(14.0, Shipping::rate('agencia'));
    }

    public function test_only_what_differs_from_the_default_is_stored(): void
    {
        $this->save(['envio' => ['home' => '15', 'agency' => '11'], 'contacto' => ['email' => 'atencioncliente@livex-agency.com.pe', 'horario' => '10am a 7pm']]);

        $saved = PageContent::contentFor(SiteContent::SLUG);
        $this->assertArrayNotHasKey('home', $saved['envio']);
        $this->assertEquals(11, $saved['envio']['agency']);
        $this->assertArrayNotHasKey('email', $saved['contacto'] ?? []);
        $this->assertSame('10am a 7pm', $saved['contacto']['horario']);
    }

    public function test_contact_data_and_faqs_are_editable_with_price_marks(): void
    {
        $this->save([
            'contacto' => [
                'email' => 'hola@overshark.pe',
                'horario' => 'Todos los días 9am a 9pm',
                'faq' => [
                    ['q' => '¿Hacen envíos?', 'a' => 'Sí, desde {desde}.'],
                    ['q' => '', 'a' => ''],
                ],
            ],
        ])->assertSessionHasNoErrors();

        $this->get(route('web.contact'))
            ->assertSee('hola@overshark.pe')
            ->assertSee('Todos los días 9am a 9pm')
            ->assertSee('¿Hacen envíos?')
            ->assertSee('Sí, desde S/ 14.')
            ->assertDontSee('¿Cómo funcionan los combos?');

        $this->get(route('web.home', ['linea' => 'hombre']))->assertSee('hola@overshark.pe');
    }

    public function test_a_question_without_answer_is_rejected(): void
    {
        $this->save(['contacto' => ['faq' => [['q' => '¿Y esto?', 'a' => '']]]])->assertSessionHasErrors('c.contacto.faq.0.a');
    }

    public function test_provider_data_shows_in_the_legal_pages_and_the_claims_book(): void
    {
        $this->get(route('web.terms'))->assertSee('[por confirmar]');

        $this->save(['proveedor' => ['razon_social' => 'Overshark SAC', 'ruc' => '20123456789', 'domicilio' => 'Av. Lima 123', 'canal' => 'reclamos@overshark.pe']]);

        foreach ([route('web.terms'), route('web.privacy'), route('web.claims.create')] as $url) {
            $this->get($url)->assertSee('Overshark SAC')->assertSee('20123456789')->assertSee('reclamos@overshark.pe')->assertDontSee('[por confirmar]');
        }
    }

    public function test_legal_texts_are_editable_and_the_draft_note_can_be_hidden(): void
    {
        $this->get(route('web.privacy'))->assertSee('Versión de trabajo');

        $this->save(['legal' => [
            'privacy' => [0 => ['h' => '1. Quién es el responsable', 't' => 'Overshark SAC trata tus datos.']],
            'hide_note' => '1',
        ]]);

        $this->assertSame('1. Quién es el responsable', LegalDocuments::find('privacy')['sections'][0][0]);
        $this->assertSame('2. Datos que solicitamos', LegalDocuments::find('privacy')['sections'][1][0], 'las demás secciones siguen igual');

        $this->get(route('web.privacy'))
            ->assertSee('1. Quién es el responsable')
            ->assertSee('Overshark SAC trata tus datos.')
            ->assertDontSee('Versión de trabajo');
        $this->get(route('web.contact'))->assertSee('Overshark SAC trata tus datos.', false);
    }

    public function test_top_bar_and_promo_texts_follow_the_price_and_the_content(): void
    {
        // De «Promociones» solo queda el precio de combos ({combo} en los textos); la cinta y la Promo Wafflera ya no existen.
        $this->save(['promos' => ['combo' => '3 × S/ 55', 'anuncio_pago' => 'Paga al recibir', 'wafflera_title' => '10 prendas × S/ 120']]);

        $this->assertSame('3 × S/ 55', SiteContent::combo());
        $this->assertArrayNotHasKey('anuncio_pago', PageContent::contentFor(SiteContent::SLUG)['promos']);
        $this->assertArrayNotHasKey('wafflera_title', PageContent::contentFor(SiteContent::SLUG)['promos']);
        $this->withSession(['storefront.line' => 'hombre'])->get('/')->assertOk()->assertDontSee('class="os-announce"', false);
    }

    public function test_home_hero_texts_and_the_women_hero_photo_are_editable(): void
    {
        // Los textos de la página Contacto (cabecera, formulario y mensaje al enviar) se editan aquí.
        $this->save(['contacto' => ['titulo' => 'Hablemos', 'intro' => 'Te respondemos en {desde} minutos.', 'form_titulo' => 'Tu consulta']])->assertSessionHasNoErrors();

        $this->get(route('web.contact'))->assertOk()
            ->assertSee('<h1 class="page-title">Hablemos</h1>', false)
            ->assertSee('Te respondemos en S/ 14 minutos.')
            ->assertSee('Tu consulta');

        // La página ya no tiene campos de portadas (se editan en Tienda online → Portadas).
        $this->admin()->get(route('admin.contenido.edit'))->assertOk()
            ->assertSee('Página Contacto · título')
            ->assertDontSee('Portadas de Hombre y Mujer')->assertDontSee('Promo Wafflera')
            ->assertSee(route('admin.portadas.edit'), false);
    }

    public function test_prices_and_emails_are_validated(): void
    {
        $this->save(['envio' => ['home' => '-3'], 'contacto' => ['email' => 'no-es-correo']])
            ->assertSessionHasErrors(['c.envio.home', 'c.contacto.email']);
    }

    public function test_reset_restores_every_text_and_price_but_keeps_the_photos(): void
    {
        Storage::fake('public');
        $this->save(['envio' => ['home' => '20'], 'contacto' => ['horario' => 'Siempre']], ['images' => ['explorar_mujer' => UploadedFile::fake()->image('modelos.jpg')]]);

        $this->admin()->post(route('admin.contenido.reset'))->assertRedirect();

        $this->assertSame(15.0, Shipping::rate('domicilio'));
        $this->assertSame('9am a 6pm L-V', SiteContent::get('contacto.horario'));
        $this->assertNotEmpty(PageContent::contentFor(SiteContent::SLUG)['images']['explorar_mujer']);
    }

    public function test_the_admin_page_renders_with_current_values(): void
    {
        $this->save(['envio' => ['home' => '17.5']]);

        $this->admin()->get(route('admin.contenido.edit'))
            ->assertOk()
            ->assertSee('Contenido de la tienda')
            ->assertSee('value="17.5"', false)
            ->assertSee('Términos y condiciones (documento legal)')
            ->assertSee('Pregunta 1');
    }
}
