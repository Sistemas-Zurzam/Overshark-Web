<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\BannerPortada;
use App\Models\Admin\CartSuggestion;
use App\Models\Admin\CartTier;
use App\Models\Admin\Cliente;
use App\Models\Admin\Combo;
use App\Models\Admin\Order;
use App\Models\Admin\StatusOrder;
use App\Models\CampaignLink;
use App\Models\ContactMessage;
use App\Models\CustomerAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Reportes, filtros y vigencias cuentan los días de Lima (UTC-5), aunque la base guarde UTC. */
class LimaDayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Jueves 31/12/2026 20:30 en Lima; en UTC ya es 01/01/2027.
        $this->at('2026-12-31 20:30');
    }

    private function at(string $lima): void
    {
        Carbon::setTestNow(Carbon::parse($lima, 'America/Lima')->utc());
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    private function order(string $number, string $lima, float $total = 50, array $extra = []): Order
    {
        $order = Order::query()->create($extra + [
            'number_zazu' => $number, 'precio_total' => $total, 'envio' => 0, 'entrega' => 'domicilio', 'cliente_name' => 'Ana',
            'cliente_id' => Cliente::query()->firstOrCreate(['email' => 'ana@example.com'], ['name' => 'Ana'])->id,
            'productos_json' => [['tipo' => 'product', 'producto' => 'CLASICO', 'cantidad' => 1, 'precio' => $total]],
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => 'Pago confirmado'])->id,
        ]);
        $order->forceFill(['created_at' => Carbon::parse($lima, 'America/Lima')->utc()])->save();

        return $order;
    }

    public function test_brand_sales_put_night_sales_on_their_lima_day(): void
    {
        $this->order('A', '2026-12-30 23:30', 10);
        $this->order('B', '2026-12-31 00:30', 20);
        $this->order('C', '2026-12-31 20:00', 40);
        $this->order('D', '2026-11-30 21:00', 80);

        $report = fn (array $query) => $this->admin()->get(route('admin.ventas-marcas.index', $query))->assertOk()->viewData('report');

        $today = $report(['periodo' => 'hoy']);
        $this->assertSame(60.0, $today['total']['amount']);
        $this->assertSame(['2026-12-31'], $today['days']->pluck('day')->all());
        $this->assertSame(70.0, $report(['periodo' => 'mes'])['total']['amount'], 'el 30/11 de noche no es diciembre');
        $this->assertSame(80.0, $report(['periodo' => 'mes_anterior'])['total']['amount']);
        $this->assertSame(10.0, $report(['periodo' => 'rango', 'desde' => '2026-12-30', 'hasta' => '2026-12-30'])['total']['amount']);

        $this->admin()->get(route('admin.ventas-marcas.export', ['periodo' => 'hoy']))->assertOk()->assertDownload('ventas-por-marca-2026-12-31-al-2026-12-31.csv');
    }

    public function test_the_campaign_funnel_filters_by_lima_days(): void
    {
        $combo = Combo::query()->create(['name' => 'Pack', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        foreach (['a' => '2026-12-30 23:30', 'b' => '2026-12-31 00:30', 'c' => '2026-12-31 20:00'] as $visitor => $lima) {
            DB::table('campaign_events')->insert(['campaign_link_id' => $link->id, 'visitor' => str_repeat($visitor, 32), 'step' => 'visita', 'created_at' => Carbon::parse($lima, 'America/Lima')->utc()]);
        }
        $this->order('A', '2026-12-30 23:30', 10, ['campaign_link_id' => $link->id]);
        $this->order('C', '2026-12-31 20:00', 40, ['campaign_link_id' => $link->id]);

        $page = $this->admin()->get(route('admin.campanas.index', ['desde' => '2026-12-31', 'hasta' => '2026-12-31']))->assertOk()
            ->assertSee('Del 31/12/2026 al 31/12/2026')->assertSee('max="2026-12-31"', false)->assertDontSee('2027-01-01');
        $stats = $page->viewData('stats')[$link->id];
        $this->assertSame(2, $stats['steps']['visita']);
        $this->assertSame(40.0, $stats['sales']);

        $this->admin()->get(route('admin.campanas.index'))->assertOk()->assertSee('Desde el 30/12/2026');
    }

    public function test_this_month_in_orders_and_messages_starts_at_midnight_in_lima(): void
    {
        $this->order('OS-NOVIEMBRE', '2026-11-30 21:00');
        $this->order('OS-DICIEMBRE', '2026-12-01 00:30');
        foreach (['Noviembre' => '2026-11-30 21:00', 'Diciembre' => '2026-12-01 00:30'] as $name => $lima) {
            ContactMessage::query()->create(['name' => 'Cliente '.$name, 'email' => 'l@example.com', 'subject' => 'Hola', 'message' => 'Consulta', 'prefers_contact' => 'email'])
                ->forceFill(['created_at' => Carbon::parse($lima, 'America/Lima')->utc()])->save();
        }

        $this->admin()->get(route('admin.pedidos.index', ['periodo' => 'mes']))->assertOk()->assertSee('OS-DICIEMBRE')->assertDontSee('OS-NOVIEMBRE');
        $this->admin()->get(route('admin.messages.index', ['periodo' => 'mes']))->assertOk()->assertSee('Cliente Diciembre')->assertDontSee('Cliente Noviembre');
    }

    public function test_banners_offers_and_suggestions_start_and_end_at_midnight_in_lima(): void
    {
        $banner = fn (string $name, ?string $from, ?string $to) => BannerPortada::query()->create(['name' => $name, 'image_path' => 'b.webp', 'status' => true, 'starts_at' => $from, 'ends_at' => $to]);
        $lastDay = $banner('termina hoy', null, '2026-12-31');
        $next = $banner('empieza mañana', '2027-01-01', null);
        $tier = ['min_amount' => 100, 'reward_type' => CartTier::FREE_SHIPPING, 'active' => true];
        $tierEnds = CartTier::query()->create($tier + ['ends_at' => '2026-12-31']);
        $tierStarts = CartTier::query()->create(['min_amount' => 200, 'starts_at' => '2027-01-01'] + $tier);
        $rule = ['name' => 'R', 'trigger_type' => CartSuggestion::TRIGGER_BRAND, 'trigger_value' => 'OVERSHARK', 'products' => ['GORRA'], 'active' => true];
        $ruleEnds = CartSuggestion::query()->create($rule + ['ends_at' => '2026-12-31']);
        $ruleStarts = CartSuggestion::query()->create($rule + ['starts_at' => '2027-01-01']);

        $running = fn () => [
            BannerPortada::activeForHome()->pluck('id')->intersect([$lastDay->id, $next->id])->values()->all(),
            CartTier::query()->running()->whereIn('id', [$tierEnds->id, $tierStarts->id])->pluck('id')->all(),
            CartSuggestion::query()->running()->whereIn('id', [$ruleEnds->id, $ruleStarts->id])->pluck('id')->all(),
        ];

        // 23:50 del 31: sigue lo que termina hoy.
        $this->at('2026-12-31 23:50');
        $this->assertSame([[$lastDay->id], [$tierEnds->id], [$ruleEnds->id]], $running());
        $this->assertSame(['activo', 'programado'], [$lastDay->scheduleState(), $next->scheduleState()]);

        // Pasada la medianoche cambia, sin esperar los 30 minutos de memoria de la portada.
        $this->at('2027-01-01 00:01');
        $this->assertSame([[$next->id], [$tierStarts->id], [$ruleStarts->id]], $running());
        $this->assertSame(['finalizado', 'activo'], [$lastDay->scheduleState(), $next->scheduleState()]);
    }

    public function test_customers_see_the_lima_time_of_their_orders(): void
    {
        $account = CustomerAccount::query()->create(['name' => 'Ana', 'apellidos' => 'Ríos', 'email' => 'ana@example.com', 'password' => 'clave1234']);
        $order = $this->order('OS-1', '2026-12-31 20:15');
        $order->forceFill(['customer_account_id' => $account->id])->save();

        $this->actingAs($account, 'customer');
        $this->get(route('customer.orders'))->assertOk()->assertSee('31/12/2026 20:15');
        $this->get(route('customer.orders.show', $order))->assertOk()->assertSee('31/12/2026 a las 20:15');
    }
}
