<?php

namespace Tests\E2E;

use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Los avisos de turnos extra llegan solo a quien le dicen algo: los apuntados y los asignados. Los de un turno nuevo o una plaza que vuelve a quedar libre, a todos. */
class AvisosSoloRelevantesTest extends E2ETestCase
{
    /** Tiene el turno extra. */
    private const ASIGNADO = 6;

    /** Se apunta. */
    private const APUNTADO = 7;

    /** Del otro grupo: ni se apunta ni se le asigna. */
    private const AJENO = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-5), 'hasta' => $this->dia(150), 'fase' => 3]);
    }

    /** @return array<int, list<string>> agente => mensajes, de los avisos que deja $accion */
    private function avisosDe(\Closure $accion): array
    {
        DB::table('app_notificaciones')->delete();
        $accion();

        return DB::table('app_notificaciones')->orderBy('user_id')->get(['user_id', 'message'])->groupBy('user_id')->map(fn ($l) => $l->pluck('message')->all())->all();
    }

    private function publicar(string $f, int $plazas = 2, string $municipio = 'Sa Pobla'): string
    {
        $this->ok(1, '/turnos-extra', ['municipio' => $municipio, 'inscripcion_hasta' => $this->plazo(), 'plazas' => $plazas, 'motivo' => 'Refuerzo', 'fecha' => $f]
            + ($municipio === 'Sa Pobla' ? ['modalidad' => 'turno12', 'turno' => 'dia'] : ['modalidad' => 'rango', 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00']));

        return $municipio === 'Sa Pobla' ? 'local-'.$this->ultimo('app_vacantes')->id : 'mun-'.$this->ultimo('turnos_municipales')->id;
    }

    /** Turno extra con un asignado y un apuntado. */
    private function conAsignadoYApuntado(string $f): string
    {
        $ref = $this->publicar($f);
        $this->ok(self::APUNTADO, "/turnos-extra/{$ref}/apuntarse");
        $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::ASIGNADO, 'manual' => 1, 'forzar' => 1, 'motivo' => 'Prueba de avisos']);

        return $ref;
    }

    public function test_un_turno_nuevo_o_que_se_vuelve_a_abrir_se_anuncia_a_todos(): void
    {
        $f = $this->diaLibreHolgado(self::ASIGNADO, $this->dia(20));
        foreach (['Sa Pobla', 'Muro'] as $i => $municipio) {
            $dia = $i === 0 ? $f : $this->diaLibreHolgado(self::ASIGNADO, $this->dia(35));
            DB::table('app_cuadrante_dias')->where('fecha', $dia)->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', self::AJENO)->select('id'))->update(['tipo' => 'trabajo', 'turno' => 'dia']);
            DB::table('app_cuadrante_dias')->where('fecha', $dia)->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', self::APUNTADO)->select('id'))->update(['tipo' => 'vacaciones', 'turno' => 'dia']);
            $ref = '';
            $avisos = $this->avisosDe(function () use ($dia, $municipio, &$ref) {
                $ref = $this->publicar($dia, 1, $municipio);
            });
            foreach ([self::ASIGNADO, self::AJENO, self::APUNTADO] as $pid) {
                $this->assertStringContainsString('Nuevo turno extra', $avisos[$pid][0] ?? '', "{$municipio}: el turno nuevo llega a todos");
            }
            $this->terminarPlazo($ref);
            $avisos = $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/reanunciar", ['inscripcion_hasta' => $this->plazo()]));
            foreach ([self::ASIGNADO, self::AJENO, self::APUNTADO] as $pid) {
                $this->assertStringContainsString('Plaza libre de nuevo', $avisos[$pid][0] ?? '', "{$municipio}: la plaza que se reabre, también");
            }
        }
    }

    public function test_al_cambiar_o_eliminar_un_turno_solo_se_avisa_una_vez_a_apuntados_y_asignados(): void
    {
        $f = $this->diaLibreHolgado(self::ASIGNADO, $this->dia(60));
        $ref = $this->conAsignadoYApuntado($f);
        $limite = (new \DateTimeImmutable(DB::table('app_vacantes')->where('id', substr($ref, 6))->value('inscripcion_hasta'), new \DateTimeZone('UTC')))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i');
        $datos = ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 3, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $limite];

        // Más plazas: al asignado no le cambia nada.
        $avisos = $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/editar", $datos));
        $this->assertSame([self::APUNTADO], array_keys($avisos));
        $this->assertSame('Ha cambiado un turno extra al que te apuntaste: Día (06:00–18:00) el '.Fechas::corta($f).' (3 plazas).', $avisos[self::APUNTADO][0]);

        // Guardar sin cambiar nada: nadie.
        $this->assertSame([], $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/editar", $datos)));

        // Otro horario: los dos, una vez cada uno.
        $avisos = $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/editar", ['modalidad' => 'rango', 'hora_inicio' => '08:00', 'hora_fin' => '14:00'] + $datos));
        $this->assertSame([self::ASIGNADO, self::APUNTADO], array_keys($avisos));
        $this->assertSame([1, 1], array_values(array_map('count', $avisos)));
        $this->assertStringContainsString('Antes era Día (06:00–18:00) el '.Fechas::corta($f), $avisos[self::APUNTADO][0]);

        $avisos = $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/eliminar"));
        $this->assertSame([self::ASIGNADO, self::APUNTADO], array_keys($avisos));
        $this->assertSame([1, 1], array_values(array_map('count', $avisos)));
        $this->assertStringContainsString('(estabas asignado)', $avisos[self::ASIGNADO][0]);
        $this->assertStringContainsString('al que te habías apuntado', $avisos[self::APUNTADO][0]);
    }

    public function test_un_turno_de_otro_municipio_que_cambia_solo_avisa_a_los_apuntados(): void
    {
        $f = $this->diaLibreHolgado(self::APUNTADO, $this->dia(80));
        $ref = $this->publicar($f, 2, 'Muro');
        $this->ok(self::APUNTADO, "/turnos-extra/{$ref}/apuntarse");
        $limite = (new \DateTimeImmutable($this->ultimo('turnos_municipales')->inscripcion_hasta, new \DateTimeZone('UTC')))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i');
        $avisos = $this->avisosDe(fn () => $this->ok(1, "/turnos-extra/{$ref}/editar", ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => '11:00', 'hora_fin' => '15:00',
            'plazas' => 2, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $limite]));
        $this->assertSame([self::APUNTADO], array_keys($avisos));
        $this->assertStringContainsString('Ha cambiado un turno extra al que te apuntaste en Muro', $avisos[self::APUNTADO][0]);
        $this->assertStringContainsString('10:00–14:00', $avisos[self::APUNTADO][0]);
    }

    public function test_un_turno_con_el_plazo_terminado_no_se_mueve_a_un_dia_pasado(): void
    {
        $f = $this->diaLibreHolgado(self::ASIGNADO, $this->dia(100));
        $ref = $this->publicar($f);
        // Terminó antes del día al que se intenta mover.
        DB::table('app_vacantes')->where('id', substr($ref, 6))->update(['inscripcion_hasta' => $this->dia(-6).' 10:00:00']);
        $limite = (new \DateTimeImmutable($this->dia(-6).' 10:00', new \DateTimeZone('UTC')))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i');
        $error = $this->rechazado(1, "/turnos-extra/{$ref}/editar", ['modalidad' => 'turno12', 'fecha' => $this->dia(-3), 'turno' => 'dia', 'plazas' => 2, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $limite]);
        $this->assertSame('No se puede mover un turno extra a un día u hora que ya ha pasado.', $error);
        $this->assertSame($f, substr((string) DB::table('app_vacantes')->where('id', substr($ref, 6))->value('fecha'), 0, 10));
    }
}
