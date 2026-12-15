<?php

namespace Tests\E2E;

use App\Services\VacacionesService;
use Illuminate\Support\Facades\DB;

/**
 * Planificar las vacaciones de todos: el admin (o un responsable del cuadrante) las introduce en nombre
 * de cada agente, las comprueba contra las reglas por orden de prioridad y las resuelve una a una.
 *
 * Grupo 2 = ids 5, 6, 7 (Nº 104, 105, 106), con máximo 2 por grupo. Antigüedad: 7 la más antigua,
 * después 5; 6 no tiene fecha y va detrás.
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

    private function solicitud(int $agente, string $fecha): object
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

        // El admin introduce las tres el mismo día, aunque el grupo solo admite 2: se decidirá por prioridad.
        foreach ([6, 5, 7] as $pid) {
            $this->ok(1, self::URL, ['policia_id' => $pid, 'fecha_inicio' => $f, 'fecha_fin' => $f]);
        }
        foreach ([5, 6, 7] as $pid) {
            $s = $this->solicitud($pid, $f);
            $this->assertSame('pendiente_aprobacion', $s->estado);
            $this->assertTrue(DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', '%introducido en tu nombre%')->exists(), "El agente {$pid} debía recibir el aviso");
        }
        $this->assertStringContainsString('solapan', $this->rechazado(1, self::URL, ['policia_id' => 6, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertStringContainsString('pasadas', $this->rechazado(1, self::URL, ['policia_id' => 6, 'fecha_inicio' => $this->dia(-2), 'fecha_fin' => $this->dia(-2)]));
        // La cuenta técnica «admin» no es un agente: ni sale en la lista ni se le pueden poner vacaciones.
        $this->assertStringContainsString('no encontrado', $this->rechazado(1, self::URL, ['policia_id' => 1, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        $this->assertStringNotContainsString('<option value="1"', $this->como(1)->get(self::URL)->getContent());

        // Sin comprobar: lista en orden de prioridad. Al comprobar: propuesta con el motivo.
        $this->puedeVer(1, self::URL."?anio={$anio}")->assertSeeInOrder(['Nº 106', 'Nº 104', 'Nº 105'])->assertDontSee('No cabe');
        $this->puedeVer(1, self::URL."?anio={$anio}&comprobar=1")
            ->assertSeeInOrder(['Nº 106', 'Cabe: aceptar', 'Nº 104', 'Cabe: aceptar', 'Nº 105', 'No cabe: rechazar', 'En el grupo 2 ya hay 2']);
        $propuesta = app(VacacionesService::class)->planificar($anio, true);
        $this->assertSame([7, 5, 6], array_map(fn ($r) => (int) $r['s']->solicitante_id, $propuesta));
        $this->assertSame([true, true, false], array_column($propuesta, 'cabe'));

        // Se resuelven en ese orden: las dos primeras se aceptan; la tercera no cabe al aprobar y se rechaza.
        $v7 = $this->solicitud(7, $f);
        $v5 = $this->solicitud(5, $f);
        $v6 = $this->solicitud(6, $f);
        $this->ok(1, self::URL."/{$v7->id}/aprobar");
        $this->ok(1, self::URL."/{$v5->id}/aprobar");
        $this->assertSame('aprobada', $this->solicitud(5, $f)->estado);
        $this->assertStringContainsString('grupo 2', $this->rechazado(1, self::URL."/{$v6->id}/aprobar"));
        $this->assertStringContainsString('motivo', $this->rechazado(1, self::URL."/{$v6->id}/rechazar", ['motivo' => '']));
        $this->ok(1, self::URL."/{$v6->id}/rechazar", ['motivo' => 'En el grupo 2 ya hay 2 agentes de vacaciones.']);
        $this->assertSame('rechazada', $this->solicitud(6, $f)->estado);
        $this->assertTrue(DB::table('app_notificaciones')->where('user_id', 6)->where('message', 'like', '%rechazada%volver a solicitarlas%')->exists());
        $this->assertSame([], app(VacacionesService::class)->planificar($anio, true));

        // El agente vuelve a introducirlas con otra fecha y se vuelven a validar.
        $f2 = $this->diaFueraDeEnero(5, 3);
        $this->ok(6, '/vacaciones', ['fecha_inicio' => $f2, 'fecha_fin' => $f2]);
        $nueva = $this->solicitud(6, $f2);
        $this->assertSame('pendiente_aprobacion', $nueva->estado);
        $propuesta = app(VacacionesService::class)->planificar((int) $nueva->anio, true);
        $this->assertSame([[(int) $nueva->id, true]], array_map(fn ($r) => [(int) $r['s']->id, $r['cabe']], $propuesta));

        // Un «Responsable del cuadrante» de Configuraciones también planifica y resuelve (aunque 6 no dependa de él).
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [3]]]);
        $this->puedeVer(3, self::URL."?anio={$nueva->anio}&comprobar=1")->assertSee('Comprobar reglas y prioridades');
        $this->puedeVer(3, "/vacaciones/{$nueva->id}");
        $this->ok(3, self::URL."/{$nueva->id}/aprobar");
        $this->assertSame('aprobada', $this->solicitud(6, $f2)->estado);
        $this->assertSame(['vacaciones:'.explode(':', $this->tiposDia(5, $f2)[0])[1]], $this->tiposDia(6, $f2));
        // Sus propias vacaciones no se las aprueba.
        $f3 = $this->diaFueraDeEnero(3, 2);
        $this->ok(1, self::URL, ['policia_id' => 3, 'fecha_inicio' => $f3, 'fecha_fin' => $f3]);
        $this->rechazado(3, self::URL.'/'.$this->solicitud(3, $f3)->id.'/aprobar');
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => null]]);

        $this->assertSame([], $this->erroresDelLog());
    }
}
