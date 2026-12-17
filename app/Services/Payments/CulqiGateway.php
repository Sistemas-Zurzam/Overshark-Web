<?php

namespace App\Services\Payments;

use App\Models\Admin\Order;
use App\Models\Admin\PaymentGateway;
use App\Services\Orders\OrderPayments;
use App\Support\Checkout;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Culqi (https://docs.culqi.com): tarjeta y Yape con Culqi Checkout Custom dentro de la tienda.
 *
 * Los datos de la tarjeta (o el código de Yape) van del navegador a Culqi, que devuelve un token de un solo uso; aquí se
 * crea el cargo (POST /v2/charges) por el importe del pedido. Si Culqi pide autenticar la tarjeta (action_code REVIEW),
 * el navegador abre 3DS y el mismo cargo se repite con sus parámetros. El pedido solo se confirma con un cargo exitoso
 * leído de la API con la llave secreta: en la respuesta, por el webhook o cuando la clienta pulsa «Ya pagué».
 *
 * Con el ambiente en Pruebas, Culqi solo aparece en la sesión de quien lo abre desde Admin → Pasarelas de pago
 * (preview): las tarjetas de prueba no cobran y cualquiera podría «pagar» con ellas.
 */
class CulqiGateway
{
    public const API = 'https://api.culqi.com/v2';

    /** Resultados de pay(). UNKNOWN: pudo haber cobro; no se debe reintentar sin comprobarlo. */
    public const DONE = 'done';

    public const REVIEW = 'review';

    public const REJECTED = 'rejected';

    public const UNKNOWN = 'unknown';

    /** Identifica los cargos de esta tienda: la cuenta de Culqi puede usarse también en otros sistemas. */
    private const STORE = 'overshark-web';

    private const PREVIEW = 'payments.culqi_preview';

    private const TIMEOUT = 30;

    /** Segundos en los que, tras un cobro sin respuesta, no se intenta otro aunque Culqi todavía no lo muestre. */
    private const UNSURE_SECONDS = 120;

    private const UNSURE_MESSAGE = 'No pudimos confirmar el resultado de tu pago. No pagues de nuevo todavía: espera unos segundos y comprueba el estado de tu pedido.';

    private ?PaymentGateway $settings = null;

    public function settings(): ?PaymentGateway
    {
        return $this->settings ??= PaymentGateway::query()->where('provider', 'culqi')->first();
    }

    public function isProduction(): bool
    {
        return $this->settings()?->environment === 'production';
    }

    public function publicKey(): ?string
    {
        return $this->settings()?->credential('public_key');
    }

    /** Se ofrece al comprar: activo y con llaves; en Pruebas, solo en la sesión que lo está probando. */
    public function isOffered(): bool
    {
        return (bool) $this->settings()?->isAvailable() && ($this->isProduction() || self::previewing());
    }

    public static function startPreview(): void
    {
        session([self::PREVIEW => now()->addHours(2)->getTimestamp()]);
    }

    public static function previewing(): bool
    {
        return (int) session(self::PREVIEW, 0) > now()->getTimestamp();
    }

    /**
     * Cobra el pedido con el token del checkout. Un solo cobro a la vez por pedido: dos pestañas o un doble clic no
     * generan dos cargos.
     *
     * @param  array<string, string>|null  $authentication  parámetros que devolvió 3DS (segundo envío del mismo token)
     * @return array{status: string, message: ?string}
     */
    public function pay(Order $order, string $token, ?string $email, ?string $deviceId = null, ?array $authentication = null): array
    {
        try {
            return $this->lock($order)->block(5, fn () => $this->charge($order, $token, $email, $deviceId, $authentication));
        } catch (LockTimeoutException) {
            return self::result(self::UNKNOWN, 'Ya estamos procesando un pago de este pedido. Espera unos segundos y comprueba su estado.');
        }
    }

    private function charge(Order $order, string $token, ?string $email, ?string $deviceId, ?array $authentication): array
    {
        $secret = $this->settings()?->credential('secret_key');
        if (! $secret || ! $this->settings()->isAvailable()) {
            return self::result(self::REJECTED, 'El pago con Culqi no está activo en la tienda.');
        }

        // Otro envío pudo pagarlo o cancelarlo mientras este esperaba su turno.
        $order->refresh()->load('statusOrder', 'cliente', 'distrito.provincia');
        if ($order->statusName() !== Checkout::STATUS_AWAITING_QR) {
            return self::result(self::DONE);
        }
        // Si el pedido vence durante el cobro, quedaría un cargo aprobado de un pedido cancelado.
        if ($order->pago_qr_expira && $order->pago_qr_expira->lt(now()->addSeconds(self::TIMEOUT + 10))) {
            return self::result(self::REJECTED, 'El tiempo para pagar este pedido terminó. No se hizo ningún cobro; vuelve a hacer tu pedido.');
        }
        if ($unsure = $this->resolveUnsure($order)) {
            return $unsure;
        }

        $body = array_filter([
            'amount' => self::cents($order),
            'currency_code' => 'PEN',
            'email' => $email ?: $order->email,
            'source_id' => $token,
            'capture' => true,
            // Sin cuotas, igual que con las otras pasarelas.
            'installments' => 0,
            'description' => Str::limit(($order->isCashOnDelivery() ? 'Separo del pedido Overshark ' : 'Pedido Overshark ').$order->code(), 80, ''),
            'antifraud_details' => $this->antifraud($order, $deviceId),
            'metadata' => ['store' => self::STORE, 'order_id' => (string) $order->id, 'order_code' => $order->code()],
            'authentication_3DS' => $authentication ?: null,
        ], fn ($value) => $value !== null);

        try {
            $response = $this->http($secret)->post(self::API.'/charges', $body);
        } catch (\Throwable $e) {
            return $this->unsure($order, 'sin respuesta al crear el cargo', ['error' => $e->getMessage()]);
        }

        return $this->read($order, $response, $authentication !== null);
    }

    /**
     * Se decide por el contenido y no por el código HTTP: la documentación de Culqi y sus ejemplos se contradicen sobre
     * cuál de 200 y 201 es el cargo creado y cuál pide 3DS.
     */
    private function read(Order $order, Response $response, bool $authenticated): array
    {
        $body = (array) ($response->json() ?? []);

        if ($response->successful() && self::isApproved($body)) {
            return $this->apply($order, $body)
                ? self::result(self::DONE)
                : $this->unsure($order, 'el cargo aprobado no coincide con el pedido', ['charge' => $body['id'] ?? null]);
        }

        if ($response->successful() && ($body['action_code'] ?? null) === 'REVIEW') {
            return $authenticated
                ? self::result(self::REJECTED, 'Tu banco no completó la autenticación de la tarjeta. Inténtalo de nuevo o usa otra tarjeta.')
                : self::result(self::REVIEW);
        }

        if ($response->clientError()) {
            Log::info('Culqi: cargo rechazado', [
                'order_id' => $order->id,
                'status' => $response->status(),
                'type' => $body['type'] ?? null,
                'code' => $body['code'] ?? null,
                'decline_code' => $body['decline_code'] ?? null,
                'merchant_message' => $body['merchant_message'] ?? null,
            ]);

            return self::result(self::REJECTED, self::rejectionMessage($body));
        }

        return $this->unsure($order, 'respuesta inesperada al crear el cargo', ['status' => $response->status(), 'object' => $body['object'] ?? null]);
    }

    /** Mensaje para la clienta según el motivo del rechazo (docs.culqi.com → Denegaciones). */
    public static function rejectionMessage(array $error): string
    {
        // Una llave mala o un dato inválido es problema de la tienda: el detalle queda en el log.
        if (($error['type'] ?? null) !== 'card_error') {
            return 'No pudimos procesar el pago. No se hizo ningún cobro; inténtalo de nuevo o elige otro medio de pago.';
        }

        return match ($error['decline_code'] ?? null) {
            'insufficient_funds' => 'Tu tarjeta no tiene fondos suficientes. Prueba con otra tarjeta.',
            'expired_card' => 'Tu tarjeta está vencida o la fecha es incorrecta. Revísala o prueba con otra.',
            'invalid_cvv', 'incorrect_cvv' => 'El código de seguridad (CVV) es incorrecto. Revísalo e inténtalo de nuevo.',
            'too_many_attempts_cvv' => 'Se superaron los intentos del código de seguridad. Prueba con otra tarjeta.',
            'issuer_not_available', 'processing_error' => 'El banco no respondió. Inténtalo de nuevo en unos minutos.',
            // No se revela a quien paga el motivo exacto (tarjeta robada, sospecha de fraude…).
            default => 'Tu banco rechazó el pago. Comunícate con tu banco o prueba con otra tarjeta.',
        };
    }

    /** Cargo tal como lo tiene Culqi. Null si no existe; lanza excepción si la API falla, para que el aviso se reintente. */
    public function find(string $chargeId): ?array
    {
        $secret = $this->settings()?->credential('secret_key');
        if (! $secret || ! preg_match('/^chr_(live|test)_[A-Za-z0-9]+$/', $chargeId)) {
            return null;
        }

        $response = $this->http($secret)->get(self::API.'/charges/'.$chargeId);
        if (in_array($response->status(), [400, 404], true)) {
            return null;
        }

        return (array) $response->throw()->json();
    }

    /** Busca entre los cargos recientes de ese importe el que pagó el pedido. Lanza excepción si la API falla. */
    public function approvedChargeFor(Order $order): ?array
    {
        $secret = $this->settings()?->credential('secret_key');
        if (! $secret) {
            return null;
        }

        $charges = $this->http($secret)->get(self::API.'/charges', ['amount' => self::cents($order), 'limit' => 100])->throw()->json('data', []);

        return collect($charges)->first(fn ($charge) => is_array($charge) && self::isApproved($charge) && self::belongsTo($charge, $order));
    }

    /** «Ya pagué»: consulta a Culqi y confirma el pedido si encuentra su cargo. */
    public function verify(Order $order): bool
    {
        return $this->lock($order)->block(5, fn () => ($charge = $this->approvedChargeFor($order)) && $this->apply($order, $charge));
    }

    /**
     * Webhook: Culqi no documenta una firma, así que el aviso no se cree; solo se toman los id de cargo que menciona y se
     * consultan a la API con la llave secreta. Lanza excepción si la API falla o el pedido está ocupado.
     */
    public function handleNotification(string $payload): void
    {
        preg_match_all('/\bchr_(?:live|test)_[A-Za-z0-9]{6,60}\b/', $payload, $matches);

        foreach (array_slice(array_unique($matches[0]), 0, 2) as $chargeId) {
            $charge = $this->find($chargeId);
            $order = $charge ? Order::query()->where('payment_gateway', 'culqi')->find((int) data_get($charge, 'metadata.order_id')) : null;
            if ($order && self::isApproved($charge)) {
                $this->lock($order)->block(5, fn () => $this->apply($order->refresh(), $charge));
            }
        }
    }

    /** Confirma el pedido con su cargo. Devuelve si quedó pagado. */
    private function apply(Order $order, array $charge): bool
    {
        $confirmed = self::belongsTo($charge, $order) && OrderPayments::confirmCulqi($order, $charge, $this->isProduction());
        if ($confirmed) {
            Cache::forget(self::unsureKey($order));
        } else {
            Log::warning('Culqi: cargo aprobado que no coincide con el pedido o llegó tarde; revisar si hay que devolverlo', [
                'charge_id' => $charge['id'] ?? null,
                'order_id' => $order->id,
                'amount' => $charge['amount'] ?? null,
                'order_status' => $order->statusName(),
            ]);
        }

        return $confirmed;
    }

    /**
     * Comprueba las llaves contra Culqi (lista un cargo; no cobra nada).
     *
     * @return array{ok: bool, definitive: bool, message: string}
     */
    public function checkCredentials(string $secretKey, string $environment, ?string $publicKey = null): array
    {
        $mode = $environment === 'production' ? 'live' : 'test';
        $place = $environment === 'production' ? 'Producción' : 'Pruebas';
        foreach (['Llave pública' => [(string) $publicKey, 'pk_'], 'Llave secreta' => [$secretKey, 'sk_']] as $label => [$key, $prefix]) {
            if ($key !== '' && ! str_starts_with($key, $prefix.$mode.'_')) {
                return ['ok' => false, 'definitive' => true, 'message' => "La {$label} no corresponde al ambiente {$place}: debe empezar con {$prefix}{$mode}_. Cópiala de CulqiPanel > Desarrollo > API Keys o cambia el ambiente."];
            }
        }

        try {
            $response = $this->http($secretKey)->timeout(10)->get(self::API.'/charges', ['limit' => 1]);
        } catch (\Throwable) {
            return ['ok' => false, 'definitive' => false, 'message' => 'No se pudo contactar a Culqi para comprobar la Llave secreta. Inténtalo de nuevo en unos minutos.'];
        }

        if (in_array($response->status(), [401, 403], true)) {
            return ['ok' => false, 'definitive' => true, 'message' => 'Culqi rechazó la Llave secreta. Cópiala de nuevo desde CulqiPanel > Desarrollo > API Keys (sin espacios).'];
        }
        if (! $response->successful()) {
            return ['ok' => false, 'definitive' => false, 'message' => 'Culqi no respondió bien al comprobar la Llave secreta (HTTP '.$response->status().'). Inténtalo de nuevo en unos minutos.'];
        }

        return ['ok' => true, 'definitive' => true, 'message' => "Culqi aceptó la Llave secreta (ambiente {$place})."];
    }

    /** Venta exitosa, capturada y sin devoluciones. El resultado viene en outcome.type o en response_code según la versión. */
    private static function isApproved(array $charge): bool
    {
        return ($charge['object'] ?? null) === 'charge'
            && (data_get($charge, 'outcome.type') ?? $charge['response_code'] ?? null) === 'venta_exitosa'
            && ($charge['capture'] ?? true) !== false
            && (int) ($charge['amount_refunded'] ?? 0) === 0;
    }

    private static function belongsTo(array $charge, Order $order): bool
    {
        return data_get($charge, 'metadata.store') === self::STORE
            && (string) data_get($charge, 'metadata.order_id') === (string) $order->id
            && data_get($charge, 'metadata.order_code') === $order->code();
    }

    /** Antes de cobrar otra vez un pedido cuyo último cobro quedó sin respuesta, se comprueba si ese sí entró. */
    private function resolveUnsure(Order $order): ?array
    {
        $since = Cache::get(self::unsureKey($order));
        if (! $since) {
            return null;
        }

        try {
            if ($charge = $this->approvedChargeFor($order)) {
                return $this->apply($order, $charge) ? self::result(self::DONE) : self::result(self::UNKNOWN, self::UNSURE_MESSAGE);
            }
        } catch (\Throwable $e) {
            Log::warning('Culqi: no se pudo comprobar un cobro sin respuesta', ['order_id' => $order->id, 'error' => $e->getMessage()]);

            return self::result(self::UNKNOWN, self::UNSURE_MESSAGE);
        }

        if (now()->getTimestamp() - (int) $since < self::UNSURE_SECONDS) {
            return self::result(self::UNKNOWN, self::UNSURE_MESSAGE);
        }
        Cache::forget(self::unsureKey($order));

        return null;
    }

    private function unsure(Order $order, string $reason, array $context): array
    {
        Cache::put(self::unsureKey($order), now()->getTimestamp(), now()->addDay());
        Log::warning('Culqi: '.$reason, ['order_id' => $order->id] + $context);

        return self::result(self::UNKNOWN, self::UNSURE_MESSAGE);
    }

    /** Datos de la clienta para el motor de fraude; se omite lo que no se tiene. */
    private function antifraud(Order $order, ?string $deviceId): array
    {
        $details = [
            'first_name' => Str::limit((string) ($order->cliente?->name ?: Str::before((string) $order->cliente_name, ' ')), 50, ''),
            'last_name' => Str::limit((string) ($order->cliente?->apellidos ?: Str::after((string) $order->cliente_name, ' ')), 50, ''),
            'phone_number' => preg_replace('/\D+/', '', (string) $order->cliente_cel),
            'address' => Str::limit(trim((string) $order->direccion), 100, ''),
            'address_city' => Str::limit((string) $order->distrito?->provincia?->name, 30, ''),
            'device_finger_print_id' => $deviceId,
        ];

        return ['country_code' => 'PE'] + array_filter($details, fn ($value) => mb_strlen((string) $value) >= 2);
    }

    private static function cents(Order $order): int
    {
        return (int) round((float) $order->pago_monto * 100);
    }

    private static function unsureKey(Order $order): string
    {
        return 'culqi:unsure:'.$order->id;
    }

    private static function result(string $status, ?string $message = null): array
    {
        return ['status' => $status, 'message' => $message];
    }

    /** Dura más que la consulta y el cobro juntos, para que no se suelte a mitad de un cargo. */
    private function lock(Order $order): \Illuminate\Contracts\Cache\Lock
    {
        return Cache::lock('culqi:order:'.$order->id, self::TIMEOUT * 2 + 30);
    }

    private function http(string $secret): PendingRequest
    {
        return Http::withToken($secret)->acceptJson()->asJson()->timeout(self::TIMEOUT);
    }
}
