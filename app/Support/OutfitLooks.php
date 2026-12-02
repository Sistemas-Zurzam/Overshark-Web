<?php

namespace App\Support;

use App\Models\Admin\Producto;
use Illuminate\Support\Collection;

/**
 * «Arma tu outfit» del prototipo «overshark-web-completa» (02/12/2026): looks de cuerpo entero con prendas que se
 * compran sueltas, a su precio (con la promoción vigente, si hay). Los looks (foto, nombre y prendas) se editan en
 * Admin → Tienda online → Arma tu outfit (App\Support\StorePages, «outfit-hombre|girls|bravos»).
 * Vista: web/outfit-proto.blade.php · JS: resources/js/outfit-proto.js.
 *
 * Cada prenda se busca por su nombre en Zazu; colores, tallas y stock son los de la tienda. El color del look se
 * elige solo si la tienda lo tiene; si no, la prenda muestra sus colores para elegir. Un look con alguna prenda sin
 * stock no se muestra.
 */
class OutfitLooks
{
    private const SIZE_ORDER = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL'];

    /** @return Collection<int, array<string, mixed>> */
    public static function for(string $key): Collection
    {
        $page = 'outfit-'.(in_array($key, ['hombre', 'girls', 'bravos'], true) ? $key : 'hombre');
        $content = StorePages::content($page);
        $looks = collect($content['looks']['items'] ?? []);
        $names = $looks->flatMap(fn (array $look) => collect($look['prendas'] ?? [])->pluck('producto'))->filter()->unique()->values();
        $garments = $names->mapWithKeys(fn (string $name) => [$name => self::garment($name)])->filter();

        return $looks->map(function (array $look, int $index) use ($garments): ?array {
            $items = collect($look['prendas'] ?? [])->filter(fn (array $item) => filled($item['producto'] ?? null));
            $image = StorePages::url($look['foto'] ?? null);
            if (! $image || $items->isEmpty() || $items->contains(fn (array $item) => ! $garments->has($item['producto']))) {
                return null;
            }

            return [
                'id' => (string) ($index + 1),
                'name' => (string) ($look['nombre'] ?? ''),
                'image' => $image,
                'image_sm' => StorePages::url($look['foto_celular'] ?? null) ?? $image,
                'items' => $items->map(function (array $item) use ($garments): array {
                    $garment = $garments->get($item['producto']);
                    $color = mb_strtoupper(trim((string) ($item['color'] ?? '')));
                    $fixed = $color !== '' && collect($garment['colors'])->contains('name', $color);

                    return array_merge($garment, [
                        'name' => filled($item['nombre'] ?? null) ? $item['nombre'] : $garment['name'],
                        'thumb' => StorePages::url($item['miniatura'] ?? null) ?? asset('images/default-hero-banner.png'),
                        'color' => $fixed ? $color : $garment['colors'][0]['name'],
                        // Con el color de la foto a la venta no se elige color (como en el diseño); si no, sí.
                        'pick_color' => ! $fixed,
                    ]);
                })->values()->all(),
            ];
        })->filter()->values();
    }

    /** Colores (con su muestra) y tallas con stock (id de variante) de una prenda, con su precio y promoción. */
    private static function garment(string $name): ?array
    {
        $variants = Producto::query()->where('name', $name)->inStore()->where('price', '>', 0)->where('stock', '>', 0)
            ->whereNotNull('color')->whereNotNull('talla')->get();
        if ($variants->isEmpty()) {
            return null;
        }

        $card = ProductCards::make(
            Producto::query()
                ->selectRaw('MIN(id) as id, zazu_company_id, MAX(empresa_nombre) as empresa_nombre, MAX(marca) as marca, name, SUM(stock) as total_stock, MIN(price) as min_price, MAX(imagen) as imagen')
                ->where('name', $name)->inStore()->where('price', '>', 0)->where('stock', '>', 0)
                ->whereNotNull('color')->whereNotNull('talla')
                ->groupBy('zazu_company_id', 'name')->get(),
            asset('images/default-hero-banner.png'),
        )->sortByDesc('total_stock')->first();
        if (! $card) {
            return null;
        }
        // Categoría de la línea a la que pertenece (Girls usa baby tees y tops; los pantalones son de la línea hombre).
        $line = GirlsHome::isGirls($name, null) ? 'mujer' : 'hombre';
        $slug = StorefrontCategories::slugFor($name, null, $line);
        $rank = fn (string $size) => array_search(mb_strtoupper($size), self::SIZE_ORDER, true) === false ? 100 + (int) $size : array_search(mb_strtoupper($size), self::SIZE_ORDER, true);

        return [
            'name' => ProductName::title($name),
            'category' => $slug ? StorefrontCategories::label($slug, $line) : '',
            'url' => route('web.products.show', $card->id),
            'price' => (float) ($card->promo['price'] ?? $card->min_price),
            'regular' => (float) $card->min_price,
            'deal' => $card->promo ? ($card->promo['label'] ?: '-'.$card->promo['percent'].'%') : null,
            // Todas las tallas de la prenda; las que no tiene un color se ven deshabilitadas.
            'sizes' => $variants->pluck('talla')->filter()->map(fn ($size) => (string) $size)->unique()->sortBy($rank)->values()->all(),
            'colors' => $variants->whereNotNull('color')->groupBy('color')
                ->sortByDesc(fn (Collection $items) => $items->sum('stock'))
                ->map(fn (Collection $items, string $color) => [
                    'name' => $color,
                    'label' => ProductName::title($color),
                    'hex' => GarmentSwatch::hex($color),
                    'sizes' => $items->sortBy(fn (Producto $variant) => $rank((string) $variant->talla))
                        ->mapWithKeys(fn (Producto $variant) => [(string) $variant->talla => $variant->id])->all(),
                ])->values()->all(),
        ];
    }
}
