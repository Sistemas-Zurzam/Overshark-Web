<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\Admin\StatusOrder;
use App\Models\CampaignLink;
use App\Models\User;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dashboard «Resumen de ventas»: ventas confirmadas, pedidos, ticket y compradores del periodo, con marca y canal. */
class AdminDashboardBuyersTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $status, float $total, string $phone, array $extra = []): Order
    {
        $cliente = Cliente::query()->firstOrCreate(['email' => $phone.'@example.com'], ['name' => 'Cliente '.$phone, 'cel' => $phone]);

        return Order::query()->create($extra + [
            'number_zazu' => 'OS-'.uniqid(), 'precio_total' => $total, 'envio' => 0, 'pago_monto' => $total, 'cliente_id' => $cliente->id,
            'cliente_name' => 'Cliente '.$phone, 'cliente_cel' => $phone,
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => $status])->id,
            'productos_json' => [['tipo' => 'producto', 'producto' => 'WAFFLE', 'cantidad' => 1, 'precio' => $total, 'total' => $total]],
        ]);
    }

    private function dashboard(array $query = [])
    {
        return $this->withoutVite()->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create())
            ->get(route('admin.dashboard', $query))->assertOk();
    }

    public function test_the_summary_counts_confirmed_sales_orders_ticket_and_distinct_buyers(): void
    {
        $this->order(Checkout::STATUS_PAID, 100, '987654321');
        $this->order(Checkout::STATUS_COD, 50, '+51 987 654 321'); // mismo celular: una compradora
        $this->order(Checkout::STATUS_PAID, 30, '911111111');
        $this->order(Checkout::STATUS_AWAITING_QR, 999, '922222222'); // sin pagar: no cuenta
        $this->order(Checkout::STATUS_PAID, 10, '933333333')->forceFill(['created_at' => now()->subDays(40)])->saveQuietly(); // periodo anterior

        $this->dashboard()
            ->assertSee('Resumen de ventas')
            ->assertSeeInOrder(['Ventas confirmadas', 'S/ 180.00', '+1700.0% vs. periodo anterior'])
            ->assertSeeInOrder(['Pedidos', '3'])
            ->assertSeeInOrder(['Ticket promedio', 'S/ 60.00'])
            ->assertSeeInOrder(['Compradores', '2'])
            ->assertSee('Overshark hombre')
            ->assertDontSee('Zazu (distribución)')
            ->assertDontSee('S/ 1,179.00') // el que espera pago sale en pedidos recientes, no en las ventas
            ->assertSee('Pedidos recientes');
    }

    public function test_the_channel_filter_separates_store_and_campaign_orders(): void
    {
        $combo = \App\Models\Admin\Combo::query()->create(['name' => '2 waffle', 'price' => 70, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = CampaignLink::query()->create(['name' => 'Waffle', 'slug' => 'waffe', 'combo_id' => $combo->id, 'active' => true]);
        $this->order(Checkout::STATUS_PAID, 100, '987654321');
        $this->order(Checkout::STATUS_PAID, 40, '911111111', ['campaign_link_id' => $link->id]);

        $this->dashboard(['canal' => 'campana'])->assertSeeInOrder(['Ventas confirmadas', 'S/ 40.00'])->assertSee('Enlaces de campaña');
        $this->dashboard(['canal' => 'tienda'])->assertSeeInOrder(['Ventas confirmadas', 'S/ 100.00']);
        $this->dashboard(['marca' => 'bravos'])->assertSeeInOrder(['Ventas confirmadas', 'S/ 0.00']);
    }
}
