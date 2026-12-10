<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Departamento;
use App\Models\Admin\Distrito;
use App\Models\Admin\MetodoPago;
use App\Models\Admin\Order;
use App\Models\Admin\PaymentGateway;
use App\Models\Admin\Producto;
use App\Models\Admin\Provincia;
use App\Models\User;
use App\Services\Zazu\ZazuStockReservations;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\PaysWithIzipay;
use Tests\TestCase;

/**
 * Overshark aparta el stock en Zazu antes de cobrar (API de inventario v1, ZazuStockReservations): sin stock o sin
 * respuesta de Zazu no se crea el pedido; al pagar se confirma la reserva y viaja al CRM; sin pagar, se cancela.
 */
class ZazuStockReservationTest extends TestCase
{
    use PaysWithIzipay;
    use RefreshDatabase;

    private const ZAZU = 'https://zazu.test/api/inventario/v1';

    private Producto $polo;

    private Producto $box;

    private Distrito $miraflores;

    /** Respuesta de Zazu para cada acción (reservar, confirmar, cancelar); null = la de éxito. */
    private array $zazu = [];

    /** Reservas que ya creó el Zazu simulado, por clave de idempotencia. */
    private array $reservations = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->polo = Producto::query()->create([
            'name' => 'CLASICO', 'default_code' => 'CL-N-M', 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 5, 'price' => 40, 'zazu_company_id' => 1,
        ]);
        $this->box = Producto::query()->create([
            'name' => 'BOX FIT', 'default_code' => 'BX-A-L', 'color' => 'AZUL', 'talla' => 'L', 'stock' => 4, 'price' => 50, 'zazu_company_id' => 1,
        ]);
        $lima = Provincia::query()->create(['departamento_id' => Departamento::query()->create(['name' => 'Lima'])->id, 'name' => 'Lima']);
        $this->miraflores = Distrito::query()->create(['provincia_id' => $lima->id, 'name' => 'Miraflores']);

        $this->configureIzipay();
        config(['services.zazu_inventory.url' => self::ZAZU, 'services.zazu_inventory.token' => 'zinv_prueba']);

        // Zazu simulado: la misma clave devuelve la misma reserva (repetida), como la API real.
        Http::fake(function (HttpRequest $request) {
            $url = $request->url();
            if (str_contains($url, 'api.izipay.test')) {
                return Http::response(['status' => 'SUCCESS', 'answer' => ['formToken' => 'FORMTOKEN_TEST']]);
            }
            if (str_contains($url, 'crm.test')) {
                return Http::response(['id' => 7, 'number' => 'NV-00007', 'status' => 'registrado'], 201);
            }
            if (str_contains($url, 'api.mercadopago.com')) {
                return Http::response(['message' => 'internal_error'], 500);
            }
            if (! str_starts_with($url, self::ZAZU)) {
                return Http::response([], 404);
            }

            $action = match (true) {
                str_ends_with($url, '/confirmar') => 'confirmar',
                str_ends_with($url, '/cancelar') => 'cancelar',
                default => 'reservar',
            };
            $answer = $this->zazu[$action] ?? null;
            if (is_callable($answer)) {
                return $answer($request);
            }
            if ($answer) {
                return $answer;
            }
            if ($action !== 'reservar') {
                return Http::response(['reserva_id' => 'res-1', 'estado' => $action === 'confirmar' ? 'confirmada' : 'cancelada']);
            }

            $key = $request->header('Idempotency-Key')[0];
            $repeated = isset($this->reservations[$key]);
            $this->reservations[$key] ??= 'res-'.(count($this->reservations) + 1);

            return Http::response([
                'reserva_id' => $this->reservations[$key], 'estado' => $request['confirmada'] ?? false ? 'confirmada' : 'pendiente',
                'aparta_stock' => true, 'repetida' => $repeated, 'items' => $request['items'],
            ], $repeated ? 200 : 201);
        });
    }

    private function zazuRequests(string $action = 'reservar'): array
    {
        return Http::recorded()
            ->map(fn ($pair) => $pair[0])
            ->filter(fn (HttpRequest $request) => str_starts_with($request->url(), self::ZAZU) && match ($action) {
                'reservar' => str_ends_with($request->url(), '/reservas'),
                default => str_ends_with($request->url(), '/'.$action),
            })
            ->values()->all();
    }

    private function fillCart(): void
    {
        $this->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 2]);
    }

    /** Datos y entrega; devuelve el total que la clienta ve en la pantalla de pago. */
    private function checkout(): string
    {
        $this->post(route('web.checkout.personal.store'), [
            'email' => 'ana@example.com', 'nombres' => 'Ana', 'apellidos' => 'Ríos', 'phone' => '987654321',
            'doc_type' => 'DNI', 'doc_number' => '12345678', 'distrito_id' => $this->miraflores->id,
            'address' => 'Av. Larco 123', 'delivery' => 'domicilio', 'delivery_lat' => -12.1211, 'delivery_lng' => -77.0297, 'invoice' => 'boleta',
        ])->assertSessionHasNoErrors();

        return number_format($this->get(route('web.checkout.payment'))->viewData('total'), 2, '.', '');
    }

    private function place(array $fields = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('web.checkout.place'), $fields + [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1, 'expected_total' => $this->total ?? '95.00',
        ]);
    }

    private ?string $total = null;

    public function test_the_cart_is_reserved_in_zazu_by_sku_before_the_order_is_created(): void
    {
        // 1 suelta + un combo de 2 de la misma prenda + otra prenda: Zazu recibe 3 CL-N-M y 1 BX-A-L.
        $combo = Combo::query()->create([
            'name' => '2x70', 'brand' => 'Overshark', 'price' => 70,
            'items' => [['zazu' => 'CLASICO', 'cantidad' => 2]], 'selection_mode' => 'fixed', 'status' => true,
        ]);
        $this->post(route('web.cart.store'), ['producto_id' => $this->polo->id, 'color' => 'NEGRO', 'talla' => 'M', 'qty' => 1]);
        $this->post(route('web.cart.store'), ['producto_id' => $this->box->id, 'color' => 'AZUL', 'talla' => 'L', 'qty' => 1]);
        $this->post(route('web.combos.cart.store', $combo), ['selections' => [$this->polo->id, $this->polo->id]]);
        $this->total = $this->checkout();

        $this->place()->assertSessionHasNoErrors();
        $order = Order::query()->sole();

        $requests = $this->zazuRequests();
        $this->assertCount(1, $requests);
        $reserve = $requests[0];
        $this->assertSame(self::ZAZU.'/reservas', $reserve->url());
        $this->assertSame('Bearer zinv_prueba', $reserve->header('Authorization')[0]);
        $this->assertStringStartsWith('overshark-web-', $reserve->header('Idempotency-Key')[0]);
        $this->assertSame([['sku' => 'BX-A-L', 'cantidad' => 1], ['sku' => 'CL-N-M', 'cantidad' => 3]], $reserve['items']);
        // Tarjeta: pendiente mientras se espera el pago (30 min) más 10 de margen; el número del pedido no va en number_zazu.
        $this->assertSame(2400, $reserve['ttl_segundos']);
        $this->assertArrayNotHasKey('confirmada', $reserve->data());
        $this->assertArrayNotHasKey('number_zazu', $reserve->data());
        $this->assertSame('web', $reserve['metadata']['canal']);

        $this->assertSame('res-1', $order->zazu_reservation_id);
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->statusName());
    }

    public function test_without_stock_in_zazu_no_order_is_created_the_cart_says_what_is_missing_and_the_store_stops_offering_it(): void
    {
        $this->post(route('web.cart.store'), ['producto_id' => $this->box->id, 'color' => 'AZUL', 'talla' => 'L', 'qty' => 1]);
        $this->fillCart();
        $this->total = $this->checkout();
        $this->zazu['reservar'] = Http::response([
            'message' => 'Uno o más SKU no tienen stock suficiente.', 'codigo' => 'sin_stock',
            'items' => [['sku' => 'CL-N-M', 'solicitado' => 2, 'disponible' => 1, 'maximo_por_item' => 1, 'motivo' => 'sin_stock']],
        ], 409);

        $this->place()
            ->assertRedirect(route('web.cart.index'))
            ->assertSessionHasErrors(['cart' => 'Estas prendas ya no tienen stock suficiente: Clasico (NEGRO · M): solo queda 1. Ajusta tu carrito para continuar.']);
        $this->assertSame(0, Order::query()->count());
        $this->assertNotEmpty(session('cart.items'));
        $this->assertSame(1, $this->polo->fresh()->stock);
        $this->assertSame(4, $this->box->fresh()->stock);

        // Un SKU que Zazu ya no reconoce: agotado en la tienda.
        $this->zazu['reservar'] = Http::response([
            'message' => 'SKU desconocido.', 'codigo' => 'sku_desconocido',
            'items' => [['sku' => 'BX-A-L', 'motivo' => 'sku_inactivo']],
        ], 422);
        $this->polo->refresh()->update(['stock' => 5]);
        $this->place()->assertSessionHasErrors(['cart' => 'Estas prendas ya no tienen stock suficiente: Box Fit (AZUL · L): agotado. Ajusta tu carrito para continuar.']);
        $this->assertSame(0, $this->box->fresh()->stock);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_when_zazu_does_not_answer_no_order_is_created(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();

        foreach ([
            Http::response(['message' => 'Server Error'], 500),
            Http::response(['message' => 'No autenticado.', 'codigo' => 'no_autenticado'], 401),
            Http::response(['message' => 'Demasiadas solicitudes.', 'codigo' => 'demasiadas_solicitudes'], 429),
            fn () => throw new ConnectionException('cURL error 28: Operation timed out'),
        ] as $answer) {
            $this->zazu['reservar'] = $answer;
            $this->place()
                ->assertRedirect(route('web.cart.index'))
                ->assertSessionHasErrors(['cart' => ZazuStockReservations::UNAVAILABLE_MESSAGE]);
        }

        $this->assertSame(0, Order::query()->count());
        $this->assertSame(5, $this->polo->fresh()->stock);
        $this->assertNotEmpty(session('cart.items'));
    }

    public function test_the_idempotency_key_is_stable_for_the_same_checkout_and_changes_with_another(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();

        // Zazu se cayó en el primer intento; el reintento del mismo checkout usa la misma clave.
        $this->zazu['reservar'] = Http::response(['message' => 'Server Error'], 500);
        $this->place();
        unset($this->zazu['reservar']);
        $this->place()->assertSessionHasNoErrors();

        [$first, $second] = $this->zazuRequests();
        $this->assertSame($first->header('Idempotency-Key'), $second->header('Idempotency-Key'));

        // Otro checkout (otro token) es otra compra: otra clave y otra reserva.
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place()->assertSessionHasNoErrors();
        $third = $this->zazuRequests()[2];
        $this->assertNotSame($first->header('Idempotency-Key'), $third->header('Idempotency-Key'));
        $this->assertSame(['res-1', 'res-2'], Order::query()->orderBy('id')->pluck('zazu_reservation_id')->all());

        // Si la clave ya tiene una reserva cancelada, se pide otra con una clave nueva.
        $this->zazu['reservar'] = fn (HttpRequest $request) => $request->header('Idempotency-Key')[0] !== 'clave-usada'
            ? Http::response(['reserva_id' => 'res-nueva', 'estado' => 'pendiente'], 201)
            : Http::response(['reserva_id' => 'res-vieja', 'estado' => 'cancelada', 'repetida' => true]);
        $result = ZazuStockReservations::reserve(['CL-N-M' => 1], 'clave-usada', ['ttl_segundos' => 900]);
        $this->assertSame(['status' => ZazuStockReservations::OK, 'id' => 'res-nueva', 'items' => []], $result);
    }

    public function test_without_a_token_nothing_is_sent_to_zazu(): void
    {
        config(['services.zazu_inventory.token' => null]);
        $this->fillCart();
        $this->total = $this->checkout();

        $this->place()->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->payWithIzipay($order);
        $order->refresh();

        $this->assertNull($order->zazu_reservation_id);
        $this->assertSame(Checkout::STATUS_PAID, $order->statusName());
        Http::assertNotSent(fn (HttpRequest $request) => str_contains($request->url(), 'zazu.test'));
    }

    public function test_paying_confirms_the_reservation_for_72_hours_before_the_sale_goes_to_the_crm_with_its_id(): void
    {
        config(['services.crm.base_url' => 'https://crm.test', 'services.crm.api_key' => 'lvx_clave', 'services.crm.send_sales' => true]);
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $order = Order::query()->sole();

        $this->payWithIzipay($order);
        $this->assertSame(Checkout::STATUS_PAID, $order->fresh()->statusName());

        $confirm = $this->zazuRequests('confirmar');
        $this->assertCount(1, $confirm);
        $this->assertSame(self::ZAZU.'/reservas/res-1/confirmar', $confirm[0]->url());
        $this->assertSame(72, $confirm[0]['horas']);

        // La confirmación sale antes que la venta, y la venta lleva la reserva para que el CRM la reenvíe a Zazu.
        $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->values();
        $crmAt = $urls->search(fn ($url) => str_contains($url, 'crm.test'));
        $this->assertNotFalse($crmAt);
        $this->assertLessThan($crmAt, $urls->search(self::ZAZU.'/reservas/res-1/confirmar'));
        $sale = Http::recorded()->first(fn ($pair) => str_contains($pair[0]->url(), 'crm.test'))[0];
        $this->assertSame('res-1', $sale['inventory_reservation_id']);
        $this->assertSame('NV-00007', $order->fresh()->nota_venta);
    }

    public function test_cash_on_delivery_without_deposit_reserves_already_confirmed(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();

        $this->place(['pay_now' => 'contraentrega', 'method' => null])->assertSessionHasNoErrors();
        $order = Order::query()->sole();
        $this->assertSame(Checkout::STATUS_COD, $order->statusName());

        $reserve = $this->zazuRequests()[0];
        $this->assertTrue($reserve['confirmada']);
        $this->assertSame(72, $reserve['horas']);
        $this->assertArrayNotHasKey('ttl_segundos', $reserve->data());
        $this->assertSame('res-1', $order->zazu_reservation_id);
        $this->assertCount(1, $this->zazuRequests('confirmar'));
    }

    public function test_wallet_ya_pague_keeps_the_stock_while_the_team_verifies_and_a_rejected_payment_releases_it(): void
    {
        $yape = MetodoPago::query()->create(['name' => 'Yape', 'numero' => '999888777', 'status' => true]);
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place(['pay_now' => 'completo', 'method' => (string) $yape->id]);
        $order = Order::query()->sole();
        $this->assertSame(2400, $this->zazuRequests()[0]['ttl_segundos']);

        // «Ya pagué»: el pedido ya no vence, así que la reserva se confirma por 72 h mientras el equipo verifica.
        $this->post(route('web.checkout.reported', $order));
        $this->assertSame(Checkout::STATUS_VERIFYING, $order->fresh()->statusName());
        $this->assertSame(72, $this->zazuRequests('confirmar')[0]['horas'] ?? null);

        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create(['name' => 'Rosa']));
        $this->post(route('admin.pedidos.payment.reject', $order))->assertSessionHasNoErrors();
        $this->assertSame(Checkout::STATUS_CANCELLED, $order->fresh()->statusName());
        $this->assertSame([self::ZAZU.'/reservas/res-1/cancelar'], array_map(fn ($request) => $request->url(), $this->zazuRequests('cancelar')));
    }

    public function test_an_unpaid_order_that_expires_or_is_cancelled_by_the_team_releases_its_reservation(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $expired = Order::query()->sole();

        // Ya cancelada por otro camino o consumida por el ticket: Zazu responde 409 y no pasa nada.
        $this->zazu['cancelar'] = Http::response(['message' => 'La reserva ya fue consumida.', 'codigo' => 'consumida'], 409);
        $this->travel(31)->minutes();
        $this->artisan('pedidos:vencer-qr')->assertSuccessful();
        $this->assertSame(Checkout::STATUS_CANCELLED, $expired->fresh()->statusName());
        $this->assertSame([self::ZAZU.'/reservas/res-1/cancelar'], array_map(fn ($request) => $request->url(), $this->zazuRequests('cancelar')));

        // Anulado desde Admin → Pedidos.
        unset($this->zazu['cancelar']);
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $annulled = Order::query()->latest('id')->first();
        $this->assertSame('res-2', $annulled->zazu_reservation_id);
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
        $this->patch(route('admin.pedidos.status', $annulled), ['status' => Checkout::STATUS_CANCELLED])->assertSessionHasNoErrors();
        $this->assertSame(self::ZAZU.'/reservas/res-2/cancelar', $this->zazuRequests('cancelar')[1]->url());
    }

    public function test_when_mercado_pago_cannot_start_the_payment_the_reservation_is_cancelled_with_the_order(): void
    {
        PaymentGateway::query()->where('provider', 'mercadopago')->sole()
            ->update(['enabled' => true, 'environment' => 'production', 'credentials' => ['access_token' => 'APP_USR-1-1-abc']]);
        $this->fillCart();
        $this->total = $this->checkout();

        $this->place(['method' => 'mercadopago'])->assertRedirect(route('web.checkout.payment'));
        $this->assertSame(0, Order::query()->count());
        $this->assertSame([self::ZAZU.'/reservas/res-1/cancelar'], array_map(fn ($request) => $request->url(), $this->zazuRequests('cancelar')));
    }

    public function test_an_expired_reservation_is_reserved_again_when_paid_and_without_stock_the_team_sees_it(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $order = Order::query()->sole();

        // El pago llegó tarde para la reserva: se aparta de nuevo, ya confirmada, con otra clave.
        $this->zazu['confirmar'] = Http::response(['message' => 'La reserva venció.', 'codigo' => 'vencida'], 409);
        $this->payWithIzipay($order);
        $order->refresh();
        $this->assertSame(Checkout::STATUS_PAID, $order->statusName());
        [$first, $again] = $this->zazuRequests();
        $this->assertNotSame($first->header('Idempotency-Key'), $again->header('Idempotency-Key'));
        $this->assertTrue($again['confirmada']);
        $this->assertSame(72, $again['horas']);
        $this->assertSame($order->code(), $again['metadata']['pedido']);
        $this->assertSame('res-2', $order->zazu_reservation_id);
        $this->assertNull($order->zazu_reservation_alert);

        // Otro pedido pagado tarde y ya sin stock en Zazu: el cobro no se rechaza, pero el equipo lo ve en el pedido.
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $late = Order::query()->latest('id')->first();
        $this->zazu['reservar'] = Http::response([
            'message' => 'Sin stock.', 'codigo' => 'sin_stock',
            'items' => [['sku' => 'CL-N-M', 'solicitado' => 2, 'disponible' => 0, 'maximo_por_item' => 0, 'motivo' => 'sin_stock']],
        ], 409);
        $this->payWithIzipay($late);
        $late->refresh();
        $this->assertSame(Checkout::STATUS_PAID, $late->statusName());
        $this->assertNull($late->zazu_reservation_id);
        $this->assertStringContainsString('Clasico (NEGRO · M): agotado', $late->zazu_reservation_alert);

        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
        $this->get(route('admin.pedidos.show', $late))->assertOk()
            ->assertSee('Sin stock en Zazu para este pedido pagado')
            ->assertSee('Clasico (NEGRO · M): agotado');
    }

    public function test_a_network_failure_when_confirming_does_not_stop_the_paid_order(): void
    {
        $this->fillCart();
        $this->total = $this->checkout();
        $this->place();
        $order = Order::query()->sole();

        $this->zazu['confirmar'] = fn () => throw new ConnectionException('cURL error 28: Operation timed out');
        $this->payWithIzipay($order)->assertRedirect(route('web.checkout.done', $order));
        $order->refresh();

        $this->assertSame(Checkout::STATUS_PAID, $order->statusName());
        $this->assertSame('res-1', $order->zazu_reservation_id);
        $this->assertCount(1, $this->zazuRequests());
    }
}
