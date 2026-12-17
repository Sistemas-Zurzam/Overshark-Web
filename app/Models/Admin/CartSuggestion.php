<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CartSuggestion extends Model
{
    public const TRIGGER_PRODUCT = 'producto';

    public const TRIGGER_BRAND = 'marca';

    /** Cualquier prenda de una categoría de la tienda (polos, poleras, jeans…), de cualquier marca. */
    public const TRIGGER_CATEGORY = 'categoria';

    public const TRIGGERS = [self::TRIGGER_PRODUCT, self::TRIGGER_BRAND, self::TRIGGER_CATEGORY];

    /** Oferta cruzada: % de descuento o precio especial por unidad de la prenda sugerida. */
    public const DISCOUNT_PERCENT = 'porcentaje';

    public const DISCOUNT_PRICE = 'precio';

    protected $fillable = ['name', 'trigger_type', 'trigger_value', 'products', 'title', 'discount_type', 'discount_value', 'min_units', 'max_units', 'active', 'sort', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'products' => 'array',
            'active' => 'boolean',
            'discount_value' => 'decimal:2',
            'min_units' => 'integer',
            'max_units' => 'integer',
            'starts_at' => 'date',
            'ends_at' => 'date',
        ];
    }

    public function isOffer(): bool
    {
        return in_array($this->discount_type, [self::DISCOUNT_PERCENT, self::DISCOUNT_PRICE], true) && (float) $this->discount_value > 0;
    }

    /** Precio de una unidad con la oferta (nunca menos de 0 ni más que el precio normal). */
    public function offerPrice(float $price): float
    {
        $offer = $this->discount_type === self::DISCOUNT_PERCENT
            ? $price * (1 - min(100, (float) $this->discount_value) / 100)
            : min($price, (float) $this->discount_value);

        return round(max(0, $offer), 2);
    }

    /** Reglas activas y dentro de su rango de fechas de Lima (si lo tienen). */
    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn (Builder $inner) => $inner->whereNull('starts_at')->orWhereDate('starts_at', '<=', today('America/Lima')))
            ->where(fn (Builder $inner) => $inner->whereNull('ends_at')->orWhereDate('ends_at', '>=', today('America/Lima')));
    }
}
