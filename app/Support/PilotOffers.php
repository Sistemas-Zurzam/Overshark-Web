<?php

namespace App\Support;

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
        return (bool) config('offers.pilot.enabled');
    }

    /** @return list<string> nombres en mayúsculas de las prendas que activan las ofertas */
    public static function triggers(): array
    {
        return array_map(fn ($name) => mb_strtoupper(trim((string) $name)), (array) config('offers.pilot.trigger', []));
    }

    public static function isTrigger(string $name): bool
    {
        return in_array(mb_strtoupper(trim($name)), self::triggers(), true);
    }

    private static function cartLines(): Collection
    {
        return collect(session('cart.items', []))->filter(fn (array $item) => ($item['kind'] ?? null) !== 'combo');
    }

    public static function cartHasTrigger(): bool
    {
        return self::cartLines()->contains(fn (array $item) => self::isTrigger((string) ($item['producto'] ?? '')) && empty($item['offer']));
    }

    /**
     * La oferta de una etapa para el carrito actual, o null si no corresponde (piloto apagado, el carrito no lleva la
     * prenda piloto, la prenda ofrecida ya está en el carrito o sin stock).
     *
     * @return array{stage: string, mode: string, percent: float, card: array, color: string, size: ?string, sizes: list<string>, price: float, offer_price: float}|null
     */
    public static function offer(string $stage): ?array
    {
        $config = config("offers.pilot.stages.$stage");
        if (! self::enabled() || ! is_array($config) || ! self::cartHasTrigger()) {
            return null;
        }

        $name = mb_strtoupper(trim((string) $config['product']));
        $lines = self::cartLines();
        if ($lines->contains(fn (array $item) => mb_strtoupper(trim((string) ($item['producto'] ?? ''))) === $name)) {
            return null;
        }

        $card = CartSuggestions::cards([$config['product']])->first();
        if (! $card) {
            return null;
        }

        // Color con más stock y, dentro de él, la talla con más stock: lo que más hay es lo que más conviene mover.
        $rows = Producto::query()->where('name', $card['name'])->inStore()
            ->where('price', '>', 0)->where('stock', '>', 0)->whereNotNull('color')->whereNotNull('talla')->get();
        $topColor = (string) $rows->groupBy('color')->map(fn (Collection $group) => $group->sum('stock'))->sortDesc()->keys()->first();
        $topSize = $rows->where('color', $topColor)->sortByDesc('stock')->first()?->talla;
        $percent = (float) $config['percent'];

        return [
            'stage' => $stage,
            'mode' => (string) $config['mode'],
            'percent' => $percent,
            'card' => $card,
            'color' => $topColor,
            'size' => $topSize,
            'sizes' => array_values($card['colors'][$topColor] ?? []),
            'price' => $card['price'],
            'offer_price' => round($card['price'] * (1 - $percent / 100), 2),
        ];
    }
}
