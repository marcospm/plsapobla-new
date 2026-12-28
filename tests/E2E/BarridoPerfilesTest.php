<?php

namespace Tests\E2E;

use App\Models\Policia;
use App\Support\AppState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Barrido de toda la aplicación con cada perfil: abre todas las páginas (con datos de todos los apartados) y envía
 * todas las acciones, sin datos y con datos de otro, como cada tipo de usuario. Nada puede acabar en error 500,
 * enseñar un error de PHP ni dejar errores en el log; lo que no le toca a alguien tiene que rechazarse.
 *
 * Perfiles (id · usuario):
 *  1 admin · 2 = 101 supervisor · 3 = 102 agente de jefe de equipo · 4 = 103 agente del supervisor
 *  5 = 104 responsable de vestuario · 6 = 105 responsable de armamento · 7 = 106 agente raso
 *  8 = 107 jefe de equipo (3 depende de él) · 9 = 108 crea turnos extra · 10 = 109 asigna turnos extra
 *  11 = 110 asigna turnos específicos · 12 = 111 gestiona órdenes · 13 = 112 buzón de sugerencias
 *  14 = 113 responsable del cuadrante · 15 = 114 policía tutor · 16 = 115 en prácticas · 17 = 116 subinspector
 */
class BarridoPerfilesTest extends E2ETestCase
{
    private const PERFILES = [
        1 => 'administrador', 2 => 'supervisor', 3 => 'agente de jefe de equipo', 4 => 'agente del supervisor', 5 => 'responsable de vestuario',
        6 => 'responsable de armamento', 7 => 'agente raso', 8 => 'jefe de equipo', 9 => 'crea turnos extra', 10 => 'asigna turnos extra',
        11 => 'asigna turnos específicos', 12 => 'gestiona órdenes', 13 => 'buzón de sugerencias', 14 => 'responsable del cuadrante',
        15 => 'policía tutor', 16 => 'en prácticas', 17 => 'subinspector',
    ];

    /** Páginas de gestión que un agente raso nunca puede abrir. */
    private const SOLO_GESTION = ['/cuadrantes', '/cuadrantes/ajuste', '/policias', '/policias/nuevo', '/policias/grupos', '/auditoria', '/configuraciones',
        '/configuracion-web', '/turnos-extra/reparto', '/vacaciones/planificacion', '/hojas-servicio/planificar', '/prolongacion/asignar', '/turnos-especificos/asignar', '/reportes/permisos-ausencias-cambios', '/reportes/compensacion', '/compensacion/tipos'];

    /** Acciones que no se barren: cambian quién ha iniciado sesión o son entradas externas. */
    private const SIN_BARRER = ['login', 'login/verificar', 'logout', 'policias/{id}/impersonar', 'impersonacion/salir',
        'contrasena/olvidada', 'contrasena/restablecer'];

    /** @var array<string, int> */
    private static array $ids = [];

    protected function preparar(): void
    {
        $base = (array) DB::table('policias')->find(7);
        foreach (range(8, 17) as $id) {
            $u = (string) (99 + $id);
            DB::table('policias')->insert(['id' => $id, 'username' => $u, 'numero_interno' => $u, 'nombre' => "Agente {$u}", 'grupo' => $id % 2 ? 2 : 1, 'depende_de_id' => 2] + $base);
        }
        DB::table('policias')->where('id', 3)->update(['depende_de_id' => 8]);
        DB::table('policias')->where('id', 16)->update(['en_practicas' => true]);
        DB::table('policias')->where('id', 17)->update(['categoria' => 'Subinspector', 'grupo' => null, 'depende_de_id' => null]);
        $this->ponerRoles(2, ['ROLE_SUPERVISOR']);
        $this->ponerRoles(5, ['ROLE_RESPONSABLE_VESTUARIO']);
        $this->ponerRoles(6, ['ROLE_RESPONSABLE_ARMAMENTO']);
        $this->rolTutor(15);
        $this->guardarReglas([
            'cuadrante' => ['ajustadoresIds' => [14]],
            'turnosExtra' => ['creadoresIds' => [9], 'asignadoresIds' => [10]],
            'turnoEspecifico' => ['asignadoresIds' => [11]],
            'ordenesServicio' => ['gestoresIds' => [12]],
            'sugerencias' => ['destinatariosIds' => [13]],
            'diasEspeciales' => [['fecha' => $this->dia(9), 'tipo' => 'festivo', 'etiqueta' => 'Festivo de prueba']],
        ]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 0]);
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 2, 'desde' => $this->dia(-20), 'hasta' => $this->dia(200), 'fase' => 3]);
        DB::table('app_policia_tutor')->insert(['policia_id' => 15, 'fecha_inicio' => $this->dia(4), 'fecha_fin' => $this->dia(6), 'hora_inicio' => '08:00', 'hora_fin' => '15:00']);
        $this->crearDatos();
    }

    /** Un registro de cada apartado, en distintos estados, para que se abran todas las fichas. */
    private function crearDatos(): void
    {
        $ahora = now();
        [$f3, $t3] = $this->diaTrabajo(3, $this->dia(10));
        [$f4, $t4] = $this->diaTrabajo(4, $this->dia(12));
        // Por la app: AP, compensación y cambio de turno pendientes.
        $this->ok(3, '/ap', ['fecha' => $f3, 'turno' => $t3, 'motivo' => 'Barrido']);
        self::$ids['ap'] = (int) $this->ultimo('app_solicitudes_ap')->id;
        $this->ok(4, '/compensacion', ['fecha' => $f4, 'turno' => $t4, 'motivo' => 'Barrido']);
        self::$ids['compensacion'] = (int) $this->ultimo('app_solicitudes_compensacion')->id;
        self::$ids['ap_aprobado'] = (int) DB::table('app_solicitudes_ap')->insertGetId(['solicitante_id' => 7, 'fecha' => $this->dia(30), 'turno' => 'dia', 'estado' => 'aprobada', 'creado_en' => $ahora]);
        self::$ids['bajas'] = (int) DB::table('app_solicitudes_baja')->insertGetId(['solicitante_id' => 7, 'fecha_inicio' => $this->dia(40), 'fecha_fin' => $this->dia(42), 'motivo' => 'Barrido', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        self::$ids['vacaciones'] = (int) DB::table('app_solicitudes_vacaciones')->insertGetId(['solicitante_id' => 4, 'anio' => (int) substr($this->dia(60), 0, 4), 'mes' => (int) substr($this->dia(60), 5, 2), 'decena' => 1,
            'fecha_inicio' => $this->dia(60), 'fecha_fin' => $this->dia(66), 'dias_bloque' => 2, 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        self::$ids['cambios'] = (int) DB::table('app_solicitudes_cambio')->insertGetId(['solicitante_id' => 3, 'destinatario_id' => 5, 'fecha_solicitante' => $f3, 'turno_solicitante' => $t3,
            'fecha_destinatario' => $this->dia(9), 'turno_destinatario' => 'dia', 'tipo' => 'cambio', 'estado' => 'pendiente_destinatario', 'creado_en' => $ahora]);
        self::$ids['prolongacion'] = (int) DB::table('app_solicitudes_prolongacion')->insertGetId(['solicitante_id' => 4, 'creado_por_id' => 4, 'fecha' => $this->dia(-3), 'turno' => 'dia', 'minutos' => 60, 'motivo' => 'Barrido', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        $esp = (int) DB::table('app_especialidades')->insertGetId(['codigo' => 'BAR', 'nombre' => 'Barrido', 'activo' => true, 'creado_en' => $ahora]);
        self::$ids['especialidad'] = $esp;
        self::$ids['turnos-especificos'] = (int) DB::table('app_solicitudes_turno_especifico')->insertGetId(['especialidad_id' => $esp, 'solicitante_id' => 4, 'creado_por_id' => 4, 'fecha' => $this->dia(-2), 'minutos' => 120, 'motivo' => 'Barrido', 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        foreach (['vestuario', 'armamento'] as $tipo) {
            self::$ids[$tipo] = (int) DB::table("app_solicitudes_{$tipo}")->insertGetId(['solicitante_id' => 7, 'fecha' => $this->dia(0), 'lineas' => json_encode([['articulo' => 'funda', 'label' => 'Funda', 'cantidad' => 1, 'talla' => null, 'detalle' => null, 'requiereDetalle' => false]]), 'estado' => 'pendiente_aprobacion', 'creado_en' => $ahora]);
        }
        // Turnos extra: uno de Sa Pobla con alguien apuntado y otro de otro municipio.
        $fe = $this->diaLibreHolgado(7, $this->dia(20));
        $this->ok(1, '/turnos-extra', ['municipio' => 'Sa Pobla', 'modalidad' => 'turno12', 'fecha' => $fe, 'turno' => 'dia', 'plazas' => 2, 'motivo' => 'Barrido', 'inscripcion_hasta' => $this->plazo()]);
        self::$ids['extra'] = (int) $this->ultimo('app_vacantes')->id;
        $this->ok(7, '/turnos-extra/apuntarme', ['turnos' => [self::$ids['extra']]]);
        self::$ids['municipal'] = (int) DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $this->dia(25), 'fecha_fin' => $this->dia(25),
            'hora_inicio' => '08:00', 'hora_fin' => '14:00', 'detalle' => 'Barrido', 'activo' => true, 'inscripcion_hasta' => now()->addDays(2), 'creado_por_id' => 1, 'creado_en' => $ahora]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => self::$ids['municipal'], 'policia_id' => 7, 'estado' => 'asignado', 'inscrito_en' => $ahora, 'asignado_por_id' => 1, 'asignado_en' => $ahora]);
        // La hoja, de uno ya terminado: antes no se puede rellenar.
        self::$ids['municipal_hecho'] = (int) DB::table('turnos_municipales')->insertGetId(['municipio' => 'Muro', 'plazas' => 1, 'fecha_inicio' => $this->dia(-3), 'fecha_fin' => $this->dia(-3),
            'hora_inicio' => '08:00', 'hora_fin' => '14:00', 'detalle' => 'Barrido hecho', 'activo' => true, 'inscripcion_hasta' => now()->subDays(5), 'creado_por_id' => 1, 'creado_en' => $ahora]);
        DB::table('turnos_municipales_inscripciones')->insert(['turno_municipal_id' => self::$ids['municipal_hecho'], 'policia_id' => 7, 'estado' => 'asignado', 'inscrito_en' => $ahora, 'asignado_por_id' => 1, 'asignado_en' => $ahora]);
        self::$ids['hoja_extra'] = (int) DB::table('app_hojas_horas_extra')->insertGetId(['origen' => 'municipal', 'referencia_id' => self::$ids['municipal_hecho'], 'policia_id' => 7, 'fecha' => $this->dia(-3), 'municipio' => 'Muro',
            'hora_inicio' => '08:00', 'hora_fin' => '14:00', 'estado' => 'enviada', 'enviada_en' => $ahora, 'creado_en' => $ahora]);
        self::$ids['hoja_servicio'] = (int) DB::table('app_hojas_servicio')->insertGetId(['fecha' => $this->dia(-1), 'turno' => 'dia', 'agentes' => json_encode(array_map(fn ($p) => ['policiaId' => $p, 'numeroInterno' => (string) (99 + $p), 'nombre' => '', 'firma' => '', 'firmado' => false, 'firmadoEn' => null, 'firmadoPorId' => null], [3, 4])), 'notas' => 'Barrido', 'creado_en' => $ahora, 'creado_por_id' => 1]);
        self::$ids['informe'] = (int) DB::table('app_informes_fin_de_semana')->insertGetId(['nombre' => 'Barrido', 'idioma' => 'es', 'fecha_ref' => $this->dia(-5), 'fecha_viernes' => $this->dia(-5), 'fecha_domingo' => $this->dia(-3), 'redactor_id' => 2, 'creado_en' => $ahora, 'creado_por_id' => 2]);
        self::$ids['sugerencia'] = (int) DB::table('app_sugerencias')->insertGetId(['autor_id' => 7, 'mensaje' => 'Sugerencia de barrido', 'destinatario_ids' => json_encode([13]), 'creado_en' => $ahora]);
        self::$ids['orden'] = (int) DB::table('ordenes_servicio')->insertGetId(['titulo' => 'Orden de barrido', 'fecha' => $this->dia(-1), 'archivo_nombre' => 'orden.pdf', 'storage_path' => 'ordenes/no-existe.pdf', 'subido_por_id' => 12, 'creado_en' => $ahora]);
        self::$ids['tutor'] = (int) DB::table('app_policia_tutor')->where('policia_id', 15)->value('id');
        self::$ids['notificacion_7'] = 0;
        $n = DB::table('app_notificaciones')->where('user_id', 7)->value('id');
        self::$ids['notificacion_7'] = $n ? 1 : 0;
    }

    /** @return list<string> todas las páginas, con ids reales */
    private function paginas(int $pid): array
    {
        $i = self::$ids;
        $mes = $this->mes(10);
        $f = $this->dia(10);
        $notif = DB::table('app_notificaciones')->where('user_id', $pid)->value('id');

        return array_values(array_filter([
            '/inicio', '/perfil', '/notificaciones', '/notificaciones?ver=nuevas', '/pendientes', '/cuadrante', "/cuadrante?mes={$mes}", '/cuadrante?mine=1', "/cuadrante?mine=1&mes={$mes}", '/vista', '/farmacias',
            '/ap', '/ap/nueva', "/ap/nueva?fecha={$f}", "/ap/turnos?fecha={$f}", "/ap/{$i['ap']}", "/ap/{$i['ap_aprobado']}",
            '/compensacion', '/compensacion/nueva', "/compensacion/turnos?fecha={$f}", "/compensacion/{$i['compensacion']}",
            '/bajas', '/bajas/nueva', "/bajas/nueva?policia=7&fecha={$f}", "/bajas/turnos?fecha={$f}", "/bajas/{$i['bajas']}", "/bajas/{$i['bajas']}/editar",
            '/vacaciones', '/vacaciones/nueva', "/vacaciones/turnos?fecha={$f}", "/vacaciones/{$i['vacaciones']}", "/vacaciones/{$i['vacaciones']}/editar", '/vacaciones/planificacion',
            '/cambios', '/cambios/nueva', '/cambios/historial', "/cambios/{$i['cambios']}", "/cambios/asignaciones?fecha={$f}", "/cambios/sugerencias?fecha={$f}&turno=dia",
            '/prolongacion', '/prolongacion/nueva', '/prolongacion/asignar', "/prolongacion/turnos?fecha={$this->dia(-3)}", "/prolongacion/{$i['prolongacion']}", "/prolongacion/{$i['prolongacion']}/editar",
            '/turnos-especificos', '/turnos-especificos/nuevo', '/turnos-especificos/asignar', "/turnos-especificos/{$i['turnos-especificos']}", "/turnos-especificos/{$i['turnos-especificos']}/editar",
            '/turnos-extra', '/turnos-extra?gestion=1', "/turnos-extra?crearFecha={$f}&crearTurno=noche", '/turnos-extra/nuevo', '/turnos-extra/reparto', '/turnos-extra/reparto?anio='.(int) $mes, '/turnos-extra/vacaciones',
            "/turnos-extra/local-{$i['extra']}", "/turnos-extra/local-{$i['extra']}/editar", "/turnos-extra/mun-{$i['municipal']}", "/turnos-extra/mun-{$i['municipal']}/editar",
            '/hojas-horas-extra', '/hojas-horas-extra/enviadas', "/hojas-horas-extra/{$i['hoja_extra']}", "/hojas-horas-extra/municipal/{$i['municipal_hecho']}",
            '/hojas-servicio', '/hojas-servicio/planificar', "/hojas-servicio/{$i['hoja_servicio']}", "/hojas-servicio/{$i['hoja_servicio']}/editar",
            '/informes-fin-de-semana', '/informes-fin-de-semana/nuevo', "/informes-fin-de-semana/{$i['informe']}", "/informes-fin-de-semana/{$i['informe']}/word",
            '/ordenes-servicio', "/ordenes-servicio/{$i['orden']}/pdf", '/sugerencias', "/sugerencias/{$i['sugerencia']}",
            '/vestuario', '/vestuario/nueva', "/vestuario/{$i['vestuario']}", '/armamento', '/armamento/nueva', "/armamento/{$i['armamento']}",
            '/prioridad', '/prioridad?formato=csv', "/prioridad/{$pid}", '/prioridad/7', '/reportes', '/reportes/balance-servicios', '/reportes/balance-servicios?formato=csv',
            '/reportes/turnos-extra', '/reportes/turnos-extra?formato=csv', '/reportes/turnos-extra?tipos[]=especiales', '/reportes/turnos-extra?tipos[]=prolongaciones', '/reportes/policia-tutor', '/reportes/fin-de-semana', '/reportes/permisos-ausencias-cambios', '/reportes/permisos-ausencias-cambios?formato=csv',
            '/reportes/compensacion', '/reportes/compensacion?formato=csv', '/compensacion/dias', '/compensacion/tipos',
            '/especialidades', '/mapa', '/mapa/nuevo', '/mapa/tipos',
            '/cuadrantes', '/cuadrantes/ajuste', "/cuadrantes/ajuste?policia=7&fecha={$f}", "/cuadrantes/ajuste?policia=15&fecha={$this->dia(5)}", "/cuadrantes/ajuste/historial?policia=7&fecha={$f}",
            '/policias', '/policias/nuevo', '/policias/grupos', '/policias/7', '/policias/15', '/auditoria', '/auditoria?agente=7', '/auditoria?formato=csv', '/configuraciones', '/configuracion-web',
            '/modulo/mapa', $notif ? "/notificaciones/{$notif}/abrir" : null,
            // Ids que no existen: tienen que dar «no encontrado», nunca un error.
            '/ap/999999', '/cambios/999999', '/turnos-extra/local-999999', '/policias/999999', '/prioridad/999999', '/hojas-servicio/999999', '/vestuario/999999',
        ]));
    }

    /** @return array{0: int, 1: string} código y HTML de un GET */
    private function abrir(int $pid, string $url): array
    {
        $r = $this->como($pid)->get($url);
        $html = $r->headers->get('Content-Type') && str_contains((string) $r->headers->get('Content-Type'), 'html') ? (string) $r->getContent() : '';

        return [$r->getStatusCode(), $html];
    }

    /** Lo que delata un error de PHP pintado en la página. */
    private static function errorEnPagina(string $html, string $url = ''): ?string
    {
        if (str_starts_with($url, '/auditoria')) {
            return null; // enseña los errores guardados de la app a propósito
        }
        foreach (['Undefined array key', 'Undefined variable', 'Undefined property', 'Call to a member function', 'ErrorException', 'Whoops', 'Stack trace', 'must be of type', 'htmlspecialchars()'] as $t) {
            if (str_contains($html, $t)) {
                return $t;
            }
        }

        return null;
    }

    public function test_01_todas_las_paginas_se_abren_sin_errores_con_cada_perfil(): void
    {
        $fallos = [];
        $vistas = 0;
        foreach (array_keys(self::PERFILES) as $pid) {
            foreach ($this->paginas($pid) as $url) {
                [$codigo, $html] = $this->abrir($pid, $url);
                $vistas++;
                if ($codigo >= 500) {
                    $fallos[] = "HTTP {$codigo} · {$url} · ".self::PERFILES[$pid];
                } elseif ($codigo === 200 && ($e = self::errorEnPagina($html, $url))) {
                    $fallos[] = "«{$e}» en {$url} · ".self::PERFILES[$pid];
                }
            }
        }
        $this->assertSame([], $fallos, "Fallos al abrir páginas ({$vistas} abiertas):\n".implode("\n", $fallos));
        $this->assertGreaterThan(1500, $vistas);
    }

    public function test_02_lo_de_gestion_no_se_abre_para_quien_no_le_toca(): void
    {
        foreach ([7, 16, 15, 3] as $agente) {
            foreach (self::SOLO_GESTION as $url) {
                $this->noPuedeVer($agente, $url);
            }
            $this->noPuedeVer($agente, '/auditoria?formato=csv');
            $this->assertStringNotContainsString('/ap/'.self::$ids['ap'].'/aprobar', (string) $this->puedeVer($agente, '/pendientes')->getContent(), 'En Pendientes no tiene nada ajeno que aprobar');
            $this->como($agente)->getJson('/cuadrantes/ajuste/historial?policia=4&fecha='.$this->dia(10))->assertForbidden();
        }
        // Fichas ajenas: un agente no ve la solicitud de otro que no depende de él.
        foreach (['/ap/'.self::$ids['ap'], '/compensacion/'.self::$ids['compensacion'], '/vacaciones/'.self::$ids['vacaciones']] as $url) {
            $this->noPuedeVer(16, $url);
        }
        // Las prolongaciones las puede consultar todo el plantel (como en la app original), pero no aprobarlas.
        $this->assertStringNotContainsString('/prolongacion/'.self::$ids['prolongacion'].'/aprobar', (string) $this->puedeVer(16, '/prolongacion/'.self::$ids['prolongacion'])->getContent());
        // El responsable del cuadrante ajusta días y consulta la lista de policías, pero no entra en la zona del administrador.
        $this->puedeVer(14, '/policias')->assertDontSee('Nuevo policía');
        $this->puedeVer(14, '/cuadrantes/ajuste?policia=7&fecha='.$this->dia(10))->assertSee('Sus días alrededor');
        foreach (['/cuadrantes', '/policias/3', '/policias/nuevo', '/policias/grupos', '/configuracion-web', '/auditoria'] as $url) {
            $this->noPuedeVer(14, $url);
        }
        // Configuraciones sí: las abre y las guarda como el administrador, menos restablecer el cuadrante y la web pública.
        $this->puedeVer(14, '/inicio')->assertSee('href="'.route('configuraciones').'"', false);
        $html = $this->puedeVer(14, '/configuraciones')->assertDontSee('Restablecer el cuadrante')->assertDontSee('Configuración web')->getContent();
        $this->ok(14, '/configuraciones', $this->formulario($html, '/configuraciones'));
        $this->puedeVer(14, '/configuraciones');
        $cambios = DB::table('app_cuadrante_dias')->count();
        $this->rechazado(14, '/configuraciones/restablecer', ['suma' => '1']);
        $this->assertSame($cambios, DB::table('app_cuadrante_dias')->count());
        $this->puedeVer(1, '/configuraciones')->assertSee('Restablecer el cuadrante')->assertSee('Configuración web');
    }

    public function test_03_cada_perfil_ve_su_inicio_y_su_cuadrante(): void
    {
        $gestiona = [1, 14, 9];
        foreach (array_keys(self::PERFILES) as $pid) {
            $inicio = $this->puedeVer($pid, '/inicio')->getContent();
            $cuadrante = $this->puedeVer($pid, '/cuadrante?mes='.$this->mes(10))->getContent();
            if (in_array($pid, $gestiona, true)) {
                $this->assertStringContainsString('Dotación: hoy y próximos días', $inicio, self::PERFILES[$pid].' ve la dotación');
            } else {
                $this->assertStringNotContainsString('Dotación: hoy y próximos días', $inicio, self::PERFILES[$pid].' no ve la dotación');
            }
            $this->assertStringContainsString('class="cuadrante-totales"', $cuadrante, self::PERFILES[$pid].' ve los totales (p. ej. 2/3)');
            $this->assertSame(in_array($pid, [1, 14], true), str_contains($cuadrante, 'id="pc-ajustar"'), self::PERFILES[$pid].': ajustar desde la celda solo si puede');
        }
        // El supervisor tiene a quién aprobar: lo ve con su número en Inicio.
        $this->assertStringContainsString('acceso-num', $this->puedeVer(2, '/inicio')->getContent());
    }

    public function test_04_actuando_como_otro_tambien_se_abre_todo(): void
    {
        foreach ([7, 2, 14, 15] as $pid) {
            $this->como(1)->post("/policias/{$pid}/impersonar")->assertRedirect();
            $fallos = [];
            foreach (['/inicio', '/cuadrante', '/cuadrante?mine=1', '/ap', '/cambios', '/turnos-extra', '/notificaciones', '/perfil', '/pendientes', '/vacaciones', '/prioridad'] as $url) {
                $r = $this->get($url);
                if ($r->getStatusCode() >= 500 || ($r->getStatusCode() === 200 && self::errorEnPagina((string) $r->getContent()))) {
                    $fallos[] = "{$url} como ".self::PERFILES[$pid];
                }
            }
            $this->assertStringContainsString('Volver a', (string) $this->get('/inicio')->getContent(), 'Se ve el aviso para volver al administrador');
            $this->post('/impersonacion/salir')->assertRedirect();
            $this->assertSame([], $fallos);
            $this->assertAuthenticatedAs(Policia::find(1));
        }
    }

    public function test_05_con_los_modulos_apagados_nada_se_rompe(): void
    {
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), false)]]);
        $fallos = [];
        foreach ([7, 2, 1] as $pid) {
            foreach ($this->paginas($pid) as $url) {
                [$codigo, $html] = $this->abrir($pid, $url);
                if ($codigo >= 500 || ($codigo === 200 && self::errorEnPagina($html, $url))) {
                    $fallos[] = "HTTP {$codigo} · {$url} · ".self::PERFILES[$pid];
                }
            }
        }
        $this->noPuedeVer(7, '/ap');
        $this->guardarReglas(['dashboard' => ['modulos' => array_fill_keys(array_keys(AppState::MODULOS), true)]]);
        $this->assertSame([], $fallos, implode("\n", $fallos));
    }

    /** @return list<string> todas las acciones POST con ids reales */
    private function acciones(): array
    {
        $i = self::$ids;
        $sustituir = [
            '{tipo}/{id}/{accion}' => ["vestuario/{$i['vestuario']}/aprobar", "armamento/{$i['armamento']}/rechazar"], '{tipo}' => ['vestuario', 'armamento'],
            'pendientes/{tipo}/{id}/{accion}' => ["pendientes/ap/{$i['ap']}/aprobar", "pendientes/cambios/{$i['cambios']}/rechazar"],
            'turnos-extra/{ref}/{accion}' => ["turnos-extra/local-{$i['extra']}/asignar", "turnos-extra/local-{$i['extra']}/desasignar", "turnos-extra/mun-{$i['municipal']}/apuntarse", "turnos-extra/local-{$i['extra']}/eliminar"],
            'hojas-horas-extra/{origen}/{ref}' => ["hojas-horas-extra/municipal/{$i['municipal_hecho']}"],
            'destinatarios-avisos/{apartado}' => ['destinatarios-avisos/ap', 'destinatarios-avisos/cambios'],
        ];
        $valor = fn (string $param, string $uri) => match ($param) {
            'ref' => "local-{$i['extra']}",
            'periodo' => (string) $i['tutor'],
            'prevista' => '999999',
            'pid' => '7',
            'apartado' => 'ap',
            default => (string) match (true) {
                str_starts_with($uri, 'ap/') => $i['ap'], str_starts_with($uri, 'compensacion/') => $i['compensacion'], str_starts_with($uri, 'bajas/') => $i['bajas'],
                str_starts_with($uri, 'vacaciones/') => $i['vacaciones'], str_starts_with($uri, 'cambios/') => $i['cambios'], str_starts_with($uri, 'prolongacion/') => $i['prolongacion'],
                str_starts_with($uri, 'turnos-especificos/') => $i['turnos-especificos'], str_starts_with($uri, 'especialidades/') => $i['especialidad'],
                str_starts_with($uri, 'hojas-horas-extra/') => $i['hoja_extra'], str_starts_with($uri, 'hojas-servicio/') => $i['hoja_servicio'],
                str_starts_with($uri, 'informes-fin-de-semana/') => $i['informe'], str_starts_with($uri, 'sugerencias/') => $i['sugerencia'],
                str_starts_with($uri, 'ordenes-servicio/') => $i['orden'], str_starts_with($uri, 'policias/') => 7, default => 999999,
            },
        };
        $out = [];
        foreach (Route::getRoutes() as $r) {
            if (! in_array('POST', $r->methods(), true) || in_array($r->uri(), self::SIN_BARRER, true) || str_starts_with($r->uri(), '_') || str_contains($r->uri(), 'boost')) {
                continue;
            }
            if (isset($sustituir[$r->uri()])) {
                array_push($out, ...$sustituir[$r->uri()]);

                continue;
            }
            $out[] = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => $valor($m[1], $r->uri()), $r->uri());
        }

        return array_values(array_unique($out));
    }

    public function test_06_ninguna_accion_rompe_la_app_ni_deja_hacer_lo_que_no_toca(): void
    {
        $antes = ['policias' => DB::table('policias')->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->count(), 'cuadrante' => DB::table('app_cuadrante_dias')->count()];
        $fallos = [];
        // Agentes sin permisos: con datos vacíos y con datos de otro agente.
        foreach ([7, 16, 15] as $pid) {
            foreach ($this->acciones() as $url) {
                foreach ([[], ['policia_id' => 4, 'fecha' => $this->dia(10), 'motivo' => 'x', 'policias' => [4], 'desde' => $this->dia(50), 'hasta' => $this->dia(51), 'modo' => 'libre']] as $datos) {
                    $codigo = $this->como($pid)->post("/{$url}", $datos)->getStatusCode();
                    if ($codigo >= 500) {
                        $fallos[] = "HTTP {$codigo} · POST /{$url} · ".self::PERFILES[$pid].($datos ? ' (con datos)' : '');
                    }
                }
            }
        }
        $this->assertSame($antes['policias'], DB::table('policias')->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->count(), 'Ningún agente ha podido eliminar a nadie');
        $this->assertSame(0, DB::table('app_auditoria')->where('accion', 'like', 'ajuste%')->whereIn('actor_id', [7, 16, 15])->count(), 'Ningún agente ha podido ajustar el cuadrante');
        $this->assertSame('pendiente_aprobacion', DB::table('app_solicitudes_ap')->where('id', self::$ids['ap'])->value('estado'), 'Ningún agente ha aprobado el AP de otro');
        $this->assertSame([], $fallos, implode("\n", $fallos));
    }

    public function test_07_las_acciones_vacias_de_quien_gestiona_se_rechazan_con_un_mensaje(): void
    {
        $fallos = [];
        foreach ([2, 14, 9, 10, 11, 12, 5, 1] as $pid) {
            foreach ($this->acciones() as $url) {
                // Las que borran todo de golpe, al final y solo por el administrador.
                if (in_array($url, ['cuadrantes/eliminar', 'configuraciones', 'configuraciones/restablecer'], true)) {
                    continue;
                }
                $codigo = $this->como($pid)->post("/{$url}")->getStatusCode();
                if ($codigo >= 500) {
                    $fallos[] = "HTTP {$codigo} · POST /{$url} · ".self::PERFILES[$pid];
                }
            }
        }
        foreach (['cuadrantes/eliminar', 'configuraciones/restablecer'] as $url) {
            $codigo = $this->como(1)->post("/{$url}")->getStatusCode();
            if ($codigo >= 500) {
                $fallos[] = "HTTP {$codigo} · POST /{$url} · administrador";
            }
        }
        $this->assertSame([], $fallos, implode("\n", $fallos));
        $this->assertGreaterThan(0, DB::table('app_cuadrante_dias')->count(), 'Un envío vacío no borra el cuadrante');
    }

    public function test_08_ningun_error_en_el_log(): void
    {
        $this->assertSame([], $this->erroresDelLog());
    }
}
