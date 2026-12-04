<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Búsqueda de la tienda: ignora tildes y mayúsculas, busca por palabra (que «top» no coincida dentro de otra palabra) y
 * entiende los nombres comerciales de las prendas aunque en el catálogo se llamen distinto («mom» → Jeans,
 * «piqué» → Camisero Pike).
 */
final class ProductSearch
{
    /** Nombre comercial o error común → palabras con las que está cargada la prenda en el catálogo. */
    private const ALIASES = [
        'mom' => ['jeans'],
        'pique' => ['pike'],
        'wafle' => ['waffle'],
        'boxy' => ['boxyfit'],
        'boxi' => ['boxyfit'],
        'clasico' => ['clasico', 'jersey'],
        'jersey' => ['clasico', 'jersey'],
        'pantalon' => ['pantalon', 'pantalones'],
        'pantalones' => ['pantalon', 'pantalones'],
    ];

    /** Palabras (sin tildes, en minúscula) que componen la búsqueda. */
    public static function tokens(string $term): array
    {
        $plain = Str::lower(Str::ascii(trim($term)));

        return array_values(array_filter(preg_split('/[^a-z0-9]+/', $plain) ?: []));
    }

    /** Cada palabra de la búsqueda debe estar al inicio de una palabra del nombre, código, color o talla. */
    public static function apply(Builder $query, string $term): Builder
    {
        foreach (self::tokens($term) as $token) {
            $variants = array_values(array_unique([$token, ...(self::ALIASES[$token] ?? [])]));

            $query->where(function (Builder $words) use ($variants): void {
                foreach ($variants as $variant) {
                    foreach (['name', 'default_code', 'color', 'talla'] as $column) {
                        $words->orWhere($column, 'like', $variant.'%')->orWhere($column, 'like', '% '.$variant.'%');
                    }
                }
            });
        }

        return $query;
    }
}
