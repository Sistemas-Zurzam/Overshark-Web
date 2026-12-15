<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Embudo de los enlaces de campaña (App\Support\CampaignStats): un paso por visitante (navegador) y enlace, sin datos
     * personales. Y en cada pedido, el enlace de campaña del que vino.
     */
    public function up(): void
    {
        Schema::create('campaign_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_link_id')->constrained('campaign_links')->cascadeOnDelete();
            $table->string('visitor', 64);
            $table->string('step', 20);
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['campaign_link_id', 'visitor', 'step']);
            $table->index(['campaign_link_id', 'step']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('campaign_link_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['campaign_link_id']);
            $table->dropColumn('campaign_link_id');
        });
        Schema::dropIfExists('campaign_events');
    }
};
