<?php

namespace App\Models;

use App\Models\Admin\Combo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Enlace de campaña (p. ej. para Meta): «/c/{slug}» lleva a la página de un combo conservando los parámetros UTM. */
class CampaignLink extends Model
{
    protected $fillable = ['name', 'slug', 'combo_id', 'active', 'remate', 'headline', 'intro', 'medidas'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'clicks' => 'integer', 'remate' => 'array', 'medidas' => 'array'];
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

    /**
     * Las tallas con sus cuatro medidas completas (las incompletas no salen en la guía).
     *
     * @return array<string, array<string, float>>
     */
    public function sizeChart(): array
    {
        $chart = [];
        foreach (self::SIZES as $size) {
            $row = $this->medidas[$size] ?? [];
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
