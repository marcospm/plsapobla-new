<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permisos: días libres que se conceden por un motivo concreto (familiar, mudanza…). No gastan días de ningún cupo:
 * se marcan en el cuadrante y cuentan en la dotación. app_tipos_permiso es la lista de tipos que gestionan el
 * administrador y los responsables del cuadrante; se crean los más habituales para empezar.
 */
return new class extends Migration
{
    /** Tipos con los que empieza la lista (se pueden renombrar o eliminar si no se han usado). */
    public const TIPOS_INICIALES = [
        'Fallecimiento, accidente o enfermedad grave de un familiar',
        'Traslado de domicilio (mudanza)',
        'Matrimonio o pareja de hecho',
        'Nacimiento, adopción o acogimiento',
        'Deber inexcusable de carácter público o personal',
        'Exámenes y pruebas de aptitud',
        'Consulta médica',
        'Asuntos judiciales (citación como testigo o parte)',
        'Formación',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('app_tipos_permiso')) {
            Schema::create('app_tipos_permiso', function (Blueprint $t) {
                $t->id();
                $t->string('nombre', 120)->unique();
                $t->dateTime('creado_en')->nullable();
                $t->unsignedBigInteger('creado_por_id')->nullable();
                $t->dateTime('actualizado_en')->nullable();
                $t->unsignedBigInteger('rev')->default(1);
            });
            foreach (self::TIPOS_INICIALES as $nombre) {
                DB::table('app_tipos_permiso')->insert(['nombre' => $nombre, 'creado_en' => now(), 'actualizado_en' => now()]);
            }
        }

        if (! Schema::hasTable('app_solicitudes_permiso')) {
            Schema::create('app_solicitudes_permiso', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('solicitante_id')->index();
                $t->unsignedBigInteger('tipo_permiso_id')->index();
                $t->date('fecha_inicio');
                $t->date('fecha_fin');
                // Documento que justifica el permiso (disco uploads) o, si no hay, el motivo de que no lo haya.
                $t->string('documento_ruta')->nullable();
                $t->string('documento_nombre')->nullable();
                $t->text('motivo')->nullable();
                $t->string('estado', 40);
                $t->dateTime('creado_en')->nullable();
                $t->dateTime('aprobada_en')->nullable();
                $t->unsignedBigInteger('aprobada_por_id')->nullable();
                $t->dateTime('rechazada_en')->nullable();
                $t->unsignedBigInteger('rechazada_por_id')->nullable();
                $t->text('motivo_rechazo')->nullable();
                $t->text('motivo_cancelacion')->nullable();
                $t->dateTime('cancelada_en')->nullable();
                $t->unsignedBigInteger('cancelada_por_id')->nullable();
                $t->unsignedBigInteger('registrado_por_id')->nullable();
                $t->dateTime('aplicada_en')->nullable();
                $t->boolean('desde_cuadrante')->default(false);
                $t->unsignedBigInteger('rev')->default(1);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('app_solicitudes_permiso');
        Schema::dropIfExists('app_tipos_permiso');
    }
};
