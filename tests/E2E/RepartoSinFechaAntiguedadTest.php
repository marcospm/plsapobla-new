<?php

namespace Tests\E2E;

use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use Illuminate\Support\Facades\DB;

/**
 * Si a un agente le falta la fecha de antigüedad, puede no haber un primero claro: 101 va delante de 102 por número, 102 de
 * 103 por número, y 103 de 101 por fecha. La propuesta y la lista tienen que elegir siempre al mismo, o el reparto se
 * quedaría a medias al confirmarlo.
 */
class RepartoSinFechaAntiguedadTest extends E2ETestCase
{
    /** Número de agente de menor a mayor => su fecha. */
    private const AGENTES = [2 => '2020-01-01', 3 => null, 4 => '2017-01-01'];

    /** @var list<string> */
    private static array $f = [];

    protected function preparar(): void
    {
        $desde = date('Y-01-01', strtotime(date('Y-01-01').' +1 year')); // todos en el mismo año
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => date('Y-m-d', strtotime("{$desde} -5 days")), 'hasta' => date('Y-m-d', strtotime("{$desde} +90 days")), 'fase' => 0]);
        foreach (self::AGENTES as $pid => $fecha) {
            DB::table('policias')->where('id', $pid)->update(['fecha_antiguedad' => $fecha]);
        }
        for ($i = 0; $i < 6; $i++) {
            self::$f[] = $f = $this->diaLibreHolgado(3, $desde);
            $desde = date('Y-m-d', strtotime("{$f} +4 days"));
            DB::table(TurnoExtraService::TABLA)->insert(['fecha' => $f, 'turno' => 'dia', 'creado_por_id' => 1, 'creado_en' => now(), 'inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() - 3600)]);
        }
    }

    /** @param  list<int>  $pids  en el orden en que se apuntaron */
    private function apuntar(array $pids): void
    {
        DB::table(TurnoExtraService::TABLA)->update(['policia_asignado_id' => null, 'inscripciones' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'estado' => 'inscrito'], $pids))]);
        $this->app->forgetScopedInstances();
    }

    public function test_01_la_propuesta_y_la_lista_empiezan_por_el_mismo_se_apunten_como_se_apunten(): void
    {
        $primeros = [];
        foreach ([[2, 3, 4], [2, 4, 3], [3, 2, 4], [3, 4, 2], [4, 2, 3], [4, 3, 2]] as $pids) {
            $this->apuntar($pids);
            $sig = app(RepartoExtraService::class)->estado((int) self::$f[0])['siguiente'];
            $p = app(PropuestaRepartoService::class)->calcular((int) self::$f[0]);
            $this->assertCount(6, $p['orden'], 'Los tres pueden hacerlos');
            $this->assertSame((int) $sig['policia']->id, $p['plazas'][$p['orden'][0]]['agente']);
            $primeros[] = (int) $sig['policia']->id;
        }
        $this->assertCount(1, array_unique($primeros), 'No depende de quién se apuntó antes');
    }

    public function test_02_se_confirma_entera(): void
    {
        $this->apuntar([4, 3, 2]);
        $p = app(PropuestaRepartoService::class)->calcular((int) self::$f[0]);
        $agentes = array_map(fn ($x) => $x['agente'], $p['plazas']);
        $this->ok(1, '/turnos-extra/reparto/propuesta', ['anio' => (int) self::$f[0], 'hacer' => 'confirmar', 'huella' => $p['huella'], 'agente' => $agentes, 'propuesto' => $agentes]);
        $this->assertSame(array_values($agentes), array_map(fn ($f) => (int) DB::table(TurnoExtraService::TABLA)->where('fecha', $f)->value('policia_asignado_id'), self::$f));
    }
}
