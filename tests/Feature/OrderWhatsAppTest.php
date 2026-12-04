<?php

namespace Tests\Feature;

use App\Models\Admin\IntegrationSetting;
use App\Models\Admin\Order;
use App\Models\Admin\OrderTask;
use App\Models\Admin\StatusOrder;
use App\Services\Orders\Tasks\SendOrderWhatsApp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private function configure(bool $enabled = true): void
    {
        IntegrationSetting::for('whatsapp')->fill(['enabled' => $enabled, 'settings' => [
            'phone_number_id' => '555000111', 'access_token' => 'wa-secret', 'template' => 'pedido_confirmado', 'language' => 'es',
        ]])->save();
    }

    private function order(array $overrides = []): Order
    {
        return Order::query()->create(array_merge([
            'cliente_id' => \App\Models\Admin\Cliente::query()->create(['name' => 'Ana', 'apellidos' => 'Ríos'])->id, 'number_zazu' => 'WEB-'.uniqid(), 'precio_total' => 95, 'subtotal' => 80, 'envio' => 15, 'pago_monto' => 95,
            'cliente_name' => 'Ana Ríos', 'email' => null, 'cliente_cel' => '987654321', 'entrega' => 'domicilio',
            'status_order_id' => StatusOrder::query()->firstOrCreate(['name' => 'Pagado'])->id, 'productos_json' => [],
        ], $overrides));
    }

    public function test_sends_whatsapp_only_when_the_customer_left_no_email(): void
    {
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
        $this->configure();

        $result = (new SendOrderWhatsApp)->handle($this->order());

        $this->assertSame(OrderTask::DONE, $result['status']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/555000111/messages')
            && $request->hasHeader('Authorization', 'Bearer wa-secret')
            && $request['to'] === '51987654321'
            && $request['template']['name'] === 'pedido_confirmado'
            && $request['template']['components'][0]['parameters'][2]['text'] === 'S/ 95.00');
    }

    public function test_skips_whatsapp_when_the_customer_has_an_email(): void
    {
        Http::fake();
        $this->configure();

        $result = (new SendOrderWhatsApp)->handle($this->order(['email' => 'ana@example.com']));

        $this->assertSame(OrderTask::SKIPPED, $result['status']);
        Http::assertNothingSent();
    }

    public function test_skips_when_whatsapp_is_not_configured_or_the_phone_is_invalid(): void
    {
        Http::fake();

        $this->assertSame(OrderTask::SKIPPED, (new SendOrderWhatsApp)->handle($this->order())['status']);

        $this->configure();
        $this->assertSame(OrderTask::SKIPPED, (new SendOrderWhatsApp)->handle($this->order(['cliente_cel' => '123']))['status']);
        Http::assertNothingSent();
    }

    public function test_a_rejection_is_marked_failed_and_a_server_error_is_retried(): void
    {
        $this->configure();

        Http::fake(['*' => Http::response(['error' => ['message' => 'Template not approved']], 400)]);
        $result = (new SendOrderWhatsApp)->handle($this->order());
        $this->assertSame(OrderTask::FAILED, $result['status']);
        $this->assertStringContainsString('Template not approved', $result['message']);
    }

    public function test_a_meta_server_error_is_retried_by_the_queue(): void
    {
        $this->configure();
        Http::fake(['*' => Http::response([], 500)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        (new SendOrderWhatsApp)->handle($this->order());
    }
}
