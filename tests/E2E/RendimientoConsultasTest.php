<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Services\PanelInicioService;
use App\Services\PendientesService;
use App\Services\TurnoExtraService;
use App\Support\AgendaAgentes;
use App\Support\CuadranteRepository;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Menos consultas en Inicio y en el cuadrante sin cambiar lo que se ve, y la página temporal que mide los tiempos con
 * la base de datos (solo admin).
 */
class RendimientoConsultasTest extends E2ETestCase
{
    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(40), 'hasta' => $this->dia(120), 'fase' => 0]);
    }

    /** @return list<string> consultas que hace $accion */
    private function consultas(callable $accion): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $accion();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }

    public function test_sin_mes_se_abre_el_primero_con_cuadrante_y_con_mes_el_pedido(): void
    {
        $primero = $this->mes(40);
        $this->assertSame($primero, $this->puedeVer(1, '/cuadrante')->viewData('vista')['mes']);
        $this->assertSame($primero, $this->puedeVer(3, '/cuadrante?mine=1')->viewData('vista')['mes']);
        // Un agente sin cuadrante propio se queda en el mes de hoy, o en el primero con cuadrante si este año no lo tiene.
        $this->assertSame(substr($this->mes(0), 0, 4) === substr($primero, 0, 4) ? $this->mes(0) : $primero, $this->puedeVer(7, '/cuadrante?mine=1')->viewData('vista')['mes']);

        $this->assertSame('2027-03', $this->puedeVer(1, '/cuadrante?mes=2027-03')->viewData('vista')['mes']);
        $this->assertSame($primero, $this->puedeVer(1, '/cuadrante?mes=2027-13')->viewData('vista')['mes'], 'Un mes que no existe no vale');

        $this->como(1);
        $conMes = $this->consultas(fn () => $this->get('/cuadrante?mes=2027-03')->assertOk());
        $this->assertSame([], array_values(array_filter($conMes, fn (string $q) => str_contains($q, 'min(`d`.`fecha`)'))), 'Con el mes pedido no se busca el inicial');
    }

    public function test_la_ultima_actualizacion_es_la_del_dia_cambiado_mas_tarde_en_el_mes(): void
    {
        $mes = $this->mes(70);
        $dia = DB::table('app_cuadrante_dias')->where('fecha', 'like', $mes.'-%')->orderBy('id')->first();
        DB::table('app_cuadrante_dias')->where('id', $dia->id)->update(['actualizado_en' => '2030-05-06 07:08:09']);

        $repo = app(CuadranteRepository::class);
        [$anio, $numero] = array_map('intval', explode('-', $mes));
        $this->assertSame('2030-05-06 07:08:09', $repo->vistaMensual($anio, $numero, Fechas::hoy())['ultimaActualizacion']);
        $this->assertNull($repo->vistaMensual(2020, 1, Fechas::hoy())['ultimaActualizacion'], 'Un mes sin cuadrante no la tiene');
    }

    public function test_la_dotacion_de_inicio_es_la_misma_aprovechando_los_meses_de_las_alertas(): void
    {
        $sola = app(PanelInicioService::class)->dotacion();

        $panel = app(PanelInicioService::class);
        $panel->alertas(Policia::findOrFail(1));
        $consultas = $this->consultas(function () use ($panel, &$aprovechada): void {
            $aprovechada = $panel->dotacion();
        });

        $this->assertNotEmpty(array_filter(array_column($sola, 'turnos')));
        $this->assertSame($sola, $aprovechada);
        $this->assertSame([], array_values(array_filter($consultas, fn (string $q) => str_contains($q, 'inner join `policias`'))), 'No se vuelven a leer los días');
    }

    public function test_los_pendientes_salen_igual_y_no_se_leen_las_tablas_vacias(): void
    {
        $admin = Policia::findOrFail(1);
        $servicio = app(PendientesService::class);
        $this->assertSame([], $servicio->items($admin));

        DB::table('app_solicitudes_ap')->insert(['solicitante_id' => 3, 'fecha' => $this->dia(45), 'turno' => 'dia', 'estado' => 'pendiente_aprobacion']);
        $consultas = $this->consultas(function () use ($servicio, $admin, &$items): void {
            $items = $servicio->items($admin);
        });

        $this->assertSame(['ap'], array_column($items, 'tipo'));
        $leidas = fn (string $tabla) => count(array_filter($consultas, fn (string $q) => str_starts_with($q, "select * from `{$tabla}`")));
        $this->assertSame(1, $leidas('app_solicitudes_ap'));
        $this->assertSame(0, $leidas('app_solicitudes_vacaciones'));
    }

    public function test_la_ficha_de_un_turno_extra_no_hace_mas_consultas_por_cada_apuntado(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(40), 'hasta' => $this->dia(120), 'fase' => 3]);
        $f = $this->diaLibreHolgado(3, $this->dia(50));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
        $id = (int) $this->ultimo('app_vacantes')->id;
        $this->terminarPlazo("local-{$id}");
        $apuntar = fn (array $pids) => DB::table('app_vacantes')->where('id', $id)
            ->update(['inscripciones' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'estado' => 'inscrito'], $pids))]);
        $abrir = function () use ($id): int {
            $this->como(1);

            return count($this->consultas(fn () => $this->get("/turnos-extra/local-{$id}")->assertOk()));
        };

        // Con más apuntados que plazas hay una consulta fija más (quién tiene ya turno de este reparto): se compara desde dos.
        $apuntar([3, 4]);
        $abrir();
        $conDos = $abrir();
        $apuntar([3, 4, 5, 6, 7]);
        $this->assertLessThanOrEqual($conDos, $abrir(), 'Con cinco apuntados, las mismas consultas que con dos');
        $this->assertLessThanOrEqual(32, $conDos);

        // Quien no asigna solo ve quién está apuntado: ya se comprobó al apuntarse y no se vuelve a leer ningún cuadrante,
        // aunque a uno de ellos le haya cambiado después.
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => 5, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'estado' => 'pendiente_aprobacion']);
        $deCuadrante = fn (array $consultas) => array_values(array_filter($consultas, fn (string $q) => str_contains($q, 'app_cuadrante') || str_contains($q, 'app_solicitudes_baja')));
        $this->como(4);
        $consultas = $this->consultas(function () use ($id): void {
            $this->get("/turnos-extra/local-{$id}")->assertOk()->assertSee('Nº 104')->assertDontSee('está de baja');
        });
        $this->assertSame([], $deCuadrante($consultas));
        // Quien puede asignar ahora sí ve que ya no puede.
        $this->puedeVer(1, "/turnos-extra/local-{$id}")->assertSee('está de baja');
        // Con el plazo abierto nadie asigna todavía: tampoco se comprueba.
        DB::table('app_vacantes')->where('id', $id)->update(['inscripcion_hasta' => gmdate('Y-m-d H:i:s', time() + 86400)]);
        $this->como(4);
        $this->assertSame([], $deCuadrante($this->consultas(fn () => $this->get("/turnos-extra/local-{$id}")->assertOk())));
        $this->puedeVer(1, "/turnos-extra/local-{$id}")->assertDontSee('está de baja');
        // Quien aún puede apuntarse sí se comprueba a sí mismo.
        $apuntar([3]);
        DB::table('app_solicitudes_baja')->where('solicitante_id', 5)->delete();
        $this->como(4);
        $this->assertNotSame([], $deCuadrante($this->consultas(fn () => $this->get("/turnos-extra/local-{$id}")->assertOk())));
    }

    public function test_la_ficha_de_otro_municipio_tampoco_comprueba_a_los_apuntados_si_no_se_asigna(): void
    {
        $f = $this->dia(90);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'modalidad' => 'rango', 'fecha' => $f, 'fecha_fin' => $f, 'hora_inicio' => '10:00', 'hora_fin' => '14:00', 'plazas' => 1, 'motivo' => 'Fira', 'inscripcion_hasta' => $this->plazo()]);
        $id = (int) $this->ultimo('turnos_municipales')->id;
        $this->puedeVer(1, "/turnos-extra/mun-{$id}")->assertSee('Nadie apuntado todavía');
        foreach ([3, 4, 5] as $pid) {
            DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => $id, 'policia_id' => $pid, 'estado' => 'inscrito', 'inscrito_en' => now()]);
        }
        $this->como(3);
        $consultas = $this->consultas(fn () => $this->get("/turnos-extra/mun-{$id}")->assertOk()->assertSee('Nº 104'));
        $this->assertSame([], array_values(array_filter($consultas, fn (string $q) => str_contains($q, 'app_cuadrante'))));
        $this->como(1);
        $consultas = $this->consultas(fn () => $this->get("/turnos-extra/mun-{$id}")->assertOk());
        $this->assertLessThanOrEqual(2, count(array_filter($consultas, fn (string $q) => str_contains($q, 'app_cuadrante_dias'))), 'Una vez para todos los apuntados y otra para saber si puede apuntarse quien mira');
    }

    /** En Wasmer, preguntar a MySQL si existe una tabla o una columna tarda segundos; las migraciones ya las crean. */
    public function test_la_app_no_pregunta_a_la_base_si_existen_las_tablas(): void
    {
        foreach (File::allFiles(app_path()) as $archivo) {
            $this->assertDoesNotMatchRegularExpression('/Schema::(has|get)|information_schema/', $archivo->getContents(), $archivo->getRelativePathname());
        }
    }

    public function test_leer_a_varios_agentes_a_la_vez_da_lo_mismo_que_uno_a_uno(): void
    {
        $f = $this->diaLibreHolgado(3, $this->dia(60));
        DB::table('app_solicitudes_baja')->insert(['solicitante_id' => 3, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'estado' => 'pendiente_aprobacion']);
        $te = app(TurnoExtraService::class);
        $fechas = array_map(fn (int $i) => date('Y-m-d', strtotime("{$f} {$i} days")), range(-12, 12));
        $datos = new AgendaAgentes([3, 4, 5, 6, 7], $fechas);
        $vistos = [];
        foreach (Policia::findMany([3, 4, 5, 6, 7]) as $p) {
            foreach ($fechas as $fecha) {
                foreach (['dia', 'noche', 'extra@14:00-20:00'] as $turno) {
                    $solo = $te->validar($fecha, $turno, $p);
                    $this->assertSame($solo, $te->validar($fecha, $turno, $p, $datos), "Nº {$p->numero_interno} {$fecha} {$turno}");
                    $vistos[$solo['ok'] ? 'puede' : 'no puede'] = true;
                }
            }
        }
        $this->assertCount(2, $vistos, 'Hay casos que pueden y casos que no');
        $this->assertSame('No puedes apuntarte a este turno extra: el '.Fechas::corta($f).' estás de baja.', $te->validar($f, 'dia', Policia::find(3), $datos)['self']);
        // Un agente o un día que no se han leído no se dan por libres: se leen aparte.
        $this->assertFalse($te->validar($f, 'dia', Policia::find(3), new AgendaAgentes([4], [$f]))['ok']);
        $this->assertFalse($te->validar($f, 'dia', Policia::find(3), new AgendaAgentes([3], [$this->dia(100)]))['ok']);
    }

    public function test_el_diagnostico_de_la_base_solo_lo_abre_el_admin_y_no_ensena_datos_de_conexion(): void
    {
        $this->noPuedeVer(3, '/diagnostico-base');
        $this->noPuedeVer(2, '/diagnostico-base');
        // El botón, en Inicio → Configuración y sistema, solo le sale al admin.
        $this->puedeVer(1, '/inicio')->assertSee('Diagnóstico de la base')->assertSee(route('diagnostico-base'), false);
        foreach ([2, 3] as $agente) {
            $this->puedeVer($agente, '/inicio')->assertDontSee(route('diagnostico-base'), false);
        }

        $this->puedeVer(1, '/diagnostico-base')->assertSee('Conectar, intento 3')->assertSee('Montar el cuadrante de este mes')
            ->assertSee('¿Venía abierta de una visita anterior?')->assertDontSee('<strong>Error</strong>', false)
            ->assertDontSee((string) config('database.connections.mysql.host'))->assertDontSee('plsapobla_pruebas');
    }

    public function test_la_conexion_solo_se_reutiliza_si_se_pide(): void
    {
        // El valor del entorno se aparta y se repone al acabar: la batería también se pasa con el ajuste encendido.
        [$servidor, $entorno, $sistema] = [$_SERVER['DB_PERSISTENT'] ?? null, $_ENV['DB_PERSISTENT'] ?? null, getenv('DB_PERSISTENT')];
        $opciones = function (?string $valor): array {
            unset($_SERVER['DB_PERSISTENT'], $_ENV['DB_PERSISTENT']);
            putenv('DB_PERSISTENT');
            if ($valor !== null) {
                $_SERVER['DB_PERSISTENT'] = $valor;
            }

            return (require config_path('database.php'))['connections']['mysql']['options'];
        };
        try {
            $this->assertArrayNotHasKey(\PDO::ATTR_PERSISTENT, $opciones(null));
            $this->assertArrayNotHasKey(\PDO::ATTR_PERSISTENT, $opciones('false'));
            $this->assertTrue($opciones('true')[\PDO::ATTR_PERSISTENT]);
        } finally {
            unset($_SERVER['DB_PERSISTENT']);
            if ($servidor !== null) {
                $_SERVER['DB_PERSISTENT'] = $servidor;
            }
            if ($entorno !== null) {
                $_ENV['DB_PERSISTENT'] = $entorno;
            }
            if ($sistema !== false) {
                putenv('DB_PERSISTENT='.$sistema);
            }
        }
    }
}
