<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LibroReclamacion;
use App\Models\Admin\Producto;
use App\Support\BrandSales;
use App\Support\SalesDashboard;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → Dashboard «Resumen de ventas» (App\Support\SalesDashboard), con rango de fechas, marca y canal de venta. */
class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        [$period, $from, $to] = BrandSalesController::rangeFor($request, '30d');
        $brand = array_key_exists((string) $request->query('marca'), BrandSales::BRANDS) ? (string) $request->query('marca') : null;
        $channel = array_key_exists((string) $request->query('canal'), BrandSales::CHANNELS) ? (string) $request->query('canal') : null;

        return view('admin.dashboard', SalesDashboard::build($from, $to, $brand, $channel) + [
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'brand' => $brand,
            'channel' => $channel,
            'alerts' => $this->alerts(),
        ]);
    }

    /** Lo que tiene plazo legal o bloquea ventas, como aviso arriba del resumen (solo si hay algo). */
    private function alerts(): array
    {
        $alerts = [];
        $reclamos = LibroReclamacion::query()->whereNull('responded_at')->count();
        if ($reclamos > 0) {
            $alerts[] = ['text' => $reclamos.' '.($reclamos === 1 ? 'reclamo pendiente' : 'reclamos pendientes').' de respuesta (plazo legal: 15 días hábiles)', 'cta' => 'Responder', 'url' => route('admin.reclamos.index')];
        }
        $priceZero = Producto::query()->where('price', 0)->count();
        if ($priceZero > 0) {
            $alerts[] = ['text' => $priceZero.' '.($priceZero === 1 ? 'producto' : 'productos').' con precio S/ 0.00', 'cta' => 'Revisar', 'url' => route('admin.productos.index', ['estado' => 'precio_cero'])];
        }
        $noBrand = Producto::query()->where(fn ($query) => $query->whereNull('marca')->orWhere('marca', ''))->count();
        if ($noBrand > 0) {
            $alerts[] = ['text' => $noBrand.' '.($noBrand === 1 ? 'producto' : 'productos').' sin marca asignada', 'cta' => 'Asignar', 'url' => route('admin.productos.index', ['estado' => 'sin_marca'])];
        }

        return $alerts;
    }
}
