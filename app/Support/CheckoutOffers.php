<?php

namespace App\Support;

use App\Models\PageContent;

/**
 * Ofertas del checkout (Admin → Ventas → Ofertas del checkout): la oferta especial que sale en tres momentos del
 * recorrido (al agregar, antes de pagar y al salir del sitio). Se configura en el panel; config/offers.php solo da los
 * valores iniciales (y OFFERS_PILOT el encendido inicial) hasta que alguien guarde la pantalla.
 *
 * Por cada momento: si está activa, qué prenda se ofrece, el % de descuento y quién elige color y talla.
 * Las prendas que activan las ofertas se escriben separadas por coma (p. ej. «WAFFLE, BOXY FIT»).
 */
final class CheckoutOffers
{
    public const SLUG = 'ofertas-checkout';

    /** Quién elige color y talla en cada momento. */
    public const MODES = [
        'auto' => 'El sistema elige el color y la talla con más stock',
        'size' => 'El color lo fija el sistema; la clienta elige la talla',
        'choose' => 'La clienta elige color y talla',
    ];

    public const MAX_PERCENT = 90;

    /** Tipo de oferta: un descuento, o una prenda gratis (la clienta elige la talla; el color lo pone el sistema). */
    public const KINDS = [
        'descuento' => 'Descuento en %',
        'regalo' => 'Regalo gratis',
    ];

    /** @return array{enabled: bool, trigger: string, stages: array<string, array{enabled: bool, products: list<string>, percent: float, mode: string}>, pack: array{enabled: bool, product: string, qty: int, price: float, margin: int}} */
    public static function defaults(): array
    {
        $stages = [];
        foreach ((array) config('offers.pilot.stages', []) as $stage => $config) {
            $stages[$stage] = [
                'enabled' => true,
                'products' => self::names((string) ($config['product'] ?? '')),
                'percent' => (float) ($config['percent'] ?? 10),
                'mode' => (string) ($config['mode'] ?? 'choose'),
                'kind' => (string) ($config['kind'] ?? 'descuento'),
                // Color que pone el sistema (vacío = el de más stock).
                'color' => ($config['color'] ?? null) ?: null,
            ];
        }

        return [
            'enabled' => (bool) config('offers.pilot.enabled', false),
            'trigger' => implode(', ', (array) config('offers.pilot.trigger', [])),
            'stages' => $stages,
            // Remate de pack («3 por S/ 20»): antes de pagar, con un margen de unidades que no se venden en pack.
            'pack' => ['enabled' => false, 'product' => '', 'qty' => 3, 'price' => 20.0, 'margin' => 2],
        ];
    }

    /** Configuración vigente: lo guardado en el panel sobre los valores iniciales. */
    public static function settings(): array
    {
        $defaults = self::defaults();
        $saved = PageContent::contentFor(self::SLUG);

        $settings = $defaults;
        if (array_key_exists('enabled', $saved)) {
            $settings['enabled'] = (bool) $saved['enabled'];
        }
        if (array_key_exists('trigger', $saved)) {
            $settings['trigger'] = (string) $saved['trigger'];
        }
        if (isset($saved['pack']) && is_array($saved['pack'])) {
            $settings['pack'] = array_merge($defaults['pack'], array_intersect_key($saved['pack'], $defaults['pack']));
        }
        foreach ($defaults['stages'] as $stage => $base) {
            if (isset($saved['stages'][$stage]) && is_array($saved['stages'][$stage])) {
                $row = $saved['stages'][$stage];
                // Etapas guardadas con una sola prenda («product») pasan a la lista «products».
                if (! isset($row['products']) && isset($row['product'])) {
                    $row['products'] = self::names((string) $row['product']);
                }
                $settings['stages'][$stage] = array_merge($base, array_intersect_key($row, $base));
            }
        }

        return $settings;
    }

    public static function enabled(): bool
    {
        return (bool) self::settings()['enabled'];
    }

    /** @return list<string> nombres en mayúsculas de las prendas que activan las ofertas */
    public static function triggers(): array
    {
        return self::names(self::settings()['trigger']);
    }

    /** Configuración de un momento, o null si no existe o está apagado. */
    public static function stage(string $stage): ?array
    {
        $config = self::settings()['stages'][$stage] ?? null;
        $products = is_array($config) ? self::names(implode(',', (array) ($config['products'] ?? []))) : [];
        if (! is_array($config) || ! $config['enabled'] || $products === []) {
            return null;
        }

        $gift = ($config['kind'] ?? 'descuento') === 'regalo';

        return [
            // Orden de prioridad: se ofrece la primera que tenga stock y no esté ya en el carrito.
            'products' => $products,
            'kind' => $gift ? 'regalo' : 'descuento',
            'color' => ($config['color'] ?? null) ? mb_strtoupper(trim((string) $config['color'])) : null,
            // El regalo es 100 % de descuento; la talla la elige la clienta y el color lo pone el sistema.
            'percent' => $gift ? 100.0 : min(self::MAX_PERCENT, max(1, (float) $config['percent'])),
            'mode' => $gift ? 'size' : (array_key_exists($config['mode'], self::MODES) ? $config['mode'] : 'choose'),
        ];
    }

    /** Remate de pack: configuración vigente, con los números ya limitados a valores válidos. */
    public static function pack(): array
    {
        $pack = self::settings()['pack'];

        return [
            'enabled' => (bool) $pack['enabled'] && trim((string) $pack['product']) !== '',
            'product' => mb_strtoupper(trim((string) $pack['product'])),
            'qty' => min(10, max(2, (int) $pack['qty'])),
            'price' => max(0.01, round((float) $pack['price'], 2)),
            'margin' => min(50, max(0, (int) $pack['margin'])),
        ];
    }

    /** Nombres en mayúsculas sin repetir, desde una lista o un texto separado por comas. @return list<string> */
    public static function names(string $text): array
    {
        return collect(explode(',', $text))
            ->map(fn (string $name) => mb_strtoupper(trim($name)))
            ->filter()->unique()->values()->all();
    }
}
