<?php

namespace App\Http\Middleware;

use App\Support\CampaignRemate;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * El enlace de campaña (/c/{slug}) y la tienda online son dos recorridos distintos: la campaña no lleva a la tienda
 * y al revés. Si una sesión con campaña abierta entra a una página de la tienda (portada, marcas, búsqueda, fichas…),
 * la campaña se cierra: vuelve el carrito de la tienda y desaparece la barra de campaña.
 * El carrito, el checkout y las rutas de la campaña no se tocan.
 */
class LeaveCampaignOnStorefront
{
    private const STOREFRONT = [
        'web.home', 'web.brands.show', 'web.products.search', 'web.products.show', 'web.combos.index', 'web.combos.show',
        'web.girls.products', 'web.outfit', 'web.bravos.outfit', 'web.explore', 'web.nosotros', 'web.contact',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('GET') && $request->session()->has(CampaignRemate::SESSION) && $request->routeIs(self::STOREFRONT)) {
            CampaignRemate::exit();
        }

        return $next($request);
    }
}
