<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notas personales de cada agente sobre un día de su cuadrante («Mi cuadrante»). Solo las ve quien las escribe.
     */
    public function up(): void
    {
        Schema::create('app_notas_dia', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id');
            $t->date('fecha');
            $t->string('texto', 500);
            $t->timestamps();
            $t->index(['policia_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notas_dia');
    }
};
