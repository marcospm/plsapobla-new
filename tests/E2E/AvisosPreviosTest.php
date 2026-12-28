<?php

namespace Tests\E2E;

use App\Services\ProlongacionService;
use App\Services\TurnoEspecificoService;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Avisos que la app da antes de que el agente lo intente: a qué turnos extra no puede apuntarse y
 * por qué, y hasta cuándo puede pedir un AP o comunicar una prolongación o unas horas de especialidad.
 */
class AvisosPreviosTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    public function test_la_lista_de_turnos_extra_avisa_de_los_que_no_puedes_coger(): void
    {
        // Un extra de día en un día en que 102 (id 3) ya trabaja de día: no puede; 104 (id 5) libra holgado y sí.
        [$f] = $this->diaTrabajo(3, $this->dia(10));
        while ($this->tiposDia(3, $f) !== ['trabajo:dia']) {
            [$f] = $this->diaTrabajo(3, date('Y-m-d', strtotime($f.' +1 day')));
        }
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Feria']);
        $ref = 'local-'.$this->ultimo('app_vacantes')->id;

        $this->puedeVer(3, '/turnos-extra')->assertSee('Tú: no puedes')->assertSee('ya tienes Día');
        $this->puedeVer(3, "/turnos-extra/{$ref}")->assertSee('ya tienes Día')->assertDontSee('>Apuntarme<', false);
        $this->rechazado(3, "/turnos-extra/{$ref}/apuntarse");

        $libre = $this->tiposDia(5, $f) === ['libre'] && $this->tiposDia(5, date('Y-m-d', strtotime($f.' -1 day'))) !== ['trabajo:noche'];
        if ($libre) {
            $this->puedeVer(5, '/turnos-extra')->assertDontSee('Tú: no puedes');
        }
        // El administrador no hace extras: no se le marca nada.
        $this->puedeVer(1, '/turnos-extra')->assertDontSee('Tú: no puedes');
    }

    public function test_un_turno_en_otro_municipio_avisa_antes_de_apuntarse(): void
    {
        [$f, $t] = $this->diaTrabajo(4, $this->dia(15));
        [$ini, $fin] = $t === 'dia' ? ['09:00', '14:00'] : ['20:00', '23:00'];
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => $ini, 'hora_fin' => $fin, 'plazas' => 1, 'motivo' => 'Concierto']);
        $m = $this->ultimo('turnos_municipales');

        $this->puedeVer(4, "/turnos-extra/mun-{$m->id}")->assertSee('No puedes apuntarte a este turno extra')->assertDontSee('>Apuntarme<', false);
        $this->puedeVer(4, '/turnos-extra')->assertSee('Tú: no puedes');
        $this->rechazado(4, "/turnos-extra/mun-{$m->id}/apuntarse");
        $this->assertFalse(DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $m->id)->where('policia_id', 4)->exists());
    }

    public function test_el_formulario_de_ap_dice_entre_que_fechas_se_puede_pedir(): void
    {
        $ahora = new \DateTimeImmutable('now', Fechas::tz());
        $this->puedeVer(3, '/ap/nueva')
            ->assertSee('Hoy puedes pedir AP para turnos que empiecen entre el')
            ->assertSee($ahora->modify('+24 hours')->format('d/m/Y'))
            ->assertSee($ahora->modify('+720 hours')->format('d/m/Y'))
            ->assertSee('de 24 horas a 30 días de antelación')
            ->assertSee('max="'.$ahora->modify('+720 hours')->format('Y-m-d').'"', false);

        $this->guardarReglas(['ap' => ['minHorasAntelacion' => 48, 'maxHorasAntelacion' => 240]]);
        $this->puedeVer(3, '/ap/nueva')->assertSee('de 2 días a 10 días de antelación')->assertSee($ahora->modify('+240 hours')->format('d/m/Y'));
    }

    public function test_prolongacion_y_especialidad_dicen_que_turnos_siguen_en_plazo(): void
    {
        // Lo que haya en plazo depende de la hora a la que se lance la prueba: se comprueba que el aviso coincide.
        $ayer = $this->dia(-1);
        $hoy = $this->dia(0);
        $conPlazo = null;
        foreach ([3, 4, 5, 6, 7] as $pid) {
            if (app(ProlongacionService::class)->turnosEnPlazo($pid)) {
                $conPlazo = $pid;
            }
        }
        $sinPlazo = collect([3, 4, 5, 6, 7])->first(fn ($pid) => ! app(ProlongacionService::class)->turnosEnPlazo($pid));

        if ($sinPlazo) {
            $this->puedeVer($sinPlazo, '/prolongacion/nueva')->assertSee('no tienes ningún turno dentro de plazo');
        }
        if ($conPlazo) {
            $p = app(ProlongacionService::class)->turnosEnPlazo($conPlazo)[0];
            $this->assertContains($p['fecha'], [$this->dia(-2), $ayer, $hoy]);
            $this->puedeVer($conPlazo, '/prolongacion/nueva')->assertSee('Aún estás a tiempo de comunicarla para')->assertSee($p['limite']->format('d/m/Y H:i'));
        }

        // Lo que haya en plazo depende de la hora a la que se lance la prueba: se comprueba que el aviso coincide.
        $this->ok(1, '/especialidades', ['codigo' => 'DRON', 'nombre' => 'Dron']);
        $esp = $this->ultimo('app_especialidades')->id;
        foreach ([3, 4, 5, 6, 7] as $pid) {
            $this->ok(1, "/especialidades/{$esp}/asignar", ['policia_id' => $pid]);
            $dias = app(TurnoEspecificoService::class)->diasEnPlazo($pid);
            $r = $this->puedeVer($pid, '/turnos-especificos/nuevo')->assertSee('horas siguientes al fin de tu último turno');
            if ($dias) {
                $r->assertSee('Aún estás a tiempo de comunicar horas del')->assertSee($dias[0]['limite']->format('d/m/Y H:i'));
            } else {
                $r->assertSee('no tienes ningún día de trabajo dentro de plazo');
            }
        }
    }

    public function test_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
