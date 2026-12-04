<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Texto de la landing de campaña: titular y párrafo (si están vacíos, sale el nombre del combo). */
    public function up(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->string('headline', 120)->nullable()->after('remate');
            $table->string('intro', 300)->nullable()->after('headline');
        });
    }

    public function down(): void
    {
        Schema::table('campaign_links', function (Blueprint $table) {
            $table->dropColumn(['headline', 'intro']);
        });
    }
};
