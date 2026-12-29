<?php

namespace Tests\E2E;

use App\Http\Controllers\AuditoriaController;
use App\Services\CuadranteAdminService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/** Lo que se encontró al revisar la aplicación entera, para que no vuelva a pasar. */
class RevisionGeneralTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-5), 'hasta' => $this->dia(120), 'fase' => 0]);
    }

    private function publicar(string $municipio, string $fecha, array $datos): void
    {
        $this->ok(1, '/turnos-extra', $datos + ['municipio' => $municipio, 'fecha' => $fecha, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
    }

    private function consultasDe(int $quien, string $url): int
    {
        $this->app->forgetScopedInstances();
        $this->como($quien);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($url)->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }

    public function test_con_mas_turnos_extra_abiertos_no_se_hacen_mas_consultas(): void
    {
        $publicar = function (int $desde, int $hasta): void {
            for ($i = $desde; $i < $hasta; $i++) {
                $this->publicar('Sa Pobla', $this->dia(30 + $i), ['modalidad' => 'turno12', 'turno' => 'dia']);
                $this->publicar('Muro', $this->dia(30 + $i), ['modalidad' => 'rango', 'hora_inicio' => '10:00', 'hora_fin' => '14:00']);
                $mun = DB::table('turnos_municipales')->max('id');
                DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $mun, 'policia_id' => 4, 'estado' => 'inscrito', 'inscrito_en' => now()]);
            }
        };
        $paginas = [[1, '/inicio'], [1, '/turnos-extra'], [self::AGENTE, '/inicio'], [self::AGENTE, '/turnos-extra']];
        $medir = fn () => array_map(fn (array $p) => $this->consultasDe(...$p), $paginas);

        $publicar(0, 3);
        $medir(); // la primera vez calienta la caché
        $conPocos = $medir();
        $publicar(3, 9);
        foreach ($medir() as $i => $n) {
            $this->assertLessThanOrEqual($conPocos[$i] + 2, $n, "{$paginas[$i][1]} como {$paginas[$i][0]}: con 18 turnos, las mismas consultas que con 6");
        }
    }

    public function test_asignar_igualmente_queda_en_auditoria_con_lo_que_se_ha_saltado(): void
    {
        // Al salir de una Tarde (06:00) no le queda descanso para un Día ni para unas horas en Muro.
        $salidas = [];
        for ($i = 0; count($salidas) < 2; $i++) {
            [$f, $turno] = $this->diaTrabajo(self::AGENTE, $this->dia(50), $i);
            if ($turno === 'noche') {
                $salidas[] = date('Y-m-d', strtotime("{$f} +1 day"));
            }
        }
        $this->publicar('Sa Pobla', $salidas[0], ['modalidad' => 'turno12', 'turno' => 'dia']);
        $local = '/turnos-extra/local-'.DB::table('app_vacantes')->where('fecha', $salidas[0])->where('turno', 'dia')->value('id').'/asignar';
        $this->publicar('Muro', $salidas[1], ['modalidad' => 'rango', 'hora_inicio' => '10:00', 'hora_fin' => '14:00']);
        $municipal = '/turnos-extra/mun-'.DB::table('turnos_municipales')->max('id').'/asignar';
        $registro = fn () => DB::table('app_auditoria')->where('accion', 'turno_extra_igualmente')->where('objetivo_id', self::AGENTE)->orderBy('id')->pluck('detalle')->all();

        $datos = ['policia_id' => self::AGENTE, 'manual' => 1];
        foreach ([$municipal, $local] as $url) {
            $this->assertStringContainsString('Marca «Asignar igualmente»', $this->rechazado(1, $url, $datos));
        }
        $this->assertSame([], $registro());

        $this->ok(1, $municipal, $datos + ['forzar' => 1]);
        $this->assertCount(1, $registro());
        $this->assertStringContainsString('aunque la app avisaba', $registro()[0]);
        $this->ok(1, $local, $datos + ['forzar' => 1]);
        $this->assertCount(2, $registro());
        $this->puedeVer(1, '/auditoria')->assertSee('Turno extra asignado sin cumplir la jornada')->assertDontSee('turno_extra_igualmente</');

        // Si el agente puede hacerlo, no se ha saltado nada: no se registra aunque la casilla esté marcada.
        $libre = $this->diaLibreHolgado(self::AGENTE, $this->dia(70));
        $this->publicar('Sa Pobla', $libre, ['modalidad' => 'turno12', 'turno' => 'dia']);
        $this->ok(1, '/turnos-extra/local-'.DB::table('app_vacantes')->where('fecha', $libre)->value('id').'/asignar', $datos + ['forzar' => 1]);
        $this->assertCount(2, $registro());
    }

    public function test_todas_las_acciones_de_auditoria_tienen_nombre(): void
    {
        $acciones = array_map(fn (string $modo) => "ajuste_{$modo}", array_keys(CuadranteAdminService::MODOS));
        foreach (File::allFiles(app_path()) as $archivo) {
            preg_match_all("/'accion' => '([a-z_]+)'|auditar\(\\$\w+, '([a-z_]+)'/", $archivo->getContents(), $m);
            array_push($acciones, ...array_filter([...$m[1], ...$m[2]], fn (string $a) => $a !== '' && ! str_ends_with($a, '_')));
        }
        array_push($acciones, 'generar_cuadrante_grupo', 'generar_cuadrante_todo', 'cambiar_anio_ap', 'cambiar_anio_vacaciones');
        $this->assertContains('extra_apuntar_otro', $acciones);
        $this->assertSame([], array_values(array_diff(array_unique($acciones), array_keys(AuditoriaController::ACCIONES))), 'Ponles nombre en AuditoriaController::ACCIONES');
    }

    public function test_el_boton_volver_esta_arriba_en_todas_las_pantallas(): void
    {
        $abajo = [];
        foreach (File::allFiles(resource_path('views')) as $vista) {
            $html = $vista->getContents();
            $volver = strpos($html, 'btn-volver" data-volver>');
            $tarjeta = strpos($html, 'class="card');
            if (str_contains($html, "@extends('layouts.app')") && $volver !== false && $tarjeta !== false && $volver > $tarjeta) {
                $abajo[] = $vista->getRelativePathname();
            }
        }
        $this->assertSame([], $abajo, 'Pon «Volver» en la cabecera: <x-cabecera :volver="…">');
        $this->assertStringContainsString('data-volver>← Volver', $this->puedeVer(1, '/permisos/tipos')->getContent());
    }

    public function test_el_computo_de_horas_extra_no_se_ofrece_a_los_agentes_si_esta_desactivado(): void
    {
        $enlace = 'href="'.route('prioridad.index').'"';
        $this->puedeVer(self::AGENTE, '/turnos-extra')->assertSee($enlace, false);

        $this->guardarReglas(['dashboard' => ['modulos' => ['prioridadExtra' => false]]]);
        $this->puedeVer(self::AGENTE, '/turnos-extra')->assertDontSee($enlace, false);
        $this->puedeVer(1, '/turnos-extra')->assertSee($enlace, false);
    }
}
