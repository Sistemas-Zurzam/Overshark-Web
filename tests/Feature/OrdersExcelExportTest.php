<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\Admin\StatusOrder;
use App\Models\User;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ReadsXlsx;
use Tests\TestCase;

/** Excel de pedidos: columnas separadas, filtros en el encabezado, montos como números y los filtros del listado. */
class OrdersExcelExportTest extends TestCase
{
    use ReadsXlsx;
    use RefreshDatabase;

    private function order(string $number, string $status, string $createdAt, float $total = 99): Order
    {
        $cliente = Cliente::query()->firstOrCreate(['email' => 'ana@example.com'], ['name' => 'Ana']);
        $order = Order::query()->create([
            'number_zazu' => $number, 'precio_total' => $total, 'subtotal' => $total, 'cliente_id' => $cliente->id, 'cliente_name' => 'Ana Díaz',
            'cliente_cel' => '987654321', 'email' => 'ana@example.com', 'entrega' => 'domicilio', 'direccion' => 'Av. Larco 345',
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => $status])->id,
            'productos_json' => [['tipo' => 'combo', 'producto' => '5 clásicos waffle', 'cantidad' => 1, 'precio' => $total, 'selecciones' => array_fill(0, 5, ['producto' => 'WAFFLE', 'color' => 'NEGRO', 'talla' => 'M'])]],
        ]);
        $order->forceFill(['created_at' => $createdAt])->save();

        return $order;
    }

    private function admin(): static
    {
        $this->withoutVite();

        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    public function test_the_excel_has_one_column_per_field_and_a_filter_on_the_header(): void
    {
        $this->order('OS-000154', Checkout::STATUS_AWAITING_QR, '2026-12-21 18:57:00');

        $response = $this->admin()->get(route('admin.pedidos.export'))->assertOk();
        $this->assertStringContainsString('spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $sheet = $this->xlsxSheet($response->getContent());

        $this->assertStringContainsString('<autoFilter ref="A1:Y2"/>', $sheet);
        $this->assertStringContainsString('state="frozen"', $sheet);
        foreach (['Pedido', 'Cliente', 'Celular', 'Correo', 'Prendas', 'Total', 'Estado', 'OS-000154', 'Pendiente de pago', 'Venta normal', 'Av. Larco 345'] as $text) {
            $this->assertStringContainsString('>'.$text.'<', $sheet);
        }
        $this->assertStringContainsString('<c r="P2" s="4"><v>5</v></c>', $sheet); // 5 prendas, como número
        $this->assertStringContainsString('<c r="T2" s="2"><v>99</v></c>', $sheet); // total, como monto
    }

    public function test_the_excel_follows_the_list_filters_tab_and_dates(): void
    {
        $this->order('OS-000150', Checkout::STATUS_AWAITING_QR, '2026-12-20 15:00:00');
        $this->order('OS-000151', Checkout::STATUS_PAID, '2026-12-20 16:00:00');
        $this->order('OS-000140', Checkout::STATUS_AWAITING_QR, '2026-12-10 15:00:00');

        $sheet = $this->xlsxSheet($this->admin()->get(route('admin.pedidos.export', ['tab' => 'pendiente', 'desde' => '2026-12-19', 'hasta' => '2026-12-21']))->getContent());
        $this->assertStringContainsString('OS-000150', $sheet);
        $this->assertStringNotContainsString('OS-000151', $sheet);
        $this->assertStringNotContainsString('OS-000140', $sheet);

        // El listado tiene la pestaña «Pendiente de pago» y los filtros de fecha.
        $this->admin()->get(route('admin.pedidos.index', ['tab' => 'pendiente', 'desde' => '2026-12-19']))->assertOk()
            ->assertSee('Pendiente de pago')->assertSee('OS-000150')->assertDontSee('OS-000140')->assertSee('Exportar Excel');
    }
}
