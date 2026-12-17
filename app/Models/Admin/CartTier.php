<?php

namespace App\Models\Admin;

use App\Support\SiteContent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Escalón por monto del carrito (Admin → Ofertas del carrito): al llegar a min_amount (después de combos y ofertas)
 * la clienta gana envío gratis, un % de descuento o un monto fijo. El carrito muestra cuánto falta para el siguiente.
 */
class CartTier extends Model
{
    public const FREE_SHIPPING = 'envio_gratis';

    public const PERCENT = 'porcentaje';

    public const AMOUNT = 'monto';

    public const TYPES = [self::FREE_SHIPPING => 'Envío gratis', self::PERCENT => '% de descuento', self::AMOUNT => 'S/ de descuento'];

    protected $fillable = ['min_amount', 'reward_type', 'reward_value', 'active', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return [
            'min_amount' => 'decimal:2',
            'reward_value' => 'decimal:2',
            'active' => 'boolean',
            'starts_at' => 'date',
            'ends_at' => 'date',
        ];
    }

    public function scopeRunning(Builder $query): Builder
    {
        return $query->where('active', true)
            ->where(fn (Builder $inner) => $inner->whereNull('starts_at')->orWhereDate('starts_at', '<=', today('America/Lima')))
            ->where(fn (Builder $inner) => $inner->whereNull('ends_at')->orWhereDate('ends_at', '>=', today('America/Lima')));
    }

    /** Lo que gana la clienta, en palabras: «envío gratis», «10 % de descuento», «S/ 20 de descuento». */
    public function rewardLabel(): string
    {
        return match ($this->reward_type) {
            self::FREE_SHIPPING => 'envío gratis',
            self::PERCENT => rtrim(rtrim(number_format((float) $this->reward_value, 2), '0'), '.').' % de descuento',
            default => SiteContent::money((float) $this->reward_value).' de descuento',
        };
    }
}
