<?php

namespace App\Services\Crm;

use App\Models\Admin\Order;
use App\Models\CampaignLink;
use App\Services\Orders\GiftRecovery;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pedidos de campaña sin pagar → CRM-LIVEX-V2, IA y automatización → Clientes Ecommerce (POST /api/v1/ecommerce/customers,
 * clave API con permiso ecommerce.write). Ahí el equipo les envía una plantilla de WhatsApp a mano o con reglas; {{enlace}}
 * es su enlace /r/{token}, que vuelve su pedido con el polo de regalo (GiftRecovery).
 *
 *  - Solo pedidos de un enlace de campaña (/c/{slug}) mientras la campaña siga activa, sin pago y que no son de prueba.
 *  - Cuando la clienta compra (paga ese pedido u otro con el mismo celular) se reenvía como converted: el CRM ya no le escribe.
 *  - El comando crm:clientes-ecommerce corre cada 5 minutos; se activa con CRM_SEND_CUSTOMERS=true.
 */
final class CrmEcommerce
{
    /** Avisos por petición (el CRM acepta hasta 100). */
    private const BATCH = 100;

    public static function isEnabled(): bool
    {
        return (bool) config('services.crm.send_customers')
            && filled(config('services.crm.base_url'))
            && filled(config('services.crm.api_key'));
    }

    /**
     * Avisa los pedidos nuevos y los que ya compraron. Devuelve cuántos se enviaron de cada uno.
     *
     * @return array{open: int, converted: int}
     */
    public static function sync(): array
    {
        if (! self::isEnabled()) {
            return ['open' => 0, 'converted' => 0];
        }

        // Ya avisados que ahora compraron.
        $converted = Order::query()->with('statusOrder')->where('crm_aviso', 'open')->where('crm_aviso_at', '>=', now()->subDays(30))->orderBy('id')->get()
            ->filter(fn (Order $order) => GiftRecovery::bought($order));

        // Nuevos: de campaña, sin pago ni aviso todavía.
        $open = Order::query()->with('statusOrder')
            ->whereNull('crm_aviso')->whereNotNull('campaign_link_id')->where('is_test', false)
            ->whereNull('pago_confirmado_at')->whereNull('pago_reportado_at')
            ->whereHas('statusOrder', fn ($query) => $query->whereIn('name', GiftRecovery::UNPAID))
            ->where('created_at', '>=', now()->subDays(30))
            ->orderBy('id')->get()
            ->filter(fn (Order $order) => GiftRecovery::campaignActive($order) && ! GiftRecovery::bought($order));

        return ['open' => self::push($open, 'open'), 'converted' => self::push($converted, 'converted')];
    }

    /** El aviso con el contrato del CRM. */
    public static function payload(Order $order, string $status): array
    {
        $link = CampaignLink::query()->find($order->campaign_link_id);
        $url = $status === 'open' ? (GiftRecovery::url($order) ?? ($link ? route('web.campaign', $link->slug) : url('/'))) : null;

        return array_filter([
            'type' => 'pending_payment',
            'external_id' => (string) ($order->number_zazu ?: $order->id),
            'status' => $status,
            'name' => $order->cliente_name,
            'phone' => $order->cliente_cel,
            'email' => $order->email,
            'brand' => (string) config('services.crm.customers_brand'),
            'store' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
            'products' => collect((array) $order->productos_json)
                ->filter(fn (array $line) => (float) ($line['total'] ?? 0) > 0) // sin el regalo (va gratis)
                ->map(fn (array $line) => [
                    'name' => (string) ($line['producto'] ?? 'Producto'),
                    'quantity' => (int) ($line['cantidad'] ?? 1),
                    'price' => round((float) ($line['precio'] ?? 0), 2),
                ])->values()->all(),
            'total' => round((float) $order->precio_total, 2),
            'currency' => 'PEN',
            'url' => $url,
            'created_at' => $order->created_at?->toIso8601String(),
        ], fn ($value) => $value !== null && $value !== '');
    }

    /** Envía los avisos por tandas y marca cada pedido. Una tanda que falla se reintenta en la próxima pasada. */
    private static function push(Collection $orders, string $status): int
    {
        $sent = 0;
        foreach ($orders->chunk(self::BATCH) as $chunk) {
            try {
                self::post($chunk->map(fn (Order $order) => self::payload($order, $status))->values()->all());
            } catch (RuntimeException $exception) {
                Log::warning('[Clientes Ecommerce] '.$exception->getMessage());

                break;
            }
            Order::query()->whereKey($chunk->modelKeys())->update(['crm_aviso' => $status, 'crm_aviso_at' => now()]);
            $sent += $chunk->count();
        }

        return $sent;
    }

    private static function post(array $customers): void
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('services.crm.base_url'), '/'))
                ->withToken((string) config('services.crm.api_key'))
                ->timeout((int) config('services.crm.timeout', 30))
                ->acceptJson()
                ->post('/api/v1/ecommerce/customers', ['customers' => $customers]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('El CRM no responde: '.$exception->getMessage());
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new RuntimeException('El CRM rechazó el aviso ('.$response->status().'): la clave API necesita el permiso ecommerce.write y la empresa el módulo Asistente IA. '.($response->json('message') ?? ''));
        }
        if (! $response->successful()) {
            throw new RuntimeException('El CRM respondió '.$response->status().': '.($response->json('message') ?? mb_substr($response->body(), 0, 200)));
        }
    }
}
