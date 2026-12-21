<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Año de los AP al que corresponde cada solicitud (se puede gastar en enero un AP que queda del año anterior).
 * Los que ya hay quedan con el año de su fecha; el administrador o un responsable del cuadrante lo puede cambiar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('app_solicitudes_ap', 'anio')) {
            Schema::table('app_solicitudes_ap', function (Blueprint $t) {
                $t->unsignedSmallInteger('anio')->nullable();
            });
        }
        DB::table('app_solicitudes_ap')->whereNull('anio')->whereNotNull('fecha')->orderBy('id')->get(['id', 'fecha'])
            ->each(fn ($s) => DB::table('app_solicitudes_ap')->where('id', $s->id)->update(['anio' => (int) substr((string) $s->fecha, 0, 4)]));
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_ap', function (Blueprint $t) {
            $t->dropColumn('anio');
        });
    }
};
