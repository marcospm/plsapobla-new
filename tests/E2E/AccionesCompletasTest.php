<?php

namespace Tests\E2E;

use App\Services\HojaServicioService;
use App\Services\InformeFdsService;
use Illuminate\Support\Facades\DB;

/** Acciones que ninguna otra prueba hacía de principio a fin, y las fechas de Sant Antoni puestas desde Configuraciones. */
class AccionesCompletasTest extends E2ETestCase
{
    private const AGENTE = 3;

    protected function preparar(): void
    {
        $this->guardarReglas(['ap' => ['minAgentesEnTurno' => 0, 'maxHorasAntelacion' => 8000], 'compensacion' => ['minAgentesEnTurno' => 0],
            'vacaciones' => ['minDotacionPorTurno' => 0, 'maxPersonasPorGrupo' => 9]]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(150), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(150), 'fase' => 3]);
    }

    /** @return array<string, array{agentes: list<string>, texto: string}> los turnos del último informe, descifrados */
    private function turnosDelInforme(): array
    {
        return InformeFdsService::turnosDe($this->ultimo('app_informes_fin_de_semana'));
    }

    private function estado(string $tabla, int $id): string
    {
        return (string) DB::table($tabla)->where('id', $id)->value('estado');
    }

    public function test_una_baja_libera_el_turno_extra_de_dia_o_de_tarde_que_tenia_asignado(): void
    {
        foreach (['dia' => 20, 'noche' => 50] as $turno => $desde) {
            $f = $this->diaLibreHolgado(self::AGENTE, $this->dia($desde));
            $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $f, 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $this->plazo()]);
            $plaza = (int) $this->ultimo('app_vacantes')->id;
            $this->ok(1, "/turnos-extra/local-{$plaza}/asignar", ['policia_id' => self::AGENTE, 'manual' => 1]);
            $this->assertSame(["trabajo:{$turno}"], $this->tiposDia(self::AGENTE, $f));

            $this->ok(1, '/bajas', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f, 'motivo' => 'Gripe']);
            $this->assertNull(DB::table('app_vacantes')->where('id', $plaza)->value('policia_asignado_id'), "La plaza de {$turno} queda libre para otro");
            $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $f));
            $this->puedeVer(1, "/turnos-extra/local-{$plaza}");

            // Al cancelar la baja no vuelve un turno de trabajo que ya no tiene.
            $this->ok(1, '/bajas/'.DB::table('app_solicitudes_baja')->where('solicitante_id', self::AGENTE)->max('id').'/cancelar', ['motivo' => 'Alta']);
            $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $f));
        }
    }

    public function test_rechazar_pide_motivo_y_no_toca_el_cuadrante(): void
    {
        [$f, $t] = $this->diaCompensable(self::AGENTE, $this->dia(12));
        $this->ok(self::AGENTE, '/compensacion', ['fecha' => $f, 'turno' => $t, 'motivo' => '']);
        [$fp, $tp] = $this->diaTrabajo(self::AGENTE, $this->dia(-12));
        $ahora = now();
        $pro = DB::table('app_solicitudes_prolongacion')->insertGetId(['solicitante_id' => self::AGENTE, 'creado_por_id' => self::AGENTE, 'fecha' => $fp, 'turno' => $tp, 'minutos' => 60, 'motivo' => 'Detenido', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        $esp = DB::table('app_especialidades')->insertGetId(['codigo' => 'REV', 'nombre' => 'Revisión', 'activo' => true, 'creado_en' => $ahora]);
        $te = DB::table('app_solicitudes_turno_especifico')->insertGetId(['especialidad_id' => $esp, 'solicitante_id' => self::AGENTE, 'creado_por_id' => self::AGENTE, 'fecha' => $fp, 'minutos' => 120, 'motivo' => 'Apoyo', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);

        foreach ([['compensacion', 'app_solicitudes_compensacion', (int) $this->ultimo('app_solicitudes_compensacion')->id],
            ['prolongacion', 'app_solicitudes_prolongacion', $pro], ['turnos-especificos', 'app_solicitudes_turno_especifico', $te]] as [$ruta, $tabla, $id]) {
            $this->assertStringContainsString('motivo', $this->rechazado(1, "/{$ruta}/{$id}/rechazar", ['motivo' => '']), $ruta);
            $this->rechazado(4, "/{$ruta}/{$id}/rechazar", ['motivo' => 'No me toca a mí']);
            $this->assertSame('pendiente_aprobacion', $this->estado($tabla, $id));
            $this->ok(1, "/{$ruta}/{$id}/rechazar", ['motivo' => 'Necesidades del servicio.']);
            $this->assertSame('rechazada', $this->estado($tabla, $id));
            $this->puedeVer(self::AGENTE, "/{$ruta}/{$id}")->assertSee('Necesidades del servicio.');
        }
        $this->assertSame(["trabajo:{$t}"], $this->tiposDia(self::AGENTE, $f));
    }

    public function test_el_agente_cambia_su_permiso_mientras_esta_pendiente(): void
    {
        [$f1] = $this->diaTrabajo(self::AGENTE, $this->dia(25));
        [$f2] = $this->diaTrabajo(self::AGENTE, $this->dia(25), 1);
        $datos = ['tipo_permiso_id' => DB::table('app_tipos_permiso')->min('id'), 'motivo' => 'Cita médica'];
        $this->ok(self::AGENTE, '/permisos', $datos + ['fecha_inicio' => $f1, 'fecha_fin' => $f1]);
        $id = (int) $this->ultimo('app_solicitudes_permiso')->id;
        $this->rechazado(4, "/permisos/{$id}/editar", $datos + ['fecha_inicio' => $f2, 'fecha_fin' => $f2]);
        $this->ok(self::AGENTE, "/permisos/{$id}/editar", $datos + ['fecha_inicio' => $f2, 'fecha_fin' => $f2]);
        $this->assertSame($f2, substr((string) DB::table('app_solicitudes_permiso')->where('id', $id)->value('fecha_inicio'), 0, 10));
        $this->ok(1, "/permisos/{$id}/aprobar");
        $this->rechazado(self::AGENTE, "/permisos/{$id}/editar", $datos + ['fecha_inicio' => $f1, 'fecha_fin' => $f1]);
        $this->assertStringStartsWith('trabajo', $this->tiposDia(self::AGENTE, $f1)[0]);
        $this->assertStringStartsWith('permiso', $this->tiposDia(self::AGENTE, $f2)[0]);
    }

    public function test_aprobar_y_rechazar_vacaciones_desde_la_planificacion(): void
    {
        [$f1] = $this->diaTrabajo(self::AGENTE, $this->dia(80));
        [$f2] = $this->diaTrabajo(self::AGENTE, $this->dia(90));
        foreach ([$f1, $f2] as $f) {
            $this->ok(self::AGENTE, '/vacaciones', ['periodos' => [['inicio' => $f, 'fin' => '']]]);
        }
        [$id2, $id1] = DB::table('app_solicitudes_vacaciones')->where('solicitante_id', self::AGENTE)->orderByDesc('id')->limit(2)->pluck('id')->all();
        $this->rechazado(4, "/vacaciones/planificacion/{$id1}/aprobar");
        $this->ok(1, "/vacaciones/planificacion/{$id1}/aprobar");
        $this->assertSame('aprobada', $this->estado('app_solicitudes_vacaciones', $id1));
        $this->assertStringStartsWith('vacaciones', $this->tiposDia(self::AGENTE, $f1)[0]);
        $this->assertStringContainsString('motivo', $this->rechazado(1, "/vacaciones/planificacion/{$id2}/rechazar"));
        $this->ok(1, "/vacaciones/planificacion/{$id2}/rechazar", ['motivo' => 'Ese día ya hay dos de vacaciones.']);
        $this->assertSame('rechazada', $this->estado('app_solicitudes_vacaciones', $id2));
        $this->assertStringStartsWith('trabajo', $this->tiposDia(self::AGENTE, $f2)[0]);
    }

    public function test_el_informe_semanal_copia_las_hojas_y_se_notifica(): void
    {
        $viernes = InformeFdsService::rango($this->domingoTarde(self::AGENTE, $this->dia(70)))['viernes'];
        DB::table(InformeFdsService::TABLA)->delete();
        $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $viernes, 'idioma' => 'es', 'redactor_id' => self::AGENTE]);
        $id = (int) $this->ultimo('app_informes_fin_de_semana')->id;
        DB::table('app_hojas_servicio')->insert(['fecha' => $viernes, 'turno' => 'noche', 'agentes' => '[]', 'servicios' => json_encode([['hora' => '20:00', 'descripcion' => 'Control en la plaza']]), 'creado_en' => now(), 'creado_por_id' => 1]);
        $this->ok(self::AGENTE, "/informes-fin-de-semana/{$id}/importar");
        $this->assertSame('20:00 Control en la plaza', $this->turnosDelInforme()['viernes_noche']['texto']);

        $this->assertStringContainsString('No hay nadie configurado', $this->rechazado(self::AGENTE, "/informes-fin-de-semana/{$id}/notificar"));
        $this->guardarReglas(['informeFinDeSemana' => ['destinatariosIds' => [5]]]);
        $this->rechazado(4, "/informes-fin-de-semana/{$id}/notificar");
        $this->ok(self::AGENTE, "/informes-fin-de-semana/{$id}/notificar");
        $this->assertSame(1, DB::table('app_notificaciones')->where('user_id', 5)->where('message', 'like', '%ha terminado el informe de fin de semana%')->count());
    }

    public function test_el_informe_solo_lo_cambia_quien_trabaja_el_domingo_por_la_tarde_o_gestiona_el_cuadrante(): void
    {
        $domingo = $this->domingoTarde(self::AGENTE, $this->dia(70));
        DB::table(InformeFdsService::TABLA)->delete();
        $deTarde = app(HojaServicioService::class)->deTurno($domingo, 'noche')->pluck('id')->all();
        [$otro, $responsable] = DB::table('policias')->where('activo', true)->where('id', '!=', 1)->whereNotIn('id', $deTarde)->orderBy('id')->limit(2)->pluck('id')->all();
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [$responsable]]]);
        $nuevo = ['fecha_ref' => $domingo, 'idioma' => 'es'];

        $this->assertStringContainsString('domingo por la tarde', $this->rechazado($otro, '/informes-fin-de-semana', $nuevo));
        $this->ok(self::AGENTE, '/informes-fin-de-semana', $nuevo);
        $url = '/informes-fin-de-semana/'.$this->ultimo('app_informes_fin_de_semana')->id;

        foreach ([1, $responsable, self::AGENTE] as $quien) {
            $this->puedeVer($quien, '/informes-fin-de-semana')->assertSee($url.'"', false);
            $this->puedeVer($quien, $url)->assertSee('id="form-fds"', false);
            $this->ok($quien, $url, ['idioma' => 'es', 'nombre' => "Lo cambia {$quien}"]);
            $this->assertSame("Lo cambia {$quien}", $this->ultimo('app_informes_fin_de_semana')->nombre);
        }

        // Los demás solo lo leen, aunque abran la dirección de editar.
        $this->puedeVer($otro, '/informes-fin-de-semana')->assertSee("{$url}/leer", false)->assertDontSee($url.'"', false);
        $this->puedeVer($otro, $url)->assertSee('Descargar PDF')->assertDontSee('id="form-fds"', false);
        $this->rechazado($otro, $url, ['idioma' => 'es', 'nombre' => 'No debe']);
        $this->rechazado($otro, "{$url}/importar");
        $this->rechazado($otro, "{$url}/eliminar");
        $this->assertSame('Lo cambia '.self::AGENTE, $this->ultimo('app_informes_fin_de_semana')->nombre);
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [0]]]);
    }

    public function test_sin_hojas_de_servicio_el_informe_ni_las_nombra_ni_las_copia(): void
    {
        $fecha = $this->dia(-30);
        $viernes = InformeFdsService::rango($fecha)['viernes'];
        DB::table('app_hojas_servicio')->insert(['fecha' => $viernes, 'turno' => 'dia', 'agentes' => '[]', 'servicios' => json_encode([['hora' => '10:00', 'descripcion' => 'Servicio de la hoja']]), 'creado_en' => now(), 'creado_por_id' => 1]);
        $this->puedeVer(1, '/informes-fin-de-semana')->assertSee(route('hojas-servicio.index'), false);

        $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => false]]]);
        try {
            $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $fecha, 'idioma' => 'es']);
            $id = (int) $this->ultimo('app_informes_fin_de_semana')->id;
            $this->ok(1, "/informes-fin-de-semana/{$id}/importar", ['todos' => 1]);
            $this->assertStringNotContainsString('Servicio de la hoja', json_encode($this->turnosDelInforme()));
            foreach ([1, self::AGENTE] as $quien) {
                foreach (['/informes-fin-de-semana', '/informes-fin-de-semana/nuevo', "/informes-fin-de-semana/{$id}", '/guias/informe-semanal'] as $url) {
                    $this->puedeVer($quien, $url)->assertDontSee(route('hojas-servicio.index').'"', false);
                    // Solo lo que se ve: el código de la página sí las nombra en un comentario.
                    $this->assertStringNotContainsStringIgnoringCase('hojas de servicio', strip_tags(preg_replace('#<script.*?</script>#s', '', $this->puedeVer($quien, $url)->getContent())));
                }
            }
        } finally {
            $this->guardarReglas(['dashboard' => ['modulos' => ['hojasServicio' => true]]]);
        }
        $this->puedeVer(1, "/informes-fin-de-semana/{$id}")->assertSee('Copiar de las hojas de servicio');
    }

    public function test_el_informe_sale_con_los_agentes_de_turno_y_sin_los_ausentes(): void
    {
        $rango = InformeFdsService::rango($this->dia(40));
        $turno = fn (string $f, string $t) => DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.fecha', $f)->where('d.tipo', 'trabajo')->where('d.turno', $t)->where('p.activo', true)->pluck('p.numero_interno', 'p.id')->all();
        $ausente = null;
        foreach ($rango as $f) {
            foreach (['dia', 'noche'] as $t) {
                $ausente ??= ($de = $turno($f, $t)) ? [array_key_first($de), $f, $t, (string) reset($de)] : null;
            }
        }
        $this->assertNotNull($ausente, 'Alguien trabaja ese fin de semana');
        [$pid, $fecha, $cual, $numero] = $ausente;
        $this->ok(1, '/bajas', ['policia_id' => $pid, 'fecha_inicio' => $fecha, 'fecha_fin' => $fecha, 'motivo' => 'Gripe']);

        $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $rango['sabado'], 'idioma' => 'es']);
        $informe = $this->ultimo('app_informes_fin_de_semana');
        $turnos = $this->turnosDelInforme();
        foreach ($rango as $dia => $f) {
            foreach (['dia', 'noche'] as $t) {
                $this->assertEqualsCanonicalizing(array_map('strval', array_values($turno($f, $t))), $turnos["{$dia}_{$t}"]['agentes'], "{$dia} {$t}");
            }
        }
        $clave = array_search($fecha, $rango, true)."_{$cual}";
        $this->assertNotContains($numero, $turnos[$clave]['agentes'], 'El que está de baja no sale');
        $this->puedeVer(1, "/informes-fin-de-semana/{$informe->id}")->assertSee('Cambiar agentes')->assertSee('Poner los del cuadrante')
            ->assertSee('Servicios destacados')->assertSee('Datos del comunicado')->assertSee('Descargar PDF')->assertSee('Copiar texto');

        // Se empieza a escribir por el viernes: sale abierto, y los otros dos días, plegados.
        preg_match_all('#<details class="fds-dia-block"([^>]*)>\s*<summary><span>(\S+)#u', $this->puedeVer(1, "/informes-fin-de-semana/{$informe->id}")->getContent(), $dias);
        $this->assertSame(['Viernes' => 'open', 'Sábado' => '', 'Domingo' => ''], array_combine($dias[2], array_map('trim', $dias[1])));

        // Lo cambiado a mano se queda como está.
        $turnos[$clave]['agentes'] = [$numero];
        $this->ok(1, "/informes-fin-de-semana/{$informe->id}", ['idioma' => 'es', 'turnos' => $turnos]);
        $this->assertSame([$numero], $this->turnosDelInforme()[$clave]['agentes']);
    }

    public function test_los_servicios_del_informe_llevan_formato_y_los_antiguos_siguen_igual(): void
    {
        $servicios = InformeFdsService::servicios(...);
        $this->assertSame('<ul class="fds-preview-servicios"><li>10:00 Control &amp; aviso</li><li>Atestado</li></ul>', $servicios("- 10:00 Control & aviso\n\n2) Atestado"));
        $this->assertSame('<p>Uno solo</p>', $servicios('Uno solo'));
        $this->assertSame('', $servicios("\n"));
        $this->assertSame('<ul class="fds-preview-servicios"><li><strong>Robo</strong> en la plaza</li><li>Fin</li></ul>', $servicios('<div><b>Robo</b> en la plaza</div><div><br></div><div>Fin</div>'));
        $this->assertSame('<ul class="fds-preview-servicios"><li><strong>a</strong></li><li><strong>b</strong></li></ul>', $servicios('<strong>a<br>b</strong>'));
        $this->assertSame('<p>Antes</p>', $servicios('Antes<br>'));
        $this->assertSame('<ul class="fds-preview-servicios"><li>Antes</li></ul><ol class="fds-preview-servicios"><li>Uno</li><li><em>Dos</em></li></ol>', $servicios('Antes<ol><li>Uno</li><li><i>Dos</i></li></ol>'));

        $this->ok(1, '/informes-fin-de-semana', ['fecha_ref' => $this->dia(60), 'idioma' => 'es']);
        $url = '/informes-fin-de-semana/'.$this->ultimo('app_informes_fin_de_semana')->id;
        $turnos = ['viernes_dia' => ['texto' => '<div onclick="x()"><b>Robo</b> en la plaza<script>alert("malo")</script></div><div>Atestado <a href="javascript:x()">aquí</a></div>'], 'viernes_noche' => ['agentes' => ['4'], 'texto' => '<div><br></div>'],
            'sabado_dia' => ['texto' => str_repeat('<div><b>Largo</b></div>', 2000)]];
        $this->ok(1, $url, ['idioma' => 'es', 'turnos' => $turnos]);
        $guardado = $this->turnosDelInforme();
        $this->assertSame('<p><strong>Robo</strong> en la plaza</p><p>Atestado aquí</p>', $guardado['viernes_dia']['texto']);
        $this->assertSame('', $guardado['viernes_noche']['texto'], 'Un cuadro vacío no cuenta como escrito');
        $this->assertStringEndsWith('</p>', $guardado['sabado_dia']['texto']);
        foreach ([$url, "{$url}/leer", "{$url}/word"] as $pagina) {
            $this->puedeVer(1, $pagina)->assertSee('<li><strong>Robo</strong> en la plaza</li><li>Atestado aquí</li>', false)->assertDontSee('alert("malo")', false)->assertDontSee('javascript:x()', false)
                ->assertSee('del turno DIURNO del viernes')->assertDontSee('del turno DE TARDE del viernes');
        }
    }

    public function test_los_tipos_del_mapa_se_cambian_y_se_eliminan(): void
    {
        $nombre = function (): ?string {
            $tipos = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta']['mapaTipos'] ?? [];

            return collect($tipos)->firstWhere('id', 'bache')['label'] ?? null;
        };
        $datos = ['color' => '#ff8800', 'abrev' => 'BAC', 'grupo' => 'operativo', 'activo' => 1];
        $this->ok(1, '/mapa/tipos', ['label' => 'Bache'] + $datos);
        $this->assertSame('Bache', $nombre());
        $this->ok(1, '/mapa/tipos/bache', ['label' => 'Bache grande'] + $datos);
        $this->assertSame('Bache grande', $nombre());
        $this->ok(1, '/mapa/tipos/bache/eliminar');
        $this->assertNull($nombre());
    }

    public function test_sant_antoni_desde_configuraciones_no_deja_pedir_ap_ni_vacaciones_esos_dias(): void
    {
        [$ini, $t1] = $this->diaTrabajo(self::AGENTE, $this->dia(110));
        [$fin, $t2] = $this->diaTrabajo(self::AGENTE, $this->dia(110), 1);
        [$fuera, $t3] = $this->diaTrabajo(self::AGENTE, $this->dia(110), 2);
        $guardar = function (string $a, string $b): string {
            $datos = $this->formulario($this->puedeVer(1, '/configuraciones')->getContent(), '/configuraciones');
            $this->como(1)->post('/configuraciones', ['sa_inicio' => $a, 'sa_fin' => $b] + $datos);

            return implode(' ', self::errores());
        };
        $this->assertStringContainsString('anterior', $guardar($fin, $ini));
        $this->assertStringContainsString('las dos fechas', $guardar($ini, ''));
        $this->assertStringContainsString('no válidas', $guardar('2027-02-30', '2027-03-01'));
        $this->assertSame('', $guardar($ini, $fin));
        foreach ([[$ini, $t1], [$fin, $t2]] as [$f, $t]) {
            $this->assertStringContainsString('Sant Antoni', $this->rechazado(self::AGENTE, '/ap', ['fecha' => $f, 'turno' => $t, 'motivo' => '']));
            $this->assertStringContainsString('Sant Antoni', $this->rechazado(1, '/vacaciones/planificacion', ['policia_id' => self::AGENTE, 'fecha_inicio' => $f, 'fecha_fin' => $f]));
        }
        $this->ok(self::AGENTE, '/ap', ['fecha' => $fuera, 'turno' => $t3, 'motivo' => '']);
        $this->assertSame('', $guardar('', ''));
        $this->ok(self::AGENTE, '/ap', ['fecha' => $ini, 'turno' => $t1, 'motivo' => '']);
    }

    /**
     * Días para un cambio entre 3 y 5: cada uno trabaja su día y libra el del otro.
     *
     * @return array{0: string, 1: string, 2: string, 3: string} fecha y turno que cede 3, fecha y turno que cede 5
     */
    private function diasDeCambio(int $desde): array
    {
        for ($k = 0; $k < 12; $k++) {
            [$fSol, $tSol] = $this->diaTrabajo(self::AGENTE, $this->dia($desde), $k);
            for ($i = 0; $i < 12; $i++) {
                [$fDest, $tDest] = $this->diaTrabajo(5, $this->dia($desde), $i);
                if ($fDest < $fSol && $tSol === $tDest && substr($fSol, 0, 4) === substr($fDest, 0, 4)
                    && $this->tiposDia(self::AGENTE, $fDest) === ['libre'] && $this->tiposDia(5, $fSol) === ['libre']) {
                    return [$fSol, $tSol, $fDest, $tDest];
                }
            }
        }
        $this->fail("Sin días para un cambio desde {$desde}");
    }

    /** @param  array{0: string, 1: string, 2: string, 3: string}  $dias */
    private function datosDeCambio(array $dias): array
    {
        return ['destinatario_id' => 5, 'fecha_solicitante' => $dias[0], 'turno_solicitante' => $dias[1], 'fecha_destinatario' => $dias[2], 'turno_destinatario' => $dias[3], 'motivo' => 'Asunto familiar'];
    }

    public function test_quien_esta_de_baja_o_de_permiso_no_recibe_un_turno_el_dia_que_libraba(): void
    {
        foreach (['baja' => 35, 'permiso' => 60] as $tipo => $desde) {
            $dias = $this->diasDeCambio($desde);
            // Un tramo aprobado del 3 que cubre el día libre en que recibiría el turno del 5.
            DB::table("app_solicitudes_{$tipo}")->insert(['solicitante_id' => self::AGENTE, 'fecha_inicio' => $dias[2], 'fecha_fin' => $dias[2], 'motivo' => 'Revisión', 'estado' => 'aprobada', 'creado_en' => now()]
                + ($tipo === 'permiso' ? ['tipo_permiso_id' => DB::table('app_tipos_permiso')->min('id')] : []));
            $this->assertStringContainsString("tiene {$tipo}", $this->rechazado(self::AGENTE, '/cambios', $this->datosDeCambio($dias)));

            // Pedido antes de la ausencia: tampoco se puede aprobar.
            DB::table("app_solicitudes_{$tipo}")->where('solicitante_id', self::AGENTE)->where('fecha_inicio', $dias[2])->update(['estado' => 'cancelada']);
            $this->ok(self::AGENTE, '/cambios', $this->datosDeCambio($dias));
            $id = (int) $this->ultimo('app_solicitudes_cambio')->id;
            $this->ok(5, "/cambios/{$id}/aceptar");
            DB::table("app_solicitudes_{$tipo}")->where('solicitante_id', self::AGENTE)->where('fecha_inicio', $dias[2])->update(['estado' => 'aprobada']);
            $this->assertStringContainsString("tiene {$tipo}", $this->rechazado(1, "/cambios/{$id}/aprobar"));
            $this->assertSame(['libre'], $this->tiposDia(self::AGENTE, $dias[2]));
            $this->ok(1, "/cambios/{$id}/rechazar", ['motivo' => 'Está ausente']);
        }
    }

    public function test_un_cambio_no_se_deshace_si_despues_se_aprobo_un_ap_en_el_turno_recibido(): void
    {
        $dias = $this->diasDeCambio(120);
        $this->ok(self::AGENTE, '/cambios', $this->datosDeCambio($dias));
        $id = (int) $this->ultimo('app_solicitudes_cambio')->id;
        $this->ok(5, "/cambios/{$id}/aceptar");
        $this->ok(1, "/cambios/{$id}/aprobar");
        $this->ok(1, '/ap', ['policia_id' => self::AGENTE, 'fecha' => $dias[2], 'turno' => $dias[3], 'motivo' => '']);
        $ap = (int) $this->ultimo('app_solicitudes_ap')->id;

        $this->assertStringContainsString('Hay que cancelar esa ausencia antes de deshacer el cambio', $this->rechazado(1, "/cambios/{$id}/cancelar"));
        $this->assertSame('aprobada', $this->estado('app_solicitudes_cambio', $id));
        $this->assertSame(["ap:{$dias[3]}"], $this->tiposDia(self::AGENTE, $dias[2]));

        $this->ok(1, "/ap/{$ap}/cancelar", ['motivo' => 'Se deshace el cambio']);
        $this->ok(1, "/cambios/{$id}/cancelar");
        $this->assertSame(["trabajo:{$dias[1]}"], $this->tiposDia(self::AGENTE, $dias[0]));
        $this->assertSame(["trabajo:{$dias[3]}"], $this->tiposDia(5, $dias[2]));
    }
}
