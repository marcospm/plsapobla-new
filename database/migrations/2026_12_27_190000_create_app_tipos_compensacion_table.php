<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tipos de compensación (formación, horas extra…): hasta ahora fijos en el código, los gestionan el administrador y los
 * responsables del cuadrante. «codigo» es lo que ya guarda app_compensacion_movimientos.origen: los apuntes no cambian.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_tipos_compensacion')) {
            return;
        }
        Schema::create('app_tipos_compensacion', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->unique();
            $table->string('nombre', 120)->unique();
            $table->dateTime('creado_en')->nullable();
            $table->unsignedBigInteger('creado_por_id')->nullable();
            $table->dateTime('actualizado_en')->nullable();
        });
        foreach (['formacion' => 'Formación', 'horas_extra' => 'Horas extra', 'otro' => 'Otro motivo'] as $codigo => $nombre) {
            DB::table('app_tipos_compensacion')->insert(['codigo' => $codigo, 'nombre' => $nombre, 'creado_en' => now(), 'actualizado_en' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_tipos_compensacion');
    }
};
