<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quién canceló o deshizo un cambio de turno, cuándo, y si ya estaba aplicado en el cuadrante
 * (deshecho) o seguía pendiente (cancelado). Así la ficha cuenta lo que pasó de verdad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('app_solicitudes_cambio', function (Blueprint $t) {
            $t->dateTime('cancelada_en')->nullable()->after('motivo_rechazo');
            $t->unsignedBigInteger('cancelada_por_id')->nullable()->after('cancelada_en');
            $t->boolean('deshecha')->default(false)->after('cancelada_por_id');
        });
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_cambio', function (Blueprint $t) {
            $t->dropColumn(['cancelada_en', 'cancelada_por_id', 'deshecha']);
        });
    }
};
