<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Cuándo la borró el agente: a él deja de salirle, pero se conserva en «Notificaciones enviadas». */
    public function up(): void
    {
        Schema::table('app_notificaciones', fn (Blueprint $t) => $t->dateTime('borrada_en')->nullable());
    }

    public function down(): void
    {
        Schema::table('app_notificaciones', fn (Blueprint $t) => $t->dropColumn('borrada_en'));
    }
};
