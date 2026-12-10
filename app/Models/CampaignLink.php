<?php

namespace App\Models;

use App\Models\Admin\Combo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Enlace de campaña (p. ej. para Meta): «/c/{slug}» lleva a la página de un combo conservando los parámetros UTM. */
class CampaignLink extends Model
{
    protected $fillable = ['name', 'slug', 'combo_id', 'active', 'remate', 'headline', 'intro', 'medidas', 'rating', 'sold'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'clicks' => 'integer', 'remate' => 'array', 'medidas' => 'array', 'rating' => 'float', 'sold' => 'integer'];
    }

    /** @return list<array{product: string, price: float}> */
    public function remateItems(): array
    {
        return collect($this->remate ?? [])
            ->filter(fn ($item) => ! empty($item['product']) && (float) ($item['price'] ?? 0) > 0)
            ->map(fn ($item) => ['product' => (string) $item['product'], 'price' => round((float) $item['price'], 2)])
            ->values()->all();
    }

    /** Tallas de la guía, en el orden de la tabla. */
    public const SIZES = ['S', 'M', 'L', 'XL', 'XXL'];

    /** Medidas de la tabla de tallas de Overshark, en cm (en este orden). «Manga» es el largo de la manga. */
    public const MEASURES = ['largo' => 'Largo', 'ancho' => 'Ancho', 'manga' => 'Manga', 'cuello' => 'Cuello', 'abertura' => 'Abertura'];

    /** Medidas por defecto (tabla de medidas del polo de Overshark), en cm: se usan mientras el enlace no tenga las suyas. */
    public const DEFAULT_MEDIDAS = [
        'S' => ['largo' => 62, 'ancho' => 48, 'manga' => 16, 'cuello' => 23, 'abertura' => 16],
        'M' => ['largo' => 64, 'ancho' => 52, 'manga' => 17, 'cuello' => 24, 'abertura' => 17],
        'L' => ['largo' => 66, 'ancho' => 54, 'manga' => 18, 'cuello' => 25, 'abertura' => 18],
        'XL' => ['largo' => 68, 'ancho' => 56, 'manga' => 19, 'cuello' => 26, 'abertura' => 19],
    ];

    /**
     * Medidas del enlace o, si no tiene ninguna talla completa (o se guardaron con los campos antiguos, como
     * «hombros»), las por defecto.
     */
    public function medidasOrDefault(): array
    {
        return self::completeRows($this->medidas ?? []) === [] ? self::DEFAULT_MEDIDAS : $this->medidas;
    }

    /**
     * Las tallas con todas sus medidas completas (las incompletas no salen en la guía).
     *
     * @return array<string, array<string, float>>
     */
    public function sizeChart(): array
    {
        return self::completeRows($this->medidasOrDefault());
    }

    /** @return array<string, array<string, float>> */
    private static function completeRows(array $medidas): array
    {
        $chart = [];
        foreach (self::SIZES as $size) {
            $row = $medidas[$size] ?? [];
            $values = [];
            foreach (array_keys(self::MEASURES) as $key) {
                if ((float) ($row[$key] ?? 0) <= 0) {
                    continue 2;
                }
                $values[$key] = round((float) $row[$key], 1);
            }
            $chart[$size] = $values;
        }

        return $chart;
    }

    public function combo()
    {
        return $this->belongsTo(Combo::class);
    }

    /** Un slug libre a partir del nombre: «Meta mayo» → «meta-mayo», «meta-mayo-2» si ya existe. */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'campana';
        $slug = $base;
        $n = 2;
        while (static::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }
}
