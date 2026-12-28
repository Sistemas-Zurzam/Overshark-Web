<?php

namespace App\Services\Orders;

use App\Models\Admin\Order;
use App\Models\CampaignLink;
use App\Support\CampaignRemate;
use App\Support\Checkout;
use App\Support\CheckoutOffers;
use App\Support\PilotOffers;
use Illuminate\Support\Str;

/**
 * Regalo por terminar la compra: la clienta que dejó sin pagar un pedido de un enlace de campaña recibe (por WhatsApp,
 * desde Clientes Ecommerce del CRM) un enlace propio, /r/{token}. Al abrirlo vuelve a «Finaliza tu pedido» con sus prendas y el
 * polo de regalo de la campaña (el de la oferta de salida, Admin → Ofertas del checkout) ya puesto y asegurado.
 *
 * Vale mientras la campaña siga activa (enlace y combo encendidos). No se ofrece si el pedido ya se pagó, es de prueba o
 * la clienta ya compró después con el mismo celular. La tienda se lo pasa al CRM con App\Services\Crm\CrmEcommerce.
 */
final class GiftRecovery
{
    /** Estados de un pedido que quedó sin pagar (el anulado, si se anuló sin pago). */
    public const UNPAID = [Checkout::STATUS_PENDING, Checkout::STATUS_AWAITING_QR, Checkout::STATUS_CANCELLED];

    /** Estados de una compra hecha: si la clienta ya compró, no se le ofrece el regalo por el pedido viejo. */
    private const BOUGHT = [...Checkout::PREPARATION_STATUSES, Checkout::STATUS_VERIFYING, 'Enviado', 'Entregado'];

    /** Enlace /r/{token} del pedido (se crea la primera vez), o null si no le corresponde. */
    public static function url(Order $order): ?string
    {
        if (self::reason($order) !== null) {
            return null;
        }
        if (! $order->regalo_token) {
            // Corto para que el mensaje de WhatsApp no genere desconfianza (overshark.com.pe/r/Ab3kX9pQ): 8 letras y
            // números al azar son 218 billones de combinaciones, imposibles de adivinar con el límite de 30 intentos por minuto.
            do {
                $token = Str::random(8);
            } while (Order::query()->where('regalo_token', $token)->exists());
            $order->forceFill(['regalo_token' => $token])->saveQuietly();
        }

        return route('web.orders.gift', $order->regalo_token);
    }

    /** Por qué el pedido no lleva regalo (para las pruebas y el registro), o null si le corresponde. */
    public static function reason(Order $order): ?string
    {
        $order->loadMissing('statusOrder');

        return match (true) {
            ! $order->campaign_link_id => 'no es de un enlace de campaña',
            ! self::campaignActive($order) => 'la campaña terminó',
            ! self::hasGift($order) => 'su pedido no lleva la prenda del regalo',
            (bool) $order->is_test => 'es un pedido de prueba',
            self::paid($order) => 'ya está pagado',
            self::boughtLater($order) => 'la clienta ya compró después',
            default => null,
        };
    }

    /** ¿Ya compró? Pagó (o reportó su pago) este pedido o hizo otro después con el mismo celular. */
    public static function bought(Order $order): bool
    {
        $order->loadMissing('statusOrder');

        return self::paid($order) || self::boughtLater($order);
    }

    private static function paid(Order $order): bool
    {
        return ! in_array($order->statusName(), self::UNPAID, true) || $order->pago_confirmado_at || $order->pago_reportado_at;
    }

    public static function campaignActive(Order $order): bool
    {
        $link = $order->campaign_link_id ? CampaignLink::query()->with('combo')->find($order->campaign_link_id) : null;

        return (bool) ($link && $link->active && $link->combo?->status);
    }

    /**
     * ¿El regalo de salida (Admin → Ofertas del checkout) aplica a su pedido? Igual que en la landing: las ofertas
     * encendidas y el pedido lleva la prenda que las activa (suelta, dentro del combo o el combo elegido).
     */
    private static function hasGift(Order $order): bool
    {
        if (! CheckoutOffers::enabled() || CheckoutOffers::stage('salida') === null) {
            return false;
        }
        $triggers = CheckoutOffers::triggers();

        return collect((array) $order->productos_json)->contains(fn (array $line) => in_array('COMBO:'.($line['combo_id'] ?? 0), $triggers, true)
            || PilotOffers::isTrigger((string) ($line['producto'] ?? ''))
            || collect((array) ($line['selecciones'] ?? []))->contains(fn (array $item) => PilotOffers::isTrigger((string) ($item['producto'] ?? ''))));
    }

    /** ¿Hay un pedido posterior del mismo celular que ya es compra? */
    private static function boughtLater(Order $order): bool
    {
        $phone = substr((string) preg_replace('/\D/', '', (string) $order->cliente_cel), -9);
        if (strlen($phone) < 9) {
            return false;
        }

        return Order::query()->where('id', '>', $order->id)
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(cliente_cel, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ['%'.$phone])
            ->whereHas('statusOrder', fn ($query) => $query->whereIn('name', self::BOUGHT))
            ->exists();
    }

    /**
     * Abre el enlace: anula el pedido viejo si seguía esperando pago (libera el stock), entra a la campaña con sus
     * prendas y pone el polo de regalo asegurado (sin reloj), en la talla que más pidió. Devuelve si quedó el regalo.
     */
    public static function open(Order $order): bool
    {
        $order->regalo_abierto_at ?? $order->forceFill(['regalo_abierto_at' => now()])->saveQuietly();
        if ($order->statusName() !== Checkout::STATUS_CANCELLED) {
            OrderStatus::change($order, Checkout::STATUS_CANCELLED);
        }

        $link = CampaignLink::query()->with('combo')->findOrFail($order->campaign_link_id);
        CampaignRemate::enter($link);
        session(['cart.items' => []]);
        Checkout::restoreCart($order);

        // El regalo que ya traía el pedido (línea gratis) no vuelve como prenda pagada: se pone de nuevo abajo.
        $free = collect((array) $order->productos_json)
            ->filter(fn (array $line) => ($line['tipo'] ?? null) !== 'combo' && isset($line['total']) && (float) $line['total'] <= 0)
            ->pluck('variant_id')->map(fn ($id) => (string) $id)->all();
        session(['cart.items' => collect(session('cart.items', []))->except($free)->all()]);

        CampaignRemate::startGift();
        CampaignRemate::giftSize(self::usualSize($order));
        CampaignRemate::applyGift();
        CampaignRemate::lockGift();

        $applied = collect(session('cart.items', []))->contains(fn (array $item) => ($item['offer']['stage'] ?? null) === 'salida');
        if (! $applied) {
            CampaignRemate::finishGift(); // sin stock del regalo: que no diga «Regalo asegurado»
        }

        return $applied;
    }

    /** La talla que más se repite en sus prendas (la suya), para el polo de regalo. */
    private static function usualSize(Order $order): ?string
    {
        $sizes = [];
        foreach ((array) $order->productos_json as $line) {
            foreach (($line['tipo'] ?? null) === 'combo' ? (array) ($line['selecciones'] ?? []) : [$line] as $item) {
                if (! empty($item['talla'])) {
                    $size = mb_strtoupper(trim((string) $item['talla']));
                    $sizes[$size] = ($sizes[$size] ?? 0) + 1;
                }
            }
        }
        arsort($sizes);

        return array_key_first($sizes);
    }
}
