<?php

use App\Models\Policia;
use App\Services\ApService;
use App\Services\CompensacionService;
use App\Services\VacacionesService;
use App\Support\Ausencias;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Quien ya tiene más AP, vacaciones o días de compensación aprobados o pendientes que su cupo (p. ej. por los ajustes
 * a mano del cuadrante de antes, que no miraban el cupo) pasa a tener un cupo propio igual a lo que ya tiene: así su
 * saldo no queda en negativo y, a partir de ahora, para darle más hay que aumentarle el cupo en su ficha.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('app_cuotas') || ! Schema::hasTable('policias')) {
            return;
        }
        $vac = app(VacacionesService::class);
        $ap = app(ApService::class);

        foreach (Policia::query()->get() as $p) {
            $anios = DB::table(VacacionesService::TABLA)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->pluck('anio')
                ->merge(DB::table(ApService::TABLA)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->get(['anio', 'fecha'])->map(fn ($s) => ApService::anioDe($s)))
                ->filter()->map(fn ($a) => (int) $a)->unique();
            foreach ($anios as $anio) {
                $vacUsados = $vac->diasUsados((int) $p->id, $anio);
                $apUsados = ApService::delAnio(DB::table(ApService::TABLA), $anio)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->count();
                $cambios = [];
                if ($vacUsados > $vac->maxDiasAnuales($p, $anio)) {
                    $cambios['dias_vacaciones'] = $vacUsados;
                }
                if ($apUsados > $ap->totalDias($p, $anio)) {
                    $cambios['dias_ap'] = $apUsados;
                }
                if (! $cambios) {
                    continue;
                }
                $cuota = DB::table('app_cuotas')->where('policia_id', $p->id)->where('anio', $anio)->first();
                if ($cuota) {
                    DB::table('app_cuotas')->where('id', $cuota->id)->update($cambios);
                } else {
                    DB::table('app_cuotas')->insert($cambios + [
                        'id' => app(Ausencias::class)->siguienteId('app_cuotas', 'cuotas'), 'policia_id' => $p->id, 'anio' => $anio,
                        'dias_ap' => $ap->totalDias($p, $anio), 'dias_vacaciones' => $vac->maxDiasAnuales($p, $anio),
                    ]);
                }
                $p->refresh();
                if ($vac->maxDiasAnuales($p, $anio) < $vacUsados || $ap->totalDias($p, $anio) < $apUsados) {
                    // Cupo fijado de otra forma (bloques propios o AP por defecto del agente): se deja como está.
                    Log::warning('Cupo propio: el agente sigue por encima de su cupo', ['policia' => $p->id, 'anio' => $anio]);
                }
                Log::info('Cupo propio para quien ya lo superaba', ['policia' => $p->id, 'anio' => $anio] + $cambios);
            }

            // Compensación: un único saldo por año en la ficha; se sube al año en que más ha gastado.
            $maxComp = DB::table(CompensacionService::TABLA)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)
                ->selectRaw('year(fecha) as anio, count(*) as n')->groupBy('anio')->pluck('n')->max();
            if ($maxComp !== null && (int) $maxComp > (int) $p->dias_compensacion) {
                DB::table('policias')->where('id', $p->id)->update(['dias_compensacion' => (int) $maxComp]);
                Log::info('Cupo propio de compensación para quien ya lo superaba', ['policia' => $p->id, 'dias' => (int) $maxComp]);
            }
        }
    }

    public function down(): void
    {
        // Los cupos subidos se quedan: bajarlos dejaría el saldo en negativo.
    }
};
