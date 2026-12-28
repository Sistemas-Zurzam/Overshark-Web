<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Aviso del pedido de campaña sin pagar a Clientes Ecommerce del CRM (App\Services\Crm\CrmEcommerce): open cuando se le
 * avisó, converted cuando compró (el CRM ya no le escribe).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('crm_aviso', 20)->nullable()->after('regalo_abierto_at');
            $table->timestamp('crm_aviso_at')->nullable()->after('crm_aviso');
            $table->index('crm_aviso');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['crm_aviso']);
            $table->dropColumn(['crm_aviso', 'crm_aviso_at']);
        });
    }
};
