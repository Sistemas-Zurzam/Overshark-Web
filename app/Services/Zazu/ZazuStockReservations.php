<?php

namespace App\Services\Zazu;

use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Support\ProductName;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Reservas de stock en Zazu (API de inventario v1 de Zazu, docs/INVENTARIO-API.md). Zazu es el único dueño del stock:
 * antes de crear el pedido se aparta en Zazu todo lo que lleva (los combos se abren en sus prendas, por SKU), así otro
 * canal no puede vender la misma unidad mientras la clienta paga.
 *
 *  1. Checkout: reserveCart() aparta el carrito. Sin stock, SKU desconocido o Zazu sin responder: no se crea el pedido.
 *  2. Pago confirmado (o «Ya pagué» de Yape/Plin): holdForPayment() la confirma por 72 h; si ya venció, reserva de nuevo.
 *  3. La venta viaja al CRM con inventory_reservation_id (App\Services\Crm\CrmSales) y el ticket de Zazu la consume.
 *  4. Pedido no pagado, anulado o con el pago rechazado: release() la cancela y el stock vuelve a Zazu.
 *
 * Sin ZAZU_INVENTARIO_TOKEN (ni token de reservas en Admin → Integraciones → Zazu) no se llama a Zazu: la tienda valida
 * solo contra su copia local del stock, como antes.
 */
class ZazuStockReservations
{
    public const OK = 'ok';

    // Sin stock suficiente o SKU que Zazu no reconoce: esas prendas no se venden.
    public const REJECTED = 'sin_stock';

    // Zazu no respondió (caído, lento, 5xx, token rechazado): tampoco se vende, porque no se sabe si hay.
    public const UNAVAILABLE = 'no_disponible';

    // La reserva venció o se canceló antes de confirmarla: hay que apartar de nuevo.
    public const EXPIRED = 'vencida';

    /** Horas que sigue apartado lo pagado (o la contraentrega) hasta que llega el ticket a Zazu. */
    public const PAID_HOURS = 72;

    /** Minutos de margen sobre la espera del pago: la reserva vence un poco después que el pedido sin pagar. */
    public const MARGIN_MINUTES = 10;

    public const UNAVAILABLE_MESSAGE = 'No pudimos confirmar el stock en este momento. Inténtalo de nuevo en un minuto.';

    public static function isEnabled(): bool
    {
        return filled(config('services.zazu_inventory.token')) && filled(config('services.zazu_inventory.url'));
    }

    /**
     * Plazo de la reserva al crear el pedido:
     *  - se paga en línea (tarjeta, Mercado Pago, Yape/Plin o transferencia, el total o el separo): pendiente mientras el
     *    pedido espera el pago (PAYMENTS_WAIT_MINUTES) más un margen. Si no se paga, expireQrs cancela el pedido y la reserva.
     *  - contraentrega sin nada que pagar en línea: el pedido ya queda confirmado, así que la reserva nace confirmada.
     */
    public static function termsFor(bool $paysOnline): array
    {
        if (! $paysOnline) {
            return ['confirmada' => true, 'horas' => self::PAID_HOURS];
        }

        $minutes = (int) config('services.payments.wait_minutes', 30) + self::MARGIN_MINUTES;

        // Una pendiente dura como máximo 1 hora en Zazu; una espera más larga se aparta confirmada por las horas que haga falta.
        return $minutes * 60 <= 3600
            ? ['ttl_segundos' => max(60, $minutes * 60)]
            : ['confirmada' => true, 'horas' => (int) ceil($minutes / 60)];
    }

    /**
     * Aparta en Zazu las prendas del carrito ya revisado (Checkout::verifyCart). La clave de idempotencia sale del token del
     * checkout y de lo que lleva: reenviar el mismo formulario no aparta dos veces.
     *
     * @param  Collection<int, array>  $lines
     * @return array{id: ?string, error: ?string}
     */
    public static function reserveCart(Collection $lines, string $checkoutToken, array $terms): array
    {
        if (! self::isEnabled()) {
            return ['id' => null, 'error' => null];
        }

        $units = self::variantUnits($lines->map(fn (array $line) => [
            'tipo' => $line['kind'] ?? null,
            'cantidad' => $line['qty'] ?? 1,
            'variant_id' => $line['item']['variant_id'] ?? null,
            'selecciones' => $line['item']['selections'] ?? [],
        ])->all());
        [$items, $variants, $withoutSku] = self::skuItems($units);

        if ($withoutSku !== []) {
            return ['id' => null, 'error' => 'No podemos confirmar el stock de '.implode(', ', $withoutSku).'. Quítala del carrito para continuar.'];
        }

        $token = hash('sha256', $checkoutToken);
        $key = 'overshark-web-'.substr($token, 0, 24).'-'.substr(hash('sha256', json_encode($items)), 0, 10);
        $result = self::reserve($items, $key, $terms, ['canal' => 'web', 'tienda' => 'overshark', 'checkout' => substr($token, 0, 12)]);

        return match ($result['status']) {
            self::OK => ['id' => $result['id'], 'error' => null],
            self::REJECTED => ['id' => null, 'error' => 'Estas prendas ya no tienen stock suficiente: '.self::shortages($result['items'], $variants).'. Ajusta tu carrito para continuar.'],
            default => ['id' => null, 'error' => self::UNAVAILABLE_MESSAGE],
        };
    }

    /**
     * El pedido quedó pagado (o la clienta avisó «Ya pagué»): la reserva se confirma por 72 h para que siga apartada hasta
     * que llegue el ticket. Si venció, se aparta de nuevo con otra clave; si ya no hay stock, el pedido pagado sigue igual
     * (no se rechaza un cobro) pero queda la alerta para el equipo en Admin → Pedidos. Nunca lanza: un fallo de Zazu no
     * frena el pedido.
     */
    public static function holdForPayment(Order $order): void
    {
        if (! self::isEnabled() || blank($order->zazu_reservation_id)) {
            return;
        }

        try {
            $status = self::confirm($order->zazu_reservation_id, self::PAID_HOURS);
            if ($status === self::OK) {
                return;
            }
            if ($status === self::UNAVAILABLE) {
                Log::warning('Zazu: no se pudo confirmar la reserva de stock del pedido pagado', ['order' => $order->number_zazu, 'reserva' => $order->zazu_reservation_id]);

                return;
            }

            // Venció o se canceló antes del pago: se aparta de nuevo, ya confirmada. La clave sale de la reserva vencida,
            // así un reintento no aparta dos veces.
            [$items, $variants] = self::skuItems(self::variantUnits((array) $order->productos_json));
            $key = 'overshark-web-'.$order->code().'-'.substr((string) $order->zazu_reservation_id, 0, 8);
            $result = self::reserve($items, $key, ['confirmada' => true, 'horas' => self::PAID_HOURS], ['pedido' => $order->code(), 'canal' => 'web']);

            if ($result['status'] === self::OK) {
                $order->update(['zazu_reservation_id' => $result['id'], 'zazu_reservation_alert' => null]);
            } elseif ($result['status'] === self::REJECTED) {
                $alert = 'Zazu ya no tiene stock para este pedido pagado (la reserva venció antes del pago): '.self::shortages($result['items'], $variants).'. Revisa con el almacén antes de despacharlo.';
                $order->update(['zazu_reservation_id' => null, 'zazu_reservation_alert' => $alert]);
                Log::warning('Zazu: pedido pagado sin stock al volver a reservar', ['order' => $order->number_zazu, 'items' => $result['items']]);
            } else {
                Log::warning('Zazu: no se pudo volver a reservar el stock del pedido pagado', ['order' => $order->number_zazu]);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** El pedido no se pagó, se anuló o se rechazó su pago: el stock apartado vuelve a Zazu. Nunca lanza. */
    public static function release(Order $order): void
    {
        if (filled($order->zazu_reservation_id)) {
            self::cancel($order->zazu_reservation_id);
        }
    }

    /**
     * POST /reservas: todo o nada. Si la misma clave ya tiene una reserva que no aparta (cancelada o vencida) o se usó con
     * otras prendas, se vuelve a pedir una vez con una clave nueva.
     *
     * @param  array<string, int>  $items  SKU => cantidad
     * @return array{status: string, id: ?string, items: array}
     */
    public static function reserve(array $items, string $key, array $terms, array $metadata = [], bool $retry = true): array
    {
        try {
            $response = self::http()->withHeaders(['Idempotency-Key' => $key])->post('/reservas', [
                'items' => collect($items)->map(fn (int $quantity, string $sku) => ['sku' => $sku, 'cantidad' => $quantity])->values()->all(),
                'metadata' => $metadata,
            ] + $terms);
        } catch (Throwable $exception) {
            Log::warning('Zazu: la API de inventario no responde al reservar', ['error' => $exception->getMessage()]);

            return ['status' => self::UNAVAILABLE, 'id' => null, 'items' => []];
        }

        $code = $response->json('codigo');
        if ($response->successful() && filled($response->json('reserva_id'))) {
            if (in_array($response->json('estado'), ['pendiente', 'confirmada'], true)) {
                return ['status' => self::OK, 'id' => (string) $response->json('reserva_id'), 'items' => []];
            }
            $code = 'no_aparta';
        }

        if ($retry && in_array($code, ['no_aparta', 'conflicto_idempotencia'], true)) {
            return self::reserve($items, $key.'-'.Str::lower(Str::random(6)), $terms, $metadata, false);
        }

        if (in_array($response->status(), [409, 422], true) && in_array($code, ['sin_stock', 'sku_desconocido'], true)) {
            return ['status' => self::REJECTED, 'id' => null, 'items' => (array) $response->json('items', [])];
        }

        self::logFailure('reservar', $response);

        return ['status' => self::UNAVAILABLE, 'id' => null, 'items' => []];
    }

    /** POST /reservas/{id}/confirmar: OK (también si el ticket ya la consumió), EXPIRED o UNAVAILABLE. */
    public static function confirm(string $id, int $hours): string
    {
        try {
            $response = self::http()->post('/reservas/'.rawurlencode($id).'/confirmar', ['horas' => $hours]);
        } catch (Throwable $exception) {
            Log::warning('Zazu: la API de inventario no responde al confirmar', ['reserva' => $id, 'error' => $exception->getMessage()]);

            return self::UNAVAILABLE;
        }

        if ($response->successful() || $response->json('codigo') === 'consumida') {
            return self::OK;
        }
        if ($response->status() === 404 || in_array($response->json('codigo'), ['vencida', 'cancelada'], true)) {
            return self::EXPIRED;
        }

        self::logFailure('confirmar', $response);

        return self::UNAVAILABLE;
    }

    /** POST /reservas/{id}/cancelar. Ya cancelada, vencida o consumida por el ticket cuenta como hecha. */
    public static function cancel(?string $id): bool
    {
        if (blank($id) || ! self::isEnabled()) {
            return false;
        }

        try {
            $response = self::http()->post('/reservas/'.rawurlencode($id).'/cancelar');
        } catch (Throwable $exception) {
            Log::warning('Zazu: la API de inventario no responde al cancelar; la reserva vencerá sola', ['reserva' => $id, 'error' => $exception->getMessage()]);

            return false;
        }

        if ($response->successful() || $response->status() === 404 || in_array($response->json('codigo'), ['consumida', 'cancelada', 'vencida'], true)) {
            return true;
        }

        self::logFailure('cancelar', $response, ['reserva' => $id]);

        return false;
    }

    /**
     * Unidades por variante de las líneas de un pedido (productos_json); los combos se abren en sus prendas.
     *
     * @return array<int, int>  variant_id => unidades
     */
    public static function variantUnits(array $lines): array
    {
        $units = [];
        foreach ($lines as $line) {
            $qty = max(1, (int) ($line['cantidad'] ?? 1));
            $ids = ($line['tipo'] ?? null) === 'combo'
                ? array_map(fn ($selection) => (int) ($selection['variant_id'] ?? 0), array_values((array) ($line['selecciones'] ?? [])))
                : [(int) ($line['variant_id'] ?? 0)];

            foreach (array_filter($ids) as $id) {
                $units[$id] = ($units[$id] ?? 0) + $qty;
            }
        }

        return $units;
    }

    /**
     * Pasa las unidades por variante a SKU de Zazu (default_code), sumando las que comparten SKU.
     *
     * @param  array<int, int>  $units
     * @return array{0: array<string, int>, 1: array<string, list<Producto>>, 2: list<string>}  [SKU => cantidad, SKU => variantes, prendas sin SKU]
     */
    private static function skuItems(array $units): array
    {
        $found = Producto::query()->whereIn('id', array_keys($units))->get()->keyBy('id');
        $items = [];
        $variants = [];
        $withoutSku = [];

        foreach ($units as $id => $quantity) {
            $variant = $found->get($id);
            $sku = trim((string) $variant?->default_code);
            if ($sku === '') {
                $withoutSku[] = $variant ? self::label($variant) : 'una prenda';

                continue;
            }
            $items[$sku] = ($items[$sku] ?? 0) + $quantity;
            $variants[$sku][] = $variant;
        }
        ksort($items);

        return [$items, $variants, $withoutSku];
    }

    /**
     * «Clasico (NEGRO · M): solo queda 1; Box (AZUL · L): agotado». Además baja el stock local de esas prendas a lo que
     * dijo Zazu, para que la tienda deje de ofrecer lo que ya no hay (la sincronización lo corrige después si vuelve).
     *
     * @param  array<int, array>  $problems  items del error de Zazu
     * @param  array<string, list<Producto>>  $variants
     */
    private static function shortages(array $problems, array $variants): string
    {
        $parts = [];
        foreach ($problems as $problem) {
            $sku = (string) ($problem['sku'] ?? '');
            $matches = $variants[$sku] ?? collect($variants)->first(fn ($list, $key) => mb_strtoupper((string) $key) === mb_strtoupper($sku)) ?? [];
            $left = ($problem['motivo'] ?? 'sin_stock') === 'sin_stock'
                ? max(0, (int) min($problem['disponible'] ?? 0, $problem['maximo_por_item'] ?? PHP_INT_MAX))
                : 0;

            foreach ($matches as $variant) {
                if ((int) $variant->stock > $left) {
                    $variant->update(['stock' => $left]);
                }
            }

            $name = $matches !== [] ? self::label($matches[0]) : $sku;
            $parts[] = $name.': '.match (true) {
                $left === 0 => 'agotado',
                $left === 1 => 'solo queda 1',
                default => "solo quedan {$left}",
            };
        }

        return $parts === [] ? 'algunas prendas de tu carrito' : implode('; ', $parts);
    }

    private static function label(Producto $variant): string
    {
        $detail = collect([$variant->color, $variant->talla])->filter()->implode(' · ');

        return ProductName::title((string) $variant->name).($detail !== '' ? " ({$detail})" : '');
    }

    private static function http(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.zazu_inventory.url'), '/'))
            ->withToken((string) config('services.zazu_inventory.token'))
            ->connectTimeout(3)
            ->timeout(max(1, (int) config('services.zazu_inventory.timeout', 6)))
            ->acceptJson();
    }

    private static function logFailure(string $action, Response $response, array $context = []): void
    {
        Log::warning("Zazu: la API de inventario no dejó {$action}", $context + [
            'status' => $response->status(),
            'codigo' => $response->json('codigo'),
            'message' => $response->json('message') ?? mb_substr($response->body(), 0, 200),
        ]);
    }
}
