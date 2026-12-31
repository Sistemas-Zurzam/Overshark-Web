<?php

namespace App\Support;

use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use App\Models\PageContent;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Ventas por marca (Admin → Ventas → Ventas por marca): cuánto vendió cada marca, qué prendas y el servicio de envío.
 *
 * Marcas: Overshark hombre, Overshark Girls, Bravos y Zazu (distribución). Cada prenda vendida se asigna por la empresa
 * de Zazu de su variante (productos.zazu_company_id): la empresa de Overshark se reparte entre hombre y Girls por el
 * nombre de la prenda (GirlsHome), la de Bravos va a Bravos y cualquier otra a Zazu (distribución). Qué empresa va a qué
 * marca se puede cambiar en la misma pantalla (PageContent «ventas-marcas»).
 *
 * Montos: lo vendido en prendas es el total del pedido menos el envío (ya con descuentos y ofertas). Se reparte entre las
 * líneas del pedido según su importe; el precio de un combo se reparte entre sus prendas según el precio regular de
 * cada una. Así la suma de las marcas da exactamente lo vendido. El envío es el «servicio», aparte de las marcas.
 */
class BrandSales
{
    public const BRANDS = [
        'overshark' => 'Overshark hombre',
        'girls' => 'Overshark Girls',
        'bravos' => 'Bravos',
        'zazu' => 'Zazu (distribución)',
    ];

    /** Empresa de Zazu => «overshark» (hombre/Girls según la prenda), «bravos» o «zazu». */
    public const COMPANY_TARGETS = [
        'overshark' => 'Overshark (hombre o Girls según la prenda)',
        'bravos' => 'Bravos',
        'zazu' => 'Zazu (distribución)',
    ];

    /** Qué pedidos cuentan como venta. */
    public const SCOPES = [
        'confirmadas' => ['label' => 'Ventas confirmadas', 'help' => 'Pago confirmado, separo pagado y contraentrega', 'statuses' => [Checkout::STATUS_PAID, Checkout::STATUS_DEPOSIT_PAID, Checkout::STATUS_COD]],
        'pagadas' => ['label' => 'Solo pagadas', 'help' => 'Pago confirmado y separo pagado', 'statuses' => [Checkout::STATUS_PAID, Checkout::STATUS_DEPOSIT_PAID]],
        'todas' => ['label' => 'Todos los pedidos (menos cancelados)', 'help' => 'Incluye los que esperan pago o confirmación', 'statuses' => null],
    ];

    public const DELIVERIES = ['domicilio' => 'Delivery en Lima', 'agencia' => 'Agencia Shalom', 'almacen' => 'Recojo en almacén'];

    /** Canal de venta: la tienda o un enlace de campaña (/c/{slug}). */
    public const CHANNELS = ['tienda' => 'Tienda online', 'campana' => 'Enlaces de campaña'];

    public const SETTINGS_SLUG = 'ventas-marcas';

    /** Empresas de Zazu con su marca asignada (la guardada o la que corresponde por su nombre). */
    public static function companies(): Collection
    {
        $saved = PageContent::contentFor(self::SETTINGS_SLUG)['companies'] ?? [];

        return Producto::query()->whereNotNull('zazu_company_id')
            ->selectRaw('zazu_company_id, MAX(empresa_nombre) as empresa_nombre, COUNT(*) as variantes')
            ->groupBy('zazu_company_id')->orderBy('zazu_company_id')->get()
            ->map(fn ($row) => [
                'id' => (int) $row->zazu_company_id,
                'name' => (string) ($row->empresa_nombre ?: 'Empresa '.$row->zazu_company_id),
                'variants' => (int) $row->variantes,
                'target' => isset(self::COMPANY_TARGETS[$saved[$row->zazu_company_id] ?? '']) ? $saved[$row->zazu_company_id] : self::guess((string) $row->empresa_nombre),
            ]);
    }

    /** La compradora del pedido: su celular (9 últimos dígitos) o, sin él, su cliente. */
    private static function buyer(Order $order): string
    {
        $phone = substr((string) preg_replace('/\D/', '', (string) $order->cliente_cel), -9);

        return strlen($phone) === 9 ? 'cel:'.$phone : ($order->cliente_id ? 'cliente:'.$order->cliente_id : 'pedido:'.$order->id);
    }

    public static function guess(string $company): string
    {
        $company = mb_strtoupper($company);

        return match (true) {
            str_contains($company, 'BRAVO') => 'bravos',
            str_contains($company, 'OVERSHARK') => 'overshark',
            default => 'zazu',
        };
    }

    /**
     * $channel: solo los pedidos de la tienda o de un enlace de campaña (CHANNELS); null = todos.
     *
     * @return array{brands: array, total: array, service: array, products: Collection, orders: int, days: Collection}
     */
    public static function report(CarbonInterface $from, CarbonInterface $to, string $scope = 'confirmadas', ?string $channel = null): array
    {
        $scope = isset(self::SCOPES[$scope]) ? $scope : 'confirmadas';
        $statuses = self::SCOPES[$scope]['statuses'];
        $orders = Order::query()->real()
            ->whereBetween('created_at', [$from->copy()->utc(), $to->copy()->utc()])
            ->when($statuses, fn ($query) => $query->whereHas('statusOrder', fn ($status) => $status->whereIn('name', $statuses)))
            ->unless($statuses, fn ($query) => $query->whereDoesntHave('statusOrder', fn ($status) => $status->where('name', Checkout::STATUS_CANCELLED)))
            ->when($channel === 'tienda', fn ($query) => $query->whereNull('campaign_link_id'))
            ->when($channel === 'campana', fn ($query) => $query->whereNotNull('campaign_link_id'))
            ->orderBy('created_at')
            ->get(['id', 'productos_json', 'precio_total', 'envio', 'entrega', 'created_at', 'cliente_id', 'cliente_cel']);

        // Variantes vendidas (empresa, marca y precio regular) de una sola vez.
        $variantIds = $orders->flatMap(fn (Order $order) => collect($order->productos_json ?? [])->flatMap(fn (array $line) => array_merge(
            [$line['variant_id'] ?? null],
            array_column($line['selecciones'] ?? [], 'variant_id'),
        )))->filter()->unique()->values();
        $variants = Producto::query()->whereIn('id', $variantIds)->get(['id', 'name', 'marca', 'empresa_nombre', 'zazu_company_id', 'price'])->keyBy('id');
        $companies = self::companies()->keyBy('id');
        // Prenda sin variante guardada (borrada en Zazu): se busca su producto por el nombre.
        $byName = fn (string $name) => Producto::query()->where('name', $name)->first(['id', 'name', 'marca', 'empresa_nombre', 'zazu_company_id', 'price']);

        $brandOf = function (?Producto $variant, string $name) use ($companies): string {
            if (! $variant) {
                return GirlsHome::isGirls($name) ? 'girls' : 'overshark';
            }
            $target = $companies->get((int) $variant->zazu_company_id)['target'] ?? self::guess((string) $variant->empresa_nombre);
            if (str_contains(mb_strtoupper((string) $variant->marca), 'BRAVO')) {
                $target = 'bravos';
            }

            return $target === 'overshark' ? (GirlsHome::isGirls($variant->name, $variant->marca) ? 'girls' : 'overshark') : $target;
        };

        $brands = collect(self::BRANDS)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label, 'amount' => 0.0, 'units' => 0, 'orders' => [], 'buyers' => []])->all();
        $buyers = [];
        $products = [];
        $service = collect(self::DELIVERIES)->map(fn (string $label, string $key) => ['label' => $label, 'amount' => 0.0, 'orders' => 0])->all();
        $days = [];

        foreach ($orders as $order) {
            // Unidades vendidas del pedido: [marca, prenda, unidades, importe bruto].
            $pieces = [];
            foreach ($order->productos_json ?? [] as $line) {
                $qty = max(1, (int) ($line['cantidad'] ?? 1));
                $lineAmount = (float) ($line['precio'] ?? 0) * $qty;
                $selections = $line['selecciones'] ?? [];

                if (($line['tipo'] ?? '') === 'combo' && $selections) {
                    $parts = collect($selections)->map(function (array $selection) use ($variants, $byName) {
                        $variant = $variants->get($selection['variant_id'] ?? 0) ?? $byName((string) ($selection['producto'] ?? ''));

                        return ['variant' => $variant, 'name' => (string) ($selection['producto'] ?? $variant?->name ?? ''), 'regular' => (float) ($variant?->price ?? 0)];
                    });
                    $regularSum = $parts->sum('regular');
                    foreach ($parts as $part) {
                        $share = $regularSum > 0 ? $part['regular'] / $regularSum : 1 / $parts->count();
                        $pieces[] = [$brandOf($part['variant'], $part['name']), $part['name'], $qty, $lineAmount * $share];
                    }

                    continue;
                }

                $variant = $variants->get($line['variant_id'] ?? 0) ?? $byName((string) ($line['producto'] ?? ''));
                $name = (string) ($line['producto'] ?? $variant?->name ?? '');
                $pieces[] = [$brandOf($variant, $name), $name, $qty, $lineAmount];
            }

            // Lo vendido en prendas (total menos envío) se reparte según el importe de cada pieza.
            $net = max(0, (float) $order->precio_total - (float) $order->envio);
            $gross = array_sum(array_column($pieces, 3));
            $day = $order->created_at->timezone('America/Lima')->toDateString();
            $buyer = self::buyer($order);
            $buyers[$buyer] = true;
            foreach ($pieces as [$brand, $name, $qty, $amount]) {
                $value = $gross > 0 ? $net * $amount / $gross : $net / max(1, count($pieces));
                $brands[$brand]['amount'] += $value;
                $brands[$brand]['units'] += $qty;
                $brands[$brand]['orders'][$order->id] = true;
                $brands[$brand]['buyers'][$buyer] = true;
                $productKey = $brand.'|'.$name;
                $products[$productKey] ??= ['brand' => $brand, 'name' => ProductName::title($name), 'units' => 0, 'amount' => 0.0, 'orders' => []];
                $products[$productKey]['units'] += $qty;
                $products[$productKey]['amount'] += $value;
                $products[$productKey]['orders'][$order->id] = true;
                $days[$day][$brand] = ($days[$day][$brand] ?? 0) + $value;
            }

            $delivery = isset($service[$order->entrega]) ? $order->entrega : 'domicilio';
            $service[$delivery]['amount'] += (float) $order->envio;
            $service[$delivery]['orders']++;
        }

        $totalAmount = array_sum(array_column($brands, 'amount'));
        $brands = collect($brands)->map(fn (array $brand) => [
            'key' => $brand['key'],
            'label' => $brand['label'],
            'amount' => round($brand['amount'], 2),
            'units' => $brand['units'],
            'orders' => count($brand['orders']),
            'buyers' => count($brand['buyers']),
            'average' => count($brand['orders']) ? round($brand['amount'] / count($brand['orders']), 2) : 0.0,
            'share' => $totalAmount > 0 ? round($brand['amount'] / $totalAmount * 100, 1) : 0.0,
        ])->values()->all();
        $serviceTotal = array_sum(array_column($service, 'amount'));

        return [
            'brands' => $brands,
            'total' => [
                'amount' => round($totalAmount, 2),
                'units' => array_sum(array_column($brands, 'units')),
                'orders' => $orders->count(),
                'buyers' => count($buyers),
                'average' => $orders->count() ? round($totalAmount / $orders->count(), 2) : 0.0,
                'revenue' => round($totalAmount + $serviceTotal, 2),
            ],
            'service' => [
                'amount' => round($serviceTotal, 2),
                'rows' => collect($service)->map(fn (array $row, string $key) => $row + ['key' => $key, 'amount_rounded' => round($row['amount'], 2)])->values()->all(),
            ],
            'products' => collect($products)->map(fn (array $row) => [
                'brand' => $row['brand'], 'name' => $row['name'], 'units' => $row['units'], 'amount' => round($row['amount'], 2), 'orders' => count($row['orders']),
            ])->sortByDesc('amount')->values(),
            'orders' => $orders->count(),
            'days' => collect($days)->sortKeys()->map(fn (array $byBrand, string $day) => ['day' => $day] + collect(self::BRANDS)->map(fn ($label, $key) => round($byBrand[$key] ?? 0, 2))->all())->values(),
        ];
    }
}
