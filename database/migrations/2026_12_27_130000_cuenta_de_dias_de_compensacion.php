<?php

use App\Services\DiasCompensacionService;
use App\Services\HojaHorasExtraService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Los días de compensación dejan de ser un número por año: son una cuenta que no caduca, con lo que se ha sumado o
 * quitado, por qué y quién. policias.dias_compensacion pasa a ser el total concedido. Cada hoja de horas extra procesada
 * dice si falta decidir sus días (compensacion).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_compensacion_movimientos')) {
            Schema::create('app_compensacion_movimientos', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('policia_id')->index();
                $table->integer('dias');
                $table->string('origen', 20);
                $table->unsignedBigInteger('hoja_id')->nullable()->index();
                $table->text('motivo')->nullable();
                $table->unsignedBigInteger('creado_por_id')->nullable();
                $table->dateTime('creado_en');
                $table->unsignedBigInteger('anulado_por_id')->nullable();
                $table->dateTime('anulado_en')->nullable();
            });
        }
        if (! Schema::hasColumn('app_hojas_horas_extra', 'compensacion')) {
            Schema::table('app_hojas_horas_extra', function (Blueprint $table) {
                $table->string('compensacion', 20)->nullable()->index();
            });
        }

        DB::transaction(function () {
            $anio = now()->year;
            foreach (DB::table('policias')->where('dias_compensacion', '>', 0)->get(['id', 'dias_compensacion']) as $p) {
                // Lo que le quedaba este año sigue igual: a lo de su ficha se le suma lo ya gastado en años anteriores.
                $gastados = DB::table('app_solicitudes_compensacion')->where('solicitante_id', $p->id)->whereIn('estado', ['pendiente_aprobacion', 'aprobada']);
                $total = max((int) $p->dias_compensacion + (clone $gastados)->where('fecha', '<', "{$anio}-01-01")->count(), $gastados->count());
                DB::table('policias')->where('id', $p->id)->update(['dias_compensacion' => $total]);
                DB::table('app_compensacion_movimientos')->insert(['policia_id' => $p->id, 'dias' => $total, 'origen' => 'inicial', 'motivo' => 'Los que tenía en su ficha.', 'creado_en' => now()]);
            }
            foreach (DB::table('app_hojas_horas_extra')->where('estado', 'procesada')->get(['id', 'datos']) as $h) {
                DB::table('app_hojas_horas_extra')->where('id', $h->id)
                    ->update(['compensacion' => DiasCompensacionService::estadoAlProcesar(HojaHorasExtraService::datos($h))]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_hojas_horas_extra', function (Blueprint $table) {
            $table->dropColumn('compensacion');
        });
        Schema::dropIfExists('app_compensacion_movimientos');
    }
};
