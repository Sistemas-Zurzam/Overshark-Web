<?php

namespace App\Support;

use App\Models\Admin\Order;
use App\Services\Tracking\ServerEvents;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Eventos de conversión para los píxeles de anuncios (Admin → Integraciones → Píxeles). Las rutas los anotan y
 * partials/tracking-pixels los envía a Meta, Google Analytics 4 y TikTok desde el navegador; con token guardado,
 * App\Services\Tracking\ServerEvents también los envía desde el servidor (API de Conversiones / Events API) con el
 * mismo event_id, así que cada plataforma los cuenta una sola vez. Sin píxeles activos no se guarda nada.
 *
 * Cada evento: [nombre, {value, currency, order_id?, event_id, items: [{id, name, price, quantity}]}]
 * (ViewContent, AddToCart, InitiateCheckout, Purchase).
 */
class PixelEvents
{
    private const REQUEST = 'pixel-events.request';

    private const SESSION = 'pixel_events';

    /** Evento de la página que se está mostrando. */
    public static function now(string $event, array $data): void
    {
        if (! self::active()) {
            return;
        }
        $normalized = self::normalize($event, $data);
        $events = (array) request()->attributes->get(self::REQUEST, []);
        $events[] = [$event, $normalized];
        request()->attributes->set(self::REQUEST, $events);
        ServerEvents::dispatch($event, $normalized, self::context($data));
    }

    /** Evento que se envía en la página siguiente (después de una redirección, p. ej. agregar al carrito). */
    public static function flash(string $event, array $data): void
    {
        if (! self::active()) {
            return;
        }
        $normalized = self::normalize($event, $data);
        session()->flash(self::SESSION, [...(array) session(self::SESSION, []), [$event, $normalized]]);
        // El servidor lo envía ya (la clienta puede no cargar la página siguiente); el navegador usa el mismo event_id.
        ServerEvents::dispatch($event, $normalized, self::context($data));
    }

    /** Eventos pendientes para esta página (los de la redirección anterior y los de esta). */
    public static function pull(): array
    {
        $events = [...(array) session()->pull(self::SESSION, []), ...(array) request()->attributes->get(self::REQUEST, [])];
        request()->attributes->set(self::REQUEST, []);

        return $events;
    }

    /** Compra del pedido, una sola vez por sesión (recargar la página de estado no la vuelve a contar). */
    public static function purchase(Order $order): void
    {
        if (! self::active() || in_array($order->id, (array) session('pixel_purchases', []), true)) {
            return;
        }
        session()->push('pixel_purchases', $order->id);

        self::now('Purchase', [
            'order_id' => $order->displayNumber(),
            'value' => (float) $order->precio_total,
            'email' => $order->email,
            'phone' => $order->cliente_cel,
            'items' => collect($order->productos_json ?? [])->map(fn (array $line) => [
                'id' => $line['variant_id'] ?? $line['combo_id'] ?? null,
                'name' => $line['producto'] ?? null,
                'price' => (float) ($line['precio'] ?? 0),
                'quantity' => (int) ($line['cantidad'] ?? 1),
            ])->all(),
        ]);
    }

    /** Líneas del carrito de la sesión (Checkout::summary()['items']) en el formato de los eventos. */
    public static function cartItems(Collection $items): array
    {
        return $items->map(fn (array $item) => [
            'id' => $item['variant_id'] ?? $item['combo_id'] ?? null,
            'name' => $item['producto'] ?? $item['name'] ?? null,
            'price' => (float) ($item['price'] ?? 0),
            'quantity' => (int) ($item['qty'] ?? 1),
        ])->values()->all();
    }

    private static function active(): bool
    {
        return array_filter(Integrations::pixels()) !== [];
    }

    private static function normalize(string $event, array $data): array
    {
        $orderId = $data['order_id'] ?? null;

        return [
            'value' => round((float) ($data['value'] ?? 0), 2),
            'currency' => 'PEN',
            'order_id' => $orderId,
            // Mismo id en el navegador y en el servidor: así la plataforma no cuenta dos veces. La compra usa el pedido.
            'event_id' => $orderId ? $event.'-'.$orderId : (string) Str::uuid(),
            'items' => collect($data['items'] ?? [])->map(fn (array $item) => [
                'id' => (string) ($item['id'] ?? ''),
                'name' => (string) ($item['name'] ?? ''),
                'price' => round((float) ($item['price'] ?? 0), 2),
                'quantity' => max(1, (int) ($item['quantity'] ?? 1)),
            ])->values()->all(),
        ];
    }

    /** Datos del visitante para la coincidencia de eventos (cookies de Meta y TikTok, IP, navegador y, si se conoce, correo y celular). */
    private static function context(array $data): array
    {
        $request = request();
        $customer = auth('customer')->user();
        // fbclid de un anuncio de Meta → cookie fbc, si el píxel todavía no la creó.
        $fbc = $request->cookie('_fbc') ?: ($request->query('fbclid') ? 'fb.1.'.(time() * 1000).'.'.$request->query('fbclid') : null);

        return [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'url' => $request->fullUrl(),
            'fbp' => $request->cookie('_fbp'),
            'fbc' => $fbc,
            'ttp' => $request->cookie('_ttp'),
            'ttclid' => $request->query('ttclid'),
            'email' => $data['email'] ?? $customer?->email,
            'phone' => $data['phone'] ?? $customer?->phone,
        ];
    }
}
