<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Remate de la landing de campaña: [{product, price}] (las prendas y el precio que se ofrecen en la página de datos). */
    public function up(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->json('remate')->nullable()->after('combo_id');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->dropColumn('remate');
        });
    }
};
