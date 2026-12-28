<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Regalo por terminar la compra (App\Services\Orders\GiftRecovery): el pedido de campaña que quedó sin pagar tiene un
 * enlace propio (/regalo/{token}) que el CRM manda por WhatsApp en su difusión. Al abrirlo vuelve su pedido con el
 * polo de regalo de la campaña.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('regalo_token', 40)->nullable()->unique();
            $table->timestamp('regalo_abierto_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropUnique(['regalo_token']);
            $table->dropColumn(['regalo_token', 'regalo_abierto_at']);
        });
    }
};
