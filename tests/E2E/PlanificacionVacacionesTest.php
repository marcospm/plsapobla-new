<?php

namespace Tests\E2E;

use App\Services\VacacionesService;
use Illuminate\Support\Facades\DB;

/**
 * Planificar las vacaciones de todos: lo que el admin (o un responsable del cuadrante) introduce en nombre de un agente
 * queda aprobado si cumple las reglas; lo que piden los agentes se comprueba por orden de prioridad y se resuelve una a una.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106), con máximo 2 por grupo. Fechas de antigüedad: 7 la más antigua,
 * después 5; 6 no tiene fecha, así que frente a 7 manda el número y va delante (Nº 105 antes que Nº 106).
 */
class PlanificacionVacacionesTest extends E2ETestCase
{
    private const URL = '/vacaciones/planificacion';

    protected function preparar(): void
    {
        DB::table('policias')->where('id', 7)->update(['fecha_antiguedad' => '2005-03-01']);
        DB::table('policias')->where('id', 5)->update(['fecha_antiguedad' => '2010-06-15']);
        DB::table('policias')->where('id', 6)->update(['fecha_antiguedad' => null]);
    }

    /** Día de trabajo del agente lejos de Sant Antoni (enero). */
    private function diaFueraDeEnero(int $pid, int $saltar = 0): string
    {
        for ($i = $saltar; $i < $saltar + 60; $i++) {
            [$f] = $this->diaTrabajo($pid, $this->dia(60), $i);
            if (substr($f, 5, 2) !== '01') {
                return $f;
            }
        }
        $this->fail('Sin día de trabajo del agente {$pid} fuera de enero');
    }

    private function solicitud(int $agente, string $fecha): ?object
    {
        return DB::table(VacacionesService::TABLA)->where('solicitante_id', $agente)->where('fecha_inicio', $fecha)->orderByDesc('id')->first();
    }

    public function test_01_introducir_comprobar_y_resolver_por_prioridad(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(379), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(379), 'fase' => 3]);
        $f = $this->diaFueraDeEnero(5);
        $anio = (int) substr($f, 0, 4);
        foreach ([5, 6, 7] as $pid) {
            $this->assertSame('trabajo', explode(':', $this->tiposDia($pid, $f)[0])[0], "El agente {$pid} debía trabajar el {$f}");
        }

        // Un agente cualquiera ni ve la planificación ni introduce vacaciones de otros.
        $this->noPuedeVer(3, self::URL);
        $this->rechazado(3, self::URL, ['policia_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f]);
        $this->puedeVer(1, '/vacaciones')->assertSee('Planificar vacaciones de todos');
        $this->como(3)->get('/vacaciones')->assertDontSee('Planificar vacaciones de todos');

        // Introducidas por el admin en nombre de cada agente: aprobadas y aplicadas al guardarlas, con el aviso al agente.
        foreach ([6, 5] as $pid) {
            $this->ok(1, self::URL, ['policia_id' => $pid, 'fecha_inicio' => $f, 'fecha_fin' => $f]);
            $this->assertSame('aprobada', $this->solicitud($pid, $f)->estado);
            $this->assertSame('vacaciones', explode(':', $this->tiposDia($pid, $f)[0])[0]);
            $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', 'Se te han registrado vacaciones%las ha registrado y aprobado Nº%')->exists(), "El agente {$pid} debía recibir el aviso");
        }
        // La tercera no cabe (máximo 2 por grupo): no se guarda y se dice por qué.
        $this->assertStringContainsString('grupo 2', $this->rechazado(1, self::URL, ['policia_id' => 7, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertNull($this->solicitud(7, $f));
        $this->assertStringContainsString('solapan', $this->rechazado(1, self::URL, ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertStringContainsString('pasadas', $this->rechazado(1, self::URL, ['policia_id' => 6, 'fecha_inicio' => $this->dia(-2), 'fecha_fin' => $this->dia(-2)]));
        // La cuenta técnica «admin» no es un agente: ni sale en la lista ni se le pueden poner vacaciones.
        $this->assertStringContainsString('no encontrado', $this->rechazado(1, self::URL, ['policia_id' => 1, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertStringNotContainsString('<option value="1"', $this->como(1)->get(self::URL)->getContent());
        $this->assertSame([], app(VacacionesService::class)->planificar($anio, true), 'Las introducidas por el admin no quedan pendientes');

        // Las que pide el agente sí quedan pendientes y se resuelven por prioridad.
        $f2 = $this->diaFueraDeEnero(5, 3);
        $this->ok(7, '/vacaciones', ['fecha_inicio' => $f2, 'fecha_fin' => $f2]);
        $this->ok(6, '/vacaciones', ['fecha_inicio' => $f2, 'fecha_fin' => $f2]);
        $v7 = $this->solicitud(7, $f2);
        $v6 = $this->solicitud(6, $f2);
        $this->assertSame('pendiente_aprobacion', $v6->estado);
        $this->puedeVer(1, self::URL."?anio={$v6->anio}")->assertDontSee('No cabe');
        $propuesta = app(VacacionesService::class)->planificar((int) $v6->anio, true);
        $this->assertSame([[(int) $v6->id, true], [(int) $v7->id, true]], array_map(fn ($r) => [(int) $r['s']->id, $r['cabe']], $propuesta), 'Al 105 le falta la fecha: manda el número y va antes que el 106');
        $this->ok(1, self::URL."/{$v7->id}/aprobar");
        $this->assertStringContainsString('motivo', $this->rechazado(1, self::URL."/{$v6->id}/rechazar", ['motivo' => '']));
        $this->ok(1, self::URL."/{$v6->id}/rechazar", ['motivo' => 'Prefiero otra fecha para el grupo.']);
        $this->assertSame('rechazada', $this->solicitud(6, $f2)->estado);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 6)->where('message', 'like', '%rechazada%volver a solicitarlas%')->exists());

        // Un «Responsable del cuadrante» de Configuraciones también las introduce aprobadas y resuelve las pendientes.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [3]]]);
        $f4 = $this->diaFueraDeEnero(5, 6);
        $this->ok(6, '/vacaciones', ['fecha_inicio' => $f4, 'fecha_fin' => $f4]);
        $nueva = $this->solicitud(6, $f4);
        $this->puedeVer(3, self::URL."?anio={$nueva->anio}&comprobar=1")->assertSee('Comprobar reglas y prioridades');
        $this->puedeVer(3, "/vacaciones/{$nueva->id}");
        $this->ok(3, self::URL."/{$nueva->id}/aprobar");
        $this->assertSame('aprobada', $this->solicitud(6, $f4)->estado);
        $f5 = $this->diaFueraDeEnero(5, 9);
        $this->ok(3, self::URL, ['policia_id' => 7, 'fecha_inicio' => $f5, 'fecha_fin' => $f5]);
        $this->assertSame('aprobada', $this->solicitud(7, $f5)->estado);
        // Las suyas propias quedan pendientes y se las puede aprobar él cuando quiera.
        $f3 = $this->diaFueraDeEnero(3, 2);
        $this->ok(3, self::URL, ['policia_id' => 3, 'fecha_inicio' => $f3, 'fecha_fin' => $f3]);
        $this->assertSame('pendiente_aprobacion', $this->solicitud(3, $f3)->estado);
        $this->ok(3, self::URL.'/'.$this->solicitud(3, $f3)->id.'/aprobar');
        $this->assertSame('aprobada', $this->solicitud(3, $f3)->estado);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => null]]);
        $this->assertSame([], $this->erroresDelLog());
    }
}
