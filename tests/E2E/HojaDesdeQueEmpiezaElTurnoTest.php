<?php

namespace Tests\E2E;

use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** La hoja de horas extra se rellena y se envía desde la hora en que empieza el turno; el recordatorio sale cuando ha terminado. */
class HojaDesdeQueEmpiezaElTurnoTest extends E2ETestCase
{
    private const AGENTE = 3;

    /** Un minuto antes de $empieza no se puede de ninguna forma; a esa hora, sí. El recordatorio espera a $fin. */
    private function soloDesde(string $origen, int $ref, string $empieza, string $fin): void
    {
        $url = "/hojas-horas-extra/{$origen}/{$ref}";
        $inicio = now(Fechas::tz())->parse($empieza, Fechas::tz());
        $acaba = now(Fechas::tz())->parse($fin, Fechas::tz());

        $this->travelTo($inicio->copy()->subMinute());
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertSee('Desde que empiece el turno')->assertDontSee($url, false);
        $this->noPuedeVer(self::AGENTE, $url);
        foreach (['borrador', 'enviar'] as $accion) {
            $error = $this->rechazado(self::AGENTE, $url, ['accion' => $accion, 'd' => ['motivoTareas' => 'x']]);
            $this->assertStringContainsString('cuando empiece el turno: el '.$inicio->format('d/m/Y \a \l\a\s H:i'), $error);
        }
        $this->assertSame(0, DB::table('app_hojas_horas_extra')->where('origen', $origen)->where('referencia_id', $ref)->count());

        // A esa hora ya se puede abrir, pero no se le recuerda hasta que acaba.
        $this->travelTo($inicio);
        $this->puedeVer(self::AGENTE, '/hojas-horas-extra')->assertDontSee('Desde que empiece el turno')->assertSee($url, false);
        $this->puedeVer(self::AGENTE, $url);
        $this->travelTo($acaba->copy()->subMinute());
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Hoja de horas extra por rellenar');
        $this->travelTo($acaba);
        $this->puedeVer(self::AGENTE, '/inicio')->assertSee('Hoja de horas extra por rellenar');

        // Enviada el mismo día: ya no se le recuerda, y si cambian las horas la puede corregir.
        $this->travelTo($inicio);
        $this->ok(self::AGENTE, $url, ['accion' => 'enviar', 'd' => ['motivoTareas' => 'Hecho']]);
        $h = $this->ultimo('app_hojas_horas_extra');
        $this->assertSame('enviada', $h->estado);
        $this->puedeVer(self::AGENTE, "/hojas-horas-extra/{$h->id}")->assertSee('Corregir');
        $this->travelTo($acaba);
        $this->puedeVer(self::AGENTE, '/inicio')->assertDontSee('Hoja de horas extra por rellenar');
        $this->travelBack();
    }

    private function local(string $fecha, string $turno): int
    {
        return (int) DB::table('app_vacantes')->insertGetId(['fecha' => $fecha, 'turno' => $turno, 'motivo' => 'Fiestas', 'policia_asignado_id' => self::AGENTE]);
    }

    private function municipal(string $desde, string $hasta, string $ini, string $fin): int
    {
        $id = (int) DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $desde, 'fecha_fin' => $hasta, 'hora_inicio' => $ini, 'hora_fin' => $fin,
            'detalle' => 'Fira', 'activo' => true, 'inscripcion_hasta' => now(), 'creado_por_id' => 1, 'creado_en' => now()]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => self::AGENTE, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_por_id' => 1, 'asignado_en' => now()]);

        return $id;
    }

    /** Cada caso, solo: así la lista del agente tiene un único turno. */
    private function quitar(): void
    {
        DB::table('app_hojas_horas_extra')->delete();
        DB::table('app_vacantes')->delete();
        DB::table('turnos_municipales_inscripciones')->delete();
        DB::table('turnos_municipales')->delete();
    }

    public function test_01_turnos_de_sa_pobla(): void
    {
        $f = $this->dia(5);
        $manana = $this->dia(6);
        foreach (['dia' => ['06:00', "{$f} 18:00"], 'noche' => ['18:00', "{$manana} 06:00"], 'extra@08:00-14:00' => ['08:00', "{$f} 14:00"], 'extra@20:00-02:00' => ['20:00', "{$manana} 02:00"]] as $turno => [$ini, $fin]) {
            $this->quitar();
            $this->soloDesde('local', $this->local($f, $turno), "{$f} {$ini}", $fin);
        }
    }

    public function test_02_turnos_de_otros_municipios(): void
    {
        [$f, $manana, $pasado] = [$this->dia(5), $this->dia(6), $this->dia(7)];
        foreach ([[$f, $f, '10:00', '14:00', "{$f} 14:00"], [$f, $f, '20:00', '02:00', "{$manana} 02:00"], [$f, $pasado, '10:00', '14:00', "{$pasado} 14:00"]] as [$desde, $hasta, $ini, $hf, $fin]) {
            $this->quitar();
            $this->soloDesde('municipal', $this->municipal($desde, $hasta, $ini, $hf), "{$desde} {$ini}", $fin);
        }
    }
}
