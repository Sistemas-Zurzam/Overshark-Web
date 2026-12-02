<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\StatusOrder;
use App\Models\User;
use App\Support\BrandSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Admin → Ventas → Ventas por marca: montos, prendas y envío de Overshark hombre, Girls, Bravos y Zazu (distribución). */
class BrandSalesTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function variant(string $name, int $company, string $companyName, float $price): Producto
    {
        return Producto::query()->create(['name' => $name, 'default_code' => $name.'-'.uniqid(), 'color' => 'NEGRO', 'talla' => 'M', 'stock' => 10, 'price' => $price, 'zazu_company_id' => $company, 'empresa_nombre' => $companyName]);
    }

    private function order(string $status, array $lines, float $total, float $shipping = 0, string $delivery = 'domicilio', ?string $date = null): Order
    {
        $cliente = Cliente::query()->firstOrCreate(['email' => 'ana@example.com'], ['name' => 'Ana']);
        $order = Order::query()->create([
            'number_zazu' => 'WEB-'.uniqid(), 'precio_total' => $total, 'envio' => $shipping, 'entrega' => $delivery,
            'cliente_id' => $cliente->id, 'cliente_name' => 'Ana', 'productos_json' => $lines,
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => $status])->id,
        ]);
        if ($date) {
            $order->forceFill(['created_at' => $date])->save();
        }

        return $order;
    }

    public function test_each_garment_counts_for_its_brand_and_combos_and_discounts_are_split(): void
    {
        $clasico = $this->variant('CLASICO', 2, 'OVERSHARK PERU S.A.C', 20);
        $baby = $this->variant('BABY TY', 2, 'OVERSHARK PERU S.A.C', 20);
        $neru = $this->variant('POLERA NERU', 3, 'BRAVOS', 40);
        $box = $this->variant('CAJA REGALO', 1, 'BOX PRIME', 10);

        // Pedido 1: un combo de clásico + baby tee (S/ 30, se reparte 50/50 por su precio regular), una polera Neru S/ 40
        // y un artículo de Box Prime S/ 10. Subtotal 80, descuento 8 → total 72 + envío 15 por agencia.
        $this->order('Pago confirmado', [
            ['tipo' => 'combo', 'producto' => 'Combo', 'combo_id' => 1, 'cantidad' => 1, 'precio' => 30, 'selecciones' => [
                ['variant_id' => $clasico->id, 'producto' => 'CLASICO'], ['variant_id' => $baby->id, 'producto' => 'BABY TY'],
            ]],
            ['tipo' => 'product', 'producto' => 'POLERA NERU', 'variant_id' => $neru->id, 'cantidad' => 1, 'precio' => 40],
            ['tipo' => 'product', 'producto' => 'CAJA REGALO', 'variant_id' => $box->id, 'cantidad' => 1, 'precio' => 10],
        ], 87, 15, 'agencia');
        // Pedido 2 (contraentrega): 2 clásicos a S/ 20.
        $this->order('Contraentrega', [['tipo' => 'product', 'producto' => 'CLASICO', 'variant_id' => $clasico->id, 'cantidad' => 2, 'precio' => 20]], 40);
        // No cuentan: esperando pago y fuera del periodo.
        $this->order('Esperando pago', [['tipo' => 'product', 'producto' => 'CLASICO', 'variant_id' => $clasico->id, 'cantidad' => 1, 'precio' => 20]], 20);
        $this->order('Pago confirmado', [['tipo' => 'product', 'producto' => 'CLASICO', 'variant_id' => $clasico->id, 'cantidad' => 1, 'precio' => 20]], 20, 0, 'domicilio', now()->subYears(2)->toDateTimeString());

        $report = BrandSales::report(now()->startOfMonth(), now()->endOfDay());
        $brands = collect($report['brands'])->keyBy('key');

        // Pedido 1: 72 en prendas, repartidos 15/80, 15/80, 40/80 y 10/80 → 13.50, 13.50, 36.00 y 9.00.
        $this->assertSame(13.5 + 40.0, $brands['overshark']['amount']);
        $this->assertSame(13.5, $brands['girls']['amount']);
        $this->assertSame(36.0, $brands['bravos']['amount']);
        $this->assertSame(9.0, $brands['zazu']['amount']);
        $this->assertSame(112.0, $report['total']['amount']);
        $this->assertSame(3, $brands['overshark']['units']);
        $this->assertSame(2, $brands['overshark']['orders']);
        $this->assertSame(2, $report['total']['orders']);
        $this->assertSame(15.0, $report['service']['amount']);
        $this->assertSame(127.0, $report['total']['revenue']);
        $this->assertSame('Clasico', $report['products']->first()['name']);

        // Con «Todos los pedidos» entra también el que espera pago.
        $this->assertSame(3, BrandSales::report(now()->startOfMonth(), now()->endOfDay(), 'todas')['total']['orders']);
    }

    public function test_the_page_shows_the_brands_exports_and_lets_reassign_a_company(): void
    {
        $box = $this->variant('CAJA REGALO', 1, 'BOX PRIME', 10);
        $this->order('Pago confirmado', [['tipo' => 'product', 'producto' => 'CAJA REGALO', 'variant_id' => $box->id, 'cantidad' => 3, 'precio' => 10]], 30);

        $this->admin()->get(route('admin.ventas-marcas.index'))->assertOk()
            ->assertSeeInOrder(['Overshark hombre', 'Overshark Girls', 'Bravos', 'Zazu (distribución)'])
            ->assertSee('S/ 30.00')
            ->assertSee('Caja Regalo')
            ->assertSee('Servicio de envío')
            ->assertSee('BOX PRIME')
            ->assertSee('Ventas por marca');

        $csv = $this->admin()->get(route('admin.ventas-marcas.export', ['periodo' => 'mes']))->assertOk()->streamedContent();
        $this->assertStringContainsString('"Zazu (distribución)";30.00;100;3;1;30.00', $csv);
        $this->assertStringContainsString('"Zazu (distribución)";"Caja Regalo";3;30.00;1', $csv);

        // Box Prime pasa a contar como Bravos.
        $this->admin()->put(route('admin.ventas-marcas.companies'), ['companies' => [1 => 'bravos']])->assertRedirect();
        $brands = collect(BrandSales::report(now()->startOfMonth(), now()->endOfDay())['brands'])->keyBy('key');
        $this->assertSame(30.0, $brands['bravos']['amount']);
        $this->assertSame(0.0, $brands['zazu']['amount']);

        $this->admin()->put(route('admin.ventas-marcas.companies'), ['companies' => [1 => 'otra']])->assertSessionHasErrors('companies.1');
    }
}
