<?php

namespace Tests\E2E;

use App\Services\AusenciaDesdeCuadrante;
use App\Support\AppState;
use App\Support\CuadranteRepository;
use Illuminate\Support\Facades\DB;

/**
 * AP, vacaciones, compensación y bajas puestas por el admin desde el cuadrante general son otra vía para lo mismo que
 * «en nombre de otro agente» de su apartado: mismas reglas, aprobadas, en su lista y con su color en el cuadrante (sin
 * marca de ajuste). Si luego se pone otra cosa en ese día, la solicitud deja de cubrirlo. Los ajustes de antes (que
 * solo cambiaban el cuadrante) se pasan a sus listas.
 */
class AusenciaDesdeCuadranteTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** @return array<string, mixed> */
    private function celda(string $f): array
    {
        $this->app->forgetScopedInstances();

        return collect(app(CuadranteRepository::class)->vistaMensual((int) substr($f, 0, 4), (int) substr($f, 5, 2), $this->dia(0))['filas'])
            ->firstWhere('policiaId', self::AGENTE)['celdas'][(int) substr($f, 8, 2)];
    }

    public function test_un_ap_desde_el_cuadrante_sigue_las_reglas_del_apartado_y_sale_en_su_lista(): void
    {
        [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(10));
        $ajuste = ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'ap'];

        // Las reglas del apartado: motivo de 5 caracteres y antelación máxima.
        $this->assertStringContainsString('motivo', $this->rechazado(1, '/cuadrantes/ajuste', $ajuste + ['motivo' => 'x']));
        [$lejos] = $this->diaTrabajo(self::AGENTE, $this->dia(60));
        $this->rechazado(1, '/cuadrantes/ajuste', ['fecha' => $lejos, 'motivo' => 'Asunto familiar'] + $ajuste);
        $this->assertSame(0, DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->count());

        $this->ok(1, '/cuadrantes/ajuste', $ajuste + ['motivo' => 'Asunto familiar']);
        $ap = $this->ultimo('app_solicitudes_ap');
        $this->assertSame([self::AGENTE, $f, $turno, 'aprobada', 1, 1, 'Asunto familiar'], [(int) $ap->solicitante_id, substr($ap->fecha, 0, 10), $ap->turno,
            $ap->estado, (int) $ap->registrado_por_id, (int) $ap->aprobada_por_id, $ap->motivo]);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', self::AGENTE)->where('message', 'like', 'Se te ha registrado un AP%')->exists());
        $this->assertStringContainsString('ya sale en la lista de AP', $this->ultimoAviso);

        // En su lista y en el cuadrante con su color, sin marca de ajuste.
        $this->puedeVer(1, '/ap')->assertSee("/ap/{$ap->id}", false);
        $this->puedeVer(self::AGENTE, '/ap')->assertSee("/ap/{$ap->id}", false);
        $this->puedeVer(1, "/ap/{$ap->id}")->assertSee('Registrada en nombre del agente por');
        $this->assertSame('celda-ap', $this->celda($f)['clase']);
        $this->assertArrayNotHasKey('manual', $this->celda($f));

        // Otra vez AP ese día: ya tiene uno (regla del apartado).
        $this->rechazado(1, '/cuadrantes/ajuste', $ajuste + ['motivo' => 'Asunto familiar']);

        // Cancelarlo desde la lista devuelve el turno.
        $this->ok(1, "/ap/{$ap->id}/cancelar", ['motivo' => 'Ya no hace falta']);
        $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(self::AGENTE, $f));
    }

    public function test_poner_otra_cosa_en_el_dia_cancela_la_compensacion_y_en_un_libre_no_se_puede(): void
    {
        $this->rechazado(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $this->diaLibre(self::AGENTE, $this->dia(20)), 'modo' => 'compensacion']);

        DB::table('policias')->where('id', self::AGENTE)->update(['dias_compensacion' => 5]);
        [$f, $turno] = $this->diaCompensable(self::AGENTE, $this->dia(20));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'compensacion']);
        $c = $this->ultimo('app_solicitudes_compensacion');
        $this->assertSame(['aprobada', 1, 0], [$c->estado, (int) $c->registrado_por_id, (int) $c->desde_cuadrante]);
        $this->assertSame(["compensacion:{$turno}"], $this->tiposDia(self::AGENTE, $f));

        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => 'doble']);
        $this->assertSame('cancelada', DB::table('app_solicitudes_compensacion')->where('id', $c->id)->value('estado'));
    }

    public function test_vacaciones_de_varios_dias_son_una_solicitud_y_se_parten_si_se_cambia_un_dia(): void
    {
        // Un tramo libre · Día · Tarde · libre: dos servicios.
        [$dia] = $this->diaTrabajo(self::AGENTE, $this->dia(40));
        if ($this->tiposDia(self::AGENTE, $dia) !== ['trabajo:dia']) {
            [$dia] = $this->diaTrabajo(self::AGENTE, $this->dia(40), 1);
        }
        $desde = date('Y-m-d', strtotime("{$dia} -1 day"));
        $tarde = date('Y-m-d', strtotime("{$dia} +1 day"));
        $hasta = date('Y-m-d', strtotime("{$dia} +2 day"));

        $this->ok(1, '/cuadrantes/ajuste/varios', ['policias' => [self::AGENTE], 'desde' => $desde, 'hasta' => $hasta, 'modo' => 'vacaciones']);
        $v = DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->where('estado', 'aprobada')->get();
        $this->assertCount(1, $v);
        $this->assertSame([$desde, $hasta, 2, 1], [substr($v[0]->fecha_inicio, 0, 10), substr($v[0]->fecha_fin, 0, 10), (int) $v[0]->dias_bloque, (int) $v[0]->registrado_por_id]);
        $this->puedeVer(1, '/vacaciones')->assertSee("/vacaciones/{$v[0]->id}", false);
        // La búsqueda por número también va en vacaciones, que no tienen motivo (en estado pendiente salían con error).
        $num = DB::table('policias')->where('id', self::AGENTE)->value('numero_interno');
        $this->puedeVer(1, "/vacaciones?texto={$num}")->assertSee("/vacaciones/{$v[0]->id}", false);
        $this->puedeVer(1, "/vacaciones?texto={$num}&estado=pendiente_aprobacion")->assertDontSee("/vacaciones/{$v[0]->id}\"", false);
        $this->puedeVer(1, "/ap?texto={$num}");

        // El Día pasa a libre: queda la tarde (el libre de antes no tiene servicio y no queda solo).
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $dia, 'modo' => 'libre']);
        $s = DB::table('app_solicitudes_vacaciones')->where('id', $v[0]->id)->first();
        $this->assertSame([$tarde, $hasta, 1, 'aprobada'], [substr($s->fecha_inicio, 0, 10), substr($s->fecha_fin, 0, 10), (int) $s->dias_bloque, $s->estado]);
        $this->assertSame(1, DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->where('estado', 'aprobada')->count());
    }

    public function test_los_ajustes_de_antes_pasan_a_sus_listas_una_sola_vez(): void
    {
        // Como lo dejaba el ajuste de antes: el día sustituido y el ajuste guardado, sin solicitud.
        $antiguo = function (string $f, string $modo, string $motivo = '') {
            $filas = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
                ->where('c.policia_id', self::AGENTE)->where('d.fecha', $f)->get(['d.*']);
            $antes = $filas->map(fn ($d) => ['cuadranteId' => (int) $d->cuadrante_id, 'tipo' => $d->tipo, 'turno' => $d->turno])->all();
            DB::table('app_cuadrante_dias')->whereIn('id', $filas->pluck('id'))->update(['tipo' => $modo, 'turno' => null]);
            DB::table('app_cuadrante_dias')->whereIn('id', $filas->pluck('id')->slice(1))->delete();
            $pl = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true);
            $pl['meta']['ajustesManuales'][self::AGENTE."|{$f}"] = ['modo' => $modo, 'motivo' => $motivo, 'at' => '2026-12-01T10:00:00+01:00', 'actorId' => 1, 'antes' => $antes];
            DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => json_encode($pl)]);

            return $antes[0]['tipo'] === 'trabajo' ? "trabajo:{$antes[0]['turno']}" : $antes[0]['tipo'];
        };
        [$fAp] = $this->diaTrabajo(self::AGENTE, $this->dia(70));
        $tipoAp = $antiguo($fAp, 'ap', 'Médico');
        $v1 = $this->dia(80);
        $v2 = $this->dia(81);
        $antiguo($v1, 'vacaciones');
        $antiguo($v2, 'vacaciones');
        $this->app->forgetScopedInstances();

        $this->assertSame(['ap' => 1, 'compensacion' => 0, 'vacaciones' => 1, 'baja' => 0], app(AusenciaDesdeCuadrante::class)->pasarAjustesExistentes());
        $ap = DB::table('app_solicitudes_ap')->where('solicitante_id', self::AGENTE)->where('fecha', $fAp)->first();
        $this->assertSame(['aprobada', 'Médico', 1, 1], [$ap->estado, $ap->motivo, (int) $ap->registrado_por_id, (int) $ap->desde_cuadrante]);
        $vac = DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->where('desde_cuadrante', true)->first();
        $this->assertSame([$v1, $v2, 2], [substr($vac->fecha_inicio, 0, 10), substr($vac->fecha_fin, 0, 10), (int) $vac->dias_bloque]);
        $this->assertSame('2026-12-01', substr($vac->aprobada_en, 0, 10));

        // Repetirlo no duplica.
        $this->assertSame(['ap' => 0, 'compensacion' => 0, 'vacaciones' => 0, 'baja' => 0], app(AusenciaDesdeCuadrante::class)->pasarAjustesExistentes());

        // Cancelar el AP desde la lista devuelve el día a como estaba antes del ajuste.
        $this->ok(1, "/ap/{$ap->id}/cancelar", ['motivo' => 'Era un error']);
        $this->assertSame([$tipoAp], $this->tiposDia(self::AGENTE, $fAp));
        $this->app->forgetScopedInstances();
        $this->assertArrayNotHasKey(self::AGENTE."|{$fAp}", app(AppState::class)->meta()['ajustesManuales'] ?? []);
    }
}
