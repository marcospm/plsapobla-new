<?php

namespace Tests\E2E;

use App\Services\TurnoMunicipalService;
use Illuminate\Support\Facades\DB;

/**
 * Ficha de un turno extra: «Ver mi semana en el cuadrante» enseña los 5 días de antes y los 5 de después de quien la mira.
 * La guía de turnos extra (turnos-extra.blade.php) cita el botón.
 */
class MiSemanaTurnoExtraTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const BOTON = 'Ver mi semana en el cuadrante';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-10), 'hasta' => $this->dia(120), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-10), 'hasta' => $this->dia(120), 'fase' => 3]);
    }

    /** @return array<string, string> fecha => lo que pone ese día */
    private function semana(int $pid, string $ref): array
    {
        $html = (string) $this->puedeVer($pid, "/turnos-extra/{$ref}?semana=1")->getContent();
        preg_match_all('#<li class="te-semana-dia[^>]*>.*?datetime="([\d-]+)">.*?</time>(.*?)</li>#s', $html, $m, PREG_SET_ORDER);

        return collect($m)->mapWithKeys(fn ($x) => [$x[1] => trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($x[2]))))])->all();
    }

    /** @return list<string> */
    private function fechas(string $desde, string $hasta): array
    {
        for ($out = [], $d = $desde; $d <= $hasta; $d = date('Y-m-d', strtotime("{$d} +1 day"))) {
            $out[] = $d;
        }

        return $out;
    }

    public function test_01_ensena_sus_once_dias_tambien_entre_dos_meses(): void
    {
        // Un día libre pegado al cambio de mes: la semana coge días de los dos.
        $f = $this->diaLibreHolgado(self::AGENTE, date('Y-m-t', strtotime($this->dia(20))));
        $desde = date('Y-m-d', strtotime("{$f} -5 days"));
        $this->assertNotSame(substr($desde, 0, 7), date('Y-m', strtotime("{$f} +5 days")));
        [$fv] = $this->diaTrabajo(self::AGENTE, $desde);
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => self::AGENTE, 'fecha' => $fv, 'modo' => 'vacaciones']);
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $ref = 'local-'.$this->ultimo('app_vacantes')->id;

        // Solo sale al pedirlo.
        $this->puedeVer(self::AGENTE, "/turnos-extra/{$ref}")->assertSee(self::BOTON)->assertDontSee('id="mi-semana"', false);
        $semana = $this->semana(self::AGENTE, $ref);
        $this->assertSame($this->fechas($desde, date('Y-m-d', strtotime("{$f} +5 days"))), array_keys($semana));
        foreach ($semana as $dia => $texto) {
            $tipo = $this->tiposDia(self::AGENTE, $dia)[0];
            $esperado = ['libre' => 'L Libre', 'trabajo:dia' => 'D Día', 'trabajo:noche' => 'T Tarde', 'vacaciones' => 'V Vacaciones'][str_starts_with($tipo, 'vacaciones') ? 'vacaciones' : $tipo];
            $this->assertStringStartsWith($esperado, $texto, "{$dia}: {$tipo}");
            $this->assertSame($dia === $f, str_contains($texto, 'Turno extra: Día (06:00–18:00)'), $dia);
        }
        $this->assertStringStartsWith('V Vacaciones', $semana[$fv]);

        // Cada uno ve el suyo; la cuenta admin no tiene cuadrante y no ve el botón.
        $this->assertNotSame($semana, $this->semana(6, $ref));
        $this->puedeVer(1, "/turnos-extra/{$ref}")->assertDontSee(self::BOTON);
    }

    public function test_02_en_otro_municipio_de_varios_dias_y_con_otro_turno_ya_asignado(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(50));
        $hasta = date('Y-m-d', strtotime("{$f} +1 day"));
        $otro = date('Y-m-d', strtotime("{$f} -2 days"));
        $crear = fn (string $municipio, string $a, string $b) => (int) DB::table('turnos_municipales')->insertGetId(['municipio' => $municipio, 'plazas' => 1, 'fecha_inicio' => $a, 'fecha_fin' => $b,
            'hora_inicio' => '20:00', 'hora_fin' => '22:00', 'detalle' => 'Fira', 'activo' => true, 'inscripcion_hasta' => now()->addDays(2), 'creado_por_id' => 1, 'creado_en' => now()]);
        $id = $crear('Muro', $f, $hasta);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $crear('Búger', $otro, $otro), 'policia_id' => self::AGENTE, 'estado' => 'asignado', 'inscrito_en' => now(), 'asignado_por_id' => 1, 'asignado_en' => now()]);

        $this->puedeVer(self::AGENTE, "/turnos-extra/mun-{$id}")->assertSee(self::BOTON);
        $semana = $this->semana(self::AGENTE, "mun-{$id}");
        $this->assertSame($this->fechas(date('Y-m-d', strtotime("{$f} -5 days")), date('Y-m-d', strtotime("{$hasta} +5 days"))), array_keys($semana));
        $this->assertSame([$f, $hasta], array_keys(array_filter($semana, fn ($t) => str_contains($t, 'Turno extra:'))));
        $this->assertSame([$otro], array_keys(array_filter($semana, fn ($t) => str_contains($t, '+ Búger (20:00–22:00)'))));
    }

    public function test_03_la_cuenta_admin_no_se_apunta_ni_entra_en_el_orden_por_horas(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(80));
        $id = (int) DB::table('turnos_municipales')->insertGetId(['municipio' => 'Campanet', 'plazas' => 1, 'fecha_inicio' => $f, 'fecha_fin' => $f,
            'hora_inicio' => '10:00', 'hora_fin' => '12:00', 'detalle' => 'Fira', 'activo' => true, 'inscripcion_hasta' => now()->addDays(2), 'creado_por_id' => 1, 'creado_en' => now()]);
        $this->puedeVer(1, "/turnos-extra/mun-{$id}")->assertSee('es solo de gestión')->assertDontSee('Apuntarme');

        // Aunque hubiera quedado apuntada de antes y con cero horas, no pasa delante de nadie.
        $svc = app(TurnoMunicipalService::class);
        $apuntar = fn (int $pid) => DB::table('turnos_municipales_inscripciones')->insertGetId(['turno_municipal_id' => $id, 'policia_id' => $pid, 'estado' => 'inscrito', 'inscrito_en' => now()]);
        $apuntar(1);
        $apuntar(self::AGENTE);
        $candidatos = $svc->candidatos($svc->find($id), $svc->inscripciones($id));
        $this->assertSame([self::AGENTE], $candidatos->map(fn ($c) => (int) $c->policia->id)->all());
    }
}
