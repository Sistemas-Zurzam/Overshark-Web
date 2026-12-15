<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pedido de prueba o interno: lo marca el equipo desde el panel. Sigue existiendo (stock, CRM y avisos ya hechos),
 * pero los reportes (dashboard, ventas por marca, compradores y embudo de campañas) no lo cuentan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('is_test')->default(false);
            $table->string('test_note', 160)->nullable();
            $table->timestamp('test_marked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['is_test', 'test_note', 'test_marked_at']);
        });
    }
};
