<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reserva de stock en Zazu (App\Services\Zazu\ZazuStockReservations): zazu_reservation_id es la reserva que apartó las
 * prendas del pedido antes de cobrar y que viaja al CRM con la venta (inventory_reservation_id). zazu_reservation_alert:
 * el pedido se pagó pero Zazu ya no tenía stock al volver a reservar; el equipo lo ve en Admin → Pedidos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('zazu_reservation_id', 64)->nullable()->after('checkout_token');
            $table->text('zazu_reservation_alert')->nullable()->after('zazu_reservation_id');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['zazu_reservation_id', 'zazu_reservation_alert']));
    }
};
