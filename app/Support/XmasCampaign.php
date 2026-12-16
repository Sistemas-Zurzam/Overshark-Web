<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Carrusel de temporada del inicio de cada marca (diseño «overshark-web-completa», 02/12/2026): foto de fondo por
 * diapositiva y el texto en HTML. Diapositivas, fotos, textos y combo se editan en Admin → Tienda online → Portadas
 * (App\Support\StorePages, sección «temporada»). Cada diapositiva lleva al combo elegido y su precio sale de ese combo;
 * si el combo no está a la venta (o sin stock), la diapositiva no se muestra.
 */
class XmasCampaign
{
    /** ¿Está activa la temporada de Navidad de la marca? (Admin → Tienda online → Portadas → «temporada»). */
    public static function active(string $brand): bool
    {
        return (bool) (StorePages::content('portada-'.BrandHome::key($brand))['temporada']['activo'] ?? false);
    }

    /** Oferta que se muestra bajo «Regala Navidad» (vacía hasta que la campaña esté confirmada). */
    public static function offer(string $brand): string
    {
        return trim((string) (StorePages::content('portada-'.BrandHome::key($brand))['temporada']['oferta'] ?? ''));
    }

    /** @return Collection<int, array{desktop: string, mobile: string, greeting: string, big: string, tag: string, desc: string, cta: string, fit: float, price: ?float, url: string}> */
    public static function slides(string $brand): Collection
    {
        $key = BrandHome::key($brand);
        $season = StorePages::content('portada-'.$key)['temporada'];

        if (! ($season['activo'] ?? false)) {
            return collect();
        }

        return collect($season['slides'] ?? [])
            ->map(function (array $slide) use ($key, $season): ?array {
                $card = StorePages::combo($key, $slide['combo'] ?? null);
                $desktop = StorePages::url($slide['imagen_escritorio'] ?? null);

                if (! $desktop) {
                    return null;
                }

                $shopUrl = match ($key) {
                    'girls' => route('web.products.search', ['linea' => 'mujer']),
                    'bravos' => route('web.products.search', ['marca' => 'BRAVOS']),
                    default => route('web.products.search', ['linea' => 'hombre']),
                };

                return [
                    'desktop' => $desktop,
                    'mobile' => StorePages::url($slide['imagen_celular'] ?? null) ?? $desktop,
                    'greeting' => (string) ($season['saludo'] ?? ''),
                    'big' => (string) ($slide['grande'] ?? ''),
                    'tag' => (string) ($slide['sello'] ?? ''),
                    'desc' => $card ? (string) ($slide['descripcion'] ?? '') : rtrim((string) preg_replace('/\s+x\s*$/iu', '', (string) ($slide['descripcion'] ?? ''))),
                    'cta' => $card ? (string) ($slide['boton'] ?? '') : 'Ver prendas',
                    'fit' => max(0.5, min(1.5, (float) ($slide['ajuste'] ?? 1) ?: 1)),
                    'price' => $card ? (float) $card['price'] : null,
                    'url' => $card['url'] ?? $shopUrl,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * El combo activo más barato de la marca con esas prendas («SLIM FIT:5», «CLASICO:2,WAFFLE:3» o «choice:9»),
     * o null si la tienda no lo tiene a la venta. Lo usan este carrusel y la portada de marca (BrandHome).
     */
    public static function combo(string $brand, string $items): ?array
    {
        return ComboCatalog::forStore(mb_strtoupper(trim($brand)))->filter(fn (array $card) => self::contents($card) === $items)->sortBy('price')->first();
    }

    /** «SLIM FIT:5» o «choice:9», a partir de la firma de la tarjeta (MARCA|precio|choiceN|PRENDA:cant,...). */
    private static function contents(array $card): string
    {
        [, , $choice, $items] = array_pad(explode('|', (string) $card['signature'], 4), 4, '');

        return $choice !== '' ? 'choice:'.substr($choice, 6) : $items;
    }
}
