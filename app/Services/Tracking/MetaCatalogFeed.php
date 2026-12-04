<?php

namespace App\Services\Tracking;

use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;
use Illuminate\Support\Str;

/**
 * Catálogo de productos para Meta (Commerce Manager → Catálogo → Fuente de datos → URL programada).
 * Formato RSS 2.0 con el espacio de nombres g: de Google, que Meta acepta. Un item por variante en venta; el id es el
 * de la variante, el mismo content_id que envían los eventos del píxel, así el catálogo y los eventos coinciden.
 */
class MetaCatalogFeed
{
    public static function xml(): string
    {
        $galleries = ProductoColorImage::query()->get()
            ->mapWithKeys(fn (ProductoColorImage $gallery) => [mb_strtolower($gallery->product_name.'|'.$gallery->color) => $gallery->imageUrls()[0] ?? null]);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"><channel>'."\n"
            .'<title>Overshark</title><link>'.e(url('/')).'</link><description>Catálogo Overshark</description>'."\n";

        Producto::query()->where('productos.price', '>', 0)->where('productos.stock', '>', 0)->withColorPhoto()
            ->orderBy('productos.id')
            ->chunkById(500, function ($products) use (&$xml, $galleries): void {
                foreach ($products as $product) {
                    $image = $galleries[mb_strtolower($product->name.'|'.$product->color)] ?? $product->imageUrl();
                    if (! $image) {
                        continue; // Meta rechaza items sin imagen.
                    }
                    $title = trim($product->name.($product->color ? ' '.$product->color : '').($product->talla ? ' '.$product->talla : ''));
                    $xml .= '<item>'
                        .self::tag('g:id', (string) $product->id)
                        .self::tag('g:item_group_id', Str::slug($product->name.'-'.$product->zazu_company_id))
                        .self::tag('g:title', $title)
                        .self::tag('g:description', Str::limit(trim(strip_tags((string) ($product->descripcion ?: $title))), 4900))
                        .self::tag('g:link', route('web.products.show', $product->urlKey()))
                        .self::tag('g:image_link', str_starts_with($image, 'http') ? $image : url($image))
                        .self::tag('g:availability', 'in stock')
                        .self::tag('g:condition', 'new')
                        .self::tag('g:price', number_format((float) $product->price, 2, '.', '').' PEN')
                        .self::tag('g:brand', $product->marca ?: 'Overshark')
                        .($product->color ? self::tag('g:color', $product->color) : '')
                        .($product->talla ? self::tag('g:size', $product->talla) : '')
                        .'</item>'."\n";
                }
            }, 'productos.id', 'id');

        return $xml.'</channel></rss>'."\n";
    }

    /** Dirección del catálogo para pegar en Meta; el token evita que cualquiera la descubra por adivinanza. */
    public static function url(): string
    {
        return route('web.meta-feed', ['token' => self::token()]);
    }

    public static function token(): string
    {
        return substr(hash_hmac('sha256', 'meta-catalog-feed', (string) config('app.key')), 0, 32);
    }

    private static function tag(string $name, string $value): string
    {
        return '<'.$name.'>'.htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</'.$name.'>';
    }
}
