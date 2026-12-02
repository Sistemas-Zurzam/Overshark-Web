<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pago con Yape/Plin o transferencia (Figma «09 · Pago con QR» y «09b · Pendiente de verificación»): la clienta avisa
 * «Ya pagué» (pago_reportado_at) y el equipo lo confirma en Admin → Pedidos (pago_confirmado_por / pago_confirmado_at),
 * que recién ahí envía la venta al CRM. acepta_whatsapp: casilla opcional de recordatorios en «Tus datos».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('pago_reportado_at')->nullable()->after('pago_qr_expira');
            $table->string('pago_confirmado_por')->nullable()->after('pago_reportado_at');
            $table->timestamp('pago_confirmado_at')->nullable()->after('pago_confirmado_por');
            $table->boolean('acepta_whatsapp')->default(false)->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['pago_reportado_at', 'pago_confirmado_por', 'pago_confirmado_at', 'acepta_whatsapp']));
    }
};
