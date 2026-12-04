<?php

namespace Tests\Feature;

use App\Models\Admin\IntegrationSetting;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use App\Services\Tracking\MetaCatalogFeed;
use App\Services\Tracking\ServerEvents;
use App\Support\Integrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ServerEventsTest extends TestCase
{
    use RefreshDatabase;

    private function pixels(array $settings): void
    {
        IntegrationSetting::for('pixels')->fill(['settings' => $settings, 'enabled' => true])->save();
    }

    public function test_server_targets_need_pixel_id_and_token(): void
    {
        $this->pixels(['meta_pixel_id' => '1234567890', 'tiktok_pixel_id' => 'CABC123DEF456', 'tiktok_events_token' => 'tt-secret']);

        $targets = Integrations::serverTargets();

        $this->assertArrayNotHasKey('meta', $targets);
        $this->assertSame('CABC123DEF456', $targets['tiktok']['pixel']);
        $this->assertSame('tt-secret', $targets['tiktok']['token']);
    }

    public function test_each_brand_uses_its_own_pixel_and_falls_back_to_overshark(): void
    {
        $this->pixels([
            'meta_pixel_id' => '1111111111', 'meta_capi_token' => 'os-token',
            'tiktok_pixel_id' => 'CAAAAAAAAAAA',
            'bravos_meta_pixel_id' => '2222222222', 'bravos_meta_capi_token' => 'bravos-token',
        ]);

        $this->assertSame('1111111111', Integrations::pixels('overshark')['meta']);
        $this->assertSame('2222222222', Integrations::pixels('bravos')['meta']);
        $this->assertSame('1111111111', Integrations::pixels('girls')['meta']); // sin píxel propio → Overshark
        $this->assertSame('CAAAAAAAAAAA', Integrations::pixels('bravos')['tiktok']);
        $this->assertSame('bravos-token', Integrations::serverTargets('bravos')['meta']['token']);
        $this->assertSame('os-token', Integrations::serverTargets('girls')['meta']['token']);
    }

    public function test_pixel_settings_are_saved_per_brand(): void
    {
        $this->withoutMiddleware(\App\Http\Middleware\AuthenticateJwt::class)->actingAs(\App\Models\User::factory()->create());
        $this->put(route('admin.integraciones.connections.update', 'pixels'), ['settings' => ['bravos_meta_pixel_id' => 'abc'], 'enabled' => 1])
            ->assertSessionHasErrors('settings.bravos_meta_pixel_id');
        $this->put(route('admin.integraciones.connections.update', 'pixels'), ['settings' => ['bravos_meta_pixel_id' => '2222222222'], 'enabled' => 1])
            ->assertSessionHasNoErrors();

        $this->assertSame('2222222222', Integrations::pixels('bravos')['meta']);
    }

    public function test_meta_payload_hashes_customer_data_and_keeps_the_event_id(): void
    {
        $event = ['value' => 159.6, 'currency' => 'PEN', 'order_id' => 'OS-1', 'event_id' => 'Purchase-OS-1',
            'items' => [['id' => '7', 'name' => 'Neru', 'price' => 79.8, 'quantity' => 2]]];
        $payload = ServerEvents::metaPayload(['pixel' => '1', 'token' => 't', 'test' => 'TEST1'], 'Purchase', $event,
            ['ip' => '1.2.3.4', 'user_agent' => 'UA', 'email' => ' Ana@Mail.com ', 'phone' => '987654321', 'fbp' => 'fb.1.1.2']);

        $this->assertSame('Purchase-OS-1', $payload['data'][0]['event_id']);
        $this->assertSame('TEST1', $payload['test_event_code']);
        $this->assertSame([hash('sha256', 'ana@mail.com')], $payload['data'][0]['user_data']['em']);
        $this->assertSame([hash('sha256', '51987654321')], $payload['data'][0]['user_data']['ph']);
        $this->assertSame(['7'], $payload['data'][0]['custom_data']['content_ids']);
        $this->assertSame(2, $payload['data'][0]['custom_data']['num_items']);
    }

    public function test_dispatch_posts_to_both_platforms_without_the_token_in_the_url(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);
        $this->pixels(['meta_pixel_id' => '1234567890', 'meta_capi_token' => 'meta-secret', 'tiktok_pixel_id' => 'CABC123DEF456', 'tiktok_events_token' => 'tt-secret']);

        ServerEvents::dispatch('Purchase', ['value' => 10, 'currency' => 'PEN', 'order_id' => 'OS-2', 'event_id' => 'Purchase-OS-2', 'items' => []], ['ip' => '1.2.3.4']);
        // defer() corre al terminar la petición; en las pruebas se ejecuta al invocar la cola diferida.
        \Illuminate\Support\defer()->invoke();

        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com/v21.0/1234567890/events')
            && ! str_contains($request->url(), 'meta-secret')
            && $request->hasHeader('Authorization', 'Bearer meta-secret'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'business-api.tiktok.com')
            && $request->hasHeader('Access-Token', 'tt-secret')
            && $request['data'][0]['event'] === 'CompletePayment');
    }

    public function test_nothing_is_sent_without_tokens(): void
    {
        Http::fake();
        $this->pixels(['meta_pixel_id' => '1234567890']);

        ServerEvents::dispatch('AddToCart', ['value' => 1, 'event_id' => 'x', 'items' => []], []);
        \Illuminate\Support\defer()->invoke();

        Http::assertNothingSent();
    }

    public function test_meta_catalog_feed_lists_sellable_variants_and_needs_the_token(): void
    {
        $product = Producto::query()->create(['name' => 'NERU', 'color' => 'Negro', 'talla' => 'M', 'price' => 79.9, 'stock' => 3, 'imagen' => 'https://cdn.test/neru.jpg']);
        ProductoColorImage::query()->create(['product_name' => 'NERU', 'color' => 'Negro', 'images' => ['neru/negro.jpg']]);
        Producto::query()->create(['name' => 'SIN STOCK', 'price' => 50, 'stock' => 0, 'imagen' => 'https://cdn.test/x.jpg']);

        $this->get('/feeds/meta/'.str_repeat('a', 32).'.xml')->assertNotFound();

        $xml = $this->get('/feeds/meta/'.MetaCatalogFeed::token().'.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<g:id>'.$product->id.'</g:id>', $xml);
        $this->assertStringContainsString('79.90 PEN', $xml);
        $this->assertStringContainsString('/storage/neru/negro.jpg', $xml);
        $this->assertStringNotContainsString('SIN STOCK', $xml);
    }
}
