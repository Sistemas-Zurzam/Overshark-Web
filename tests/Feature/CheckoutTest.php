<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Departamento;
use App\Models\Admin\Distrito;
use App\Models\Admin\MetodoPago;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\Provincia;
use App\Models\User;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PaysWithIzipay;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use PaysWithIzipay;
    use RefreshDatabase;

    private Producto $polo;

    private Distrito $miraflores;

    private Distrito $wanchaq;

    private int $shalomWanchaq;

    protected function setUp(): void
    {
        parent::setUp();

        $this->polo = Producto::query()->create([
            'name' => 'CLASICO', 'default_code' => 'CL-N-M', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 3, 'price' => 40, 'zazu_company_id' => 1,
        ]);
        $lima = Provincia::query()->create(['departamento_id' => Departamento::query()->create(['name' => 'Lima'])->id, 'name' => 'Lima']);
        $cusco = Provincia::query()->create(['departamento_id' => Departamento::query()->create(['name' => 'Cusco'])->id, 'name' => 'Cusco']);
        $this->miraflores = Distrito::query()->create(['provincia_id' => $lima->id, 'name' => 'Miraflores']);
        $this->wanchaq = Distrito::query()->create(['provincia_id' => $cusco->id, 'name' => 'Wanchaq']);

        // Agencias Shalom (tabla courier): una en el distrito de la clienta y otra en la misma provincia.
        DB::table('courier')->insert([
            ['ter_id' => '900', 'lugar_over' => 'CUSCO - AV. LA CULTURA', 'direccion' => 'AV. LA CULTURA 500, CUSCO', 'zona' => 'CUSCO', 'provincia' => 'CUSCO', 'departamento' => 'CUSCO'],
            ['ter_id' => '901', 'lugar_over' => 'MIRAFLORES - AV. PARDO', 'direccion' => 'AV. PARDO 200', 'zona' => 'MIRAFLORES', 'provincia' => 'LIMA', 'departamento' => 'LIMA'],
        ]);
        $this->shalomWanchaq = DB::table('courier')->insertGetId([
            'ter_id' => '902', 'lugar_over' => 'WANCHAQ - AV. SOL', 'direccion' => 'AV. SOL 100, WANCHAQ', 'zona' => 'WANCHAQ', 'provincia' => 'CUSCO', 'departamento' => 'CUSCO',
        ]);

        // Izipay con llaves de prueba y su API simulada: crear el pago devuelve un formToken.
        $this->configureIzipay();
        Http::fake(['api.izipay.test/*' => Http::response(['status' => 'SUCCESS', 'answer' => ['formToken' => 'FORMTOKEN_TEST']], 200)]);
    }

    private function addToCart(int $qty = 2): void
    {
        $this->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => $qty]);
    }

    private function customer(array $overrides = []): array
    {
        return array_merge([
            'email' => 'ana@example.com', 'nombres' => 'Ana', 'apellidos' => 'Ríos', 'phone' => '987654321',
            'doc_type' => 'DNI', 'doc_number' => '12345678', 'distrito_id' => $this->miraflores->id,
            'address' => 'Av. Larco 123', 'delivery' => 'domicilio', 'delivery_lat' => -12.1211, 'delivery_lng' => -77.0297, 'invoice' => 'boleta',
        ], $overrides);
    }

    public function test_cart_shows_prices_with_taxes_included_and_shipping_only_after_choosing_delivery(): void
    {
        $this->get(route('web.cart.index'))->assertOk()->assertSee('Tu carrito está vacío');

        $this->addToCart();

        // En el carrito aún no hay tipo de entrega: el total es el subtotal, sin fila de envío.
        $this->get(route('web.cart.index'))
            ->assertOk()
            ->assertSee('Subtotal (2 prendas)')
            ->assertSee('S/ 80.00')
            ->assertDontSee('S/ 15.00')
            ->assertDontSee('S/ 95.00')
            ->assertDontSee('IGV');

        $this->get(route('web.checkout.personal'))->assertOk()->assertSee('S/ 95.00');
    }

    public function test_details_are_validated_and_home_delivery_is_only_for_lima(): void
    {
        $this->addToCart();

        $this->post(route('web.checkout.personal.store'), $this->customer(['phone' => '12345']))
            ->assertSessionHasErrors('phone');

        // DNI de 8 dígitos y CE de 9 a 12 caracteres.
        $this->post(route('web.checkout.personal.store'), $this->customer(['doc_number' => '729865355555']))
            ->assertSessionHasErrors(['doc_number' => 'El DNI tiene 8 dígitos.']);
        $this->post(route('web.checkout.personal.store'), $this->customer(['doc_type' => 'CE', 'doc_number' => '0012345678901']))
            ->assertSessionHasErrors('doc_number');

        $this->post(route('web.checkout.personal.store'), $this->customer(['distrito_id' => $this->wanchaq->id, 'delivery_lat' => -13.5226, 'delivery_lng' => -71.9673]))
            ->assertSessionHasErrors('delivery');

        // Delivery solo dentro de la cobertura: sin ubicar la dirección en el mapa no pasa, aunque el distrito sea de Lima,
        // y un punto de Lima fuera del área (Ancón) tampoco: se sugiere el courier.
        $this->post(route('web.checkout.personal.store'), $this->customer(['delivery_lat' => null, 'delivery_lng' => null]))
            ->assertSessionHasErrors(['delivery' => 'Ubica tu dirección en el mapa para confirmar que llega el delivery. Si no la encuentras, elige envío por courier (agencia Shalom).']);
        $this->assertFalse(\App\Support\DeliveryCoverage::contains(-11.7735, -77.1750));
        $this->post(route('web.checkout.personal.store'), $this->customer(['delivery_lat' => -11.7735, 'delivery_lng' => -77.1750]))
            ->assertSessionHasErrors(['delivery' => 'Tu dirección está fuera de la cobertura de delivery. Te lo enviamos por courier: elige una agencia Shalom cerca de ti.']);
        $this->post(route('web.checkout.personal.store'), $this->customer(['reference' => 'Casa de mi mamá, puerta verde']))
            ->assertSessionHasNoErrors()->assertRedirect(route('web.checkout.payment'));
        $this->assertSame('Casa de mi mamá, puerta verde', session('checkout.customer.reference'));

        // La agencia debe ser una agencia Shalom de la lista.
        $this->post(route('web.checkout.personal.store'), $this->customer(['distrito_id' => $this->wanchaq->id, 'delivery' => 'agencia', 'agency' => 'Mi casa']))
            ->assertSessionHasErrors(['agency' => 'Elige una agencia Shalom de la lista.']);

        $this->post(route('web.checkout.personal.store'), $this->customer(['distrito_id' => $this->wanchaq->id, 'delivery' => 'agencia', 'agency' => $this->shalomWanchaq]))
            ->assertRedirect(route('web.checkout.payment'));
        $this->assertSame($this->shalomWanchaq, session('checkout.customer.agency_id'));
        $this->assertSame('Shalom WANCHAQ - AV. SOL — AV. SOL 100, WANCHAQ', session('checkout.customer.agency'));
    }

    public function test_shalom_agencies_of_the_province_are_listed_with_the_customer_district_first(): void
    {
        $agencies = $this->getJson(route('web.checkout.courier-agencies', ['departamento' => 'Cusco', 'provincia' => 'Cusco', 'distrito' => 'Wanchaq']))
            ->assertOk()
            ->json('agencies');

        $this->assertSame(['WANCHAQ - AV. SOL', 'CUSCO - AV. LA CULTURA'], array_column($agencies, 'name'));
        $this->assertSame([true, false], array_column($agencies, 'near'));

        $this->getJson(route('web.checkout.courier-agencies', ['departamento' => 'Cusco', 'provincia' => 'Cusco', 'distrito' => 'Wanchaq', 'q' => 'cultura']))
            ->assertJsonCount(1, 'agencies')
            ->assertJsonPath('agencies.0.address', 'AV. LA CULTURA 500, CUSCO');
    }

    public function test_wallet_payment_shows_the_qr_then_ya_pague_and_the_team_confirms_it(): void
    {
        $yape = MetodoPago::query()->create(['name' => 'Yape', 'numero' => '999888777', 'titular' => 'Overshark SAC', 'status' => true]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());

        // 08 · Pagar y confirmar: cuánto pagas ahora (completo o adelanto de S/ 15) y el medio.
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertSee('¿Cuánto pagas ahora?')
            ->assertSeeInOrder(['Pago completo', 'S/ 95.00', 'Adelanto', 'S/ 15.00'])
            ->assertSee('Método de pago')
            ->assertSee('Te mostramos la cuenta y la referencia del pedido');
        $token = session('checkout.token');

        // Ya no se pide la captura antes: el pedido se crea y lleva a la pantalla de pago.
        $response = $this->post(route('web.checkout.place'), ['pay_now' => 'completo', 'method' => (string) $yape->id, 'token' => $token, 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();
        $response->assertRedirect(route('web.checkout.qr', $order));
        $this->assertSame('95.00', (string) $order->precio_total);
        $this->assertSame('95.00', (string) $order->pago_monto);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->fresh()->statusOrder->name);
        $this->assertSame([], session('cart.items', []));

        // Doble envío del mismo formulario: no crea otro pedido.
        $this->post(route('web.checkout.place'), ['pay_now' => 'completo', 'method' => (string) $yape->id, 'token' => $token, 'terms' => 1, 'expected_total' => '95.00'])
            ->assertRedirect(route('web.checkout.done', $order));
        $this->assertSame(1, Order::query()->count());

        // 09 · Pago con QR (aquí, la cuenta del medio) → «Ya pagué» → 09b · En verificación.
        $this->get(route('web.checkout.qr', $order))->assertOk()->assertSee('999888777')->assertSee('S/ 95.00')->assertSee('A nombre de Overshark SAC');
        $this->post(route('web.checkout.reported', $order))->assertRedirect(route('web.checkout.done', $order));
        $this->assertSame(Checkout::STATUS_VERIFYING, $order->fresh()->statusOrder->name);
        $this->assertNull($order->fresh()->pago_qr_expira);
        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()->assertSee('Recibimos tu aviso de pago')->assertSee('987 654 321');

        // El equipo confirma el pago en Admin → Pedidos: queda quién y cuándo, y la clienta ve su pedido confirmado.
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create(['name' => 'Rosa']));
        $this->get(route('admin.pedidos.show', $order))->assertOk()->assertSee('Confirmar pago');
        $this->post(route('admin.pedidos.payment.confirm', $order), ['reference' => 'OP-123'])->assertSessionHasNoErrors();
        $order->refresh();
        $this->assertSame(Checkout::STATUS_PAID, $order->statusOrder->name);
        $this->assertSame('Rosa', $order->pago_confirmado_por);
        $this->assertSame('OP-123', $order->pago_referencia);
        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()->assertSee('Ya estamos preparando tu pedido');
    }

    public function test_a_cancelled_order_is_not_reused_and_the_customer_can_confirm_again(): void
    {
        $yape = MetodoPago::query()->create(['name' => 'Plin', 'numero' => '999888777', 'status' => true]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $token = session('checkout.token');
        $pay = ['pay_now' => 'adelanto', 'method' => (string) $yape->id, 'terms' => 1, 'expected_total' => '95.00'];

        $this->post(route('web.checkout.place'), $pay + ['token' => $token]);
        $order = Order::query()->sole();
        $order->update(['status_order_id' => \App\Models\Admin\StatusOrder::query()->firstOrCreate(['name' => Checkout::STATUS_CANCELLED])->id]);

        // El mismo token no vuelve al pedido cancelado: se cambia el token y pide confirmar otra vez.
        $this->post(route('web.checkout.place'), $pay + ['token' => $token])->assertRedirect(route('web.checkout.payment'));
        $this->assertNotSame($token, session('checkout.token'));

        $this->post(route('web.checkout.place'), $pay + ['token' => session('checkout.token')]);
        $this->assertSame(2, Order::query()->count());
    }

    public function test_the_team_can_reject_a_reported_payment_and_unreported_qr_orders_expire(): void
    {
        $yape = MetodoPago::query()->create(['name' => 'Plin', 'numero' => '999888777', 'status' => true]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['pay_now' => 'adelanto', 'method' => (string) $yape->id, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();
        $this->assertSame('15.00', (string) $order->separo);
        $this->assertSame('15.00', (string) $order->pago_monto);

        $this->post(route('web.checkout.reported', $order));
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create(['name' => 'Rosa']));
        $this->post(route('admin.pedidos.payment.reject', $order))->assertSessionHasNoErrors();
        $this->assertSame(Checkout::STATUS_CANCELLED, $order->fresh()->statusOrder->name);
        // Uno ya confirmado o anulado no se vuelve a confirmar.
        $this->post(route('admin.pedidos.payment.confirm', $order))->assertSessionHasErrors('payment');
    }

    public function test_cash_on_delivery_order_and_stock_is_checked_again_before_placing(): void
    {
        $this->addToCart(3);
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $token = session('checkout.token');

        // El stock bajó mientras compraba: se vuelve al carrito sin perderlo.
        $this->polo->update(['stock' => 1]);
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => $token, 'terms' => 1, 'expected_total' => '135.00'])
            ->assertRedirect(route('web.cart.index'))
            ->assertSessionHasErrors('cart');
        $this->assertNotEmpty(session('cart.items'));
        $this->assertSame(0, Order::query()->count());

        $this->polo->update(['stock' => 5]);
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => $token, 'terms' => 1, 'expected_total' => '135.00']);
        $order = Order::query()->sole();
        $this->assertNull($order->comprobante_pago);
        // Contraentrega a domicilio: el separo de S/ 15 se cobra con tarjeta en el checkout; el saldo al recibir.
        $this->assertSame('15.00', (string) $order->separo);
        $this->assertSame('15.00', (string) $order->pago_monto);
        $this->assertSame('Pago contraentrega · separo con Tarjeta de crédito o débito', $order->metodo_pago_nombre);

        // El separo espera el pago con tarjeta; con la respuesta firmada de Izipay por S/ 15 queda pagado.
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->statusOrder->name);
        $this->payWithIzipay($order)->assertRedirect(route('web.checkout.done', $order));
        $order->refresh();
        $this->assertSame(Checkout::STATUS_DEPOSIT_PAID, $order->statusOrder->name);
        $this->assertSame('txn_'.$order->id.'_test', $order->pago_referencia);
        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()
            ->assertSee('Pedido confirmado')
            ->assertSee('S/ 15.00 de adelanto')
            ->assertSee('Adelanto S/ 15.00 pagado · saldo S/ 120.00 contra entrega');
    }

    public function test_warehouse_pickup_needs_no_address_and_has_no_shipping_cost(): void
    {
        config(['services.storefront.pickup_address' => 'Jr. Gamarra 100, La Victoria']);
        $this->addToCart();

        $this->post(route('web.checkout.personal.store'), $this->customer(['delivery' => 'almacen', 'distrito_id' => null, 'address' => '']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('web.checkout.payment'));

        // El recojo en almacén se paga completo: sin adelanto ni contraentrega.
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertSee('Recojo en almacén')->assertSee('Jr. Gamarra 100, La Victoria')->assertSee('S/ 80.00')
            ->assertSee('El recojo en almacén se paga completo antes de recoger')
            ->assertDontSee('Pagas al recoger en el almacén')
            ->assertDontSee('value="'.Checkout::PAY_COD.'"', false)
            ->assertDontSee('value="'.Checkout::PAY_DEPOSIT.'"', false);

        // Aunque se envíe contraentrega a mano, no se crea el pedido.
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '80.00'])
            ->assertSessionHasErrors('method');
        $this->post(route('web.checkout.place'), ['pay_now' => Checkout::PAY_COD, 'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '80.00'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, Order::query()->count());

        // Con pago completo (tarjeta) sí.
        $this->post(route('web.checkout.place'), ['pay_now' => Checkout::PAY_FULL, 'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '80.00']);

        $order = Order::query()->sole();
        $this->assertSame('almacen', $order->entrega);
        $this->assertSame('0.00', (string) $order->envio);
        $this->assertSame('80.00', (string) $order->precio_total);
        $this->assertNull($order->direccion);
        $this->assertNull($order->separo);
        $this->assertNotSame(Checkout::STATUS_COD, $order->statusOrder->name);
    }

    public function test_an_order_page_is_only_visible_to_its_buyer(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();

        $this->flushSession();
        $this->get(route('web.checkout.done', $order))->assertNotFound();
    }

    public function test_cash_on_delivery_to_an_agency_pays_a_30_soles_deposit_with_a_yape_capture(): void
    {
        Storage::fake('public');
        $yape = MetodoPago::query()->create(['name' => 'Yape', 'numero' => '999888777', 'titular' => 'Overshark', 'status' => true]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer(['distrito_id' => $this->wanchaq->id, 'delivery' => 'agencia', 'agency' => $this->shalomWanchaq]));
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertSeeInOrder(['Adelanto', 'S/ 30.00'])
            ->assertSee('Envío agencia Shalom')
            // En agencia no hay contraentrega sin adelanto.
            ->assertDontSee('Solo Lima · pagas al recibir');
        $base = ['method' => Checkout::CASH_ON_DELIVERY, 'token' => session('checkout.token'), 'expected_total' => '94.00'];

        // Sin aceptar los términos o sin elegir cómo pagar el adelanto, no se crea el pedido; en agencia no hay contraentrega sin adelanto.
        $this->post(route('web.checkout.place'), $base + ['deposit_method' => (string) $yape->id])->assertSessionHasErrors('terms');
        $this->post(route('web.checkout.place'), $base + ['terms' => 1])->assertSessionHasErrors(['deposit_method' => 'Elige cómo pagarás el adelanto.']);
        $this->post(route('web.checkout.place'), ['pay_now' => 'contraentrega', 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '94.00'])->assertSessionHasErrors('method');
        $this->assertSame(0, Order::query()->count());

        $this->post(route('web.checkout.place'), ['pay_now' => 'adelanto', 'method' => (string) $yape->id, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '94.00'])
            ->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame('14.00', (string) $order->envio); // recojo en agencia Shalom: S/ 14
        $this->assertSame('30.00', (string) $order->separo);
        $this->assertSame('30.00', (string) $order->pago_monto);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->statusOrder->name);
        $this->assertSame('Pago contraentrega · separo con Yape', $order->metodo_pago_nombre);
        Http::assertNothingSent();
        $this->get(route('web.checkout.qr', $order))->assertSee('Adelanto para separar tu pedido')->assertSee('S/ 30.00');
    }

    public function test_card_payment_goes_to_the_izipay_form_and_only_a_signed_answer_confirms_it(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertSeeInOrder(['Tarjeta de crédito o débito', 'pasarela segura de Izipay'])
            ->assertDontSee('El pago con tarjeta aún no está activo')
            ->assertDontSee('Ligo')
            // La tarjeta no se pide en esta página: nunca pasa por nuestro servidor.
            ->assertDontSee('Número de tarjeta')
            ->assertDontSee('name="card_number"', false);

        $this->post(route('web.checkout.place'), ['method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->statusOrder->name);
        $this->assertSame('95.00', (string) $order->pago_monto);
        $this->assertNull($order->separo);
        $this->assertNotNull($order->pago_qr_expira);
        $this->assertSame([], session('cart.items', []));

        // Formulario de Izipay: el servidor crea el pago y la página recibe el formToken.
        $this->get(route('web.checkout.pay', $order))->assertOk()
            ->assertSee('kr-form-token="FORMTOKEN_TEST"', false)
            ->assertSee('kr-public-key="12345678:test_public_key"', false)
            ->assertSee('kr-post-url-success="'.route('web.checkout.paid', $order).'"', false);
        Http::assertSent(fn ($request) => $request->url() === 'https://api.izipay.test/api-payment/V4/Charge/CreatePayment'
            && $request['amount'] === 9500 && $request['currency'] === 'PEN' && $request['orderId'] === $order->number_zazu
            && $request['customer']['email'] === 'ana@example.com' && $request->hasHeader('Authorization'));

        // Una respuesta sin firma válida, con otro importe, rechazada, en otra moneda o de otro pedido no confirma nada.
        $forged = $this->izipayPayload($order);
        $forged['kr-hash'] = str_repeat('a', 64);
        foreach ([
            $forged,
            $this->izipayPayload($order, amount: 1.00),
            $this->izipayPayload($order, status: 'UNPAID'),
            $this->izipayPayload($order, currency: 'USD'),
            $this->izipayPayload($order, orderId: 'OS-999999'),
            ['kr-answer' => '{"orderStatus":"PAID"}'],
        ] as $payload) {
            $this->post(route('web.checkout.paid', $order), $payload)
                ->assertRedirect(route('web.checkout.pay', $order))
                ->assertSessionHasErrors('payment');
            $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->fresh()->statusOrder->name);
        }

        // La respuesta firmada por el importe exacto confirma el pedido.
        $this->payWithIzipay($order)->assertRedirect(route('web.checkout.done', $order));
        $order->refresh();
        $this->assertSame(Checkout::STATUS_PAID, $order->statusOrder->name);
        $this->assertSame('txn_'.$order->id.'_test', $order->pago_referencia);
        $this->assertNull($order->pago_qr_expira);
        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()->assertSee('Ya estamos preparando tu pedido');

        // Con el pedido ya pagado, el formulario no se vuelve a abrir.
        $this->get(route('web.checkout.pay', $order))->assertRedirect(route('web.checkout.done', $order));
    }

    public function test_a_pending_card_order_can_continue_to_pay_from_its_status_page(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();

        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()
            ->assertSee('Falta tu pago')
            ->assertSee(route('web.checkout.pay', $order), false);

        // Solo quien hizo el pedido abre su formulario de pago.
        $this->flushSession();
        $this->get(route('web.checkout.pay', $order))->assertNotFound();
    }

    public function test_the_izipay_ipn_confirms_the_order_with_a_valid_signature_even_if_the_browser_never_returned(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();
        $this->flushSession(); // sin sesión: la IPN la envía el servidor de Izipay, no el navegador

        // Sin firma, con firma falsa o con una clave desconocida: 403 y el pedido sigue esperando.
        $this->post(route('web.izipay.ipn'), [])->assertForbidden();
        $forged = $this->izipayPayload($order, hashKey: 'password');
        $forged['kr-hash'] = str_repeat('0', 64);
        $this->post(route('web.izipay.ipn'), $forged)->assertForbidden();
        $this->post(route('web.izipay.ipn'), ['kr-hash-key' => 'otra'] + $this->izipayPayload($order, hashKey: 'password'))->assertForbidden();
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->fresh()->statusOrder->name);

        // Con la contraseña de la API como clave (así firma Izipay la IPN) el pedido queda pagado.
        $this->post(route('web.izipay.ipn'), $this->izipayPayload($order, hashKey: 'password'))->assertOk()->assertSee('OK');
        $this->assertSame(Checkout::STATUS_PAID, $order->fresh()->statusOrder->name);

        // Reenvío de la misma IPN (Izipay reintenta): no vuelve a procesar el pedido; un pedido desconocido no falla.
        $this->post(route('web.izipay.ipn'), $this->izipayPayload($order, hashKey: 'password'))->assertOk();
        $this->post(route('web.izipay.ipn'), $this->izipayPayload($order, hashKey: 'password', orderId: 'OS-404404'))->assertOk();
        $this->assertSame(1, Order::query()->count());
    }

    public function test_when_izipay_cannot_create_the_payment_the_customer_can_retry_and_nothing_is_charged(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();

        Http::swap(new \Illuminate\Http\Client\Factory); // descarta la respuesta de éxito de setUp
        Http::fake(['api.izipay.test/*' => Http::response(['status' => 'ERROR', 'answer' => ['errorCode' => 'INT_009']], 500)]);
        $this->get(route('web.checkout.pay', $order))->assertOk()
            ->assertSee('No pudimos iniciar el pago con tarjeta')
            ->assertSee('INTENTAR DE NUEVO')
            ->assertDontSee('kr-form-token', false);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->fresh()->statusOrder->name);
    }

    public function test_an_unpaid_card_order_is_cancelled_when_the_time_to_pay_runs_out(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));
        $this->post(route('web.checkout.place'), ['method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00']);
        $order = Order::query()->sole();

        $this->artisan('pedidos:vencer-qr')->assertSuccessful();
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->fresh()->statusOrder->name);

        $this->travel(31)->minutes();
        $this->artisan('pedidos:vencer-qr')->assertSuccessful();
        $this->assertSame(Checkout::STATUS_CANCELLED, $order->fresh()->statusOrder->name);

        // Un pago tardío no revive un pedido cancelado.
        $this->payWithIzipay($order)->assertRedirect(route('web.checkout.pay', $order));
        $this->assertSame(Checkout::STATUS_CANCELLED, $order->fresh()->statusOrder->name);
    }

    public function test_without_izipay_keys_the_card_option_is_hidden_and_cannot_pay(): void
    {
        config(['services.izipay.shop_id' => null, 'services.izipay.password' => null, 'services.izipay.public_key' => null, 'services.izipay.hmac_key' => null]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());

        // Solo se ofrecen las pasarelas configuradas (Pasarelas de pago); la contraentrega igual pide separo.
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertDontSee('Tarjeta de crédito o débito')
            ->assertSee('Contraentrega')
            ->assertSeeInOrder(['Adelanto', 'S/ 15.00']);

        $base = ['token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'];
        $this->post(route('web.checkout.place'), $base + ['method' => Checkout::CARD])->assertSessionHasErrors('method');
        $this->post(route('web.checkout.place'), $base + ['method' => Checkout::CASH_ON_DELIVERY])->assertSessionHasErrors('deposit_method');
        $this->assertSame(0, Order::query()->count());
        Http::assertNothingSent();
    }

    public function test_yape_with_ligo_pay_is_gone_and_cannot_be_chosen(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'))->assertOk()->assertDontSee('Ligo')->assertDontSee('generamos un QR');

        $base = ['token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'];
        $this->post(route('web.checkout.place'), $base + ['method' => 'yape'])->assertSessionHasErrors('method');
        $this->post(route('web.checkout.place'), $base + ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => 'yape'])->assertSessionHasErrors('deposit_method');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_adding_a_size_that_just_sold_out_shows_a_message_instead_of_a_404(): void
    {
        $this->polo->update(['stock' => 0]);

        $this->from(route('web.products.show', $this->polo))
            ->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 1])
            ->assertRedirect(route('web.products.show', $this->polo))
            ->assertSessionHasErrors(['cart' => 'Esa talla se acaba de agotar en este color. Elige otra opción.']);
        $this->assertSame([], session('cart.items', []));
    }

    public function test_cart_drawer_reports_stock_limits_and_shows_only_real_prices(): void
    {
        // Pide 5 y quedan 3: se agregan 3 con aviso.
        $this->from(route('web.products.search'))->followingRedirects()
            ->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 5])
            ->assertSee('Solo quedaban 3 unidades disponibles: agregamos 3 a tu carrito.')
            ->assertSee('S/ 120.00')
            ->assertDontSee('S/ 150.00'); // el antiguo precio tachado inventado (precio / 0.8)

        // Ya están todas en el carrito: el aviso de cantidad máxima se ve en el carrito lateral.
        $this->from(route('web.products.search'))->followingRedirects()
            ->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 1])
            ->assertSee('Ya tienes en tu carrito todas las unidades disponibles de esta prenda (3).');

        $this->from(route('web.products.search'))->followingRedirects()
            ->patch(route('web.cart.update', $this->polo->id), ['action' => 'increment'])
            ->assertSee('No hay más unidades disponibles de esa prenda.');
        $this->assertSame(3, session('cart.items')[(string) $this->polo->id]['qty']);
    }

    public function test_a_price_change_is_shown_and_the_new_total_must_be_confirmed(): void
    {
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'))->assertSee('S/ 95.00');
        $token = session('checkout.token');

        // El precio sube mientras paga: no se crea el pedido por un importe que no vio.
        $this->polo->update(['price' => 45]);
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => $token, 'terms' => 1, 'expected_total' => '95.00'])
            ->assertRedirect(route('web.checkout.payment'))
            ->assertSessionHasErrors(['method' => 'El precio de tu pedido cambió. El nuevo total es S/ 105.00. Revisa el resumen y confirma de nuevo.']);
        $this->assertSame(0, Order::query()->count());

        $this->get(route('web.checkout.payment'))->assertOk()->assertSee('S/ 105.00')->assertSee('value="105.00"', false);

        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => $token, 'terms' => 1, 'expected_total' => '105.00']);
        $order = Order::query()->sole();
        $this->assertSame('105.00', (string) $order->precio_total);
        $this->assertSame(45.0, (float) $order->productos_json[0]['precio']);
    }

    public function test_the_cart_shows_when_a_price_changed_since_it_was_added(): void
    {
        $this->addToCart();
        $this->polo->update(['price' => 45]);

        $this->get(route('web.cart.index'))
            ->assertOk()
            ->assertSee('El precio de Clasico cambió de S/ 40.00 a S/ 45.00.')
            ->assertSee('S/ 90.00');
        $this->assertSame(45.0, session('cart.items')[(string) $this->polo->id]['price']);
    }

    public function test_the_same_variant_in_a_product_line_and_a_combo_cannot_exceed_stock(): void
    {
        $combo = Combo::query()->create([
            'name' => '2x70', 'brand' => 'Overshark', 'price' => 70,
            'items' => [['zazu' => 'CLASICO', 'cantidad' => 2]], 'selection_mode' => 'fixed', 'status' => true,
        ]);
        $this->addToCart(2);
        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$this->polo->id, $this->polo->id]])
            ->assertRedirect(route('web.cart.index'));
        $this->post(route('web.checkout.personal.store'), $this->customer());
        $this->get(route('web.checkout.payment'));

        // 2 sueltas + 2 en el combo = 4, pero solo hay 3.
        $this->post(route('web.checkout.place'), ['method' => Checkout::CASH_ON_DELIVERY, 'deposit_method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '165.00'])
            ->assertRedirect(route('web.cart.index'))
            ->assertSessionHasErrors(['cart' => 'Pediste 4 unidades de Clasico (NEGRO · M) entre prendas sueltas y combos, pero solo quedan 3. Ajusta tu carrito.']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_full_name_is_split_email_is_optional_and_lima_can_pay_everything_on_delivery(): void
    {
        $this->addToCart();
        $customer = $this->customer(['email' => '', 'whatsapp_optin' => 1]);
        unset($customer['nombres'], $customer['apellidos']);

        // Un solo nombre no alcanza: se pide nombre y apellido.
        $this->post(route('web.checkout.personal.store'), $customer + ['nombre_completo' => 'Ana'])->assertSessionHasErrors('apellidos');

        $this->post(route('web.checkout.personal.store'), $customer + ['nombre_completo' => 'Ana María Pérez Ríos'])
            ->assertSessionHasNoErrors()->assertRedirect(route('web.checkout.payment'));
        $this->assertSame('Ana María', session('checkout.customer.nombres'));
        $this->assertSame('Pérez Ríos', session('checkout.customer.apellidos'));
        $this->assertNull(session('checkout.customer.email'));

        // Delivery en Lima: completo, adelanto o contraentrega sin nada ahora.
        $this->get(route('web.checkout.payment'))->assertOk()
            ->assertSeeInOrder(['Pago completo', 'Adelanto', 'Contraentrega', 'Solo Lima · pagas al recibir', 'S/ 0.00'])
            ->assertSee('Envío a domicilio: Av. Larco 123');

        // Sin correo no se puede pagar con tarjeta (la pasarela lo pide).
        $base = ['token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'];
        $this->post(route('web.checkout.place'), $base + ['pay_now' => 'completo', 'method' => Checkout::CARD])->assertSessionHasErrors('method');

        $this->post(route('web.checkout.place'), $base + ['pay_now' => 'contraentrega'])->assertRedirect();
        $order = Order::query()->sole();
        $this->assertSame(Checkout::STATUS_COD, $order->statusOrder->name);
        $this->assertSame('0.00', (string) $order->separo);
        $this->assertNull($order->pago_monto);
        $this->assertNull($order->email);
        $this->assertTrue($order->acepta_whatsapp);
        $this->assertSame('987654321', $order->cliente->cel);
        $this->followingRedirects()->get(route('web.checkout.done', $order))->assertOk()->assertSee('Ya estamos preparando tu pedido')->assertSee('Pagas S/ 95.00 al recibir');
    }

    public function test_the_admin_can_turn_off_cash_on_delivery_without_deposit(): void
    {
        \App\Models\PageContent::query()->updateOrCreate(['slug' => \App\Support\SiteContent::SLUG], ['content' => ['envio' => ['cod_sin_adelanto' => false]]]);
        $this->addToCart();
        $this->post(route('web.checkout.personal.store'), $this->customer());

        $this->get(route('web.checkout.payment'))->assertOk()->assertDontSee('Solo Lima · pagas al recibir');
        $this->post(route('web.checkout.place'), ['pay_now' => 'contraentrega', 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => '95.00'])
            ->assertSessionHasErrors('method');
        $this->assertSame(0, Order::query()->count());
    }
}
