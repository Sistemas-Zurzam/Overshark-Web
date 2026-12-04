<?php

namespace App\Support;

use App\Models\Admin\Producto;
use App\Models\Admin\ProductoColorImage;

/**
 * Carrito público guardado en la sesión (clave "cart.items").
 */
class SessionCart
{
    /**
     * Agrega unidades de una variante sin superar su stock y devuelve la cantidad resultante.
     * Sin stock no agrega nada (devuelve lo que ya había en el carrito).
     */
    public static function addVariant(Producto $variant, int $qty, ?Producto $product = null): int
    {
        $product ??= $variant;
        $maxQty = (int) $variant->stock;
        $items = session('cart.items', []);
        $key = (string) $variant->id;
        $currentQty = (int) ($items[$key]['qty'] ?? 0);

        if ($maxQty <= 0 || (float) $variant->price <= 0) {
            return $currentQty;
        }
        
        $newQty = min($currentQty + max(1, $qty), $maxQty);

        // Con una promoción por horas vigente se guarda su precio y, aparte, el regular para mostrarlo tachado.
        $promo = Promotions::forVariant($variant);

        $items[$key] = [
            'producto_id' => $product->id,
            'variant_id' => $variant->id,
            'producto' => $variant->name,
            'qty' => $newQty,
            'price' => $promo['price'] ?? (float) $variant->price,
            'regular_price' => $promo ? $promo['regular'] : null,
            'color' => $variant->color,
            'talla' => $variant->talla,
            'image' => self::imageFor($variant, $product),
        ];

        session(['cart.items' => $items]);

        return $newQty;
    }

    /**
     * Agrega UNA unidad de una variante como oferta especial (App\Support\PilotOffers): el precio guardado es el regular
     * y el descuento lo aplica CartPricing mientras el carrito siga llevando la prenda que activa la oferta.
     */
    public static function addOffer(Producto $variant, string $stage, float $percent): void
    {
        if ((int) $variant->stock <= 0 || (float) $variant->price <= 0) {
            return;
        }

        $items = session('cart.items', []);
        $items[(string) $variant->id] = [
            'producto_id' => $variant->id,
            'variant_id' => $variant->id,
            'producto' => $variant->name,
            'qty' => 1,
            'price' => (float) $variant->price,
            'regular_price' => null,
            'color' => $variant->color,
            'talla' => $variant->talla,
            'image' => self::imageFor($variant, $variant),
            'offer' => ['stage' => $stage, 'percent' => $percent],
        ];

        session(['cart.items' => $items]);
    }

    /**
     * Unidades de la variante que ya están en el carrito.
     */
    public static function quantityOf(int $variantId): int
    {
        return (int) (session('cart.items', [])[(string) $variantId]['qty'] ?? 0);
    }

    public static function imageFor(Producto $variant, Producto $product): string
    {
        $galleryImages = ProductoColorImage::query()
            ->where('product_name', $variant->name)
            ->where('color', $variant->color)
            ->first()
            ?->imageUrls() ?? [];

        return $galleryImages[0] ?? $variant->imageUrl() ?? $product->imageUrl() ?? asset('images/default-hero-banner.png');
    }
}
