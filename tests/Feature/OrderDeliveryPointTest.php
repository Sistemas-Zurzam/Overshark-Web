<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\OrderController;
use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El equipo pone o corrige el punto del delivery desde el panel, para el próximo envío al CRM. */
class OrderDeliveryPointTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $entrega = 'domicilio'): Order
    {
        $cliente = Cliente::query()->create(['name' => 'Rider', 'email' => 'rider@example.com', 'cel' => '987654321']);

        return Order::query()->create(['number_zazu' => 'OS-71', 'precio_total' => 138, 'cliente_id' => $cliente->id, 'cliente_name' => 'Rider', 'entrega' => $entrega, 'status_order_id' => \App\Models\Admin\StatusOrder::query()->firstOrCreate(['name' => \App\Support\Checkout::STATUS_PAID])->id]);
    }

    private function admin(): static
    {
        $this->withoutVite();

        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    public function test_coordinates_or_a_google_maps_link_are_read(): void
    {
        $this->assertSame([-12.0712, -77.0431], OrderController::pointFrom('-12.0712, -77.0431'));
        $this->assertSame([-12.0712, -77.0431], OrderController::pointFrom('https://www.google.com/maps/place/Jesus+Maria/@-12.0712,-77.0431,17z'));
        $this->assertSame([-12.0715, -77.0438], OrderController::pointFrom('https://www.google.com/maps/place/X/@-12.07,-77.04,17z/data=!3d-12.0715!4d-77.0438'));
        $this->assertSame([-12.0712, -77.0431], OrderController::pointFrom('https://maps.google.com/?q=-12.0712,-77.0431'));
        // Al revés (longitud primero) o fuera del Perú: no se acepta.
        $this->assertNull(OrderController::pointFrom('-77.0431, -12.0712'));
        $this->assertNull(OrderController::pointFrom('Jiron Domingo Cueto 120'));
    }

    public function test_the_point_is_saved_from_the_order_page(): void
    {
        $order = $this->order();
        $this->admin()->get(route('admin.pedidos.show', $order))->assertOk()->assertSee('Poner punto');

        $this->admin()->patch(route('admin.pedidos.point', $order), ['point' => '-12.0712, -77.0431'])->assertSessionHas('status');
        $order->refresh();
        $this->assertEquals(-12.0712, (float) $order->delivery_lat);
        $this->assertEquals(-77.0431, (float) $order->delivery_lng);

        $this->admin()->patch(route('admin.pedidos.point', $order), ['point' => 'no sé'])->assertSessionHasErrors('point');
    }

    public function test_courier_orders_have_no_point(): void
    {
        $this->admin()->patch(route('admin.pedidos.point', $this->order('agencia')), ['point' => '-12.0712, -77.0431'])->assertNotFound();
    }
}
