<?php

namespace App\Services\Tracking;

use App\Support\Integrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/**
 * Eventos de conversión desde el servidor: API de Conversiones de Meta y Events API de TikTok. Repiten los eventos del
 * píxel del navegador (ViewContent, AddToCart, InitiateCheckout, Purchase) con el mismo event_id, así que Meta y TikTok
 * los cuentan una sola vez, y sirven aunque un bloqueador impida el píxel. Se envían después de responder la página y
 * un fallo nunca afecta la compra.
 *
 * $event = evento normalizado de App\Support\PixelEvents (value, currency, order_id, event_id, items).
 * $context = datos del visitante: ip, user_agent, url, fbp, fbc, ttp, ttclid, email, phone.
 */
final class ServerEvents
{
    private const META_URL = 'https://graph.facebook.com/v21.0/%s/events';

    private const TIKTOK_URL = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    private const TIKTOK_NAMES = ['ViewContent' => 'ViewContent', 'AddToCart' => 'AddToCart', 'InitiateCheckout' => 'InitiateCheckout', 'Purchase' => 'CompletePayment'];

    /** Programa el envío a cada plataforma que tenga ID de píxel y token guardados en el panel. */
    public static function dispatch(string $name, array $event, array $context): void
    {
        $targets = Integrations::serverTargets();
        if ($targets === []) {
            return;
        }

        defer(function () use ($targets, $name, $event, $context): void {
            foreach ($targets as $platform => $target) {
                try {
                    $response = $platform === 'meta'
                        ? self::sendMeta($target, $name, $event, $context)
                        : self::sendTikTok($target, $name, $event, $context);
                    if ($response->failed()) {
                        Log::warning("Evento de conversión rechazado por {$platform}", ['event' => $name, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]);
                    }
                } catch (\Throwable $e) {
                    Log::warning("No se pudo enviar el evento de conversión a {$platform}: ".$e->getMessage(), ['event' => $name]);
                }
            }
        });
    }

    /** @return array<string, mixed> cuerpo que se envía a Meta (público para poder probarlo). */
    public static function metaPayload(array $target, string $name, array $event, array $context): array
    {
        $user = array_filter([
            'client_ip_address' => $context['ip'] ?? null,
            'client_user_agent' => $context['user_agent'] ?? null,
            'fbp' => $context['fbp'] ?? null,
            'fbc' => $context['fbc'] ?? null,
            'em' => ($hash = self::hashEmail($context['email'] ?? null)) ? [$hash] : null,
            'ph' => ($hash = self::hashPhone($context['phone'] ?? null)) ? [$hash] : null,
        ]);
        $items = $event['items'] ?? [];

        return array_filter([
            'data' => [[
                'event_name' => $name,
                'event_time' => time(),
                'event_id' => $event['event_id'] ?? null,
                'action_source' => 'website',
                'event_source_url' => $context['url'] ?? null,
                'user_data' => $user,
                'custom_data' => array_filter([
                    'value' => $event['value'] ?? 0,
                    'currency' => $event['currency'] ?? 'PEN',
                    'order_id' => $event['order_id'] ?? null,
                    'content_type' => 'product',
                    'content_ids' => array_column($items, 'id'),
                    'num_items' => array_sum(array_column($items, 'quantity')),
                    'contents' => array_map(fn (array $item) => ['id' => $item['id'], 'quantity' => $item['quantity'], 'item_price' => $item['price']], $items),
                ], fn ($value) => $value !== null),
            ]],
            'test_event_code' => $target['test'] ?? null,
        ]);
    }

    /** @return array<string, mixed> cuerpo que se envía a TikTok. */
    public static function tiktokPayload(array $target, string $name, array $event, array $context): array
    {
        $items = $event['items'] ?? [];

        return array_filter([
            'event_source' => 'web',
            'event_source_id' => $target['pixel'],
            'test_event_code' => $target['test'] ?? null,
            'data' => [[
                'event' => self::TIKTOK_NAMES[$name] ?? $name,
                'event_time' => time(),
                'event_id' => $event['event_id'] ?? null,
                'user' => array_filter([
                    'ip' => $context['ip'] ?? null,
                    'user_agent' => $context['user_agent'] ?? null,
                    'email' => self::hashEmail($context['email'] ?? null),
                    'phone' => ($phone = self::phoneDigits($context['phone'] ?? null)) ? hash('sha256', '+'.$phone) : null,
                    'ttp' => $context['ttp'] ?? null,
                    'ttclid' => $context['ttclid'] ?? null,
                ]),
                'page' => array_filter(['url' => $context['url'] ?? null]),
                'properties' => [
                    'currency' => $event['currency'] ?? 'PEN',
                    'value' => $event['value'] ?? 0,
                    'content_type' => 'product',
                    'content_ids' => array_values(array_map(fn (array $item) => (string) $item['id'], $items)),
                    'quantity' => array_sum(array_map(fn (array $item) => (int) $item['quantity'], $items)),
                    'contents' => array_map(fn (array $item) => ['content_id' => $item['id'], 'content_name' => $item['name'], 'quantity' => $item['quantity'], 'price' => $item['price']], $items),
                ],
            ]],
        ]);
    }

    public static function hashEmail(?string $email): ?string
    {
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' ? hash('sha256', $email) : null;
    }

    /** Celular de Perú con código de país (51), en el formato que piden Meta y TikTok. */
    public static function phoneDigits(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
        if ($digits === '') {
            return null;
        }

        return strlen($digits) === 9 ? '51'.$digits : $digits;
    }

    public static function hashPhone(?string $phone): ?string
    {
        $digits = self::phoneDigits($phone);

        return $digits ? hash('sha256', $digits) : null;
    }

    private static function sendMeta(array $target, string $name, array $event, array $context)
    {
        // El token va en la cabecera (no en la URL) para que no quede en registros ni mensajes de error.
        return Http::acceptJson()->connectTimeout(3)->timeout(5)
            ->withToken($target['token'])
            ->post(sprintf(self::META_URL, $target['pixel']), self::metaPayload($target, $name, $event, $context));
    }

    private static function sendTikTok(array $target, string $name, array $event, array $context)
    {
        return Http::acceptJson()->connectTimeout(3)->timeout(5)
            ->withHeaders(['Access-Token' => $target['token']])
            ->post(self::TIKTOK_URL, self::tiktokPayload($target, $name, $event, $context));
    }
}
