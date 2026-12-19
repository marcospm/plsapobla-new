<?php

namespace Tests\E2E;

use App\Services\VacacionesService;
use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vacaciones con varios días o tramos del año en un mismo envío (una solicitud por tramo), por el agente y desde
 * «Planificar vacaciones», donde avisar al agente es opcional.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106).
 */
class VacacionesVariosTramosTest extends E2ETestCase
{
    private const PLANIFICAR = '/vacaciones/planificacion';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(379), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(379), 'fase' => 3]);
    }

    /**
     * Tres tramos del agente que no se pisan, fuera de enero (Sant Antoni) y cada uno dentro de un mismo año:
     * un día suelto, dos días de trabajo seguidos y otro día suelto.
     *
     * @return list<array{inicio: string, fin: string}>
     */
    private function tresTramos(int $pid, int $desde): array
    {
        $tramos = [];
        $k = 0;
        while (count($tramos) < 3 && $k < 300) {
            [$ini] = $this->diaTrabajo($pid, $this->dia($desde), $k);
            [$fin] = count($tramos) === 1 ? $this->diaTrabajo($pid, $this->dia($desde), $k + 1) : [$ini];
            $k += count($tramos) === 1 ? 2 : 1;
            $ultimo = end($tramos);
            if (substr($ini, 5, 2) === '01' || substr($fin, 5, 2) === '01' || substr($ini, 0, 4) !== substr($fin, 0, 4) || ($ultimo && $ini <= $ultimo['fin'])) {
                continue;
            }
            $tramos[] = ['inicio' => $ini, 'fin' => $fin];
            $k += 8;
        }
        $this->assertCount(3, $tramos, "Sin tres tramos de trabajo para el agente {$pid}");

        return $tramos;
    }

    private function vacacionesDe(int $pid): Collection
    {
        return DB::table(VacacionesService::TABLA)->where('solicitante_id', $pid)->orderBy('fecha_inicio')->get();
    }

    private function avisos(int $pid, string $como): int
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', $como)->count();
    }

    public function test_01_el_agente_pide_varios_tramos_de_una_vez(): void
    {
        $tramos = $this->tresTramos(7, 40);
        $html = $this->puedeVer(7, '/vacaciones/nueva')->getContent();
        $this->assertStringContainsString('data-periodos', $html);
        $this->assertStringContainsString('Añadir otro día o tramo', $html);

        // Si un tramo no cabe (fecha pasada), no se guarda ninguno y se dice cuál.
        $error = $this->rechazado(7, '/vacaciones', ['periodos' => [$tramos[0], ['inicio' => $this->dia(-3), 'fin' => '']]]);
        $this->assertStringContainsString('Tramo el '.Fechas::corta($this->dia(-3)), $error);
        $this->assertStringContainsString('No se ha guardado ningún tramo', $error);
        // Dos tramos que se pisan no se pueden enviar.
        $this->assertStringContainsString('se pisan', $this->rechazado(7, '/vacaciones', ['periodos' => [$tramos[1], ['inicio' => $tramos[1]['fin'], 'fin' => '']]]));
        $this->assertCount(0, $this->vacacionesDe(7));

        // Los tres, en cualquier orden y con el «hasta» vacío en los días sueltos: una solicitud por tramo.
        $antes = DB::table('app_notificaciones')->count();
        $this->ok(7, '/vacaciones', ['periodos' => [
            ['inicio' => $tramos[2]['inicio'], 'fin' => ''], $tramos[1], ['inicio' => $tramos[0]['inicio'], 'fin' => ''], ['inicio' => '', 'fin' => ''],
        ]]);
        $this->assertStringContainsString('3 tramos de vacaciones enviados', $this->ultimoAviso);
        $lista = $this->vacacionesDe(7);
        $this->assertCount(3, $lista);
        $this->assertSame(array_column($tramos, 'inicio'), $lista->map(fn ($s) => substr($s->fecha_inicio, 0, 10))->all());
        $this->assertSame(array_column($tramos, 'fin'), $lista->map(fn ($s) => substr($s->fecha_fin, 0, 10))->all());
        $this->assertSame(['pendiente_aprobacion'], $lista->pluck('estado')->unique()->values()->all());
        $this->assertSame(4, (int) $lista->sum('dias_bloque'), 'Un día + dos días + un día');

        // A quien aprueba le llega un solo aviso con los tres tramos, no uno por tramo.
        $nuevos = DB::table('app_notificaciones')->where('message', 'like', '%solicita vacaciones%')->count();
        $this->assertGreaterThan(0, $nuevos);
        $this->assertSame($nuevos, DB::table('app_notificaciones')->where('message', 'like', '%solicita vacaciones en 3 tramos%')->count());
        $this->assertGreaterThan($antes, DB::table('app_notificaciones')->count());

        // Cada tramo se aprueba por separado.
        $this->ok(1, '/vacaciones/'.$lista[0]->id.'/aprobar');
        $this->assertSame(['aprobada', 'pendiente_aprobacion', 'pendiente_aprobacion'], $this->vacacionesDe(7)->pluck('estado')->all());
        $this->assertSame('vacaciones', explode(':', $this->tiposDia(7, $tramos[0]['inicio'])[0])[0]);

        // Un solo tramo sigue como siempre: lleva a la solicitud.
        $otro = $this->tresTramos(7, 200)[0];
        $r = $this->como(7)->post('/vacaciones', ['periodos' => [['inicio' => $otro['inicio'], 'fin' => '']]]);
        $r->assertRedirect(route('vacaciones.show', (int) $this->ultimo(VacacionesService::TABLA)->id));
    }

    public function test_02_planificar_varios_tramos_sin_avisar_al_agente(): void
    {
        $tramos = $this->tresTramos(6, 60);
        $html = $this->puedeVer(1, self::PLANIFICAR)->getContent();
        $this->assertStringContainsString('Avisar al agente de que están aprobadas', $html);

        $this->ok(1, self::PLANIFICAR, ['policia_id' => 6, 'periodos' => $tramos, 'avisar_enviado' => 1]);
        $this->assertStringContainsString('3 tramos de vacaciones introducidos, aprobados y aplicados', $this->ultimoAviso);
        $this->assertStringContainsString('No se ha avisado al agente', $this->ultimoAviso);
        $this->assertSame(['aprobada'], $this->vacacionesDe(6)->pluck('estado')->unique()->values()->all());
        foreach ($tramos as $t) {
            $this->assertSame('vacaciones', explode(':', $this->tiposDia(6, $t['fin'])[0])[0]);
        }
        $this->assertSame(0, $this->avisos(6, '%aprobadas%'), 'Sin marcar «Avisar», el agente no recibe nada');

        // Un solo tramo sin avisar, tampoco.
        $uno = $this->tresTramos(6, 250)[0];
        $this->ok(1, self::PLANIFICAR, ['policia_id' => 6, 'periodos' => [$uno], 'avisar_enviado' => 1]);
        $this->assertStringContainsString('No se ha avisado al agente', $this->ultimoAviso);
        $this->assertSame(0, $this->avisos(6, '%aprobadas%'));
    }

    public function test_03_planificar_varios_tramos_avisando_manda_un_solo_aviso(): void
    {
        $tramos = $this->tresTramos(5, 120);
        $this->ok(1, self::PLANIFICAR, ['policia_id' => 5, 'periodos' => $tramos, 'avisar_enviado' => 1, 'avisar' => 1]);
        $this->assertStringContainsString('Se ha avisado al agente', $this->ultimoAviso);
        $this->assertCount(3, $this->vacacionesDe(5));
        $this->assertSame(1, $this->avisos(5, 'Se te han registrado vacaciones %las ha registrado y aprobado%'), 'Un solo aviso con todos los tramos');
        $this->assertSame(1, $this->avisos(5, '% y %'), 'El aviso enumera los tramos');

        // Si uno de los tramos no cabe (ya tiene vacaciones esos días), no se introduce ninguno.
        $nuevo = $this->tresTramos(5, 300)[0];
        $error = $this->rechazado(1, self::PLANIFICAR, ['policia_id' => 5, 'periodos' => [$nuevo, $tramos[1]], 'avisar_enviado' => 1, 'avisar' => 1]);
        $this->assertStringContainsString('No se ha guardado ningún tramo', $error);
        $this->assertCount(3, $this->vacacionesDe(5));

        // Un agente no introduce vacaciones de otros, ni con varios tramos.
        $this->rechazado(3, self::PLANIFICAR, ['policia_id' => 5, 'periodos' => [$nuevo], 'avisar_enviado' => 1]);
        $this->assertCount(3, $this->vacacionesDe(5));
    }

    public function test_04_la_vista_previa_de_dias_es_del_agente_elegido_solo_para_quien_planifica(): void
    {
        [$f] = $this->diaTrabajo(6, $this->dia(30));
        $libre6 = $this->como(1)->getJson("/vacaciones/turnos?fecha={$f}&policia_id=6")->json('periodo');
        $this->assertTrue($libre6['ok'], 'Para quien planifica, la vista previa es la del agente elegido');
        $this->assertSame(1, $libre6['servicios']);

        // Un agente no puede mirar el cuadrante de otro: se le enseña el suyo.
        $propio = $this->como(3)->getJson("/vacaciones/turnos?fecha={$f}")->json('periodo');
        $this->assertSame($propio, $this->como(3)->getJson("/vacaciones/turnos?fecha={$f}&policia_id=6")->json('periodo'));
    }
}
