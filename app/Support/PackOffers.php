<?php

namespace App\Support;

use App\Models\Admin\Combo;
use App\Models\Admin\Producto;
use Illuminate\Support\Collection;

/**
 * Remate de pack («3 por S/ 20», Admin → Ventas → Ofertas del checkout): la clienta elige la talla y el sistema reparte
 * las unidades entre los colores con más stock. Se guarda como un combo de precio fijo (el carrito, el pago, el CRM y los
 * correos ya lo manejan), oculto de la tienda: sin imagen, sin auto-aplicar y en borrador.
 *
 * El margen es por variante (color y talla): cada una deja unidades sin vender en pack para la venta normal.
 */
final class PackOffers
{
    /** Clave del combo que representa el remate en la tabla combos. */
    public const SOURCE = 'remate-pack';

    /** Una vez por pedido. */
    public static function cartHasPack(): bool
    {
        // Solo el remate de pack (clave «pack-…»): el remate de campaña también marca sus líneas como pack.
        return collect(session('cart.items', []))->contains(fn (array $item, $key) => ($item['pack'] ?? false) === true && str_starts_with((string) $key, 'pack-'));
    }

    /**
     * Unidades libres por variante (stock menos margen y menos lo que ya está en el carrito), de una talla.
     *
     * @return Collection<int, array{variant: Producto, free: int}>
     */
    private static function freeUnits(array $pack, ?string $size = null): Collection
    {
        return Producto::query()->inStore()
            ->where('name', $pack['product'])
            ->where('price', '>', 0)->whereNotNull('color')->whereNotNull('talla')
            ->when($size !== null, fn ($query) => $query->where('talla', $size))
            ->orderBy('color')->get()
            ->map(fn (Producto $variant) => [
                'variant' => $variant,
                'free' => (int) $variant->stock - $pack['margin'] - SessionCart::quantityOf($variant->id),
            ])
            ->filter(fn (array $row) => $row['free'] > 0)
            ->values();
    }

    /**
     * La oferta para la página de pago: tallas que alcanzan para el pack. Null si está apagado, el carrito ya lo tiene
     * o no hay ninguna talla con unidades suficientes.
     *
     * @return array{product: string, qty: int, price: float, unit_price: float, image: string, sizes: list<string>}|null
     */
    public static function offer(): ?array
    {
        $pack = CheckoutOffers::pack();
        if (! $pack['enabled'] || self::cartHasPack()) {
            return null;
        }

        $rows = self::freeUnits($pack);
        $sizes = $rows->groupBy(fn (array $row) => (string) $row['variant']->talla)
            ->filter(fn (Collection $group) => $group->sum('free') >= $pack['qty'])
            ->keys()->sortBy(fn (string $size) => self::sizeOrder($size))->values()->all();

        if ($sizes === []) {
            return null;
        }

        return [
            'product' => $pack['product'],
            'qty' => $pack['qty'],
            'price' => $pack['price'],
            'unit_price' => round($pack['price'] / $pack['qty'], 2),
            // Precio normal de las N prendas (la más barata × N), para tacharlo y mostrar el ahorro.
            'regular' => round($pack['qty'] * (float) $rows->min(fn (array $row) => (float) $row['variant']->price), 2),
            // Colores con más unidades libres (muestras de la hoja «Oferta exclusiva»).
            'colors' => $rows->groupBy(fn (array $row) => (string) $row['variant']->color)
                ->map(fn (Collection $group) => $group->sum('free'))->sortDesc()->keys()->take($pack['qty'])
                ->map(fn ($color) => CampaignRemate::colorHex((string) $color) ?? GarmentSwatch::hex((string) $color))->values()->all(),
            'image' => (string) ($rows->first()['variant']->imageUrl() ?? ''),
            'sizes' => $sizes,
        ];
    }

    /** Agrega el pack en la talla elegida. Devuelve el mensaje de error, o null si se agregó. */
    public static function add(string $size): ?string
    {
        $pack = CheckoutOffers::pack();
        if (! $pack['enabled']) {
            return 'Este remate ya no está disponible.';
        }
        if (self::cartHasPack()) {
            return 'Ya tienes el remate en tu carrito. Solo se puede uno por pedido.';
        }

        // Reparto: en cada vuelta se toma una unidad de la variante con más unidades libres, así los colores salen surtidos.
        $rows = self::freeUnits($pack, $size)->all();
        $picked = [];
        while (count($picked) < $pack['qty']) {
            $best = collect($rows)->filter(fn (array $row) => $row['free'] > 0)->sortByDesc('free')->keys()->first();
            if ($best === null) {
                return 'Ya no hay unidades suficientes de talla '.$size.' para el remate. Elige otra talla.';
            }
            $picked[] = $rows[$best]['variant'];
            $rows[$best]['free']--;
        }

        $combo = self::syncCombo($pack);
        $key = 'pack-'.$combo->id.'-'.substr(hash('sha256', collect($picked)->pluck('id')->implode('-')), 0, 16);

        $items = session('cart.items', []);
        $items[$key] = [
            'kind' => 'combo',
            'pack' => true,
            'combo_id' => $combo->id,
            'producto' => $combo->name,
            'qty' => 1,
            'price' => (float) $combo->price,
            'image' => (string) ($picked[0]->imageUrl() ?? ''),
            'selections' => collect($picked)->map(fn (Producto $variant): array => [
                'variant_id' => $variant->id,
                'producto' => $variant->name,
                'talla' => $variant->talla,
                'color' => $variant->color,
            ])->values()->all(),
        ];
        session(['cart.items' => $items]);

        return null;
    }

    /**
     * Crea o actualiza el combo que representa el remate (precio, nombre y si está activo). Lo llama el panel al guardar
     * y el carrito al agregar, así el precio que se cobra es siempre el configurado.
     */
    public static function syncCombo(?array $pack = null): Combo
    {
        $pack ??= CheckoutOffers::pack();
        $qty = $pack['qty'];
        $price = number_format($pack['price'], 2);

        return Combo::query()->updateOrCreate(['source_key' => self::SOURCE], [
            'name' => 'Remate: '.$qty.' por S/ '.$price,
            'brand' => 'OVERSHARK',
            'price' => $pack['price'],
            'imagen' => null,
            'status' => $pack['enabled'],
            'is_draft' => true,
            'auto_apply' => false,
            'items' => [],
            'selection_mode' => 'fixed',
        ]);
    }

    private static function sizeOrder(string $size): int
    {
        $order = ['XXS', 'XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
        $index = array_search(mb_strtoupper(trim($size)), $order, true);

        return $index === false ? 100 : $index;
    }

    /** Margen de unidades que el remate no toca (para verificar el stock al pagar). */
    public static function margin(): int
    {
        return CheckoutOffers::pack()['margin'];
    }
}
