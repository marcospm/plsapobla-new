<?php

namespace Tests\E2E;

use App\Support\AgendaAgentes;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/** Turnos de varios días en otro municipio (ya no se crean, pero puede haberlos de antes): cuentan las horas de cada día. Su horario es siempre de una hora a otra, con los límites de Sa Pobla. */
class TurnosDeVariosDiasTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
    }

    private function turno(string $desde, string $hasta, string $inicio, string $fin): object
    {
        return (object) ['fecha_inicio' => $desde, 'fecha_fin' => $hasta, 'hora_inicio' => $inicio, 'hora_fin' => $fin];
    }

    /** @return array<string, mixed> */
    private function datos(array $mas = []): array
    {
        return $mas + ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $this->dia(40), 'hora_inicio' => '09:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()];
    }

    public function test_cuenta_las_horas_de_cada_dia(): void
    {
        $this->assertSame(5.0, Prioridad::horasMunicipal($this->turno('2027-05-08', '2027-05-08', '09:00', '14:00')));
        $this->assertSame(10.0, Prioridad::horasMunicipal($this->turno('2027-05-08', '2027-05-09', '09:00', '14:00')), 'Dos mañanas de 5 h, no 29 h');
        $this->assertSame(6.0, Prioridad::horasMunicipal($this->turno('2027-05-08', '2027-05-08', '20:00', '02:00')));
        $this->assertSame(6.0, Prioridad::horasMunicipal($this->turno('2027-05-08', '2027-05-09', '20:00', '02:00')), 'Pasa la medianoche: es una sola noche');
        $this->assertSame(12.0, Prioridad::horasMunicipal($this->turno('2027-05-08', '2027-05-10', '20:00', '02:00')), 'Dos noches');
        $this->assertSame(['2027-05-08', '2027-05-09'], Prioridad::diasMunicipal($this->turno('2027-05-08', '2027-05-10', '20:00', '02:00')));
    }

    public function test_cada_dia_suma_lo_suyo_y_el_total_cuadra(): void
    {
        $anio = (int) substr($this->dia(40), 0, 4);
        $id = DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => "{$anio}-12-30", 'fecha_fin' => ($anio + 1).'-01-02', 'hora_inicio' => '20:00', 'hora_fin' => '02:00', 'detalle' => 'Fira', 'activo' => true, 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => self::AGENTE, 'estado' => 'asignado']);
        $suma = fn (int $a) => array_sum(array_column(array_filter(Prioridad::porDia("{$a}-01-01", "{$a}-12-31"), fn ($k) => str_starts_with($k, self::AGENTE.'|'), ARRAY_FILTER_USE_KEY), 'suma'));
        $this->assertEqualsWithDelta(12.0, Prioridad::stats($anio)[self::AGENTE]['mun'], 0.01, 'Las noches del 30 y del 31');
        $this->assertEqualsWithDelta(6.0, Prioridad::stats($anio + 1)[self::AGENTE]['mun'], 0.01, 'La del 1; el 2 solo es cuando acaba');
        $this->assertEqualsWithDelta(12.0, $suma($anio), 0.01);
        $this->assertEqualsWithDelta(6.0, $suma($anio + 1), 0.01);

        // El último día, tras acabar la noche, está libre para otro servicio.
        $agenda = new AgendaAgentes([self::AGENTE], [($anio + 1).'-01-01', ($anio + 1).'-01-02']);
        $this->assertNotNull($agenda->imposible(self::AGENTE, ($anio + 1).'-01-01', 'extra@21:00-23:00'));
        $this->assertNull($agenda->imposible(self::AGENTE, ($anio + 1).'-01-02', 'extra@21:00-23:00'));
        $this->assertNotNull($agenda->imposible(self::AGENTE, ($anio + 1).'-01-02', 'extra@01:00-04:00'), 'La noche del 1 acaba el 2 a las 02:00');
        DB::table('turnos_municipales')->where('id', $id)->delete();
    }

    public function test_el_horario_se_comprueba_como_en_sa_pobla(): void
    {
        $this->guardarReglas(['turnosExtra' => ['minMinutosRango' => 60], 'jornada' => ['maxHoras' => 16]]);
        $this->assertStringContainsString('son la misma', $this->rechazado(1, '/turnos-extra', $this->datos(['hora_inicio' => '10:00', 'hora_fin' => '10:00'])));
        $this->assertStringContainsString('al menos 60 minutos', $this->rechazado(1, '/turnos-extra', $this->datos(['hora_fin' => '09:20'])));
        $this->assertStringContainsString('no puede superar 16 horas', $this->rechazado(1, '/turnos-extra', $this->datos(['hora_inicio' => '06:00', 'hora_fin' => '23:30'])));
        $this->assertStringContainsString('a qué hora empieza', $this->rechazado(1, '/turnos-extra', $this->datos(['modalidad' => 'turno12', 'turno' => 'dia'])), 'Sin turnos ya puestos: no se sabe el cuadrante de otro municipio');
        $this->ok(1, '/turnos-extra', $this->datos());
        $id = (int) $this->ultimo('turnos_municipales')->id;
        $this->puedeVer(1, "/turnos-extra/mun-{$id}/editar")->assertDontSee('name="fecha_fin"', false);
        $this->assertStringContainsString('de un solo día', $this->rechazado(1, "/turnos-extra/mun-{$id}/editar", $this->datos(['fecha_fin' => $this->dia(41)])));
        DB::table('turnos_municipales')->where('id', $id)->update(['fecha_fin' => $this->dia(41)]);
        $this->puedeVer(1, "/turnos-extra/mun-{$id}/editar")->assertSee('name="fecha_fin"', false);
        $this->assertStringContainsString('no puede superar', $this->rechazado(1, "/turnos-extra/mun-{$id}/editar", $this->datos(['hora_inicio' => '06:00', 'hora_fin' => '05:00'])));

        // Uno de antes con un horario que hoy no se dejaría se puede seguir editando mientras no se toque el horario.
        DB::table('turnos_municipales')->where('id', $id)->update(['hora_inicio' => '06:00', 'hora_fin' => '05:00']);
        $this->ok(1, "/turnos-extra/mun-{$id}/editar", $this->datos(['fecha_fin' => $this->dia(41), 'hora_inicio' => '06:00', 'hora_fin' => '05:00', 'motivo' => 'Fira de Muro']));
        $this->assertSame('Fira de Muro', DB::table('turnos_municipales')->where('id', $id)->value('detalle'));
    }

    /** Una sola fecha y las horas, en Sa Pobla y en otro municipio; si pasa de medianoche, acaba al día siguiente. */
    public function test_un_turno_nuevo_es_de_un_solo_dia_y_puede_acabar_de_madrugada(): void
    {
        $this->puedeVer(1, '/turnos-extra')->assertSee('el turno acaba al día siguiente')->assertDontSee('name="fecha_fin"', false);
        foreach (['Muro', 'Sa Pobla'] as $municipio) {
            $datos = ['municipio' => $municipio, 'fecha' => $this->dia(60), 'hora_inicio' => '23:00', 'hora_fin' => '05:00'];
            $this->assertStringContainsString('crea un turno para cada uno', $this->rechazado(1, '/turnos-extra', $this->datos($datos + ['fecha_fin' => $this->dia(61)])));
            $this->ok(1, '/turnos-extra', $this->datos($datos));
        }
        $muro = $this->ultimo('turnos_municipales');
        $this->assertSame([$this->dia(60), $this->dia(60), '23:00', '05:00'], [substr($muro->fecha_inicio, 0, 10), substr($muro->fecha_fin, 0, 10), $muro->hora_inicio, $muro->hora_fin]);
        $this->assertSame(6.0, Prioridad::horasMunicipal($muro));
        $this->assertSame('extra@23:00-05:00', $this->ultimo('app_vacantes')->turno);
    }

    public function test_no_hay_errores_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
