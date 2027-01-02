<?php

namespace App\Support;

use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Admin → Dashboard «Resumen de ventas»: ventas confirmadas (pago confirmado, separo pagado y contraentrega) del periodo,
 * por marca y por día, con su variación frente al periodo anterior del mismo largo. Sale de BrandSales, así que coincide
 * con Ventas por marca: los montos son lo vendido en prendas (total del pedido menos el envío).
 *
 * Filtros: marca (BrandSales::BRANDS; con una marca, todo es solo lo de esa marca) y canal (tienda o enlace de campaña).
 */
final class SalesDashboard
{
    /** Colores de las marcas en el gráfico de dona, en el orden de BrandSales::BRANDS. */
    public const COLORS = ['#cc1f16', '#f06b66', '#8a8f98', '#c9ced6'];

    /**
     * @return array{kpis: array, days: list<array{day: string, amount: float}>, brands: list<array>, brandsTotal: float, recent: Collection}
     */
    public static function build(CarbonImmutable $from, CarbonImmutable $to, ?string $brand, ?string $channel): array
    {
        $length = $from->diffInSeconds($to);
        $prevTo = $from->subSecond();
        $prevFrom = $prevTo->subSeconds((int) $length);

        $current = BrandSales::report($from, $to, 'confirmadas', $channel);
        $previous = BrandSales::report($prevFrom, $prevTo, 'confirmadas', $channel);

        return [
            'kpis' => self::kpis(self::figures($current, $brand), self::figures($previous, $brand)),
            'days' => self::days($current, $from, $to, $brand),
            // Zazu (distribución) no es una marca que se venda: solo aparece si por error se le asignó alguna prenda.
            'brands' => collect($current['brands'])->values()->map(fn (array $row, int $i) => $row + ['color' => self::COLORS[$i] ?? '#c9ced6'])
                ->reject(fn (array $row) => $row['key'] === 'zazu' && $row['amount'] <= 0)->values()->all(),
            'brandsTotal' => (float) $current['total']['amount'],
            'recent' => self::recent($channel),
        ];
    }

    /** @return array{sales: float, orders: int, average: float, buyers: int} */
    private static function figures(array $report, ?string $brand): array
    {
        $row = $brand ? collect($report['brands'])->firstWhere('key', $brand) : $report['total'];

        return [
            'sales' => (float) ($row['amount'] ?? 0),
            'orders' => (int) ($row['orders'] ?? 0),
            'average' => (float) ($row['average'] ?? 0),
            'buyers' => (int) ($row['buyers'] ?? 0),
        ];
    }

    private static function kpis(array $now, array $before): array
    {
        $change = fn (float $a, float $b) => $b > 0 ? round(($a - $b) / $b * 100, 1) : null;

        return [
            ['key' => 'sales', 'label' => 'Ventas confirmadas', 'value' => 'S/ '.number_format($now['sales'], 2), 'change' => $change($now['sales'], $before['sales']), 'any' => $now['sales'] > 0],
            ['key' => 'orders', 'label' => 'Pedidos', 'value' => number_format($now['orders']), 'change' => $change($now['orders'], $before['orders']), 'any' => $now['orders'] > 0],
            ['key' => 'average', 'label' => 'Ticket promedio', 'value' => 'S/ '.number_format($now['average'], 2), 'change' => $change($now['average'], $before['average']), 'any' => $now['average'] > 0],
            ['key' => 'buyers', 'label' => 'Compradores', 'value' => number_format($now['buyers']), 'change' => $change($now['buyers'], $before['buyers']), 'any' => $now['buyers'] > 0],
        ];
    }

    /** Ventas de cada día del periodo (también los días sin ventas, en 0). */
    private static function days(array $report, CarbonImmutable $from, CarbonImmutable $to, ?string $brand): array
    {
        $byDay = collect($report['days'])->keyBy('day');
        $out = [];
        for ($day = $from->startOfDay(); $day->lte($to); $day = $day->addDay()) {
            $row = $byDay->get($day->toDateString(), []);
            $amount = $brand ? (float) ($row[$brand] ?? 0) : array_sum(array_map(fn ($key) => (float) ($row[$key] ?? 0), array_keys(BrandSales::BRANDS)));
            $out[] = ['day' => $day->toDateString(), 'amount' => round($amount, 2)];
        }

        return $out;
    }

    /** Últimos pedidos con sus fotos (hasta 3 prendas) y su canal. */
    private static function recent(?string $channel): Collection
    {
        $orders = Order::query()->real()->with('statusOrder')
            ->when($channel === 'tienda', fn ($query) => $query->whereNull('campaign_link_id'))
            ->when($channel === 'campana', fn ($query) => $query->whereNotNull('campaign_link_id'))
            ->latest('id')->limit(5)->get();

        $pieces = fn (Order $order) => collect($order->productos_json ?? [])->flatMap(fn (array $line) => ($line['selecciones'] ?? []) ?: [$line]);
        // Foto de cada prenda: la galería de su color (Productos → imágenes por color) o, sin ella, la del producto.
        $all = $orders->flatMap(fn (Order $order) => $pieces($order));
        $galleries = ProductoColorImage::query()->whereIn('product_name', $all->pluck('producto')->filter()->unique())->get()
            ->mapWithKeys(fn (ProductoColorImage $gallery) => [mb_strtoupper($gallery->product_name.'|'.$gallery->color) => $gallery->imageUrls()[0] ?? null]);
        $variants = Producto::query()->whereIn('id', $all->pluck('variant_id')->filter()->unique())->pluck('imagen', 'id');
        $image = function (array $piece) use ($galleries, $variants): ?string {
            $url = $galleries[mb_strtoupper(($piece['producto'] ?? '').'|'.($piece['color'] ?? ''))] ?? (string) ($variants[$piece['variant_id'] ?? 0] ?? '');
            if ($url === '') {
                return null;
            }

            return Thumb::url(str_starts_with($url, 'http') || str_starts_with($url, '/storage/') ? $url : Storage::disk('public')->url($url), 96);
        };

        return $orders->map(fn (Order $order) => [
            'order' => $order,
            'status' => (string) ($order->statusOrder?->name ?? 'Sin estado'),
            'channel' => $order->campaign_link_id ? BrandSales::CHANNELS['campana'] : BrandSales::CHANNELS['tienda'],
            'units' => (int) collect($order->productos_json ?? [])->sum(fn (array $line) => max(1, (int) ($line['cantidad'] ?? 1)) * max(1, count($line['selecciones'] ?? []))),
            'images' => $pieces($order)->map($image)->filter()->unique()->take(3)->values()->all(),
        ]);
    }
}
