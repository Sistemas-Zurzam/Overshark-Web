<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Culqi ya cobra en el checkout. Antes se podía marcar «Activar» sin efecto, así que una casilla marcada no significa que
// alguien haya decidido cobrar: se apaga una vez (las llaves se conservan) para activarla después de probarla.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('payment_gateways')->where('provider', 'culqi')->update(['enabled' => false]);
    }

    public function down(): void
    {
        // Sin vuelta atrás: no se sabe si estaba activada.
    }
};
