<?php

use App\Models\Policia;
use App\Services\ApService;
use App\Services\VacacionesService;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\Reglas;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quien tiene más vacaciones o AP que el cupo de la plantilla (los ajustes a mano de antes no miraban el cupo) queda
 * con cupo propio, como si el administrador se lo hubiera puesto en su ficha de Policías: vacaciones en bloques
 * (bloques × días por bloque = los días que ya tiene, los del año en que más tiene) y días de AP / año. Sale la marca
 * de «cupo propio» y queda en Auditoría a nombre del administrador. A partir de ahora las reglas ya no dejan pasarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('policias') || ! Schema::hasTable('app_auditoria')) {
            return;
        }
        $admin = Policia::query()->whereRaw("lower(coalesce(username,'')) = 'admin'")->first()
            ?? Policia::query()->get()->first(fn (Policia $p) => $p->isAdmin());
        if (! $admin) {
            return;
        }
        $reglas = app(Reglas::class);
        $plantillaVac = $reglas->vacaciones();
        $plantillaAp = $reglas->ap()['diasApDefecto'];
        $vac = app(VacacionesService::class);

        foreach (Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get() as $p) {
            $aniosVac = DB::table(VacacionesService::TABLA)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->pluck('anio')->filter()->unique();
            $maxVac = (int) $aniosVac->map(fn ($a) => $vac->diasUsados((int) $p->id, (int) $a))->max();
            $maxAp = (int) DB::table(ApService::TABLA)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->get(['anio', 'fecha'])
                ->countBy(fn ($s) => ApService::anioDe($s))->max();

            $cambios = [];
            $propioVac = $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null
                ? (int) $p->bloques_anuales_defecto * (int) $p->dias_por_bloque : null;
            if ($maxVac > ($propioVac ?? $plantillaVac['diasVacacionesDefecto'])) {
                $porBloque = $maxVac % $plantillaVac['diasPorBloque'] === 0 ? $plantillaVac['diasPorBloque'] : 1;
                $cambios['dias_por_bloque'] = $porBloque;
                $cambios['bloques_anuales_defecto'] = intdiv($maxVac, $porBloque);
            }
            if ($maxAp > ($p->dias_ap_defecto !== null ? (int) $p->dias_ap_defecto : $plantillaAp)) {
                $cambios['dias_ap_defecto'] = $maxAp;
            }
            if (! $cambios) {
                continue;
            }

            ComoUsuario::run($admin, function () use ($admin, $p, $cambios, $maxVac, $maxAp) {
                DB::table('policias')->where('id', $p->id)->update($cambios + ['actualizado_en' => now()]);
                // Como al guardar la ficha: las cuotas por año ya guardadas, con el cupo nuevo.
                $cuotas = array_filter(['dias_vacaciones' => isset($cambios['dias_por_bloque']) ? $maxVac : null, 'dias_ap' => isset($cambios['dias_ap_defecto']) ? $maxAp : null], fn ($v) => $v !== null);
                DB::table('app_cuotas')->where('policia_id', $p->id)->update($cuotas);

                $num = $p->numero_interno ?: $p->username;
                $partes = [];
                if (isset($cambios['dias_por_bloque'])) {
                    $partes[] = "vacaciones {$maxVac} días/año ({$cambios['bloques_anuales_defecto']} bloques de {$cambios['dias_por_bloque']})";
                }
                if (isset($cambios['dias_ap_defecto'])) {
                    $partes[] = "AP {$maxAp} días/año";
                }
                DB::table('app_auditoria')->insert(['accion' => 'update', 'actor_id' => $admin->id, 'actor_label' => $admin->nombre ?: $admin->username,
                    'objetivo_id' => $p->id, 'objetivo_label' => "Nº {$num}",
                    'resumen' => "Cupo propio de Nº {$num}: ".implode(' · ', $partes).'. Igual a los días que ya tenía (ajustes a mano del cuadrante de antes, sin cupo).',
                    'detalle' => json_encode(['antes' => ['dias_por_bloque' => $p->dias_por_bloque, 'bloques_anuales_defecto' => $p->bloques_anuales_defecto, 'dias_ap_defecto' => $p->dias_ap_defecto], 'despues' => $cambios]),
                    'canal' => 'app']);
            });
        }
    }

    public function down(): void
    {
        // El cupo propio se queda: quitarlo dejaría el saldo en negativo. Se quita desde la ficha si hace falta.
    }
};
