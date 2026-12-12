<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\Admin\StatusOrder;
use App\Models\User;
use App\Support\BrandSales;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pedidos de prueba o internos: se marcan desde el panel, siguen en la lista y no cuentan en los reportes. */
class TestOrdersExcludedTest extends TestCase
{
    use RefreshDatabase;

    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->cliente = Cliente::query()->create(['name' => 'Rider', 'email' => 'rider@example.com', 'cel' => '987654321']);
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function order(string $number, float $total): Order
    {
        $paid = StatusOrder::query()->firstOrCreate(['name' => Checkout::STATUS_PAID]);

        return Order::query()->create(['number_zazu' => $number, 'precio_total' => $total, 'pago_monto' => $total, 'cliente_id' => $this->cliente->id, 'cliente_name' => 'Rider', 'status_order_id' => $paid->id]);
    }

    public function test_marking_an_order_removes_it_from_the_dashboard_and_brand_sales_but_not_from_the_list(): void
    {
        $real = $this->order('OS-1', 100);
        $test = $this->order('OS-2', 7);

        $this->admin()->patch(route('admin.pedidos.test', $test), ['is_test' => 1, 'note' => 'prueba interna'])->assertSessionHas('status');
        $test->refresh();
        $this->assertTrue($test->is_test);
        $this->assertSame('prueba interna', $test->test_note);

        $this->admin()->get(route('admin.dashboard'))->assertOk()->assertSee('S/ 100.00')->assertDontSee('S/ 107.00');
        $report = BrandSales::report(now()->subDay(), now()->addDay());
        $this->assertSame(1, $report['orders']);

        // Sigue en la lista de pedidos, con su etiqueta.
        $this->admin()->get(route('admin.pedidos.index'))->assertOk()->assertSee('OS-2')->assertSee('Prueba');
        $this->admin()->get(route('admin.pedidos.show', $test))->assertOk()->assertSee('Volver a contarlo');

        // Desmarcar lo devuelve a los reportes.
        $this->admin()->patch(route('admin.pedidos.test', $test), ['is_test' => 0]);
        $this->assertFalse($test->fresh()->is_test);
        $this->assertSame(2, BrandSales::report(now()->subDay(), now()->addDay())['orders']);
        $this->assertSame($real->id, $real->fresh()->id);
    }

    public function test_the_buyers_list_and_page_skip_test_orders_and_the_client_can_be_marked_in_one_go(): void
    {
        $this->order('OS-1', 100);
        $this->order('OS-2', 7);
        $this->order('OS-3', 7);
        Order::query()->where('number_zazu', 'OS-3')->update(['is_test' => true]);

        $this->admin()->get(route('admin.clientes.index'))->assertOk()->assertSee('S/ 107.00')->assertDontSee('S/ 114.00');

        $this->admin()->patch(route('admin.clientes.test', $this->cliente), ['is_test' => 1, 'note' => 'cliente interno'])->assertSessionHas('status');
        $this->assertSame(3, Order::query()->where('is_test', true)->count());
        $this->admin()->get(route('admin.clientes.show', $this->cliente))->assertOk()->assertSee('0 pedidos')->assertSee('Volver a contar sus pedidos');

        $this->admin()->patch(route('admin.clientes.test', $this->cliente), ['is_test' => 0]);
        $this->assertSame(0, Order::query()->where('is_test', true)->count());
    }
}
