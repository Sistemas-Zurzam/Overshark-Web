<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageContent;
use App\Support\BrandSales;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin → Ventas → Ventas por marca (App\Support\BrandSales): resumen por marca, prendas, envío y exportación. */
class BrandSalesController extends Controller
{
    public const PERIODS = [
        'hoy' => 'Hoy',
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        'mes' => 'Este mes',
        'mes_anterior' => 'Mes anterior',
        'anio' => 'Este año',
        'rango' => 'Elegir fechas',
    ];

    public function index(Request $request): View
    {
        [$period, $from, $to] = $this->range($request);
        $scope = isset(BrandSales::SCOPES[$request->query('ventas')]) ? (string) $request->query('ventas') : 'confirmadas';

        return view('admin.ventas-marcas.index', [
            'report' => BrandSales::report($from, $to, $scope),
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'scope' => $scope,
            'companies' => BrandSales::companies(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [, $from, $to] = $this->range($request);
        $scope = isset(BrandSales::SCOPES[$request->query('ventas')]) ? (string) $request->query('ventas') : 'confirmadas';
        $report = BrandSales::report($from, $to, $scope);
        $name = 'ventas-por-marca-'.$from->toDateString().'-al-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($report, $from, $to, $scope) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 para Excel
            fputcsv($out, ['Ventas por marca', $from->format('d/m/Y').' al '.$to->format('d/m/Y'), BrandSales::SCOPES[$scope]['label']], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Marca', 'Ventas (S/)', 'Participación (%)', 'Unidades', 'Pedidos', 'Ticket promedio (S/)'], ';');
            foreach ($report['brands'] as $brand) {
                fputcsv($out, [$brand['label'], number_format($brand['amount'], 2, '.', ''), $brand['share'], $brand['units'], $brand['orders'], number_format($brand['average'], 2, '.', '')], ';');
            }
            fputcsv($out, ['Total prendas', number_format($report['total']['amount'], 2, '.', ''), 100, $report['total']['units'], $report['total']['orders'], number_format($report['total']['average'], 2, '.', '')], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Servicio de envío', 'Monto (S/)', 'Pedidos'], ';');
            foreach ($report['service']['rows'] as $row) {
                fputcsv($out, [$row['label'], number_format($row['amount'], 2, '.', ''), $row['orders']], ';');
            }
            fputcsv($out, ['Total envío', number_format($report['service']['amount'], 2, '.', ''), ''], ';');
            fputcsv($out, ['Ingresos totales (prendas + envío)', number_format($report['total']['revenue'], 2, '.', ''), ''], ';');
            fputcsv($out, [], ';');
            fputcsv($out, ['Marca', 'Prenda', 'Unidades', 'Ventas (S/)', 'Pedidos'], ';');
            foreach ($report['products'] as $row) {
                fputcsv($out, [BrandSales::BRANDS[$row['brand']], $row['name'], $row['units'], number_format($row['amount'], 2, '.', ''), $row['orders']], ';');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Qué empresa de Zazu va a qué marca. */
    public function updateCompanies(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'companies' => ['required', 'array'],
            'companies.*' => ['required', Rule::in(array_keys(BrandSales::COMPANY_TARGETS))],
        ]);

        PageContent::query()->updateOrCreate(['slug' => BrandSales::SETTINGS_SLUG], ['content' => ['companies' => $validated['companies']]]);

        return back()->with('status', 'Se guardó a qué marca va cada empresa de Zazu.');
    }

    /** @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable} */
    private function range(Request $request): array
    {
        return self::rangeFor($request, 'mes');
    }

    /**
     * Periodo elegido (?periodo=, y desde/hasta con «rango») en días de Lima. También lo usa el Dashboard.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}
     */
    public static function rangeFor(Request $request, string $default): array
    {
        // Los días del reporte son los de Lima; BrandSales los pasa a UTC para consultar.
        $now = CarbonImmutable::now('America/Lima');
        $period = array_key_exists((string) $request->query('periodo'), self::PERIODS) ? (string) $request->query('periodo') : $default;

        [$from, $to] = match ($period) {
            'hoy' => [$now->startOfDay(), $now->endOfDay()],
            '7d' => [$now->subDays(6)->startOfDay(), $now->endOfDay()],
            '30d' => [$now->subDays(29)->startOfDay(), $now->endOfDay()],
            'mes_anterior' => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            'anio' => [$now->startOfYear(), $now->endOfDay()],
            'rango' => [self::date($request->query('desde'), $now->startOfMonth())->startOfDay(), self::date($request->query('hasta'), $now)->endOfDay()],
            default => [$now->startOfMonth(), $now->endOfDay()],
        };

        return [$period, $from->min($to), $to->max($from)];
    }

    private static function date(mixed $value, CarbonImmutable $fallback): CarbonImmutable
    {
        try {
            return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::parse($value, 'America/Lima') : $fallback;
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
