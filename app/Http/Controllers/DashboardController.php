<?php

namespace App\Http\Controllers;

use App\Services\PanelAgenteService;
use App\Services\PanelInicioService;
use App\Services\PendientesService;
use App\Support\AppState;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Módulos ya migrados a Laravel: id => [ruta, parámetros]. */
    public const MIGRADOS = [
        'cuadrante' => ['cuadrante', []],
        'miCuadrante' => ['cuadrante', ['mine' => 1]],
        'perfil' => ['perfil', []],
        'ap' => ['ap.index', []],
        'compensacion' => ['compensacion.index', []],
        'bajas' => ['bajas.index', []],
        'vacaciones' => ['vacaciones.index', []],
        'permisos' => ['permisos.index', []],
        'cambios' => ['cambios.index', []],
        'prolongacion' => ['prolongacion.index', []],
        'turnosExtra' => ['turnos-extra.index', []],
        'turnosEspecificos' => ['turnos-especificos.index', []],
        'hojasHorasExtra' => ['hojas.index', []],
        'hojasServicio' => ['hojas-servicio.index', []],
        'informeFinDeSemana' => ['informes-fds.index', []],
        'reportes' => ['reportes.index', []],
        'mapa' => ['mapa.index', []],
        'especialidades' => ['especialidades.index', []],
        'tiposPermiso' => ['permisos.tipos', []],
        'tiposCompensacion' => ['compensacion.tipos', []],
        'policias' => ['policias.index', []],
        'cuadrantes' => ['cuadrantes.admin', []],
        'configuraciones' => ['configuraciones', []],
        'auditoria' => ['auditoria', []],
        'notificaciones' => ['notificaciones', []],
        'sugerencias' => ['sugerencias.index', []],
        'ordenesServicio' => ['ordenes.index', []],
        'vestuario' => ['material.index', ['tipo' => 'vestuario']],
        'armamento' => ['material.index', ['tipo' => 'armamento']],
        'configuracionWeb' => ['web.edit', []],
        'prioridadExtra' => ['prioridad.index', []],
        'historialCambios' => ['cambios.historial', []],
        'guias' => ['guias.index', []],
        'normativa' => ['normativa.index', []],
        'otros' => ['otros', []],
        'mensajesGenerales' => ['mensajes-generales.index', []],
        'notificacionesEnviadas' => ['notificaciones-enviadas.index', []],
        'logs' => ['logs.index', []],
        'diagnosticoBase' => ['diagnostico-base', []],
        'copiasBase' => ['copias-base', []],
        'plantillaHojas' => ['plantilla-hojas', []],
    ];

    /** Las que se enseñan en el panel de Inicio; el resto, en «Mis notificaciones». */
    private const NOTIFICACIONES_EN_INICIO = 5;

    public function index(Request $request, AppState $state, PanelInicioService $panel, PanelAgenteService $panelAgente)
    {
        $user = $request->user();
        $admin = $user->isAdmin();
        $supervisor = $user->isSupervisor();

        // Un módulo desactivado no se puede abrir (ModuloActivo): sus pendientes no se enseñan, salvo al admin.
        $pendientes = app(PendientesService::class)->visibles($user);
        $claveTipo = array_flip(PendientesService::MODULO_DE_TIPO);
        $porTipo = collect($pendientes)->countBy('tipo')->all();
        // Quien gestiona el cuadrante: dotación de los próximos días y alertas que piden actuar.
        $verPanel = $panel->puedeVer($user);
        $alertas = $verPanel ? $panel->alertas($user) : [];
        // Solo para leer, igual que lo ve quien lo aprueba y también en el número de cada botón: el supervisor, los cambios de
        // turno de todos; cada responsable, lo que piden sus agentes. Va después de las alertas, que son de lo que pide actuar.
        $paraLeer = rescue(fn () => app(PendientesService::class)->cambiosParaLeer($user), [], true);
        $deMisAgentes = rescue(fn () => app(PendientesService::class)->deMisAgentesParaLeer($user), [], true);
        foreach ([...$paraLeer, ...$deMisAgentes] as $p) {
            $porTipo[$p['tipo']] = ($porTipo[$p['tipo']] ?? 0) + 1;
        }
        // El recuento para cuadrar (policías que faltan) no es un pendiente más: no suma al número del botón.
        $extraPorTurnos = collect($alertas)->filter(fn ($a) => str_contains($a['url'], '/turnos-extra') && empty($a['cuadre']))->sum('num');
        // El menú de gestión se ve siempre al admin: ocultarlo le dejaría sin acceso. Al supervisor, el
        // historial solo si está encendido (y Cambios de turno también, porque la ruta cuelga de ese módulo).
        // «Reportes» va siempre en Administración para el admin (aunque esté desactivado para el plantel).
        $siempre = $admin ? ['policias', 'especialidades', 'tiposPermiso', 'tiposCompensacion', 'cuadrantes', 'configuraciones', 'configuracionWeb', 'auditoria', 'historialCambios', 'reportes', 'mensajesGenerales', 'notificacionesEnviadas', 'logs', 'diagnosticoBase', 'copiasBase', 'plantillaHojas']
            : ($user->gestionaCuadrante() ? ['policias'] : []);
        $faltaPerfil = count($user->datosPerfilPendientes());
        $boton = function (string $id, string $clase = 'btn-secondary', ?string $etiqueta = null) use ($state, $siempre, $porTipo, $claveTipo, $extraPorTurnos, $faltaPerfil) {
            if (in_array($id, AppState::OCULTOS, true)) {
                return null;
            }
            if (! in_array($id, $siempre, true) && ! $state->moduloVisible($id)) {
                return null;
            }
            if ($id === 'historialCambios' && ! in_array($id, $siempre, true) && ! $state->moduloVisible('cambios')) {
                return null;
            }
            $n = ($porTipo[$claveTipo[$id] ?? ''] ?? 0) + ($id === 'turnosExtra' ? $extraPorTurnos : 0) + ($id === 'perfil' ? $faltaPerfil : 0);

            return [
                'label' => $etiqueta ?? AppState::MODULOS[$id][0],
                'num' => $n,
                'href' => self::href($id),
                'clase' => $clase,
                'migrado' => isset(self::MIGRADOS[$id]),
            ];
        };

        $seccion = fn (string $titulo, array $botones) => ['titulo' => $titulo, 'botones' => array_values(array_filter($botones))];
        $conBotones = fn (array $secciones) => array_values(array_filter($secciones, fn ($s) => $s['botones']));

        // Accesos grandes: lo que más se usa, todos en azul para que destaquen. No se repiten abajo, en su grupo.
        $principales = array_values(array_filter([
            $boton('miCuadrante', 'btn-primary'),
            $boton('cuadrante', 'btn-primary', 'Ver cuadrante completo'),
            $boton('cambios', 'btn-primary'),
            $boton('turnosExtra', 'btn-primary'),
        ]));

        $usuario = $conBotones([
            $seccion('Permisos y cambios', array_map($boton, ['ap', 'bajas', 'compensacion', 'vacaciones', 'permisos'])),
            $seccion('Refuerzos y horas', array_map($boton, ['prolongacion', 'turnosEspecificos', 'prioridadExtra'])),
            $seccion('Documentación e informes', array_map($boton, ['hojasServicio', 'ordenesServicio', 'informeFinDeSemana', 'normativa', ...($admin ? [] : ['reportes'])])),
            $seccion('Material y buzón', array_map($boton, ['vestuario', 'armamento', 'sugerencias'])),
            $seccion('Mi cuenta', array_map($boton, ['perfil', 'notificaciones'])),
            $seccion('Ayuda', array_map($boton, ['guias', 'otros'])),
        ]);

        // El supervisor y los responsables del cuadrante (lista de Configuraciones) ven el historial de cambios; estos últimos, también la lista de policías y Configuraciones.
        $gestionaCuadrante = ! $admin && $user->gestionaCuadrante();
        $supervisorSecciones = (($supervisor || $gestionaCuadrante) && ! $admin)
            ? $conBotones([$seccion('Equipo', [$gestionaCuadrante ? $boton('policias', 'btn-oficial') : null, $boton('historialCambios', 'btn-oficial'), $gestionaCuadrante ? $boton('configuraciones', 'btn-oficial') : null])])
            : [];

        $adminSecciones = $admin ? $conBotones([
            $seccion('Personal y cuadrante', [$boton('policias', 'btn-admin'), $boton('cuadrantes', 'btn-admin'), $boton('especialidades', 'btn-admin'), $boton('tiposPermiso', 'btn-admin', 'Tipos de permiso'), $boton('tiposCompensacion', 'btn-admin', 'Tipos de compensación')]),
            $seccion('Comunicación', [$boton('mensajesGenerales', 'btn-admin', 'Mensaje general'), $boton('notificacionesEnviadas', 'btn-admin', 'Notificaciones enviadas')]),
            $seccion('Consultas e informes', [$boton('reportes', 'btn-admin'), $boton('historialCambios', 'btn-admin'), $boton('auditoria', 'btn-admin'), $boton('plantillaHojas', 'btn-admin', 'Plantilla de hojas de servicio')]),
            $seccion('Configuración y sistema', [$boton('configuraciones', 'btn-admin'), $boton('copiasBase', 'btn-admin', 'Copias de la base'), $boton('diagnosticoBase', 'btn-admin', 'Diagnóstico de la base'), $boton('logs', 'btn-admin', 'Registro de errores')]),
        ]) : [];

        // Primero lo que solo puedes contestar tú (un cambio de turno que te han propuesto).
        usort($pendientes, fn (array $a, array $b) => (int) in_array('aceptar', $b['acciones'] ?? [], true) <=> (int) in_array('aceptar', $a['acciones'] ?? [], true));

        $todos = [...$principales, ...collect([$usuario, $supervisorSecciones, $adminSecciones])->flatten(1)->flatMap(fn ($s) => $s['botones'])->all()];

        return view('dashboard', [
            'numero' => trim((string) ($user->numero_interno ?: $user->username)),
            'principales' => $principales,
            'usuario' => $usuario,
            'supervisor' => $supervisorSecciones,
            'tituloEquipo' => $gestionaCuadrante ? 'Responsable del cuadrante' : 'Supervisor',
            'adminSecciones' => $adminSecciones,
            'notificaciones' => rescue(fn () => NotificacionController::nuevas((int) $user->id, self::NOTIFICACIONES_EN_INICIO), collect(), true),
            'notificacionesSinLeer' => NotificacionController::sinLeer((int) $user->id),
            'pendientes' => $pendientes,
            'paraLeer' => $paraLeer,
            'deMisAgentes' => $deMisAgentes,
            'dotacion' => $verPanel ? $panel->dotacion() : [],
            'alertas' => $alertas,
            'paraTi' => $panelAgente->avisos($user),
            'extraPorTerminar' => $panelAgente->porTerminar($user),
            'hayPendientesMigrar' => collect($todos)->contains(fn ($b) => ! $b['migrado']),
        ]);
    }

    /** Página para módulos que aún no están en la versión Laravel. */
    public function pendiente(string $modulo)
    {
        abort_unless(isset(AppState::MODULOS[$modulo]), 404);

        return view('pendiente', ['titulo' => AppState::MODULOS[$modulo][0]]);
    }

    public static function href(string $id): string
    {
        if (isset(self::MIGRADOS[$id])) {
            [$ruta, $params] = self::MIGRADOS[$id];

            return route($ruta, $params);
        }

        return route('modulo.pendiente', $id);
    }
}
