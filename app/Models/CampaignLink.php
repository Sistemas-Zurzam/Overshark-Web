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

    /** Medidas que se miden en la guía de tallas, en cm. */
    public const MEASURES = ['largo' => 'Largo', 'ancho' => 'Ancho', 'manga' => 'Manga', 'hombros' => 'Hombros'];

    /** Medidas por defecto del polo waffle (las de DEMO4.0), en cm: se usan mientras el enlace no tenga las suyas. */
    public const DEFAULT_MEDIDAS = [
        'S' => ['largo' => 68, 'ancho' => 50, 'manga' => 20, 'hombros' => 44],
        'M' => ['largo' => 70, 'ancho' => 52, 'manga' => 21, 'hombros' => 46],
        'L' => ['largo' => 72, 'ancho' => 54, 'manga' => 22, 'hombros' => 48],
        'XL' => ['largo' => 74, 'ancho' => 56, 'manga' => 23, 'hombros' => 50],
    ];

    /** Medidas del enlace o, si no tiene ninguna, las por defecto. */
    public function medidasOrDefault(): array
    {
        return empty($this->medidas) ? self::DEFAULT_MEDIDAS : $this->medidas;
    }

    /**
     * Las tallas con sus cuatro medidas completas (las incompletas no salen en la guía).
     *
     * @return array<string, array<string, float>>
     */
    public function sizeChart(): array
    {
        $chart = [];
        $medidas = $this->medidasOrDefault();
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
