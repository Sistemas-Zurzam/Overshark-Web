<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\OrderPaidMail;
use App\Models\Admin\Order;
use App\Models\Admin\OrderTask;
use App\Models\Admin\Producto;
use App\Models\Admin\StatusOrder;
use App\Models\Brand;
use App\Services\Orders\OrderFulfillment;
use App\Services\Orders\OrderPayments;
use App\Services\Orders\OrderStatus;
use App\Support\Checkout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Pedidos de la tienda web (creados en el checkout, App\Support\Checkout). El pago con tarjeta lo confirman Izipay o
 * Mercado Pago (App\Services\Orders\OrderPayments); el de Yape/Plin o transferencia lo confirma el equipo aquí
 * («Confirmar pago», queda quién y cuándo). La venta viaja a Livex y de ahí al ERP: aquí el equipo prepara, envía,
 * entrega o anula.
 */
class OrderController extends Controller
{
    /** Estados que el equipo puede poner a mano. Los de pago los pone el sistema, nunca el panel. */
    public const STATUSES = OrderStatus::MANUAL;

    /** Agrupa los estados internos del checkout en las columnas de estado que ve el equipo. */
    private const STATUS_GROUPS = [
        // Sin pagar todavía: desde el pedido se les puede enviar el recordatorio de pago.
        'pendiente' => ['statuses' => [Checkout::STATUS_PENDING, Checkout::STATUS_AWAITING_QR], 'label' => 'Pendiente de pago', 'tone' => 'warning'],
        // Yape/Plin o transferencia: la clienta avisó «Ya pagué»; el equipo revisa la cuenta y confirma.
        'verificar' => ['statuses' => [Checkout::STATUS_VERIFYING], 'label' => 'Verificar pago', 'tone' => 'warning'],
        'preparacion' => ['statuses' => Checkout::PREPARATION_STATUSES, 'label' => 'En preparación', 'tone' => 'info'],
        'enviado' => ['statuses' => ['Enviado'], 'label' => 'Enviado', 'tone' => 'info'],
        'entregado' => ['statuses' => ['Entregado'], 'label' => 'Entregado', 'tone' => 'success'],
        'anulado' => ['statuses' => [Checkout::STATUS_CANCELLED], 'label' => 'Anulado', 'tone' => 'neutral'],
    ];

    /** Grupos con pestaña propia en el listado. */
    private static function tabGroups(): array
    {
        return array_filter(self::STATUS_GROUPS, fn (array $group) => $group['tab'] ?? true);
    }

    public function index(Request $request): View
    {
        $filters = $this->filtersFrom($request);
        $tab = array_key_exists((string) $request->query('tab'), self::tabGroups()) ? $request->query('tab') : '';

        $afterFilters = $this->filteredOrders($filters);

        $counts = ['all' => $afterFilters->count()];
        foreach (self::STATUS_GROUPS as $key => $group) {
            $counts[$key] = $afterFilters->where('status_group', $key)->count();
        }

        $filtered = $tab !== '' ? $afterFilters->where('status_group', $tab)->values() : $afterFilters;

        $perPage = 20;
        $page = LengthAwarePaginator::resolveCurrentPage('page');
        $orders = new LengthAwarePaginator(
            $filtered->forPage($page, $perPage)->values(),
            $filtered->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'pageName' => 'page', 'query' => $request->except('page')],
        );

        return view('admin.pedidos.index', [
            // Alertas de fraude sin revisar: se listan arriba aunque el pedido no esté en la página o pestaña actual.
            'fraudAlerts' => Order::query()->withOpenFraudAlert()->latest('fraud_alert_at')->get(),
            'orders' => $orders,
            'filters' => $filters,
            'tab' => $tab,
            'counts' => $counts,
            'statusGroups' => self::STATUS_GROUPS,
            'metodosPago' => $this->metodosPagoDisponibles(),
            'marcaOptions' => $this->marcaOptions(),
            // Enlaces de campaña para el filtro «Campaña» y la etiqueta de cada pedido.
            'campaignLinks' => \App\Models\CampaignLink::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /**
     * Excel de los pedidos con los mismos filtros y pestaña del listado: encabezado fijo, filtro en cada columna,
     * montos como números (para sumar) y fechas como fechas (para ordenar y filtrar por día).
     */
    public function exportCsv(Request $request): Response
    {
        $filters = $this->filtersFrom($request);
        $tab = array_key_exists((string) $request->query('tab'), self::tabGroups()) ? $request->query('tab') : '';

        $orders = $this->filteredOrders($filters);
        if ($tab !== '') {
            $orders = $orders->where('status_group', $tab)->values();
        }
        $orders->load('distrito');
        $campaigns = \App\Models\CampaignLink::query()->pluck('name', 'id');
        $title = fn (?string $text) => \App\Support\ProductName::title((string) $text);

        $columns = [
            ['title' => 'Pedido', 'width' => 13], ['title' => 'Código web', 'width' => 12], ['title' => 'Fecha', 'width' => 17, 'type' => 'datetime'],
            ['title' => 'Estado', 'width' => 17], ['title' => 'Estado interno', 'width' => 22], ['title' => 'Origen', 'width' => 24], ['title' => 'Marca', 'width' => 13],
            ['title' => 'Cliente', 'width' => 28], ['title' => 'DNI / CE', 'width' => 12], ['title' => 'Celular', 'width' => 13], ['title' => 'Correo', 'width' => 30],
            ['title' => 'Entrega', 'width' => 13], ['title' => 'Distrito', 'width' => 18], ['title' => 'Dirección o agencia', 'width' => 34],
            ['title' => 'Prendas', 'width' => 60], ['title' => 'N° prendas', 'width' => 10, 'type' => 'int'],
            ['title' => 'Medio de pago', 'width' => 30], ['title' => 'Subtotal', 'width' => 11, 'type' => 'money'], ['title' => 'Envío', 'width' => 9, 'type' => 'money'],
            ['title' => 'Total', 'width' => 11, 'type' => 'money'], ['title' => 'Pagado en línea', 'width' => 14, 'type' => 'money'], ['title' => 'Saldo por cobrar', 'width' => 14, 'type' => 'money'],
            ['title' => 'Comprobante', 'width' => 12], ['title' => 'Recordatorio de pago', 'width' => 40], ['title' => 'Prueba o interno', 'width' => 10],
        ];

        $rows = $orders->map(function (Order $order) use ($campaigns, $title) {
            $lines = collect($order->productos_json ?? []);
            $garments = $lines->map(fn (array $line) => ($line['tipo'] ?? '') === 'combo'
                ? ($line['producto'] ?? 'Combo').' ('.collect($line['selecciones'] ?? [])->map(fn (array $item) => $title($item['producto'] ?? '').' '.$title($item['color'] ?? '').' '.($item['talla'] ?? ''))->implode(', ').')'
                : (max(1, (int) ($line['cantidad'] ?? 1)).' × '.$title($line['producto'] ?? '').' '.$title($line['color'] ?? '').' '.($line['talla'] ?? '')));
            $units = $lines->sum(fn (array $line) => max(1, (int) ($line['cantidad'] ?? 1)) * (($line['tipo'] ?? '') === 'combo' ? max(1, count($line['selecciones'] ?? [])) : 1));
            $total = (float) $order->precio_total;
            $paid = (float) $order->pago_monto;

            return [
                $order->displayNumber(),
                (string) $order->number_zazu,
                $order->created_at?->timezone('America/Lima'),
                self::STATUS_GROUPS[$order->status_group]['label'] ?? $order->statusOrder?->name,
                $order->statusOrder?->name,
                $order->campaign_link_id ? 'Campaña: '.($campaigns[$order->campaign_link_id] ?? 'eliminada') : 'Venta normal',
                $order->marca_computed,
                $order->cliente_name,
                $order->cliente_doc_identidad,
                $order->cliente_cel,
                $order->email,
                match ($order->entrega) { 'domicilio' => 'Delivery', 'agencia' => 'Agencia Shalom', \App\Support\Shipping::PICKUP => 'Recojo en almacén', default => ucfirst((string) $order->entrega) },
                $order->distrito?->name,
                $order->entrega === 'agencia' ? $order->agencia : $order->direccion,
                $garments->implode(' · '),
                $units,
                $order->metodo_pago_nombre,
                (float) $order->subtotal,
                (float) $order->envio,
                $total,
                $paid,
                $order->isCashOnDelivery() ? max(0, round($total - $paid, 2)) : 0,
                ucfirst((string) $order->tipo_comprobante),
                $order->recordatorio_resultado,
                $order->is_test ? 'Sí' : 'No',
            ];
        });

        $name = 'pedidos-'.now('America/Lima')->format('Y-m-d-His').'.xlsx';

        return response(\App\Support\XlsxWriter::make('Pedidos', $columns, $rows), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function show(Order $order): View
    {
        return view('admin.pedidos.show', [
            'order' => $order->load(['statusOrder', 'distrito.provincia.departamento', 'tasks']),
            'statuses' => self::STATUSES,
        ]);
    }

    public function updateStatus(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:'.implode(',', self::STATUSES)]]);

        // Mismo cambio que la API de integraciones: avisa por webhook a los sistemas suscritos.
        OrderStatus::change($order, $validated['status']);

        return back()->with('status', "Pedido {$order->number_zazu}: {$validated['status']}.");
    }

    /** Yape/Plin o transferencia: el equipo vio el pago en la cuenta y lo confirma (queda su nombre y la hora). */
    public function confirmPayment(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['reference' => ['nullable', 'string', 'max:80']]);
        $by = (string) ($request->user()?->name ?: $request->user()?->email ?: 'Admin');

        if (! OrderPayments::confirmManually($order, $by, $validated['reference'] ?? null)) {
            return back()->withErrors(['payment' => 'Este pedido no tiene un pago por confirmar a mano.']);
        }

        return back()->with('status', "Pago del pedido {$order->displayNumber()} confirmado. La venta va al CRM.");
    }

    /** El pago avisado no llegó: se anula el pedido. */
    public function rejectPayment(Request $request, Order $order): RedirectResponse
    {
        $by = (string) ($request->user()?->name ?: $request->user()?->email ?: 'Admin');

        if (! OrderPayments::rejectManually($order, $by)) {
            return back()->withErrors(['payment' => 'Este pedido no tiene un pago por verificar.']);
        }

        return back()->with('status', "Pedido {$order->displayNumber()} anulado: el pago no llegó.");
    }

    /** El equipo revisó la alerta de fraude de Mercado Pago (canceló, devolvió o confirmó que el pago es legítimo). */
    public function reviewFraudAlert(Order $order): RedirectResponse
    {
        abort_unless($order->fraud_alert_at !== null, 404);

        $order->update(['fraud_alert_reviewed_at' => now()]);

        return back()->with('status', "Alerta de fraude del pedido {$order->displayNumber()} marcada como revisada.");
    }

    /** Marca (o desmarca) un pedido como prueba o interno: no cuenta en los reportes, pero sigue en la lista. */
    public function markTest(Request $request, Order $order): RedirectResponse
    {
        $test = $request->boolean('is_test');
        $order->update([
            'is_test' => $test,
            'test_note' => $test ? mb_substr(trim((string) $request->input('note')), 0, 160) ?: null : null,
            'test_marked_at' => $test ? now() : null,
        ]);

        return back()->with('status', $test
            ? "Pedido {$order->displayNumber()} marcado como prueba o interno: ya no cuenta en los reportes."
            : "Pedido {$order->displayNumber()} vuelve a contar en los reportes.");
    }

    /**
     * Punto de entrega del delivery puesto por el equipo (la clienta no lo marcó o lo marcó mal): acepta «-12.07, -77.04»
     * o un enlace de Google Maps. Se guarda para el próximo envío al CRM («Reintentar»).
     */
    public function updatePoint(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->entrega === 'domicilio', 404);

        $point = self::pointFrom((string) $request->input('point'));
        if (! $point) {
            return back()->withInput()->withErrors(['point' => 'Pega las coordenadas (ej. -12.0712, -77.0431) o el enlace de Google Maps del punto.']);
        }
        [$lat, $lng] = $point;
        $order->update(['delivery_lat' => $lat, 'delivery_lng' => $lng]);

        $outside = ! \App\Support\DeliveryCoverage::contains($lat, $lng);

        return back()->with('status', "Punto del pedido {$order->displayNumber()} guardado ({$lat}, {$lng})."
            .($outside ? ' Ojo: está fuera de la cobertura de delivery.' : '')
            .' Si la venta al CRM falló, usa «Reintentar».');
    }

    /** [latitud, longitud] de «-12.07, -77.04» o de un enlace de Google Maps (@-12.07,-77.04 · q=… · !3d…!4d…), o null. */
    public static function pointFrom(string $text): ?array
    {
        $number = '(-?\d{1,3}(?:\.\d+)?)';
        $patterns = ["/!3d{$number}!4d{$number}/", "/@{$number},\s*{$number}/", "/[?&](?:q|query|ll|destination)=(?:loc:)?{$number}(?:,|%2C)\s*{$number}/i", "/^\s*{$number}\s*[,; ]\s*{$number}\s*$/"];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, trim($text), $match)) {
                [$lat, $lng] = [round((float) $match[1], 7), round((float) $match[2], 7)];
                // Solo puntos en Perú (evita latitud y longitud al revés).
                if ($lat >= -18.5 && $lat <= 0 && $lng >= -81.5 && $lng <= -68.5) {
                    return [$lat, $lng];
                }

                return null;
            }
        }

        return null;
    }

    /** Vista previa del correo de confirmación tal como le llega a la clienta (no envía nada). */
    public function emailPreview(Order $order): Response
    {
        return response((new OrderPaidMail($order->load('statusOrder')))->render());
    }

    public function resendEmail(Order $order): RedirectResponse
    {
        abort_unless($order->tasks()->where('task', 'correo')->exists(), 404);

        OrderFulfillment::resend($order, 'correo');

        return back()->with('status', "Reenviando el correo de confirmación del pedido {$order->displayNumber()}.");
    }

    public function retryTask(Order $order, OrderTask $task): RedirectResponse
    {
        abort_unless($task->order_id === $order->id, 404);

        OrderFulfillment::retry($task);

        return back()->with('status', 'Reintentando: '.(OrderFulfillment::LABELS[$task->task] ?? $task->task).'.');
    }

    private function filtersFrom(Request $request): array
    {
        return [
            'search' => trim((string) $request->query('search', '')),
            'pago' => trim((string) $request->query('pago', '')),
            'marca' => trim((string) $request->query('marca', '')),
            'periodo' => in_array($request->query('periodo'), ['hoy', 'ayer', '7', '30', 'mes'], true) ? $request->query('periodo') : '',
            // Rango de fechas (días de Lima), para el listado y el Excel.
            'desde' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('desde')) ? (string) $request->query('desde') : '',
            'hasta' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('hasta')) ? (string) $request->query('hasta') : '',
            // Origen: '' todos, 'si' cualquier enlace de campaña, 'no' sin campaña, o el id de un enlace.
            'campana' => preg_match('/^(si|no|\d+)$/', (string) $request->query('campana', '')) ? (string) $request->query('campana') : '',
        ];
    }

    /** Pedidos filtrados por búsqueda/pago/período (SQL) + marca (calculada), con estado de grupo ya resuelto. */
    private function filteredOrders(array $filters): Collection
    {
        $periodStart = match ($filters['periodo']) {
            'hoy' => now('America/Lima')->startOfDay()->utc(),
            'ayer' => now('America/Lima')->subDay()->startOfDay()->utc(),
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            'mes' => now('America/Lima')->startOfMonth()->utc(),
            default => null,
        };

        $orders = Order::query()
            ->with('statusOrder')
            ->when($filters['search'] !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('number_zazu', 'like', "%{$filters['search']}%")
                ->orWhere('nota_venta', 'like', "%{$filters['search']}%")
                ->orWhere('cliente_name', 'like', "%{$filters['search']}%")
                ->orWhere('email', 'like', "%{$filters['search']}%")
                ->orWhere('cliente_cel', 'like', "%{$filters['search']}%")
                ->orWhere('cliente_doc_identidad', 'like', "%{$filters['search']}%")))
            ->when($filters['pago'] !== '', fn ($query) => $query->where('metodo_pago_nombre', $filters['pago']))
            ->when($periodStart !== null, fn ($query) => $query->where('created_at', '>=', $periodStart))
            ->when($filters['periodo'] === 'ayer', fn ($query) => $query->where('created_at', '<', now('America/Lima')->startOfDay()->utc()))
            ->when($filters['desde'] !== '', fn ($query) => $query->where('created_at', '>=', \Illuminate\Support\Carbon::parse($filters['desde'], 'America/Lima')->startOfDay()->utc()))
            ->when($filters['hasta'] !== '', fn ($query) => $query->where('created_at', '<=', \Illuminate\Support\Carbon::parse($filters['hasta'], 'America/Lima')->endOfDay()->utc()))
            ->when($filters['campana'] === 'si', fn ($query) => $query->whereNotNull('campaign_link_id'))
            ->when($filters['campana'] === 'no', fn ($query) => $query->whereNull('campaign_link_id'))
            ->when(ctype_digit($filters['campana']), fn ($query) => $query->where('campaign_link_id', (int) $filters['campana']))
            ->latest()
            ->get();

        $this->attachComputedFields($orders);

        return $filters['marca'] !== '' ? $orders->where('marca_computed', $filters['marca'])->values() : $orders;
    }

    /** Resuelve, en lote, la marca de cada pedido (según los productos de la venta) y su grupo de estado. */
    private function attachComputedFields(Collection $orders): void
    {
        $variantIds = collect();
        foreach ($orders as $order) {
            foreach ((array) $order->productos_json as $line) {
                $variantIds->push($line['variant_id'] ?? null);
                foreach ((array) ($line['selecciones'] ?? []) as $seleccion) {
                    $variantIds->push($seleccion['variant_id'] ?? null);
                }
            }
        }
        $marcaById = Producto::query()->whereIn('id', $variantIds->filter()->unique()->values())->pluck('marca', 'id');

        foreach ($orders as $order) {
            $marcas = collect();
            foreach ((array) $order->productos_json as $line) {
                $marcas->push(trim((string) ($marcaById[$line['variant_id'] ?? null] ?? '')));
                foreach ((array) ($line['selecciones'] ?? []) as $seleccion) {
                    $marcas->push(trim((string) ($marcaById[$seleccion['variant_id'] ?? null] ?? '')));
                }
            }
            $distinct = $marcas->filter()->unique()->values();

            $order->marca_computed = match (true) {
                $distinct->count() === 1 => $distinct->first(),
                $distinct->count() > 1 => 'Multimarca',
                default => 'Overshark',
            };
            $order->status_group = $this->statusGroupFor($order->statusOrder?->name);
        }
    }

    private function statusGroupFor(?string $statusName): ?string
    {
        foreach (self::STATUS_GROUPS as $key => $group) {
            if (in_array($statusName, $group['statuses'], true)) {
                return $key;
            }
        }

        return null;
    }

    private function metodosPagoDisponibles(): Collection
    {
        return Order::query()
            ->whereNotNull('metodo_pago_nombre')
            ->where('metodo_pago_nombre', '<>', '')
            ->distinct()
            ->orderBy('metodo_pago_nombre')
            ->pluck('metodo_pago_nombre');
    }

    private function marcaOptions(): Collection
    {
        return collect(['Overshark'])
            ->merge(Brand::query()->active()->orderBy('sort_order')->pluck('name'))
            ->push('Multimarca')
            ->unique()
            ->values();
    }
}
