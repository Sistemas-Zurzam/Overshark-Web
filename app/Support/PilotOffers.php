<?php

namespace App\Support;

use App\Models\Admin\Order;
use App\Models\Admin\Producto;
use Illuminate\Support\Collection;

/**
 * Piloto de ofertas adicionales (config/offers.php): con la prenda piloto en el carrito se ofrece una prenda más con
 * descuento al agregar, antes de pagar y cuando la clienta se quiere ir. El descuento lo aplica CartPricing; aquí solo
 * se decide qué se ofrece y con qué grado de elección (el sistema elige, solo talla, o color y talla).
 */
final class PilotOffers
{
    public const STAGES = ['agregar', 'pago', 'salida'];

    public static function enabled(): bool
    {
        return CheckoutOffers::enabled();
    }

    /** @return list<string> nombres en mayúsculas de las prendas que activan las ofertas */
    public static function triggers(): array
    {
        return CheckoutOffers::triggers();
    }

    public static function isTrigger(string $name): bool
    {
        return in_array(mb_strtoupper(trim($name)), self::triggers(), true);
    }

    private static function cartLines(): Collection
    {
        return collect(session('cart.items', []))->filter(fn (array $item) => ($item['kind'] ?? null) !== 'combo');
    }

    /** La prenda que activa las ofertas está en el carrito, suelta o dentro de un combo (p. ej. «5 clásicos waffle»). */
    public static function cartHasTrigger(): bool
    {
        $loose = self::cartLines()->contains(fn (array $item) => self::isTrigger((string) ($item['producto'] ?? '')) && empty($item['offer']));

        // Un combo cuenta si es uno de los disparadores elegidos («COMBO:id») o si lleva una prenda disparadora.
        $triggers = self::triggers();
        $inCombo = collect(session('cart.items', []))
            ->where('kind', 'combo')
            ->contains(fn (array $item) => in_array('COMBO:'.($item['combo_id'] ?? 0), $triggers, true)
                || collect($item['selections'] ?? [])
                    ->contains(fn (array $selection) => self::isTrigger((string) ($selection['producto'] ?? ''))));

        return $loose || $inCombo;
    }

    /** Color de la prenda con menos unidades vendidas en 60 días (pedidos no cancelados); empate, el de más stock. */
    private static function leastRotatedColor(string $name, Collection $rows): string
    {
        // Recorre 60 días de pedidos: se guarda una hora por prenda.
        $sold = \Illuminate\Support\Facades\Cache::remember('pilot-offers.sold.'.md5($name), 3600, function () use ($name): array {
            $sold = [];
            Order::query()->where('created_at', '>=', now()->subDays(60))
                ->whereHas('statusOrder', fn ($query) => $query->where('name', '!=', Checkout::STATUS_CANCELLED))
                ->pluck('productos_json')
                ->each(function ($lines) use (&$sold, $name) {
                    foreach ((array) $lines as $line) {
                        if (mb_strtoupper(trim((string) ($line['producto'] ?? ''))) !== $name || empty($line['color'])) {
                            continue;
                        }
                        $color = mb_strtoupper(trim((string) $line['color']));
                        $sold[$color] = ($sold[$color] ?? 0) + (int) ($line['cantidad'] ?? 1);
                    }
                });

            return $sold;
        });

        return (string) $rows->groupBy('color')
            ->map(fn (Collection $group, $color) => ['color' => (string) $color, 'sold' => $sold[(string) $color] ?? 0, 'stock' => $group->sum('stock')])
            ->sortBy([['sold', 'asc'], ['stock', 'desc']])
            ->first()['color'];
    }

    /**
     * La oferta de una etapa para el carrito actual, o null si no corresponde (piloto apagado, el carrito no lleva la
     * prenda piloto, la prenda ofrecida ya está en el carrito o sin stock).
     *
     * @return array{stage: string, mode: string, percent: float, card: array, color: string, size: ?string, sizes: list<string>, price: float, offer_price: float}|null
     */
    public static function offer(string $stage, bool $requireTrigger = true): ?array
    {
        $config = CheckoutOffers::stage($stage);
        if (! self::enabled() || $config === null || ($requireTrigger && ! self::cartHasTrigger())) {
            return null;
        }

        // En la campaña (sin disparador) la salida es siempre una prenda gratis: regalo al 100 %, la talla la elige la clienta.
        if (! $requireTrigger && $stage === 'salida') {
            $config = ['products' => $config['products'], 'kind' => 'regalo', 'color' => $config['color'], 'percent' => 100.0, 'mode' => 'size'];
        }

        // Primera prenda de la lista (en su orden) que no esté ya en el carrito y tenga stock.
        $inCart = self::cartLines()->map(fn (array $item) => mb_strtoupper(trim((string) ($item['producto'] ?? ''))))->all();
        $candidates = array_values(array_diff($config['products'], $inCart));
        if ($candidates === []) {
            return null;
        }

        $card = CartSuggestions::cards($candidates)->first();
        $mode = $config['mode'];
        if (! $card) {
            return null;
        }

        // Color con más stock y, dentro de él, la talla con más stock: lo que más hay es lo que más conviene mover.
        $rows = Producto::query()->where('name', $card['name'])->inStore()
            ->where('price', '>', 0)->where('stock', '>', 0)->whereNotNull('color')->whereNotNull('talla')->get();
        // Color fijado en el panel si aún tiene stock; si no, el color con más stock.
        $fixedColor = $config['color'] ?? null;
        if ($fixedColor !== null && $rows->contains('color', $fixedColor)) {
            $topColor = $fixedColor;
        } elseif ($config['mode'] === 'size') {
            // Regalo (la clienta solo elige la talla): el color que menos se ha vendido; empate, el de más stock.
            $topColor = self::leastRotatedColor($card['name'], $rows);
        } else {
            $topColor = (string) $rows->groupBy('color')->map(fn (Collection $group) => $group->sum('stock'))->sortDesc()->keys()->first();
        }
        $topSize = $rows->where('color', $topColor)->sortByDesc('stock')->first()?->talla;
        $sizes = array_values($card['colors'][$topColor] ?? []);
        $surprise = ! $requireTrigger && $stage === 'salida';
        if ($surprise) {
            // Regalo de campaña: el color es sorpresa, así que vale cualquier talla con stock en algún color.
            $bySize = $rows->groupBy('talla')->map(fn (Collection $group) => $group->sum('stock'));
            $sizes = $bySize->keys()->map(fn ($size) => (string) $size)->values()->all();
            $topSize = (string) $bySize->sortDesc()->keys()->first();
        }
        $percent = $config['percent'];

        // Foto de cada color (la galería del color); si un color no tiene foto propia, se queda la de la tarjeta.
        $images = \App\Models\Admin\ProductoColorImage::query()->where('product_name', $card['name'])->get()
            ->mapWithKeys(fn ($gallery) => [mb_strtoupper(trim((string) $gallery->color)) => $gallery->imageUrls()[0] ?? null])
            ->filter()->all();

        return [
            'stage' => $stage,
            'mode' => $mode,
            'images' => $images,
            'kind' => $config['kind'],
            'percent' => $percent,
            'card' => $card,
            'color' => $topColor,
            'size' => $topSize,
            'sizes' => $sizes,
            'surprise' => $surprise,
            'price' => $card['price'],
            'offer_price' => round($card['price'] * (1 - $percent / 100), 2),
        ];
    }
}
