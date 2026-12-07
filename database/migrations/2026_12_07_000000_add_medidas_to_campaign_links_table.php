<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guía de tallas de la landing: medidas en cm por talla (largo, ancho, manga y hombros). */
    public function up(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->json('medidas')->nullable()->after('intro');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->dropColumn('medidas');
        });
    }
};
