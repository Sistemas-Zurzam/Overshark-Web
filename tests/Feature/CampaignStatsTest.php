<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Models\Admin\Combo;
use App\Models\Admin\Order;
use App\Models\Admin\StatusOrder;
use App\Models\CampaignLink;
use App\Models\User;
use App\Support\CampaignStats;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PlacesWebOrders;
use Tests\TestCase;

/** Embudo de los enlaces de campaña: personas distintas por paso, pedidos del enlace y ventas confirmadas. */
class CampaignStatsTest extends TestCase
{
    use PlacesWebOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function admin(): static
    {
        return $this->withoutMiddleware(AuthenticateJwt::class)->actingAs(User::factory()->create());
    }

    public function test_each_step_counts_people_once_and_the_order_keeps_its_campaign_link(): void
    {
        $this->setUpShop();
        $combo = Combo::query()->create(['name' => '5 clásicos', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);

        // Primera visita: se le da una cookie anónima; con ella, volver a entrar no cuenta otra persona.
        $first = $this->get('/c/meta')->assertOk();
        $visitor = $first->getCookie(CampaignStats::COOKIE)->getValue();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{32}$/', $visitor);
        $this->withCookie(CampaignStats::COOKIE, $visitor)->get('/c/meta')->assertOk();

        $this->addToCart();
        $page = $this->withCookie(CampaignStats::COOKIE, $visitor)->get(route('web.checkout.personal'))->assertOk();
        $this->withCookie(CampaignStats::COOKIE, $visitor)->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1,
            'expected_total' => number_format($page->viewData('total'), 2, '.', ''),
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->firstOrFail();
        $this->assertSame($link->id, (int) $order->campaign_link_id);
        $this->assertSame(['datos', 'pedido', 'visita'], DB::table('campaign_events')->where('visitor', $visitor)->orderBy('step')->pluck('step')->all());
        $this->assertSame($order->id, (int) DB::table('campaign_events')->where('step', 'pedido')->value('order_id'));

        // Otra persona (otro navegador) solo entra.
        $this->withCookie(CampaignStats::COOKIE, str_repeat('b', 32))->get('/c/meta')->assertOk();

        $stats = CampaignStats::forLinks(collect([$link]))[$link->id];
        $this->assertSame(2, $stats['steps']['visita']);
        $this->assertSame(1, $stats['steps']['datos']);
        $this->assertSame(1, $stats['steps']['pedido']);
        // Pedido con tarjeta aún sin pagar: no es venta confirmada.
        $this->assertSame(0, $stats['steps']['confirmado']);
        $this->assertSame(1, $stats['orders']);

        $order->update(['status_order_id' => StatusOrder::query()->firstOrCreate(['name' => Checkout::STATUS_PAID])->id]);
        $stats = CampaignStats::forLinks(collect([$link]))[$link->id];
        $this->assertSame(1, $stats['steps']['confirmado']);
        $this->assertSame((float) $order->precio_total, $stats['sales']);

        $this->admin()->get(route('admin.campanas.index'))->assertOk()
            ->assertSee('Embudo de la campaña')
            ->assertSee('Entró a la landing')
            ->assertSee('Pedido confirmado')
            ->assertSee('50%');
    }

    public function test_the_funnel_can_be_filtered_by_dates_and_orders_by_campaign(): void
    {
        $combo = Combo::query()->create(['name' => '5 clásicos', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        DB::table('campaign_events')->insert([
            ['campaign_link_id' => $link->id, 'visitor' => str_repeat('a', 32), 'step' => 'visita', 'created_at' => '2026-12-10 10:00:00'],
            ['campaign_link_id' => $link->id, 'visitor' => str_repeat('b', 32), 'step' => 'visita', 'created_at' => '2026-12-13 10:00:00'],
            ['campaign_link_id' => $link->id, 'visitor' => str_repeat('c', 32), 'step' => 'visita', 'created_at' => '2026-12-13 23:30:00'],
        ]);

        $stats = CampaignStats::forLinks(collect([$link]), \Illuminate\Support\Carbon::parse('2026-12-12')->startOfDay(), \Illuminate\Support\Carbon::parse('2026-12-13')->endOfDay())[$link->id];
        $this->assertSame(2, $stats['steps']['visita']);
        $this->assertSame(3, CampaignStats::forLinks(collect([$link]))[$link->id]['steps']['visita']);

        $this->admin()->get(route('admin.campanas.index', ['desde' => '2026-12-12', 'hasta' => '2026-12-13']))->assertOk()
            ->assertSee('Del 12/12/2026 al 13/12/2026')
            ->assertSee('Ver todo');

        // Con muchos enlaces se eligen solo los que interesan.
        CampaignLink::query()->create(['name' => 'TikTok diciembre', 'slug' => 'tiktok', 'combo_id' => $combo->id, 'active' => true]);
        $this->admin()->get(route('admin.campanas.index', ['enlaces' => [(string) $link->id]]))->assertOk()
            ->assertSee('Enlaces (1 de 2)')
            ->assertSee('Embudo de Meta', false)
            ->assertDontSee('Embudo de TikTok diciembre', false);

        // Pedidos: el filtro «Campaña» separa los que vinieron de un enlace.
        $this->setUpShop();
        $this->get('/c/meta')->assertOk();
        $this->addToCart();
        $page = $this->get(route('web.checkout.personal'))->assertOk();
        $this->post(route('web.checkout.personal.store'), array_merge($this->customerData(), [
            'method' => Checkout::CARD, 'token' => session('checkout.token'), 'terms' => 1,
            'expected_total' => number_format($page->viewData('total'), 2, '.', ''),
        ]))->assertSessionHasNoErrors();
        $campaignOrder = Order::query()->firstOrFail();
        $this->assertSame($link->id, (int) $campaignOrder->campaign_link_id);
        $storeOrder = $campaignOrder->replicate(['checkout_token']);
        $storeOrder->fill(['number_zazu' => 'OS-TIENDA-1', 'campaign_link_id' => null])->save();

        $this->admin()->get(route('admin.pedidos.index', ['campana' => $link->id]))->assertOk()
            ->assertSee($campaignOrder->number_zazu)->assertDontSee('OS-TIENDA-1');
        $this->admin()->get(route('admin.pedidos.index', ['campana' => 'no']))->assertOk()
            ->assertSee('OS-TIENDA-1')->assertDontSee($campaignOrder->number_zazu);

        // El detalle del pedido dice de dónde vino.
        $this->admin()->get(route('admin.pedidos.show', $campaignOrder))->assertOk()->assertSee('Origen: enlace de campaña «Meta»', false);
        $this->admin()->get(route('admin.pedidos.show', $storeOrder))->assertOk()->assertSee('Origen: venta normal (sin enlace de campaña)');
    }

    public function test_an_order_keeps_the_campaign_when_the_session_expired_but_the_visit_was_recent(): void
    {
        $this->setUpShop();
        $combo = Combo::query()->create(['name' => '5 clásicos', 'price' => 99, 'status' => true, 'is_draft' => false, 'items' => []]);
        $link = CampaignLink::query()->create(['name' => 'Meta', 'slug' => 'meta', 'combo_id' => $combo->id, 'active' => true]);
        $visitor = str_repeat('v', 32);
        DB::table('campaign_events')->insert(['campaign_link_id' => $link->id, 'visitor' => $visitor, 'step' => 'visita', 'created_at' => now()->subDays(2)]);

        // Volvió dos días después (sin la sesión de la campaña) y compró en la tienda: el pedido es de la campaña.
        $order = $this->withCookie(CampaignStats::COOKIE, $visitor)->buy();
        $this->assertSame($link->id, (int) $order->campaign_link_id);

        // Una visita de hace más de 7 días ya no cuenta; sin cookie, tampoco.
        DB::table('campaign_events')->update(['created_at' => now()->subDays(8)]);
        $this->assertNull($this->withCookie(CampaignStats::COOKIE, $visitor)->buy()->campaign_link_id);
        $this->defaultCookies = [];
        $this->assertNull($this->buy()->campaign_link_id);
    }

    public function test_the_store_checkout_is_not_counted_in_any_campaign(): void
    {
        $this->setUpShop();
        $this->addToCart();
        $this->get(route('web.checkout.personal'))->assertOk();

        $this->assertSame(0, DB::table('campaign_events')->count());
    }
}
