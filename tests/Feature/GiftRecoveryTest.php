<?php

namespace Tests\Feature;

use App\Models\Admin\Cliente;
use App\Models\Admin\Combo;
use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Models\Admin\StatusOrder;
use App\Models\CampaignLink;
use App\Services\Orders\GiftRecovery;
use App\Support\Checkout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Regalo por terminar la compra: el pedido de campaña sin pagar tiene un enlace que vuelve su pedido con el polo gratis. */
class GiftRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private Producto $waffle;

    private CampaignLink $link;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Http::fake();
        config(['offers.pilot.enabled' => true, 'offers.pilot.trigger' => ['COMBO:1'], 'offers.pilot.stages' => [
            'agregar' => ['product' => 'CUELLO CHINO', 'percent' => 15, 'mode' => 'auto'],
            'pago' => ['product' => 'SLIM FIT', 'percent' => 20, 'mode' => 'size'],
            'salida' => ['product' => 'CLASICO', 'percent' => 30, 'mode' => 'choose'],
        ]]);
        $this->waffle = $this->variant('WAFFLE', 'NEGRO', 'L', 45);
        $this->variant('CLASICO', 'NEGRO', 'M');
        $this->variant('CLASICO', 'AZUL', 'L');
        $combo = Combo::query()->create(['id' => 1, 'name' => '2 waffle', 'price' => 70, 'status' => true, 'is_draft' => false, 'items' => [['zazu' => 'WAFFLE', 'cantidad' => 2]]]);
        $this->link = CampaignLink::query()->create(['name' => 'Waffle', 'slug' => 'waffe', 'combo_id' => $combo->id, 'active' => true]);
    }

    private function variant(string $name, string $color, string $size, float $price = 40): Producto
    {
        ProductoColorImage::query()->firstOrCreate(['product_name' => $name, 'color' => $color], ['images' => ['x/'.$name.'.jpg']]);

        return Producto::query()->create(['name' => $name, 'color' => $color, 'talla' => $size, 'stock' => 9, 'price' => $price, 'imagen' => 'https://cdn.test/'.$name.'.jpg', 'zazu_company_id' => 1]);
    }

    private function order(string $status, array $extra = []): Order
    {
        $cliente = Cliente::query()->firstOrCreate(['email' => 'alvaro@example.com'], ['name' => 'Alvaro Moreano', 'cel' => '925634199']);
        $selection = ['producto' => 'WAFFLE', 'variant_id' => $this->waffle->id, 'color' => 'NEGRO', 'talla' => 'L'];

        return Order::query()->create($extra + [
            'number_zazu' => 'OS-'.uniqid(), 'precio_total' => 84, 'cliente_id' => $cliente->id, 'cliente_name' => 'Alvaro Moreano',
            'cliente_cel' => '925634199', 'email' => 'alvaro@example.com', 'campaign_link_id' => $this->link->id,
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => $status])->id,
            'productos_json' => [['tipo' => 'combo', 'combo_id' => 1, 'producto' => '2 waffle', 'cantidad' => 1, 'precio' => 70, 'total' => 70, 'precio_regular' => 70, 'selecciones' => [$selection, $selection]]],
        ]);
    }

    public function test_an_unpaid_campaign_order_gets_a_gift_link_that_brings_the_order_back_with_the_free_polo(): void
    {
        $order = $this->order(Checkout::STATUS_AWAITING_QR);
        $url = GiftRecovery::url($order);
        $this->assertStringContainsString('/r/', (string) $url);
        $this->assertSame($url, GiftRecovery::url($order->refresh()), 'el enlace no cambia');

        $this->get($url)->assertRedirect(route('web.checkout.personal'))->assertSessionHas('gift_notice', fn ($text) => str_contains($text, 'polo de regalo'));

        $this->assertSame(Checkout::STATUS_CANCELLED, $order->refresh()->statusName(), 'el pedido viejo se anula y libera el stock');
        $this->assertNotNull($order->regalo_abierto_at);
        $items = collect(session('cart.items'));
        $this->assertSame(2, count($items->firstWhere('kind', 'combo')['selections']));
        $gift = $items->firstWhere('producto', 'CLASICO');
        $this->assertSame('L', $gift['talla'], 'el regalo va en la talla que pidió');
        $this->assertSame(100.0, (float) $gift['offer']['percent']);
        $this->assertTrue((bool) session('campaign.gift.locked'), 'el regalo queda asegurado, sin reloj');
    }

    public function test_no_gift_link_when_the_order_is_paid_a_test_not_from_a_campaign_or_the_customer_bought_later(): void
    {
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_PAID)));
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_AWAITING_QR, ['is_test' => true])));
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_PENDING, ['campaign_link_id' => null])));
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_CANCELLED, ['pago_confirmado_at' => now()])));
        $other = ['tipo' => 'combo', 'combo_id' => 9, 'producto' => 'Otro', 'cantidad' => 1, 'total' => 50, 'selecciones' => [['producto' => 'CUELLO CHINO', 'talla' => 'M']]];
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_PENDING, ['productos_json' => [$other]])), 'su pedido no lleva la prenda del regalo');
        config(['offers.pilot.enabled' => false]);
        $this->assertNull(GiftRecovery::url($this->order(Checkout::STATUS_PENDING)), 'regalo apagado en el panel');
        config(['offers.pilot.enabled' => true]);

        $abandoned = $this->order(Checkout::STATUS_CANCELLED);
        $this->assertNotNull(GiftRecovery::url($abandoned));
        $this->order(Checkout::STATUS_COD, ['cliente_cel' => '+51 925 634 199']);
        $this->assertNull(GiftRecovery::url($abandoned), 'ya compró después con el mismo celular');
        $this->get(route('web.orders.gift', $abandoned->regalo_token))->assertRedirect(route('web.home'));
    }

    public function test_the_link_stops_working_when_the_campaign_ends(): void
    {
        $order = $this->order(Checkout::STATUS_AWAITING_QR);
        $url = GiftRecovery::url($order);
        $this->link->update(['active' => false]);

        $this->assertNull(GiftRecovery::url($order));
        $this->get($url)->assertRedirect(route('web.home'))->assertSessionHas('status', fn ($text) => str_contains($text, 'terminó'));
        $this->assertSame(Checkout::STATUS_AWAITING_QR, $order->refresh()->statusName());
    }

    public function test_unpaid_campaign_orders_reach_clientes_ecommerce_in_the_crm_with_their_gift_link(): void
    {
        config(['services.crm.base_url' => 'https://crm.test', 'services.crm.api_key' => 'lvx_test', 'services.crm.send_customers' => true]);
        $waiting = $this->order(Checkout::STATUS_AWAITING_QR);
        $expired = $this->order(Checkout::STATUS_CANCELLED, ['cliente_cel' => '911111111']);
        $this->order(Checkout::STATUS_CANCELLED, ['cliente_cel' => '922222222', 'pago_reportado_at' => now()]); // pagó: no va
        $this->order(Checkout::STATUS_PENDING, ['cliente_cel' => '933333333', 'campaign_link_id' => null]); // no es de campaña
        $this->order(Checkout::STATUS_PENDING, ['cliente_cel' => '955555555', 'is_test' => true]); // de prueba
        $this->order(Checkout::STATUS_PAID, ['cliente_cel' => '944444444']);

        $this->assertSame(['open' => 2, 'converted' => 0], \App\Services\Crm\CrmEcommerce::sync());

        Http::assertSent(function ($request) use ($waiting, $expired) {
            if ($request->url() !== 'https://crm.test/api/v1/ecommerce/customers') {
                return false;
            }
            $customers = $request['customers'];
            $first = $customers[0];

            return $request->hasHeader('Authorization', 'Bearer lvx_test')
                && array_column($customers, 'external_id') === [$waiting->number_zazu, $expired->number_zazu]
                && $first['type'] === 'pending_payment' && $first['status'] === 'open'
                && $first['phone'] === '925634199' && $first['brand'] === 'Overshark'
                && str_contains($first['url'], '/r/'.$waiting->refresh()->regalo_token)
                && $first['products'] === [['name' => '2 waffle', 'quantity' => 1, 'price' => 70.0]];
        });
        $this->assertSame('open', $waiting->refresh()->crm_aviso);
        $this->assertSame(['open' => 0, 'converted' => 0], \App\Services\Crm\CrmEcommerce::sync(), 'no se repite');

        // Pagó: se le avisa al CRM que compró para que ya no le escriba.
        $waiting->update(['status_order_id' => StatusOrder::query()->firstOrCreate(['name' => Checkout::STATUS_PAID])->id]);
        $this->assertSame(['open' => 0, 'converted' => 1], \App\Services\Crm\CrmEcommerce::sync());
        Http::assertSent(fn ($request) => ($request['customers'][0]['status'] ?? null) === 'converted'
            && $request['customers'][0]['external_id'] === $waiting->number_zazu && ! isset($request['customers'][0]['url']));
        $this->assertSame('converted', $waiting->refresh()->crm_aviso);

        // Apagado: no se envía nada.
        config(['services.crm.send_customers' => false]);
        $this->order(Checkout::STATUS_AWAITING_QR, ['cliente_cel' => '966666666']);
        $this->assertSame(['open' => 0, 'converted' => 0], \App\Services\Crm\CrmEcommerce::sync());
    }
}
