<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ofertas del carrito (App\Support\CartPricing), todo configurable en el panel:
 * - combos.auto_apply: el combo se aplica solo en el carrito cuando la clienta junta sus prendas sueltas.
 * - cart_suggestions.discount_*: la sugerencia (Admin → Sugerencias) pasa a ser una oferta cruzada con precio especial
 *   para la prenda sugerida cuando el carrito ya lleva min_units prendas de lo que la activa.
 * - cart_tiers: escalones por monto («desde S/ 200, envío gratis», «desde S/ 300, 10 % menos»).
 * - orders.descuento / orders.ofertas: lo que se descontó y por qué, para el admin y el CRM.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('combos', function (Blueprint $table) {
            $table->boolean('auto_apply')->default(true)->after('status');
        });

        Schema::table('cart_suggestions', function (Blueprint $table) {
            // null: solo sugerencia · porcentaje: % de descuento · precio: precio especial por unidad
            $table->string('discount_type', 20)->nullable()->after('title');
            $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
            $table->unsignedTinyInteger('min_units')->default(1)->after('discount_value');
            $table->unsignedTinyInteger('max_units')->default(1)->after('min_units');
        });

        Schema::create('cart_tiers', function (Blueprint $table) {
            $table->id();
            $table->decimal('min_amount', 10, 2);
            // envio_gratis · porcentaje · monto
            $table->string('reward_type', 20);
            $table->decimal('reward_value', 10, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->date('starts_at')->nullable();
            $table->date('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('descuento', 10, 2)->nullable()->after('subtotal');
            $table->json('ofertas')->nullable()->after('descuento');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn(['descuento', 'ofertas']));
        Schema::dropIfExists('cart_tiers');
        Schema::table('cart_suggestions', fn (Blueprint $table) => $table->dropColumn(['discount_type', 'discount_value', 'min_units', 'max_units']));
        Schema::table('combos', fn (Blueprint $table) => $table->dropColumn('auto_apply'));
    }
};
