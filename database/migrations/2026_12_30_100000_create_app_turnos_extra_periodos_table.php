<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TURNOS = ['app_vacantes', 'turnos_municipales'];

    /**
     * Un periodo de inscripción por cada plazo de turnos extra: sus turnos tienen su propia lista de preferencia, su propio
     * «con cuántos te conformas» y su propio reparto. Los turnos por asignar entran en el del día en que acaba su plazo, y los
     * números que habían dicho los agentes se borran: eran para todos los turnos juntos.
     */
    public function up(): void
    {
        Schema::create('app_turnos_extra_periodos', function (Blueprint $t) {
            $t->id();
            $t->date('dia');
            $t->dateTime('limite');
            $t->dateTime('cerrado_en')->nullable();
            $t->unsignedBigInteger('cerrado_por_id')->nullable();
            $t->json('copia')->nullable();
            $t->dateTime('copia_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->index('dia');
        });
        foreach ([...self::TURNOS, 'turnos_municipales_inscripciones'] as $tabla) {
            Schema::table($tabla, fn (Blueprint $t) => $t->bigInteger('periodo_id')->nullable()->index());
        }

        DB::table('app_turnos_extra_maximos')->delete();
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->bigInteger('periodo_id')->default(0)->after('policia_id'));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->unique(['policia_id', 'periodo_id']));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropUnique(['policia_id']));

        $this->repartirEnPeriodos();
    }

    private function repartirEnPeriodos(): void
    {
        $hoy = now('Europe/Madrid')->format('Y-m-d');
        $filas = DB::table('app_vacantes')->whereNull('policia_asignado_id')->whereNotNull('inscripcion_hasta')->where('fecha', '>=', $hoy)->get(['id', 'inscripcion_hasta'])
            ->map(fn ($v) => ['tabla' => 'app_vacantes', 'id' => $v->id, 'limite' => (string) $v->inscripcion_hasta])
            ->concat(DB::table('turnos_municipales')->where('activo', true)->whereNotNull('inscripcion_hasta')->where('fecha_inicio', '>=', $hoy)->get(['id', 'inscripcion_hasta'])
                ->map(fn ($t) => ['tabla' => 'turnos_municipales', 'id' => $t->id, 'limite' => (string) $t->inscripcion_hasta]));

        $madrid = new DateTimeZone('Europe/Madrid');
        $filas->groupBy(fn (array $f) => (new DateTimeImmutable($f['limite'], new DateTimeZone('UTC')))->setTimezone($madrid)->format('Y-m-d'))->sortKeys()
            ->each(function (Collection $delDia, string $dia) {
                $periodo = DB::table('app_turnos_extra_periodos')->insertGetId(['dia' => $dia, 'limite' => $delDia->max('limite'), 'creado_en' => now()]);
                foreach (self::TURNOS as $tabla) {
                    DB::table($tabla)->whereIn('id', $delDia->where('tabla', $tabla)->pluck('id'))->update(['periodo_id' => $periodo]);
                }
            });
    }

    public function down(): void
    {
        DB::table('app_turnos_extra_maximos')->delete();
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->unique('policia_id'));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropUnique(['policia_id', 'periodo_id']));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropColumn('periodo_id'));
        foreach ([...self::TURNOS, 'turnos_municipales_inscripciones'] as $tabla) {
            Schema::table($tabla, function (Blueprint $t) {
                $t->dropIndex(['periodo_id']);
                $t->dropColumn('periodo_id');
            });
        }
        Schema::dropIfExists('app_turnos_extra_periodos');
    }
};
