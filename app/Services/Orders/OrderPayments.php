<?php

namespace App\Services\Orders;

use App\Models\Admin\Order;
use App\Models\Admin\PaymentGateway;
use App\Models\Admin\StatusOrder;
use App\Services\Zazu\ZazuStockReservations;
use App\Support\Checkout;

/**
 * Cambios de estado del pago de un pedido web. Toda confirmación de pago pasa por confirm() —pago con tarjeta
 * confirmado por Izipay (confirmIzipay), Mercado Pago o Culqi (consultados a su API), o Yape/Plin/transferencia confirmado a mano
 * por el equipo en Admin → Pedidos (confirmManually, con quién y cuándo)— y arranca lo que sigue (OrderFulfillment).
 * Un pedido que no se paga a tiempo o cuyo pago se rechaza devuelve a Zazu el stock que apartó (ZazuStockReservations).
 */
class OrderPayments
{
    public const PAID_STATUSES = [Checkout::STATUS_PAID, Checkout::STATUS_DEPOSIT_PAID];

    /** Marca el pago como confirmado: el total ("Pago confirmado") o el separo de contraentrega ("Separo pagado"). */
    public static function confirm(Order $order, ?string $reference = null): void
    {
        $order->loadMissing('statusOrder');
        if (in_array($order->statusName(), self::PAID_STATUSES, true)) {
            return;
        }

        $status = $order->isCashOnDelivery() && (float) $order->separo > 0 ? Checkout::STATUS_DEPOSIT_PAID : Checkout::STATUS_PAID;
        $order->update([
            'status_order_id' => self::status($status),
            'pago_referencia' => $reference ?? $order->pago_referencia,
            'pago_qr_expira' => null,
            'fecha_envio' => $order->fecha_envio ?? Checkout::shippingDate($order->entrega),
        ]);

        OrderFulfillment::start($order);
    }

    /** Deja el pedido esperando el pago con tarjeta (el total o el separo) durante PAYMENTS_WAIT_MINUTES. */
    public static function awaitCardPayment(Order $order): void
    {
        $order->update([
            'status_order_id' => self::status(Checkout::STATUS_AWAITING_QR),
            'pago_qr_expira' => now()->addMinutes((int) config('services.payments.wait_minutes', 30)),
        ]);
    }

    /**
     * Confirma un pago de Izipay ya validado por firma (IzipayGateway::verify). Solo cuenta si la plataforma lo
     * marca PAGADO, es de este pedido, por el importe exacto que debía pagar y en soles. Devuelve si quedó pagado.
     *
     * @param  array{order_id: string, paid: bool, amount: float, currency: string, uuid: ?string}  $result
     */
    public static function confirmIzipay(Order $order, array $result): bool
    {
        $order->loadMissing('statusOrder');

        if (in_array($order->statusName(), self::PAID_STATUSES, true)) {
            return true;
        }

        if (! $result['paid']
            || $result['order_id'] !== $order->number_zazu
            || $result['currency'] !== 'PEN'
            || abs($result['amount'] - (float) $order->pago_monto) >= 0.01
            || $order->statusName() === Checkout::STATUS_CANCELLED) {
            return false;
        }

        self::confirm($order, $result['uuid'] ?? $order->pago_referencia);

        return true;
    }

    /**
     * Confirma un pago de Mercado Pago obtenido de su API con el Access Token de la tienda (nunca el que llega en un
     * aviso o en la URL). Solo cuenta si está aprobado, es de este pedido, por el importe exacto, en soles y, en
     * producción, real (live_mode). Devuelve si el pedido quedó pagado.
     */
    public static function confirmMercadoPago(Order $order, array $payment, bool $production): bool
    {
        $order->loadMissing('statusOrder');

        if (in_array($order->statusName(), self::PAID_STATUSES, true)) {
            return true;
        }

        if (($payment['status'] ?? null) !== 'approved'
            || (string) ($payment['external_reference'] ?? '') !== (string) $order->id
            || $order->payment_gateway !== 'mercadopago'
            || ($payment['currency_id'] ?? null) !== 'PEN'
            || ($production && ! ($payment['live_mode'] ?? false))
            || abs((float) ($payment['transaction_amount'] ?? 0) - (float) $order->pago_monto) >= 0.01
            || $order->statusName() === Checkout::STATUS_CANCELLED) {
            return false;
        }

        self::confirm($order, (string) ($payment['id'] ?? $order->pago_referencia));

        return true;
    }

    /**
     * Confirma un cargo exitoso de Culqi leído de su API con la llave secreta (CulqiGateway). Solo cuenta por el importe
     * exacto, en soles y del ambiente activo: en producción, un cargo real (chr_live_). Un cargo de prueba deja el pedido
     * como pagado para ver el flujo completo, pero marcado como prueba y sin enviarlo al CRM, a Zazu ni a la clienta.
     */
    public static function confirmCulqi(Order $order, array $charge, bool $production): bool
    {
        $order->loadMissing('statusOrder');

        if (in_array($order->statusName(), self::PAID_STATUSES, true)) {
            // Un segundo cargo del mismo pedido no se da por bueno: hay que devolverlo.
            return $order->pago_referencia === ($charge['id'] ?? null);
        }

        $id = (string) ($charge['id'] ?? '');
        if (! str_starts_with($id, $production ? 'chr_live_' : 'chr_test_')
            || $order->payment_gateway !== 'culqi'
            || ($charge['currency_code'] ?? $charge['currency'] ?? null) !== 'PEN'
            || (int) ($charge['amount'] ?? 0) !== (int) round((float) $order->pago_monto * 100)
            || $order->statusName() !== Checkout::STATUS_AWAITING_QR) {
            return false;
        }

        if ($production) {
            self::confirm($order, $id);

            return true;
        }

        $order->update([
            'status_order_id' => self::status($order->isCashOnDelivery() && (float) $order->separo > 0 ? Checkout::STATUS_DEPOSIT_PAID : Checkout::STATUS_PAID),
            'pago_referencia' => $id,
            'pago_qr_expira' => null,
        ]);
        self::markGatewayTest($order);
        ZazuStockReservations::release($order);

        return true;
    }

    /** Pedido hecho con una pasarela en Pruebas: no cuenta en los reportes. */
    public static function markGatewayTest(Order $order): void
    {
        $order->update(['is_test' => true, 'test_note' => 'Pago de prueba con '.PaymentGateway::labelFor($order->payment_gateway), 'test_marked_at' => now()]);
    }

    /**
     * Yape/Plin o transferencia (Figma «09 · Pago con QR»): el pedido espera el pago durante PAYMENTS_WAIT_MINUTES con el
     * QR o la cuenta a la vista. Si nadie avisa «Ya pagué» a tiempo, se cancela como uno con tarjeta (expireQrs).
     */
    public static function awaitWalletPayment(Order $order): void
    {
        self::awaitCardPayment($order);
    }

    /**
     * «Ya pagué» (Figma «09b · Pendiente de verificación»): el pedido pasa a «Pago en verificación» y ya no vence; el equipo
     * revisa el pago y lo confirma en Admin → Pedidos (confirmManually). No confirma nada por sí solo. Como ya no vence,
     * la reserva de stock en Zazu se confirma (72 h) para que siga apartada mientras el equipo verifica.
     */
    public static function reportWalletPayment(Order $order): void
    {
        $order->loadMissing('statusOrder');
        if ($order->statusName() !== Checkout::STATUS_AWAITING_QR) {
            return;
        }

        $order->update([
            'status_order_id' => self::status(Checkout::STATUS_VERIFYING),
            'pago_qr_expira' => null,
            'pago_reportado_at' => now(),
        ]);

        ZazuStockReservations::holdForPayment($order);
    }

    /**
     * El equipo vio el pago de Yape/Plin o transferencia en su cuenta (Admin → Pedidos → «Confirmar pago»). Queda
     * registrado quién y cuándo; desde ahí sigue como cualquier pago confirmado (CRM, correo).
     */
    public static function confirmManually(Order $order, string $confirmedBy, ?string $reference = null): bool
    {
        $order->loadMissing('statusOrder');
        if (! in_array($order->statusName(), [Checkout::STATUS_VERIFYING, Checkout::STATUS_AWAITING_QR, Checkout::STATUS_PENDING], true)
            || in_array($order->payment_gateway, PaymentGateway::PROVIDERS, true)) {
            return false;
        }

        $order->update(['pago_confirmado_por' => $confirmedBy, 'pago_confirmado_at' => now()]);
        self::confirm($order, $reference ?: 'manual');

        return true;
    }

    /** El pago avisado no llegó: el pedido se cancela (la clienta puede volver a comprar). */
    public static function rejectManually(Order $order, string $rejectedBy): bool
    {
        $order->loadMissing('statusOrder');
        if (! in_array($order->statusName(), [Checkout::STATUS_VERIFYING, Checkout::STATUS_AWAITING_QR, Checkout::STATUS_PENDING], true)) {
            return false;
        }

        $order->update(['status_order_id' => self::status(Checkout::STATUS_CANCELLED), 'pago_confirmado_por' => $rejectedBy.' (rechazó el pago)', 'pago_confirmado_at' => now()]);
        ZazuStockReservations::release($order);

        return true;
    }

    /** Cancela los pedidos que esperaban el pago con tarjeta y no se pagaron a tiempo. Devuelve cuántos. */
    public static function expireQrs(): int
    {
        $expired = Order::query()
            ->whereHas('statusOrder', fn ($query) => $query->where('name', Checkout::STATUS_AWAITING_QR))
            ->where('pago_qr_expira', '<', now())
            ->get();

        $expired->each(function (Order $order) {
            $order->update(['status_order_id' => self::status(Checkout::STATUS_CANCELLED)]);
            // Lo apartado en Zazu vuelve a estar a la venta.
            ZazuStockReservations::release($order);
        });

        return $expired->count();
    }

    /** Contraentrega sin cobro en línea: el pedido pasa directo a preparación (no hay pago que confirmar) y se envía al CRM. */
    public static function markCashOnDelivery(Order $order): void
    {
        $order->update([
            'status_order_id' => self::status(Checkout::STATUS_COD),
            'fecha_envio' => $order->fecha_envio ?? Checkout::shippingDate($order->entrega),
        ]);

        OrderFulfillment::start($order);
    }

    private static function status(string $name): int
    {
        return StatusOrder::query()->firstOrCreate(['name' => $name])->id;
    }
}
