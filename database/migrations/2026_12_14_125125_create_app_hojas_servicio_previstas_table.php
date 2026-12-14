<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Órdenes de servicio e instrucciones que el admin o un responsable del cuadrante deja previstas
 * para un día y turno concretos. Salen en la hoja de servicio de ese turno (y las órdenes se
 * precargan como filas de «Órdenes ejecutadas» al crearla).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_hojas_servicio_previstas', function (Blueprint $t) {
            $t->id();
            $t->date('fecha');
            $t->string('turno', 10);
            $t->unsignedBigInteger('orden_id')->nullable();
            $t->text('instruccion')->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->index(['fecha', 'turno']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_hojas_servicio_previstas');
    }
};
