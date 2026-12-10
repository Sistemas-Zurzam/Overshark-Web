<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Calificación y combos vendidos que muestra la landing bajo el titular (si están vacíos, no sale la fila). */
    public function up(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->decimal('rating', 2, 1)->nullable()->after('intro');
            $table->unsignedInteger('sold')->nullable()->after('rating');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->dropColumn(['rating', 'sold']);
        });
    }
};
