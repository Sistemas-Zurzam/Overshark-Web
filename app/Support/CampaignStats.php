<?php

namespace App\Support;

use App\Models\Admin\Order;
use App\Models\CampaignLink;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Embudo de cada enlace de campaña (Admin → Enlaces de campaña): cuántas personas distintas (un navegador = una
 * persona, por una cookie anónima) llegaron a cada paso. Cada paso se cuenta una sola vez por persona y enlace.
 * No guarda datos personales: el nombre y el celular solo están en los pedidos, como siempre.
 */
final class CampaignStats
{
    /** Cookie anónima del visitante (un año). */
    public const COOKIE = 'os_cv';

    /** Pasos del embudo, en orden. «confirmado» sale de los pedidos (el pago puede llegar sin la clienta: webhook). */
    public const STEPS = [
        'visita' => 'Entró a la landing',
        'combo' => 'Eligió sus prendas',
        'datos' => 'Llegó a «Finaliza tu pedido»',
        'pedido' => 'Tocó «Pagar»',
        'confirmado' => 'Pedido confirmado',
    ];

    /** Acciones extra (no son pasos: se muestran aparte). */
    public const EXTRAS = [
        'regalo' => 'Aceptó el regalo (6.ª prenda)',
        'remate' => 'Sumó algo en «Súmale a tu pedido»',
        'pack' => 'Tomó la oferta al pagar',
    ];

    /** Estados que aún no son una venta: el resto (pagado, separo pagado, contraentrega, enviado…) cuenta como confirmado. */
    private const NOT_CONFIRMED = [Checkout::STATUS_PENDING, Checkout::STATUS_AWAITING_QR, Checkout::STATUS_VERIFYING, Checkout::STATUS_CANCELLED];

    /** Anota un paso para la campaña activa de esta sesión (o el enlace indicado). Nunca rompe la compra. */
    public static function track(string $step, ?CampaignLink $link = null, ?int $orderId = null): void
    {
        $link ??= CampaignRemate::active();
        if (! $link) {
            return;
        }

        try {
            DB::table('campaign_events')->insertOrIgnore([
                'campaign_link_id' => $link->id,
                'visitor' => self::visitor(),
                'step' => $step,
                'order_id' => $orderId,
                'created_at' => now(),
            ]);
        } catch (\Throwable $error) {
            report($error);
        }
    }

    /** Desde cuándo los pedidos guardan su enlace de campaña (antes no hay dato de origen). */
    public const TRACKING_SINCE = '2026-12-11';

    /** Días en que una visita al enlace todavía cuenta para el pedido (si la sesión de la campaña ya venció). */
    public const ATTRIBUTION_DAYS = 7;

    /**
     * Enlace de campaña del pedido: la campaña de la sesión o, si ya venció (más de 2 horas sin actividad, o volvió otro
     * día), el último enlace que este navegador visitó en los últimos 7 días. Sin cookie ni visita: null (venta normal).
     */
    public static function linkForOrder(): ?int
    {
        if ($link = CampaignRemate::active()) {
            return $link->id;
        }

        $visitor = (string) request()->cookie(self::COOKIE);
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $visitor)) {
            return null;
        }

        try {
            $id = DB::table('campaign_events')->where('visitor', $visitor)->where('step', 'visita')
                ->where('created_at', '>=', now()->subDays(self::ATTRIBUTION_DAYS))
                ->latest('created_at')->value('campaign_link_id');
        } catch (\Throwable $error) {
            report($error);

            return null;
        }

        return $id ? (int) $id : null;
    }

    /** Id anónimo del navegador: la cookie si ya la tiene; si no, uno nuevo que se guarda un año. */
    public static function visitor(): string
    {
        $request = request();
        if ($request->attributes->has(self::COOKIE)) {
            return (string) $request->attributes->get(self::COOKIE);
        }

        $visitor = (string) $request->cookie(self::COOKIE);
        if (! preg_match('/^[A-Za-z0-9]{32}$/', $visitor)) {
            $visitor = Str::random(32);
            Cookie::queue(self::COOKIE, $visitor, 60 * 24 * 365);
        }
        $request->attributes->set(self::COOKIE, $visitor);

        return $visitor;
    }

    /**
     * Números de cada enlace: personas por paso y por acción extra, pedidos, confirmados y ventas (S/). Con fechas, solo
     * los pasos dados y los pedidos creados en ese rango (cada paso guarda la primera vez que la persona lo dio).
     *
     * @param  Collection<int, CampaignLink>  $links
     * @return array<int, array{steps: array<string, int>, extras: array<string, int>, orders: int, confirmed: int, sales: float, since: ?string}>
     */
    public static function forLinks(Collection $links, ?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        $ids = $links->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        // La base guarda UTC y las fechas del filtro llegan en hora de Lima.
        $from = $from?->copy()->utc();
        $to = $to?->copy()->utc();

        $events = DB::table('campaign_events')->whereIn('campaign_link_id', $ids)
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('created_at', '<=', $to))
            ->selectRaw('campaign_link_id, step, COUNT(*) as people, MIN(created_at) as since')
            ->groupBy('campaign_link_id', 'step')->get()->groupBy('campaign_link_id');

        $orders = Order::query()->real()->whereIn('campaign_link_id', $ids)->with('statusOrder:id,name')
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('created_at', '<=', $to))
            ->get(['id', 'campaign_link_id', 'status_order_id', 'precio_total'])->groupBy('campaign_link_id');

        $stats = [];
        foreach ($ids as $id) {
            $rows = ($events[$id] ?? collect())->keyBy('step');
            $linkOrders = $orders[$id] ?? collect();
            $confirmed = $linkOrders->reject(fn (Order $order) => in_array($order->statusName(), self::NOT_CONFIRMED, true));

            $steps = [];
            foreach (array_keys(self::STEPS) as $step) {
                $steps[$step] = $step === 'confirmado' ? $confirmed->count() : (int) ($rows[$step]->people ?? 0);
            }
            $extras = [];
            foreach (array_keys(self::EXTRAS) as $extra) {
                $extras[$extra] = (int) ($rows[$extra]->people ?? 0);
            }

            $stats[$id] = [
                'steps' => $steps,
                'extras' => $extras,
                'orders' => $linkOrders->count(),
                'confirmed' => $confirmed->count(),
                'sales' => round((float) $confirmed->sum('precio_total'), 2),
                'since' => $rows->min('since'),
            ];
        }

        return $stats;
    }
}
