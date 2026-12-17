<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Departamento;
use App\Models\Admin\Distrito;
use App\Models\Admin\Order;
use App\Models\Admin\PaymentGateway;
use App\Models\Admin\Producto;
use App\Models\Admin\Provincia;
use App\Models\User;
use App\Services\Payments\CulqiGateway;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CulqiCheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const LIVE = ['public_key' => 'pk_live_abc123', 'secret_key' => 'sk_live_abc123'];

    private const TEST = ['public_key' => 'pk_test_abc123', 'secret_key' => 'sk_test_abc123'];

    private Producto $polo;

    private Distrito $miraflores;

    /** Respuesta de POST /charges: [cuerpo, HTTP] o null para simular que Culqi no responde. */
    private ?array $chargeResponse = null;

    /** Cargos que existen en Culqi (GET /charges y GET /charges/{id}); null: la API falla. */
    private ?array $charges = [];

    /** Veces que se pidió cobrar (Http::recorded no cuenta las que no tuvieron respuesta). */
    private int $attempts = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->polo = Producto::query()->create([
            'name' => 'CLASICO', 'default_code' => 'CL-N-M', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 3, 'price' => 40, 'zazu_company_id' => 1,
        ]);
        $lima = Provincia::query()->create(['departamento_id' => Departamento::query()->create(['name' => 'Lima'])->id, 'name' => 'Lima']);
        $this->miraflores = Distrito::query()->create(['provincia_id' => $lima->id, 'name' => 'Miraflores']);

        Http::fake(function (HttpRequest $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if (! str_starts_with($request->url(), CulqiGateway::API)) {
                return Http::response([], 404);
            }
            if (! in_array($request->header('Authorization')[0], ['Bearer '.self::LIVE['secret_key'], 'Bearer '.self::TEST['secret_key']], true)) {
                return Http::response(['object' => 'error', 'type' => 'authentication_error'], 401);
            }
            if ($request->method() === 'POST') {
                $this->attempts++;

                return $this->chargeResponse ? Http::response(...$this->chargeResponse) : throw new ConnectionException('timeout');
            }
            if ($this->charges === null) {
                return Http::response([], 500);
            }
            if ($path === '/v2/charges') {
                return Http::response(['data' => $this->charges]);
            }
            $charge = collect($this->charges)->firstWhere('id', basename($path));

            return $charge ? Http::response($charge) : Http::response(['object' => 'error'], 404);
        });
    }

    private function enableCulqi(string $environment = 'production'): PaymentGateway
    {
        return tap(PaymentGateway::query()->where('provider', 'culqi')->sole())
            ->update(['enabled' => true, 'environment' => $environment, 'credentials' => $environment === 'production' ? self::LIVE : self::TEST]);
    }

    private function fillCheckout(): void
    {
        $this->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 2]);
        $this->post(route('web.checkout.personal.store'), [
            'email' => 'ana@example.com', 'nombres' => 'Ana', 'apellidos' => 'Ríos', 'phone' => '987654321',
            'doc_type' => 'DNI', 'doc_number' => '12345678', 'distrito_id' => $this->miraflores->id,
            'address' => 'Av. Larco 123', 'delivery' => 'domicilio', 'delivery_lat' => -12.1211, 'delivery_lng' => -77.0297, 'invoice' => 'boleta',
        ]);
    }

    private function placeOrder(): Order
    {
        $this->fillCheckout();
        $this->get(route('web.checkout.payment'))->assertOk()->assertSee('Tarjeta o Yape · Culqi');
        $this->post(route('web.checkout.place'), ['method' => 'culqi', 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'])
            ->assertRedirect(route('web.checkout.pay', Order::query()->sole()));

        return Order::query()->sole();
    }

    private function charge(Order $order, array $overrides = []): array
    {
        return array_merge([
            'object' => 'charge', 'id' => 'chr_live_AAAA1111', 'amount' => 9500, 'amount_refunded' => 0, 'currency_code' => 'PEN', 'capture' => true,
            'outcome' => ['type' => 'venta_exitosa', 'code' => 'AUT0000'],
            'metadata' => ['store' => 'overshark-web', 'order_id' => (string) $order->id, 'order_code' => $order->code()],
        ], $overrides);
    }

    private function pay(Order $order, array $data = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson(route('web.checkout.culqi.charge', $order), $data + ['token' => 'tkn_live_token1', 'email' => 'ana@example.com', 'device_id' => 'device-1']);
    }

    private function orderStatus(Order $order): ?string
    {
        return $order->fresh('statusOrder')->statusName();
    }

    private function chargesSent(): int
    {
        return $this->attempts;
    }

    public function test_the_buyer_pays_inside_the_store_and_the_approved_charge_confirms_the_order(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();
        $this->assertSame('culqi', $order->payment_gateway);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->statusName());
        $this->assertFalse($order->is_test);

        $this->get(route('web.checkout.pay', $order))->assertOk()
            ->assertSee('js.culqi.com/checkout-js', false)->assertSee('3ds.culqi.com', false)
            ->assertSee('pk_live_abc123')->assertDontSee('sk_live_abc123')->assertDontSee('Culqi en Pruebas');

        $this->chargeResponse = [$this->charge($order), 201];
        // El importe que mande el navegador no cuenta: se cobra el del pedido.
        $this->pay($order, ['amount' => 100])->assertOk()->assertJson(['redirect' => route('web.checkout.done', $order)]);
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
        $this->assertSame('chr_live_AAAA1111', $order->fresh()->pago_referencia);
        $this->assertTrue($order->tasks()->exists());

        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'POST'
            && $request['amount'] === 9500 && $request['currency_code'] === 'PEN' && $request['source_id'] === 'tkn_live_token1'
            && $request['capture'] === true && $request['antifraud_details']['device_finger_print_id'] === 'device-1'
            && $request['metadata']['order_id'] === (string) $order->id && ! isset($request['authentication_3DS']));

        // Ya pagado: no se vuelve a cobrar.
        $this->pay($order, ['token' => 'tkn_live_token2'])->assertOk()->assertJson(['redirect' => route('web.checkout.done', $order)]);
        $this->assertSame(1, $this->chargesSent());
    }

    public function test_a_charge_under_review_is_sent_again_with_the_3ds_result(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        // Da igual si Culqi lo responde con 200 o 201.
        foreach ([200, 201] as $http) {
            $this->chargeResponse = [['action_code' => 'REVIEW', 'user_message' => 'Se requiere autenticación'], $http];
            $this->pay($order)->assertOk()->assertExactJson(['review' => true]);
        }
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $this->orderStatus($order));

        $authentication = ['eci' => '05', 'xid' => 'xid-1', 'cavv' => 'cavv-1', 'protocolVersion' => '2.1.0', 'directoryServerTransactionId' => 'ds-1'];
        $this->chargeResponse = [$this->charge($order), 200];
        $this->pay($order, ['authentication' => $authentication])->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
        Http::assertSent(fn (HttpRequest $request) => $request->method() === 'POST' && ($request->data()['authentication_3DS'] ?? null) === $authentication);
    }

    public function test_a_declined_card_can_be_retried_and_its_exact_reason_is_not_revealed(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        $this->chargeResponse = [['object' => 'error', 'type' => 'card_error', 'decline_code' => 'insufficient_funds', 'user_message' => 'x'], 402];
        $this->pay($order)->assertStatus(422)->assertJson(['message' => 'Tu tarjeta no tiene fondos suficientes. Prueba con otra tarjeta.']);

        $this->chargeResponse = [['object' => 'error', 'type' => 'card_error', 'decline_code' => 'stolen_card', 'user_message' => 'Tarjeta robada'], 402];
        $this->pay($order)->assertStatus(422)->assertDontSee('robada');
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $this->orderStatus($order));

        $this->chargeResponse = [$this->charge($order), 201];
        $this->pay($order)->assertOk();
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
    }

    public function test_when_culqi_does_not_answer_the_buyer_is_not_charged_twice(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        // Culqi no responde: pudo haber cobrado. Se pide comprobar, no reintentar.
        $this->chargeResponse = null;
        $this->pay($order)->assertStatus(409)->assertJson(['check' => route('web.checkout.done', [$order, 'verificar' => 1])]);

        // Reintento inmediato, con el cargo todavía invisible o con la API caída: no se cobra.
        $this->chargeResponse = [$this->charge($order, ['id' => 'chr_live_SEGUNDO']), 201];
        $this->pay($order)->assertStatus(409);
        $this->charges = null;
        $this->pay($order)->assertStatus(409);
        $this->assertSame(1, $this->chargesSent());

        // El primer cargo sí había entrado: confirma el pedido sin cobrar otra vez.
        $this->charges = [$this->charge($order)];
        $this->pay($order)->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
        $this->assertSame('chr_live_AAAA1111', $order->fresh()->pago_referencia);
        $this->assertSame(1, $this->chargesSent());
    }

    public function test_after_the_waiting_time_an_unanswered_charge_that_never_existed_can_be_retried(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();
        $this->chargeResponse = null;
        $this->pay($order)->assertStatus(409);

        $this->travel(3)->minutes();
        $this->chargeResponse = [$this->charge($order), 201];
        $this->pay($order)->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
    }

    public function test_an_order_about_to_expire_is_not_charged(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();
        $order->update(['pago_qr_expira' => now()->addSeconds(20)]);

        $this->pay($order)->assertStatus(422);
        $this->assertSame(0, $this->chargesSent());
    }

    public function test_already_paid_looks_the_charge_up_in_culqi(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        $this->get(route('web.checkout.done', [$order, 'verificar' => 1]))->assertRedirect(route('web.checkout.done', $order))->assertSessionHasErrors('payment');
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $this->orderStatus($order));

        $this->charges = [$this->charge($order)];
        $this->get(route('web.checkout.done', [$order, 'verificar' => 1]))->assertRedirect(route('web.checkout.done', $order));
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
    }

    public function test_the_webhook_is_never_trusted_and_only_a_matching_charge_in_the_api_confirms(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();
        // Culqi manda el cargo como texto JSON dentro de data.
        $notice = fn () => $this->postJson('/webhooks/culqi', ['object' => 'event', 'type' => 'charge.creation.succeeded', 'data' => json_encode($this->charge($order))]);

        // El aviso dice que pagó, pero el cargo no existe en Culqi o no corresponde.
        $notice()->assertOk();
        foreach ([
            ['amount' => 100], ['currency_code' => 'USD'], ['outcome' => ['type' => 'card_error']], ['capture' => false], ['amount_refunded' => 9500],
            ['metadata' => ['order_id' => (string) $order->id]], ['metadata' => ['store' => 'overshark-web', 'order_id' => (string) $order->id, 'order_code' => 'OS-999999']],
        ] as $wrong) {
            $this->charges = [$this->charge($order, $wrong)];
            $notice()->assertOk();
            $this->assertSame(Checkout::STATUS_AWAITING_QR, $this->orderStatus($order), json_encode($wrong));
        }

        // La API falla: 503 para que Culqi reintente.
        $this->charges = null;
        $notice()->assertStatus(503);

        $this->charges = [$this->charge($order)];
        $notice()->assertOk();
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
        $notice()->assertOk();
        $this->assertSame('chr_live_AAAA1111', $order->fresh()->pago_referencia);
    }

    public function test_a_test_charge_never_confirms_an_order_in_production(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        $this->chargeResponse = [$this->charge($order, ['id' => 'chr_test_AAAA1111']), 201];
        $this->pay($order)->assertStatus(409);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $this->orderStatus($order));
    }

    public function test_in_test_mode_only_the_admin_preview_sees_culqi_and_the_order_is_marked_as_a_test(): void
    {
        $gateway = $this->enableCulqi('test');

        // Un cliente cualquiera no la ve ni puede elegirla.
        $this->fillCheckout();
        $this->get(route('web.checkout.payment'))->assertOk()->assertDontSee('Culqi');
        $this->post(route('web.checkout.place'), ['method' => 'culqi', 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'])->assertSessionHasErrors('method');
        $this->assertSame(0, Order::query()->count());

        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
        $this->get(route('admin.pasarelas-pago.index'))->assertOk()->assertSee('Solo pruebas')->assertSee('Probar en la tienda');
        $this->post(route('admin.pasarelas-pago.preview', $gateway))->assertRedirect(route('web.home'));

        $this->get(route('web.checkout.payment'))->assertOk()->assertSee('Tarjeta o Yape · Culqi');
        $this->post(route('web.checkout.place'), ['method' => 'culqi', 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();
        $this->assertTrue($order->is_test);
        $this->get(route('web.checkout.pay', $order))->assertOk()->assertSee('Culqi en Pruebas');

        $this->chargeResponse = [$this->charge($order, ['id' => 'chr_test_AAAA1111']), 201];
        $this->pay($order, ['token' => 'tkn_test_token1'])->assertOk()->assertJsonStructure(['redirect']);
        $this->assertSame(Checkout::STATUS_PAID, $this->orderStatus($order));
        // Ni venta en el CRM ni correo a la clienta.
        $this->assertFalse($order->tasks()->exists());
        $this->get(route('web.checkout.thanks', $order))->assertOk()->assertDontSee("'Purchase'", false);

        $this->travel(3)->hours();
        $this->assertFalse(CulqiGateway::previewing());
    }

    public function test_the_payment_pages_and_the_admin_order_show_the_time_of_lima(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();
        PaymentGateway::query()->where('provider', 'mercadopago')->sole()
            ->update(['enabled' => true, 'environment' => 'production', 'credentials' => ['access_token' => 'APP_USR-1', 'public_key' => 'APP_USR-2']]);
        // La base guarda UTC: 20:03 UTC son las 15:03 en Lima.
        $order->update(['pago_qr_expira' => now()->addDay()->setTime(20, 3)]);

        foreach (['izipay', 'mercadopago', 'culqi'] as $gateway) {
            $order->update(['payment_gateway' => $gateway]);
            $this->get(route('web.checkout.pay', $order))->assertOk()->assertSee('se reserva hasta las 15:03')->assertDontSee('20:03');
        }

        // En el detalle del pedido del panel también.
        $order->update(['pago_reportado_at' => now()->setTime(21, 4), 'pago_confirmado_por' => 'Equipo', 'pago_confirmado_at' => now()->setTime(22, 5)]);
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
        $this->get(route('admin.pedidos.show', $order))->assertOk()->assertSee('15:03')->assertSee('16:04')->assertSee('17:05')
            ->assertDontSee('20:03')->assertDontSee('21:04')->assertDontSee('22:05');
    }

    public function test_only_the_buyer_session_can_charge_and_only_with_a_culqi_token(): void
    {
        $this->enableCulqi();
        $order = $this->placeOrder();

        $this->pay($order, ['token' => '4111111111111111'])->assertStatus(422)->assertJsonValidationErrors('token');
        $this->flushSession();
        $this->pay($order)->assertNotFound();
        $this->assertSame(0, $this->chargesSent());
    }

    public function test_admin_checks_the_keys_before_enabling_culqi(): void
    {
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
        $gateway = PaymentGateway::query()->where('provider', 'culqi')->sole();
        $save = fn (string $environment, array $keys) => $this->from(route('admin.pasarelas-pago.index'))
            ->put(route('admin.pasarelas-pago.update', $gateway), ['environment' => $environment, 'enabled' => 1, 'credentials' => $keys]);

        // Llaves del otro ambiente, cruzadas o rechazadas por Culqi: no se activa.
        $save('production', self::TEST)->assertSessionHasErrors('credentials');
        $save('test', self::LIVE)->assertSessionHasErrors('credentials');
        $save('production', ['public_key' => self::LIVE['secret_key'], 'secret_key' => self::LIVE['public_key']])->assertSessionHasErrors('credentials');
        $save('production', ['secret_key' => 'sk_live_mala'] + self::LIVE)->assertSessionHasErrors('credentials');
        $this->assertFalse($gateway->fresh()->enabled);

        $save('production', self::LIVE)->assertSessionHasNoErrors();
        $this->assertTrue($gateway->fresh()->isAvailable());
        $this->post(route('admin.pasarelas-pago.test', $gateway))->assertSessionHas('status', fn ($status) => str_contains($status, 'Culqi aceptó'));
        $this->get(route('admin.pasarelas-pago.index'))->assertOk()->assertSee('Visible en tienda')->assertSee(route('web.payments.culqi.webhook'))
            ->assertDontSee('Integración pendiente')->assertDontSee(self::LIVE['secret_key']);
        // En Producción no hay modo de prueba que abrir.
        $this->post(route('admin.pasarelas-pago.preview', $gateway))->assertNotFound();
    }
}
