<?php

namespace App\Support;

use App\Models\Admin\Producto;
use Illuminate\Support\Collection;

/**
 * Portada de cada marca (prototipo «overshark-web-completa», 02/12/2026): carrusel de temporada, franja de beneficios,
 * perchero, categorías, «Arma tu combo», bloque de outfit, prendas destacadas, «Compra con confianza» y otras tiendas
 * de la familia. Vista: web/partials/brand-home.blade.php.
 *
 * Textos, fotos y qué prenda o combo va en cada lugar se editan en Admin → Tienda online → Portadas (App\Support\
 * StorePages, «portada-os|girls|bravos»). Precios, stock, descuentos y enlaces salen de la tienda: cada prenda se busca
 * por su nombre en Zazu y cada combo por su id. Un combo que la tienda no tiene a la venta no se muestra.
 */
class BrandHome
{
    /** @return array<string, mixed> */
    public static function for(string $brand): array
    {
        $key = self::key($brand);
        $c = StorePages::content('portada-'.$key);
        $comboBrand = StorePages::COMBO_BRANDS[$key];
        $names = collect($c['perchero']['prendas'])->pluck('producto')
            ->merge(collect($c['destacadas']['items'])->pluck('producto'))
            ->filter()->unique()->values();
        $products = self::products($names->all());
        $tag = fn ($product) => $product->promo ? ($product->promo['label'] ?: '-'.$product->promo['percent'].'%') : null;

        $rack = collect($c['perchero']['prendas'])->map(function (array $item, int $position) use ($products, $tag, $key) {
            $product = $products->get($item['producto'] ?? '');
            $soldOut = ! $product || (int) $product->total_stock <= 0;
            $currentPrice = ! $soldOut ? (float) ($product->promo['price'] ?? $product->min_price) : null;
            $demoRegularPrices = [
                'os' => [34, 45, 45, 50, 50, 50, 50, 45, 50, 50],
                'girls' => [34, 34, 34, 34, 34, 34, 34, 34, 34, 34],
                'bravos' => [80, 80, 70, 90],
            ];
            $regularPrice = ! $soldOut ? ($product->promo['regular'] ?? ($demoRegularPrices[$key][$position] ?? null)) : null;

            return [
                'name' => $item['nombre'] ?? '',
                'side' => StorePages::url($item['foto_lateral'] ?? null),
                'front' => StorePages::url($item['foto_colgada'] ?? null),
                'product_id' => $soldOut ? null : $product->id,
                'tag' => $soldOut ? 'Sin stock' : ($tag($product) ?? self::money((float) $product->min_price)),
                'regular_price' => $regularPrice !== null && $regularPrice > $currentPrice ? self::money((float) $regularPrice) : null,
                'regular_price_example' => ! $soldOut && ! $product->promo,
                'current_price' => $currentPrice !== null ? self::money($currentPrice) : null,
                'sold_out' => $soldOut,
                // Ficha del perchero (resources/js/brand-home.js): color de la foto, tela, corte y texto.
                'color' => mb_strtoupper(trim((string) ($item['color'] ?? ''))),
                'fabric' => $item['tela'] ?? '',
                'fit' => $item['corte'] ?? '',
                'text' => $item['texto'] ?? '',
            ];
        })->filter(fn (array $item) => $item['side'] && $item['front'])->values();

        $combos = collect($c['combos']['items'])->map(function (array $item) use ($key) {
            $card = StorePages::combo($key, $item['combo'] ?? null);

            return $card ? [
                'title' => $item['titulo'] ?? $card['title'],
                'price' => (float) $card['price'],
                'url' => $card['url'],
                'alt' => $item['alt'] ?? '',
                'image' => StorePages::url($item['foto'] ?? null),
            ] : null;
        })->filter()->values();

        $featured = collect($c['destacadas']['items'])->map(function (array $item) use ($products, $tag) {
            $product = $products->get($item['producto'] ?? '');

            return $product ? [
                'sku' => (string) $item['producto'],
                'name' => $item['nombre'] ?: ProductName::title($product->name),
                'colors' => $item['colores'] ?? '',
                'url' => route('web.products.show', $product->urlKey()),
                'price' => (float) $product->min_price,
                'sale' => $product->promo ? (float) $product->promo['price'] : null,
                'tag' => $tag($product),
                'photos' => array_values(array_filter([StorePages::url($item['foto'] ?? null), StorePages::url($item['foto_2'] ?? null)])),
            ] : null;
        })->filter(fn ($item) => $item && $item['photos'])->values();

        // Bloque de outfit: los looks de Arma tu outfit de esta marca.
        $looks = $c['outfit']['activo'] ? OutfitLooks::for(['os' => 'hombre', 'girls' => 'girls', 'bravos' => 'bravos'][$key])
            ->map(fn (array $look) => [
                'image' => $look['image'],
                'image_sm' => $look['image_sm'],
                'pins' => collect($look['items'])->map(fn (array $item) => $item['name'].' · '.self::money($item['price']))->all(),
                'total' => collect($look['items'])->sum('price'),
            ]) : collect();
        $combosCount = ComboCatalog::forStore(mb_strtoupper($comboBrand))->count();

        return [
            'key' => $key,
            'name' => ['os' => 'Overshark', 'girls' => 'Overshark Girls', 'bravos' => 'Bravos Urban'][$key],
            'benefits' => array_values(array_filter([$c['beneficios']['texto_1'] ?? '', $c['beneficios']['texto_2'] ?? ''])),
            'rackOn' => (bool) $c['perchero']['activo'] && $rack->isNotEmpty(),
            'rack' => $rack,
            'rackEyebrow' => $c['perchero']['etiqueta'] ?? '',
            'categoriesTitle' => $c['categorias']['titulo'] ?? '',
            'categories' => collect($c['categorias']['items'])->map(fn (array $item) => [
                'title' => $item['titulo'] ?? '', 'text' => $item['texto'] ?? '', 'button' => $item['boton'] ?? '',
                'image' => StorePages::url($item['foto'] ?? null), 'url' => StorePages::link($item['enlace'] ?? ''),
            ])->filter(fn (array $item) => $item['image'])->values(),
            'combosTitle' => $c['combos']['titulo'] ?? '',
            'combosLink' => str_replace('{n}', (string) $combosCount, (string) ($c['combos']['enlace'] ?? '')),
            'combosButton' => $c['combos']['boton'] ?? '',
            'combos' => $combos,
            'combosUrl' => route('web.combos.index', ['marca' => $comboBrand]),
            'outfit' => $c['outfit'],
            'looks' => $looks,
            'outfitUrl' => $key === 'bravos' ? route('web.bravos.outfit') : route('web.outfit'),
            'featuredTitle' => $c['destacadas']['titulo'] ?? '',
            'featuredLink' => $c['destacadas']['enlace'] ?? '',
            'featured' => $featured,
            'featuredTag' => filled($c['destacadas']['sello'] ?? null) ? $c['destacadas']['sello'] : null,
            'catalogUrl' => self::shopUrl($key),
            'trustTitle' => $c['confianza']['titulo'] ?? '',
            'trust' => collect($c['confianza']['items'])->map(fn (array $item) => [
                'icon' => $item['icono'] ?? 'truck', 'title' => $item['titulo'] ?? '', 'text' => SiteContent::t((string) ($item['texto'] ?? '')),
                'cta' => $item['boton'] ?? '', 'url' => StorePages::link($item['enlace'] ?? ''),
            ])->values(),
            'familyEyebrow' => $c['familia']['etiqueta'] ?? '',
            'familyTitle' => $c['familia']['titulo'] ?? '',
            'familyText' => $c['familia']['texto'] ?? '',
            'family' => self::family($key, $c['familia']['items']),
        ];
    }

    public static function key(string $brand): string
    {
        return match (mb_strtoupper(trim($brand))) {
            'GIRLS', 'OVERSHARK GIRLS' => 'girls',
            'BRAVOS' => 'bravos',
            default => 'os',
        };
    }

    /** Prendas agrupadas por nombre (con su stock total, precio mínimo y promoción vigente), por nombre de Zazu. */
    private static function products(array $names): Collection
    {
        if ($names === []) {
            return collect();
        }

        return ProductCards::make(
            Producto::query()
                ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
                ->whereIn('name', $names)->inStore()->where('price', '>', 0)->where('stock', '>', 0)
                ->whereNotNull('color')->whereNotNull('talla')
                ->groupBy('zazu_company_id', 'name')
                ->get(),
            asset('images/default-hero-banner.png'),
        )->sortByDesc('total_stock')->unique('name')->keyBy('name');
    }

    /** Como en el diseño: «S/ 17.00». */
    public static function money(float $amount): string
    {
        return 'S/ '.number_format($amount, 2);
    }

    private static function shopUrl(string $key): string
    {
        return match ($key) {
            'girls' => route('web.products.search', ['linea' => 'mujer']),
            'bravos' => route('web.products.search', ['marca' => 'BRAVOS']),
            default => route('web.products.search', ['linea' => 'hombre']),
        };
    }

    /** Otras tiendas de la familia (sin la marca actual), con el enlace a su portada. */
    private static function family(string $key, array $items): array
    {
        $bravos = \App\Models\Brand::query()->active()->where('slug', 'bravos')->first();
        $urls = [
            'os' => route('web.home', ['linea' => 'hombre']),
            'girls' => route('web.home', ['linea' => 'mujer']),
            'bravos' => $bravos ? route('web.brands.show', $bravos) : self::shopUrl('bravos'),
        ];

        return collect($items)->filter(fn (array $item) => ($item['marca'] ?? '') !== $key && isset($urls[$item['marca'] ?? '']))
            ->map(fn (array $item) => [
                'id' => $item['marca'], 'category' => $item['categoria'] ?? '', 'text' => $item['texto'] ?? '',
                'name' => StorePages::BRAND_NAMES[$item['marca']],
                'photo' => StorePages::url($item['foto'] ?? null), 'logo' => StorePages::url($item['logo'] ?? null), 'url' => $urls[$item['marca']],
            ])->values()->all();
    }
}
