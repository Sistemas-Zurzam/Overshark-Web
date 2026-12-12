<?php

namespace App\Models;

use App\Models\Admin\Order;
use App\Notifications\CustomerResetPassword;
use App\Notifications\CustomerVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Cuenta de comprador de la tienda (guard "customer"). Es independiente de User, que es solo del administrador:
 * no tiene rol, no usa el JWT y no puede entrar al panel. Sus datos comerciales siguen en `clientes`.
 */
class CustomerAccount extends Authenticatable implements MustVerifyEmail
{
    use Notifiable;

    protected $fillable = ['name', 'apellidos', 'email', 'phone', 'pending_email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed'];
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_account_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)->orderByDesc('is_default')->orderBy('id');
    }

    /** Cuenta con ese correo (sin distinguir mayúsculas) y ya verificado; solo esas pueden ver pedidos hechos como invitado. */
    public static function verifiedByEmail(string $email): ?self
    {
        return self::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->whereNotNull('email_verified_at')->first();
    }

    /** Pedidos de invitado hechos con el correo de esta cuenta (sin distinguir mayúsculas) que aún no están en ninguna cuenta. */
    public function guestOrdersQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return Order::query()->whereNull('customer_account_id')->whereRaw('lower(email) = ?', [mb_strtolower(trim((string) $this->email))]);
    }

    /** Al verificar el correo, los pedidos de invitado con ese correo pasan a la cuenta. Devuelve cuántos. */
    public function adoptGuestOrders(): int
    {
        return $this->hasVerifiedEmail() && filled($this->email) ? $this->guestOrdersQuery()->update(['customer_account_id' => $this->id]) : 0;
    }

    public function fullName(): string
    {
        return trim($this->name.' '.$this->apellidos);
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new CustomerVerifyEmail);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CustomerResetPassword($token));
    }
}
