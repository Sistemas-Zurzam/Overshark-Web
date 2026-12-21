<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Cliente;
use App\Models\Admin\MetodoPago;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\StatusOrder;
use App\Models\ContactMessage;
use App\Models\LibroReclamacion;
use App\Models\User;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** La base guarda UTC; el panel muestra la hora de Lima (UTC-5), donde de noche todavía es el día anterior. */
class AdminLimaTimeTest extends TestCase
{
    use \Tests\Support\ReadsXlsx;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Jueves 31/12/2026 20:30 en Lima; en UTC ya es viernes 01/01/2027.
        Carbon::setTestNow(Carbon::parse('2027-01-01 01:30:00', 'UTC'));
        $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    public function test_orders_and_customers_show_the_time_of_lima(): void
    {
        $cliente = Cliente::query()->create(['name' => 'Ana']);
        $status = StatusOrder::query()->firstOrCreate(['name' => Checkout::STATUS_PAID]);
        Order::query()->create(['number_zazu' => 'OS-1', 'precio_total' => 50, 'cliente_id' => $cliente->id, 'cliente_name' => 'Ana', 'status_order_id' => $status->id]);

        $this->get(route('admin.pedidos.index'))->assertOk()->assertSee('31/12/2026')->assertDontSee('01/01/2027');
        $this->get(route('admin.clientes.show', $cliente))->assertOk()->assertSee('31/12/2026 20:30')->assertDontSee('01/01/2027');

        $export = $this->get(route('admin.pedidos.export'))->assertOk()->assertDownload('pedidos-2026-12-31-203000.xlsx');
        // La fecha va como fecha de Excel en hora de Lima: 31/12/2026 20:30 = 46387.854167.
        $this->assertStringContainsString('<v>46387.854167</v>', $this->xlsxSheet($export->getContent()));
    }

    public function test_messages_use_the_lima_day_for_today_and_yesterday(): void
    {
        $data = ['email' => 'l@example.com', 'subject' => 'Hola', 'message' => 'Consulta', 'prefers_contact' => 'email'];
        $today = ContactMessage::query()->create($data + ['name' => 'Luis', 'read_at' => now()]);
        $this->get(route('admin.messages.index', ['tab' => 'todos']))->assertOk()->assertSee('Hoy, 20:30');
        $this->get(route('admin.messages.show', $today))->assertOk()->assertSee('Recibido el 31/12/2026 20:30')->assertSee('Atendido el 31/12/2026 20:30');

        // Cinco horas después ya es 1 de enero en Lima, aunque en UTC sigue siendo el mismo día.
        $this->travel(5)->hours();
        $this->get(route('admin.messages.index', ['tab' => 'todos']))->assertOk()->assertSee('Ayer, 20:30');
    }

    public function test_claims_count_the_date_year_and_deadline_in_lima(): void
    {
        $claim = LibroReclamacion::query()->create([
            'consumer_name' => 'Ana', 'document_type' => 'DNI', 'document_number' => '75351525', 'address' => 'Lima', 'email' => 'ana@example.com',
            'claim_type' => 'reclamo', 'expected_solution' => 'Cambio', 'claim_description' => 'Talla', 'purchase_date' => '2026-12-20',
        ])->fresh();

        $this->assertStringStartsWith('LR-2026-', LibroReclamacion::sheetNumberFor($claim));
        // 15 días hábiles desde el jueves 31, no desde el viernes 1.
        $this->assertSame('21/01/2027', $claim->legalDeadline()->format('d/m/Y'));
        $this->assertSame(15, $claim->businessDaysUntilDeadline());

        $this->get(route('admin.reclamos.index'))->assertOk()->assertSee('21/01/2027');
        $this->get(route('admin.reclamos.show', $claim))->assertOk()->assertSee('31/12/2026 20:30')->assertSee('21/01/2027')
            ->assertSee('20/12/2026') // la fecha de compra es solo un día: no se mueve
            ->assertDontSee('01/01/2027');
        $csv = $this->get(route('admin.reclamos.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('31/12/2026 20:30', $csv);
        $this->assertStringContainsString('21/01/2027', $csv);
    }

    public function test_products_payment_methods_and_integrations_show_the_time_of_lima(): void
    {
        MetodoPago::query()->create(['name' => 'Yape', 'numero' => '999888777', 'titular' => 'Overshark', 'status' => true]);
        $producto = Producto::query()->create(['name' => 'Polo', 'price' => 50, 'stock' => 3]);
        $producto->forceFill(['zazu_synced_at' => now()])->save();

        $this->get(route('admin.medios-pago.index'))->assertOk()->assertSee('31/12/2026 20:30')->assertDontSee('01/01/2027');
        $this->get(route('admin.productos.index'))->assertOk()->assertSee('31/12/2026')->assertDontSee('01/01/2027');
        $this->get(route('admin.integraciones.index'))->assertOk()->assertSee('Últimos productos recibidos de Zazu: 31/12/2026 20:30');
        $this->assertStringContainsString('31/12/2026 20:30', $this->get(route('admin.productos.export'))->assertOk()->streamedContent());
    }
}
