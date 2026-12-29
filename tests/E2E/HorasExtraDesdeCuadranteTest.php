<?php

namespace Tests\E2E;

use App\Support\Jornada;
use App\Support\Prioridad;
use Illuminate\Support\Facades\DB;

/**
 * Toda hora extra puesta desde el cuadrante general cuenta: un Día o una Tarde en un día libre, unas horas sueltas o el
 * nuevo horario de un turno extra. Cambiar el turno propio o moverlo a otro día no suma nada.
 */
class HorasExtraDesdeCuadranteTest extends E2ETestCase
{
    private const AGENTE = 3;

    private const COLEGA = 5;

    private const HORAS = '/cuadrantes/ajuste/horas';

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(300), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(300), 'fase' => 3]);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        parent::tearDown();
    }

    /** Como en la app, cada petición estrena controlador (en las pruebas la ruta lo guarda, con el estado ya leído). */
    protected function como(int $id): static
    {
        foreach (app('router')->getRoutes() as $ruta) {
            $ruta->flushController();
        }

        return parent::como($id);
    }

    /** Un día suyo con ese turno. */
    private function diaCon(string $turno, int $desde, int $pid = self::AGENTE): string
    {
        for ($i = 0; $i < 4; $i++) {
            [$f, $t] = $this->diaTrabajo($pid, $this->dia($desde), $i);
            if ($t === $turno) {
                return $f;
            }
        }
        $this->fail("Sin {$turno}");
    }

    private static function mas(string $f, int $dias): string
    {
        return date('Y-m-d', strtotime("{$f} {$dias} days"));
    }

    private function extra(string $f, int $pid = self::AGENTE): float
    {
        return Prioridad::stats((int) substr($f, 0, 4))[$pid]['extra'] ?? 0.0;
    }

    /** @return array<string, mixed> */
    private function horas(string $f, string $inicio, string $fin, array $mas = []): array
    {
        return $mas + ['policia_id' => self::AGENTE, 'fecha' => $f, 'hora_inicio' => $inicio, 'hora_fin' => $fin, 'motivo' => 'Accidente'];
    }

    /** @return array<string, mixed> */
    private function ajuste(string $f, string $modo, array $mas = []): array
    {
        return $mas + ['policia_id' => self::AGENTE, 'fecha' => $f, 'modo' => $modo, 'motivo' => 'Refuerzo'];
    }

    private function avisos(int $pid, string $texto): int
    {
        return DB::table('app_notificaciones')->where('user_id', $pid)->where('message', 'like', "%{$texto}%")->count();
    }

    public function test_las_horas_anadidas_a_su_turno_salen_en_todas_partes_y_se_deshacen(): void
    {
        // Al día siguiente de un Día tiene Tarde a las 18:00: hasta las 21:00 le queda descanso de sobra.
        $f = $this->diaCon('dia', 30);
        $this->puedeVer(1, '/cuadrante?mes='.substr($f, 0, 7))->assertSee('id="pc-horas"', false);
        $this->puedeVer(1, self::HORAS.'?policia='.self::AGENTE."&fecha={$f}")->assertDontSee('Día completo');
        $r = $this->como(1)->getJson(self::HORAS.'/resumen?policia='.self::AGENTE."&fecha={$f}&hora_inicio=18:00&hora_fin=21:00")->assertOk()->json();
        $this->assertSame(['texto' => 'Hace Día (06:00–18:00). Con 18:00–21:00 serán 15 h seguidas. Se suman 3 h extra.', 'problema' => null, 'forzable' => false], $r);

        $plantilla = $this->avisos(self::COLEGA, 'turno extra');
        $this->ok(1, self::HORAS, $this->horas($f, '18:00', '21:00'));
        $this->assertStringContainsString('Se suman 3 h', $this->ultimoAviso);
        $this->assertSame(['trabajo:dia', 'trabajo:extra@18:00-21:00'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(3.0, $this->extra($f));
        $this->assertSame(1, $this->avisos(self::AGENTE, 'Te han añadido horas extra'));
        $this->assertSame($plantilla, $this->avisos(self::COLEGA, 'turno extra'), 'A la plantilla no se le avisa');
        $plaza = $this->ultimo('app_vacantes')->id;
        $this->assertStringContainsString('Extra (18:00–21:00)', $this->puedeVer(1, '/reportes/turnos-extra?desde='.$f.'&hasta='.$f)->getContent());
        $this->puedeVer(self::AGENTE, "/turnos-extra/local-{$plaza}")->assertSee('Desde el cuadrante');
        $this->puedeVer(1, '/auditoria')->assertSee('Horas extra desde el cuadrante');

        $this->rechazado(self::COLEGA, self::HORAS."/{$plaza}/quitar");
        $this->ok(1, self::HORAS."/{$plaza}/quitar");
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(0.0, $this->extra($f));
        $this->assertFalse(DB::table('app_vacantes')->where('id', $plaza)->exists());
    }

    public function test_solo_las_pone_quien_ajusta_el_cuadrante_y_con_motivo(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(30));
        $this->noPuedeVer(self::AGENTE, self::HORAS.'?policia='.self::AGENTE."&fecha={$f}");
        $this->rechazado(self::AGENTE, self::HORAS, $this->horas($f, '10:00', '14:00'));
        $this->rechazado(1, self::HORAS, $this->horas($f, '10:00', '14:00', ['motivo' => '']));
        $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $f));

        $this->puedeVer(1, self::HORAS.'?policia='.self::AGENTE."&fecha={$f}")->assertSee('Día completo')->assertSee('Tarde completa');
        $this->ok(1, self::HORAS, $this->horas($f, '06:00', '18:00'));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(12.0, $this->extra($f));
        // «Desasignar» en la ficha del turno las quita igual: no queda una plaza por cubrir.
        $plaza = $this->ultimo('app_vacantes')->id;
        $this->ok(1, "/turnos-extra/local-{$plaza}/desasignar", ['vacante_id' => $plaza]);
        $this->assertSame([['libre'], false], [$this->tiposDia(self::AGENTE, $f), DB::table('app_vacantes')->where('id', $plaza)->exists()]);
    }

    public function test_descanso_y_horas_maximas_se_pueden_saltar_y_los_solapes_no(): void
    {
        $f = $this->diaCon('dia', 30);
        $resumen = fn (string $dia, string $ini, string $fin) => $this->como(1)->getJson(self::HORAS.'/resumen?policia='.self::AGENTE."&fecha={$dia}&hora_inicio={$ini}&hora_fin={$fin}")->json();
        $this->assertTrue($resumen($f, '18:00', '23:00')['forzable'], '17 h seguidas');
        $this->assertStringContainsString('Asignar igualmente', $this->rechazado(1, self::HORAS, $this->horas($f, '18:00', '23:00')));

        $this->assertFalse($resumen($f, '16:00', '20:00')['forzable']);
        $this->assertStringContainsString('se pisan', $this->rechazado(1, self::HORAS, $this->horas($f, '16:00', '20:00', ['forzar' => 1])));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::AGENTE, $f));

        $this->ok(1, self::HORAS, $this->horas($f, '18:00', '23:00', ['forzar' => 1]));
        $this->assertSame(5.0, $this->extra($f));
        $this->assertTrue(DB::table('app_auditoria')->where('accion', 'turno_extra_igualmente')->where('objetivo_id', self::AGENTE)->exists());

        // Día y Tarde el mismo día (24 h): se avisa, pero por urgencia se permite.
        $dt = $this->diaCon('dia', 45);
        $r = $resumen($dt, '18:00', '06:00');
        $this->assertTrue($r['forzable']);
        $this->assertStringContainsString('Serían 24 h seguidas con el Día (06:00–18:00)', $r['problema']);
        $this->assertStringContainsString('Asignar igualmente', $this->rechazado(1, self::HORAS, $this->horas($dt, '18:00', '06:00')));
        $this->ok(1, self::HORAS, $this->horas($dt, '18:00', '06:00', ['forzar' => 1]));
        $this->assertEqualsCanonicalizing(['trabajo:dia', 'trabajo:noche'], $this->tiposDia(self::AGENTE, $dt));

        // Lo que se pisa, tampoco por urgencia, en Sa Pobla ni en otro municipio.
        $base = ['fecha' => $f, 'fecha_fin' => $f, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'rango', 'hora_inicio' => '10:00', 'hora_fin' => '14:00'];
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla'] + $base);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro'] + $base);
        foreach (['local-'.$this->ultimo('app_vacantes')->id, 'mun-'.$this->ultimo('turnos_municipales')->id] as $ref) {
            $this->assertStringContainsString('ni por urgencia', $this->rechazado(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE, 'manual' => 1, 'forzar' => 1]), $ref);
        }
    }

    public function test_quien_esta_ausente_no_puede_sumar_horas(): void
    {
        $f = $this->diaCon('dia', 40);
        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe con fiebre']);
        $r = $this->como(1)->getJson(self::HORAS.'/resumen?policia='.self::AGENTE."&fecha={$f}&hora_inicio=18:00&hora_fin=21:00")->json();
        $this->assertStringContainsString('está de baja', $r['problema']);
        $this->rechazado(1, self::HORAS, $this->horas($f, '18:00', '21:00', ['forzar' => 1]));
        $this->assertSame(0.0, $this->extra($f));
    }

    /** La ventana y la pantalla de un día ofrecen solo lo que se puede hacer con lo que lleva. */
    public function test_cada_dia_ofrece_solo_lo_que_se_puede_hacer(): void
    {
        $trabaja = $this->diaCon('dia', 40);
        $libre = $this->diaLibre(self::AGENTE, $trabaja);
        $ver = fn (string $f, string $accion = '') => $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}".($accion ? "&accion={$accion}" : ''));
        $opciones = fn (string $f) => strip_tags((string) str($ver($f)->getContent())->after('id="aj-acciones"')->before('id="aj-accion"'));

        $this->assertStringContainsString('Ponerle a trabajar', $opciones($libre));
        $this->assertStringNotContainsString('Dejarlo libre', $opciones($libre));
        $this->assertStringNotContainsString('ausencia', $opciones($libre));
        $this->assertStringContainsString('Poner una ausencia', $opciones($trabaja));
        $this->assertStringContainsString('Añadir horas extra', $opciones($trabaja));
        $this->assertStringNotContainsString('Ponerle a trabajar', $opciones($trabaja));
        $this->assertStringContainsString('Dejarlo libre', $opciones($trabaja));

        // Cada acción enseña solo su parte y lo demás no se envía.
        $grupos = fn (string $f, string $accion) => array_values(array_filter(['turno', 'ausencia', 'libre'], fn ($g) => preg_match('/id="aj-grupo-'.$g.'"[^>]*disabled/', $ver($f, $accion)->getContent()) === 0));
        $this->assertSame([['turno'], ['turno'], ['ausencia'], ['libre']], [$grupos($libre, 'trabajar'), $grupos($trabaja, 'turno'), $grupos($trabaja, 'ausencia'), $grupos($trabaja, 'libre')]);

        // Un error vuelve a la misma parte y, si se puede saltar, sale la casilla.
        $antes = self::mas($this->diaCon('dia', 60), -1);
        $ver($antes, 'trabajar')->assertDontSee('id="aj-forzar"', false);
        $this->como(1)->followingRedirects()->post('/cuadrantes/ajuste', $this->ajuste($antes, 'noche'))->assertSee('id="aj-forzar"', false)->assertSee('Ponerle a trabajar');
        session()->flush();

        // Ausente: lo primero es su solicitud, también en la ventana del cuadrante.
        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $trabaja, 'fecha_fin' => $trabaja, 'motivo' => 'Gripe con fiebre']);
        $url = route('bajas.show', $this->ultimo('app_solicitudes_baja')->id);
        $this->assertStringContainsString('Ver la solicitud', $opciones($trabaja));
        $ver($trabaja)->assertSee($url);
        $this->como(1)->getJson('/cuadrantes/ajuste/historial?policia='.self::AGENTE."&fecha={$trabaja}")->assertJson(['solicitud' => $url]);
        $this->puedeVer(1, '/cuadrante?mes='.substr($trabaja, 0, 7))->assertSee('data-estado="ausente"', false)->assertSee('data-estado="libre"', false)->assertSee('data-estado="trabaja"', false);
    }

    /** Quien gestiona el cuadrante ve si cada día suma horas extra, con las mismas horas que el cómputo del año. */
    public function test_se_ve_si_cada_dia_suma_horas_extra(): void
    {
        $trabaja = $this->diaCon('dia', 40);
        $computo = function (string $f, int $quien = 1): ?string {
            $html = $this->puedeVer($quien, '/cuadrante?mes='.substr($f, 0, 7))->getContent();

            return preg_match('/data-policia="'.self::AGENTE.'"[^>]*data-fecha="'.$f.'"[^>]*data-computo="([^"]*)"/', $html, $m) ? $m[1] : null;
        };
        $this->assertSame('No suma horas extra.', $computo($trabaja));
        $this->assertNull($computo($this->diaLibre(self::AGENTE, $trabaja)));
        $this->assertNull($computo($trabaja, self::AGENTE));

        $this->ok(1, '/cuadrantes/ajuste/horas', $this->horas($trabaja, '18:00', '20:30'));
        $this->assertSame('Suma 2,5 h extra.', $computo($trabaja));
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$trabaja}")->assertSee('Ahora: Suma 2,5 h extra.');

        // Una prolongación solo suma si está marcada para contar.
        DB::table('app_solicitudes_prolongacion')->insert(['solicitante_id' => self::AGENTE, 'fecha' => $trabaja, 'minutos' => 60, 'motivo' => 'Atestado', 'estado' => 'aprobada', 'cuenta_para_prioridad' => false, 'creado_por_id' => self::AGENTE]);
        $this->assertSame('Suma 2,5 h extra. La prolongación de 1 h no cuenta.', $computo($trabaja));
        DB::table('app_solicitudes_prolongacion')->where('solicitante_id', self::AGENTE)->update(['cuenta_para_prioridad' => true]);
        $this->assertSame('Suma 3,5 h extra.', $computo($trabaja));

        $anio = substr($trabaja, 0, 4);
        $delAnio = array_filter(Prioridad::porDia("{$anio}-01-01", "{$anio}-12-31"), fn ($k) => str_starts_with($k, self::AGENTE.'|'), ARRAY_FILTER_USE_KEY);
        $this->assertEqualsWithDelta(Prioridad::stats((int) $anio)[self::AGENTE]['total'], array_sum(array_column($delAnio, 'suma')), 0.01);
    }

    public function test_un_dia_en_un_dia_libre_cuenta_como_turno_extra(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(30));
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}")->assertDontSee('value="doble"', false)->assertSee('Un turno extra: se suma a sus horas extra');
        $this->rechazado(1, '/cuadrantes/ajuste', $this->ajuste($f, 'doble'));
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'dia'));
        $this->assertStringContainsString('Se suman 12 h', $this->ultimoAviso);
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(12.0, $this->extra($f));

        // Con otro horario cuentan esas horas, no las 12.
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'dia', ['horario_medida' => 1, 'jornada_inicio' => '08:00', 'jornada_fin' => '14:00']));
        $this->assertSame(['trabajo:extra@08:00-14:00'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(6.0, $this->extra($f));

        // Libre quita las horas, sin dejar una plaza por cubrir.
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'libre'));
        $this->assertSame(0.0, $this->extra($f));
        $this->assertSame(0, DB::table('app_vacantes')->where('fecha', $f)->count());
    }

    public function test_cambiar_su_turno_no_suma_y_conserva_las_horas_extra_del_dia(): void
    {
        $f = $this->diaCon('dia', 30);
        $this->ok(1, self::HORAS, $this->horas($f, '18:00', '21:00'));
        $url = '/cuadrantes/ajuste';
        $this->ok(1, $url, $this->ajuste($f, 'dia', ['horario_medida' => 1, 'jornada_inicio' => '08:00', 'jornada_fin' => '18:00']));
        $this->assertEqualsCanonicalizing(['dia@08:00-18:00', 'extra@18:00-21:00'], Jornada::agenda(self::AGENTE, $f));
        $this->assertSame(3.0, $this->extra($f));
        // Una Tarde se pisaría con esas horas, ni forzando.
        $this->assertStringContainsString('se pisan', $this->rechazado(1, $url, $this->ajuste($f, 'noche', ['forzar' => 1])));

        $this->ok(1, "{$url}/quitar", ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertEqualsCanonicalizing(['dia', 'extra@18:00-21:00'], Jornada::agenda(self::AGENTE, $f));

        // Quitado su turno y vuelto a poner, sigue siendo el suyo.
        $g = $this->diaCon('dia', 60);
        $this->ok(1, $url, $this->ajuste($g, 'libre'));
        $this->ok(1, $url, $this->ajuste($g, 'dia'));
        $this->assertSame([['trabajo:dia'], 3.0], [$this->tiposDia(self::AGENTE, $g), $this->extra($f)]);
    }

    public function test_mover_un_turno_a_un_dia_libre_no_suma_y_al_quitarlo_vuelven_los_dos_dias(): void
    {
        $de = $this->diaCon('noche', 30);
        $f = self::mas($de, 2);
        $mover = $this->ajuste($f, 'noche', ['como' => 'mover', 'mover_de' => $de]);
        $this->assertStringContainsString('qué día deja', $this->rechazado(1, '/cuadrantes/ajuste', ['mover_de' => ''] + $mover));
        $this->ok(1, '/cuadrantes/ajuste', $mover);
        $this->assertSame([['libre'], ['trabajo:noche'], 0.0], [$this->tiposDia(self::AGENTE, $de), $this->tiposDia(self::AGENTE, $f), $this->extra($f)]);

        // El día que se ha quedado libre lo es de verdad: volver a ponerle un turno ya son horas extra.
        DB::beginTransaction();
        $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($de, 'noche', ['forzar' => 1]));
        $this->assertSame(12.0, $this->extra($de));
        DB::rollBack();

        $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
        $this->assertSame([['trabajo:noche'], ['libre']], [$this->tiposDia(self::AGENTE, $de), $this->tiposDia(self::AGENTE, $f)]);
    }

    public function test_en_varios_dias_los_libres_se_saltan_y_se_avisa(): void
    {
        $tarde = $this->diaCon('noche', 30);
        $datos = ['policias' => [self::AGENTE], 'desde' => $tarde, 'hasta' => self::mas($tarde, 1), 'modo' => 'noche', 'jornada_inicio' => '14:00', 'jornada_fin' => '20:00'];
        $this->como(1)->post('/cuadrantes/ajuste/varios', $datos);
        $this->assertStringContainsString('libra ese día', implode(' ', self::errores()));
        $this->assertSame(['noche@14:00-20:00'], Jornada::agenda(self::AGENTE, $tarde));
        $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, self::mas($tarde, 1)));
        $this->assertSame(0.0, $this->extra($tarde));
    }

    public function test_un_cambio_de_turno_no_borra_las_horas_extra_de_ese_dia(): void
    {
        $f = $this->diaCon('dia', 30);
        $this->ok(1, self::HORAS, $this->horas($f, '18:00', '20:00'));
        // El colega le cambia un Día en que los dos libran del otro.
        $suyo = null;
        for ($i = 0; $i < 20 && ! $suyo; $i++) {
            [$g, $t] = $this->diaTrabajo(self::COLEGA, self::mas($f, 4), $i);
            $suyo = $t === 'dia' && $this->tiposDia(self::AGENTE, $g) === ['libre'] ? $g : null;
        }
        $this->assertNotNull($suyo);
        $this->ok(self::AGENTE, '/cambios', ['destinatario_id' => self::COLEGA, 'fecha_solicitante' => $f, 'turno_solicitante' => 'dia', 'fecha_destinatario' => $suyo, 'turno_destinatario' => 'dia', 'motivo' => 'Familia']);
        $id = $this->ultimo('app_solicitudes_cambio')->id;
        $this->ok(self::COLEGA, "/cambios/{$id}/aceptar");
        if (DB::table('app_solicitudes_cambio')->where('id', $id)->value('estado') !== 'aprobada') {
            $this->ok(1, "/cambios/{$id}/aprobar");
        }
        $this->assertSame(['trabajo:extra@18:00-20:00'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(['trabajo:dia'], $this->tiposDia(self::COLEGA, $f));
        $this->assertSame(2.0, $this->extra($f));

        $this->ok(1, "/cambios/{$id}/cancelar", ['motivo' => 'Ya no hace falta']);
        $this->assertEqualsCanonicalizing(['trabajo:dia', 'trabajo:extra@18:00-20:00'], $this->tiposDia(self::AGENTE, $f));
        $this->assertSame(['libre'], $this->tiposDia(self::COLEGA, $f));
    }

    public function test_el_reporte_no_omite_a_los_asignados_si_queda_otra_plaza_libre(): void
    {
        $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(30));
        $base = ['fecha' => $f, 'fecha_fin' => $f, 'plazas' => 2, 'motivo' => 'Refuerzo de fiestas', 'inscripcion_hasta' => $this->plazo(), 'modalidad' => 'rango'];
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'hora_inicio' => '08:00', 'hora_fin' => '10:00'] + $base);
        $this->ok(1, '/turnos-extra', ['municipio' => 'Muro', 'hora_inicio' => '10:00', 'hora_fin' => '12:00'] + $base);
        foreach (['local-'.$this->ultimo('app_vacantes')->id, 'mun-'.$this->ultimo('turnos_municipales')->id] as $ref) {
            $this->ok(1, "/turnos-extra/{$ref}/asignar", ['policia_id' => self::AGENTE, 'manual' => 1]);
        }
        $csv = $this->como(1)->get("/reportes/turnos-extra?formato=csv&desde={$f}&hasta={$f}")->streamedContent();
        $this->assertStringContainsString('08:00', $csv);
        $this->assertStringContainsString('Muro', $csv);
    }

    public function test_el_turno_que_vuelve_por_una_baja_no_se_pone_si_no_deja_descanso(): void
    {
        foreach ([true, false] as $sinDescanso) {
            DB::beginTransaction();
            // El colega hacía ese turno por un cambio con el agente, que libra ese día.
            $f = $this->diaLibreHolgado(self::AGENTE, $this->dia(30));
            foreach (['policia_id' => self::COLEGA] as $pid) {
                $filas = fn () => DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id'))->where('fecha', $f);
                $filas()->update(['tipo' => 'trabajo', 'turno' => 'dia']);
            }
            DB::table('app_solicitudes_cambio')->insert(['solicitante_id' => self::AGENTE, 'destinatario_id' => self::COLEGA, 'fecha_solicitante' => $f, 'turno_solicitante' => 'dia',
                'fecha_destinatario' => self::mas($f, 20), 'turno_destinatario' => 'dia', 'estado' => 'aprobada', 'creado_en' => now()]);
            if ($sinDescanso) {
                $this->ok(1, self::HORAS, $this->horas(self::mas($f, -1), '18:00', '02:00'));
            }
            $antes = $this->extra($f);
            $this->ok(1, '/bajas', ['policia_id' => self::COLEGA, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe con fiebre']);
            $this->assertSame([$sinDescanso ? 'libre' : 'trabajo:dia'], $this->tiposDia(self::AGENTE, $f));
            $this->assertSame($sinDescanso ? 1 : 0, $this->avisos(1, 'pero no se le ha puesto'));
            $this->assertSame($antes, $this->extra($f), 'El Art. 10 no suma horas extra');
            DB::rollBack();
        }
    }

    /** @return array<string, mixed> */
    private function jornada(string $f, string $inicio, string $fin, string $modo = 'dia', array $mas = []): array
    {
        return $this->ajuste($f, $modo, $mas + ['horario_medida' => 1, 'jornada_inicio' => $inicio, 'jornada_fin' => $fin]);
    }

    public function test_alargar_la_jornada_suma_solo_lo_que_pasa_de_12_horas(): void
    {
        $f = $this->diaCon('dia', 30);
        // Otro horario de 12 h o menos: no suma.
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '08:00', '20:00'));
        $this->assertSame([['dia@08:00-20:00'], 0.0], [Jornada::agenda(self::AGENTE, $f), $this->extra($f)]);

        // De 06:00 a 20:00 son 14 h: su Día y 2 h extra.
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '20:00'));
        $this->assertStringContainsString('se suma a sus horas extra: 2 h', $this->ultimoAviso);
        $this->assertEqualsCanonicalizing(['dia', 'extra@18:00-20:00'], Jornada::agenda(self::AGENTE, $f));
        $this->assertSame(2.0, $this->extra($f));
        // Al volver a abrirla sale la jornada entera, con lo que se quitaría.
        $this->puedeVer(1, '/cuadrantes/ajuste?policia='.self::AGENTE."&fecha={$f}&accion=turno")
            ->assertSee('name="jornada_inicio" value="06:00"', false)->assertSee('name="jornada_fin" value="20:00"', false)->assertSee('data-de-mas="2"', false);
        $this->assertStringContainsString('Ya tiene esa jornada', $this->rechazado(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '20:00')));

        // Alargarla otra vez cambia las horas de más, no las suma dos veces.
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '21:00'));
        $this->assertSame(3.0, $this->extra($f));
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '08:00', '21:00'));
        $this->assertEqualsCanonicalizing(['dia@08:00-20:00', 'extra@20:00-21:00'], Jornada::agenda(self::AGENTE, $f));
        $this->assertSame(1.0, $this->extra($f));
    }

    /** Principio general: si se quita, todo se queda como estaba. */
    public function test_las_horas_de_mas_se_van_si_la_jornada_se_quita_o_vuelve_a_12_horas(): void
    {
        $f = $this->diaCon('dia', 30);
        $sinHoras = function (string $como) use ($f) {
            $this->assertSame(0.0, $this->extra($f), $como);
            $this->assertFalse(DB::table('app_vacantes')->where('fecha', $f)->exists(), "{$como}: no queda ninguna plaza");
        };
        $quitar = ['policia_id' => self::AGENTE, 'fecha' => $f];
        foreach ([
            'normal' => fn () => $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '18:00')),
            'más corta' => fn () => $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '08:00', '20:00')),
            'quitar ajuste' => fn () => $this->ok(1, '/cuadrantes/ajuste/quitar', $quitar),
            'libre' => fn () => $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'libre')),
            'permiso' => fn () => $this->ok(1, '/cuadrantes/ajuste', $this->ajuste($f, 'permiso', ['tipo_permiso_id' => DB::table('app_tipos_permiso')->orderBy('id')->value('id')])),
        ] as $como => $hacer) {
            DB::beginTransaction();
            $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '20:00'));
            $this->assertSame(2.0, $this->extra($f));
            $hacer();
            $sinHoras($como);
            $this->assertSame(1, $this->avisos(self::AGENTE, 'Te han quitado las horas extra'), $como);
            DB::rollBack();
        }

        // Las horas puestas aparte con «Añadir horas extra» no son de la jornada: se quedan.
        $this->ok(1, self::HORAS, $this->horas($f, '18:00', '19:00'));
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '08:00', '18:00'));
        $this->ok(1, '/cuadrantes/ajuste/quitar', $quitar);
        $this->assertSame(1.0, $this->extra($f));
    }

    public function test_una_baja_en_una_jornada_alargada_se_lleva_las_horas_de_mas_y_no_vuelven_sin_contar(): void
    {
        $f = $this->diaCon('dia', 30);
        $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '06:00', '20:00'));
        $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe con fiebre']);
        $this->assertSame([['baja:dia'], 0.0], [$this->tiposDia(self::AGENTE, $f), $this->extra($f)]);
        $this->ok(1, '/bajas/'.$this->ultimo('app_solicitudes_baja')->id.'/cancelar', ['motivo' => 'Registrada por error']);
        $this->assertSame([['trabajo:dia'], 0.0], [$this->tiposDia(self::AGENTE, $f), $this->extra($f)]);
    }

    public function test_una_tarde_alargada_que_acaba_al_dia_siguiente_tambien_vuelve_a_como_estaba(): void
    {
        $f = $this->diaCon('noche', 30);
        $manana = self::mas($f, 1);
        $antes = [$this->tiposDia(self::AGENTE, $f), $this->tiposDia(self::AGENTE, $manana)];
        foreach (['quitar', 'baja'] as $como) {
            DB::beginTransaction();
            $this->ok(1, '/cuadrantes/ajuste', $this->jornada($f, '18:00', '08:00', 'noche', ['forzar' => 1]));
            $this->assertSame(2.0, $this->extra($manana));
            $this->assertContains('extra@06:00-08:00', Jornada::agenda(self::AGENTE, $manana));
            if ($como === 'quitar') {
                $this->ok(1, '/cuadrantes/ajuste/quitar', ['policia_id' => self::AGENTE, 'fecha' => $f]);
                $this->assertSame($antes, [$this->tiposDia(self::AGENTE, $f), $this->tiposDia(self::AGENTE, $manana)]);
            } else {
                $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe con fiebre']);
            }
            $this->assertSame(0.0, $this->extra($manana), $como);
            DB::rollBack();
        }
    }
}
