<?php

use App\Http\Controllers\ApController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\ContrasenaOlvidadaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AvisoAemetController;
use App\Http\Controllers\BajaController;
use App\Http\Controllers\CalendarioExternoController;
use App\Http\Controllers\CambioController;
use App\Http\Controllers\ColoresCuadranteController;
use App\Http\Controllers\CompensacionController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CopiaBaseController;
use App\Http\Controllers\CuadranteAdminController;
use App\Http\Controllers\CuadranteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DestinatariosAvisosController;
use App\Http\Controllers\DiagnosticoBaseController;
use App\Http\Controllers\DiasCompensacionController;
use App\Http\Controllers\EspecialidadController;
use App\Http\Controllers\FarmaciaGuardiaController;
use App\Http\Controllers\GuiaController;
use App\Http\Controllers\HojaHorasExtraController;
use App\Http\Controllers\HojaServicioController;
use App\Http\Controllers\InformeFdsController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MapaController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\MensajeGeneralController;
use App\Http\Controllers\NormativaController;
use App\Http\Controllers\NotaDiaController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\NotificacionEnviadaController;
use App\Http\Controllers\OrdenServicioController;
use App\Http\Controllers\PendientesController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PermisoController;
use App\Http\Controllers\PlantillaHojasController;
use App\Http\Controllers\PoliciaAdminController;
use App\Http\Controllers\PrioridadController;
use App\Http\Controllers\ProlongacionController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\SugerenciaController;
use App\Http\Controllers\TipoCompensacionController;
use App\Http\Controllers\TipoPermisoController;
use App\Http\Controllers\TurnoEspecificoController;
use App\Http\Controllers\TurnoExtraController;
use App\Http\Controllers\VacacionesController;
use App\Http\Controllers\WebController;
use App\Http\Middleware\HojaHorasExtraActiva;
use App\Services\HojaHorasExtraService;
use Illuminate\Support\Facades\Route;

// «/» lleva al login (o al inicio de la intranet si ya hay sesión). La web pública sigue en /web.
Route::get('/', fn () => redirect(auth()->check() ? '/inicio' : '/login'));
Route::get('/web', [WebController::class, 'home'])->name('web.home');
Route::get('/privacidad', [WebController::class, 'privacidad'])->name('web.privacidad');
Route::get('/vista', [CuadranteController::class, 'vista'])->name('vista');
Route::get('/vista.html', [CuadranteController::class, 'vista']);
Route::post('/vista/pin', [CuadranteController::class, 'vistaPin'])->middleware('throttle:10,1,pin-vista')->name('vista.pin');
// Farmacias de guardia sin sesión, con el mismo PIN que /vista. El límite de abrirla lleva nombre para no gastar los intentos del PIN.
Route::get('/farmacias', [FarmaciaGuardiaController::class, 'vista'])->middleware('throttle:60,1,farmacias')->name('farmacias');
Route::post('/farmacias/pin', [FarmaciaGuardiaController::class, 'vistaPin'])->middleware('throttle:10,1,pin-vista')->name('farmacias.pin');
// Link para compartir «Mi cuadrante» de un agente (sin sesión, con el PIN que pone él).
Route::get('/c/{token}', [CuadranteController::class, 'compartido'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:60,1,compartido')->name('compartido');
Route::post('/c/{token}/pin', [CuadranteController::class, 'compartidoPin'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:10,1,compartido.pin')->name('compartido.pin');

// «Mi cuadrante» para Google Calendar y el iPhone: lo leen ellos, sin sesión, con el enlace privado del agente.
Route::get('/calendario/{token}', [CalendarioExternoController::class, 'propio'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:120,1,cuadrante.calendario')->name('cuadrante.calendario');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login');
    Route::post('/login/verificar', [LoginController::class, 'verificar'])->middleware('throttle:login-verificar')->name('login.verificar');
    Route::post('/login/reenviar', [LoginController::class, 'reenviar'])->middleware('throttle:10,1,login.reenviar')->name('login.reenviar');

    Route::get('/contrasena/olvidada', [ContrasenaOlvidadaController::class, 'show'])->name('password.request');
    Route::post('/contrasena/olvidada', [ContrasenaOlvidadaController::class, 'enviar'])->middleware('throttle:5,1,password.email')->name('password.email');
    Route::get('/contrasena/restablecer/{token}', [ContrasenaOlvidadaController::class, 'formulario'])->name('password.reset');
    Route::post('/contrasena/restablecer', [ContrasenaOlvidadaController::class, 'restablecer'])->middleware('throttle:10,1,password.update')->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::get('/inicio', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/cuadrante', [CuadranteController::class, 'mensual'])->name('cuadrante');
    // Normativa de consulta (ordenanza de VMP…) con buscador.
    Route::middleware('modulo:normativa')->controller(NormativaController::class)->name('normativa.')->group(function () {
        Route::get('/normativa', 'index')->name('index');
        Route::get('/normativa/{norma}', 'show')->where('norma', '[a-z0-9-]+')->name('show');
    });
    // «Otros»: farmacias de guardia (se leen de la web del Colegio de Farmacéuticos) y enlaces útiles.
    Route::middleware('modulo:otros')->group(function () {
        Route::view('/otros', 'otros')->name('otros');
        Route::get('/farmacias-guardia', [FarmaciaGuardiaController::class, 'index'])->middleware('throttle:60,1,farmacias-guardia')->name('farmacias-guardia');
    });
    // A donde lleva la notificación de un aviso de AEMET: su web.
    Route::get('/avisos-aemet/{id?}', AvisoAemetController::class)->whereNumber('id')->name('avisos-aemet');
    // Notas personales de «Mi cuadrante» (solo las ve quien las escribe).
    Route::middleware('modulo:miCuadrante')->controller(NotaDiaController::class)->name('notas-dia.')->group(function () {
        Route::post('/cuadrante/notas', 'store')->name('store');
        Route::post('/cuadrante/notas/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/cuadrante/notas/{id}/borrar', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('/cuadrante/notas/{id}/visto', 'visto')->whereNumber('id')->name('visto');
    });
    // Link para compartir «Mi cuadrante»: crearlo o cambiarle el PIN, y borrarlo.
    Route::middleware('modulo:miCuadrante')->controller(CuadranteController::class)->name('cuadrante.enlace.')->group(function () {
        Route::post('/cuadrante/enlace', 'enlaceGuardar')->middleware('throttle:10,1,cuadrante-enlace.guardar')->name('guardar');
        Route::post('/cuadrante/enlace/borrar', 'enlaceBorrar')->name('borrar');
    });
    // Complemento «Google Calendar»: sus eventos en «Mi cuadrante» (si está encendido en Configuraciones).
    Route::middleware('modulo:miCuadrante')->controller(CalendarioExternoController::class)->name('calendarios.')->group(function () {
        Route::post('/cuadrante/google', 'store')->middleware('throttle:10,1,calendarios.store')->name('store');
        Route::post('/cuadrante/google/actualizar', 'actualizar')->middleware('throttle:10,1,calendarios.actualizar')->name('actualizar');
        Route::post('/cuadrante/google/renovar', 'renovar')->middleware('throttle:10,1,calendarios.renovar')->name('renovar');
        Route::post('/cuadrante/calendario', 'propioCrear')->middleware('throttle:10,1,calendarios.propio.crear')->name('propio.crear');
        Route::post('/cuadrante/calendario/borrar', 'propioBorrar')->name('propio.borrar');
        Route::post('/cuadrante/google/{id}/borrar', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::get('/perfil', [PerfilController::class, 'show'])->name('perfil');
    Route::post('/perfil/email', [PerfilController::class, 'email'])->name('perfil.email')->middleware('throttle:10,1,perfil.email');
    Route::post('/perfil/antiguedad', [PerfilController::class, 'antiguedad'])->name('perfil.antiguedad');
    Route::post('/perfil/colores-cuadrante', [ColoresCuadranteController::class, 'guardar'])->name('perfil.colores-cuadrante');
    Route::post('/perfil/password', [PerfilController::class, 'password'])->name('perfil.password')->middleware('throttle:5,1,perfil.password');

    // Vestuario y armamento
    // 'modulo:x': si x está desmarcado en «Menú del inicio», solo el admin entra (ModuloActivo).
    Route::prefix('{tipo}')->where(['tipo' => 'vestuario|armamento'])->middleware('modulo:@tipo')->name('material.')->controller(MaterialController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:10,1,material.store')->name('store');
        Route::get('/articulos', 'articulos')->name('articulos');
        Route::post('/articulos', 'guardarArticulos')->name('articulos.guardar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}/{accion}', 'accion')->whereNumber('id')->where('accion', 'aprobar|rechazar|cancelar')->name('accion');
    });

    // Órdenes de servicio
    Route::middleware('modulo:ordenesServicio')->group(function () {
        Route::get('/ordenes-servicio', [OrdenServicioController::class, 'index'])->name('ordenes.index');
        Route::get('/ordenes-servicio/{id}/pdf', [OrdenServicioController::class, 'pdf'])->whereNumber('id')->name('ordenes.pdf');
        Route::post('/ordenes-servicio', [OrdenServicioController::class, 'store'])->middleware('throttle:10,1,ordenes.store')->name('ordenes.store');
        Route::post('/ordenes-servicio/{id}/eliminar', [OrdenServicioController::class, 'destroy'])->whereNumber('id')->name('ordenes.destroy');
    });

    // Guías de uso (capturas en public/images/guias)
    Route::get('/guias', [GuiaController::class, 'index'])->middleware('modulo:guias')->name('guias.index');
    Route::get('/guias/{guia}', [GuiaController::class, 'show'])->where('guia', '[a-z-]+')->middleware('modulo:guias')->name('guias.show');

    // Buzón de sugerencias
    Route::prefix('sugerencias')->middleware('modulo:sugerencias')->name('sugerencias.')->controller(SugerenciaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1,sugerencias.store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Bandeja de pendientes: aprobar y rechazar desde una sola lista
    Route::get('/pendientes', [PendientesController::class, 'index'])->name('pendientes.index');
    Route::post('/pendientes/{tipo}/{id}/{accion}', [PendientesController::class, 'resolver'])->whereNumber('id')
        ->where(['tipo' => '[a-z-]+', 'accion' => 'aprobar|rechazar|aceptar'])->middleware('throttle:60,1,pendientes.resolver')->name('pendientes.resolver');
    // Lo que un supervisor o el responsable de un agente ve sin aprobar: marcarlo como leído
    Route::post('/leidas/{tipo}/{id}', [PendientesController::class, 'leida'])->whereNumber('id')->where('tipo', '[a-z-]+')->name('leidas.una');
    Route::post('/leidas/{bloque}', [PendientesController::class, 'leidas'])->whereIn('bloque', ['cambios', 'agentes'])->name('leidas.todas');

    // Notificaciones
    Route::get('/notificaciones', [NotificacionController::class, 'index'])->name('notificaciones');
    Route::get('/notificaciones/{id}/abrir', [NotificacionController::class, 'abrir'])->name('notificaciones.abrir');
    Route::post('/notificaciones/{id}/leer', [NotificacionController::class, 'leer'])->name('notificaciones.leer');
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'leerTodas'])->name('notificaciones.leerTodas');
    Route::post('/notificaciones/borrar-leidas', [NotificacionController::class, 'borrarLeidas'])->name('notificaciones.borrarLeidas');
    Route::post('/notificaciones/preferencias', [NotificacionController::class, 'preferencias'])->name('notificaciones.preferencias');
    Route::post('/notificaciones/movil', [NotificacionController::class, 'activarMovil'])->middleware('throttle:10,1,movil-activar')->name('notificaciones.movil.activar');
    Route::post('/notificaciones/movil/probar', [NotificacionController::class, 'probarMovil'])->middleware('throttle:3,5,movil-probar')->name('notificaciones.movil.probar');
    Route::post('/notificaciones/movil/{id}/quitar', [NotificacionController::class, 'quitarMovil'])->whereNumber('id')->name('notificaciones.movil.quitar');

    // Ausencias: AP, compensación y bajas (mismas pantallas y acciones).
    $ausencias = [
        'ap' => ApController::class,
        'compensacion' => CompensacionController::class,
        'bajas' => BajaController::class,
        'vacaciones' => VacacionesController::class,
        'permisos' => PermisoController::class,
    ];
    foreach ($ausencias as $ruta => $ctrl) {
        Route::prefix($ruta)->middleware("modulo:{$ruta}")->name("{$ruta}.")->controller($ctrl)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nueva', 'create')->name('create');
            Route::get('/turnos', 'turnos')->name('turnos');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::post('/{id}/aprobar', 'aprobar')->whereNumber('id')->name('aprobar');
            Route::post('/{id}/rechazar', 'rechazar')->whereNumber('id')->name('rechazar');
            Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id')->name('cancelar');
            // Editar lo pendiente: el agente lo suyo; el admin y los responsables del cuadrante, cualquiera (lo comprueba el servicio).
            Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
            Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
        });
    }
    // Cuenta de días de compensación: cada agente, la suya; administración y responsables del cuadrante la gestionan (lo comprueba el servicio).
    Route::prefix('compensacion/dias')->middleware('modulo:compensacion')->controller(DiasCompensacionController::class)->group(function () {
        Route::get('/', 'index')->name('compensacion.dias');
        Route::post('/', 'store')->name('compensacion.dias.store');
        Route::post('/hoja/{hoja}', 'hoja')->middleware(HojaHorasExtraActiva::class)->whereNumber('hoja')->name('compensacion.dias.hoja');
        Route::post('/{movimiento}/anular', 'anular')->whereNumber('movimiento')->name('compensacion.dias.anular');
    });
    // De qué puede ser la compensación (admin y responsables del cuadrante, lo comprueban el controlador y el servicio).
    Route::prefix('compensacion/tipos')->middleware('modulo:compensacion')->name('compensacion.tipos')->controller(TipoCompensacionController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'guardar')->name('.store');
        Route::post('/{id}', 'guardar')->whereNumber('id')->name('.update');
        Route::post('/{id}/eliminar', 'eliminar')->whereNumber('id')->name('.destroy');
    });
    // Permisos: el documento de cada uno y los tipos (admin y responsables del cuadrante, lo comprueba el controlador).
    Route::prefix('permisos')->middleware('modulo:permisos')->name('permisos.')->group(function () {
        Route::get('/{id}/documento', [PermisoController::class, 'documento'])->whereNumber('id')->name('documento');
        Route::get('/tipos', [TipoPermisoController::class, 'index'])->name('tipos');
        Route::post('/tipos', [TipoPermisoController::class, 'guardar'])->name('tipos.store');
        Route::post('/tipos/{id}', [TipoPermisoController::class, 'guardar'])->whereNumber('id')->name('tipos.update');
        Route::post('/tipos/{id}/eliminar', [TipoPermisoController::class, 'eliminar'])->whereNumber('id')->name('tipos.destroy');
    });
    // Días propios gastados y restantes de cada año.
    Route::get('ap/dias-por-anio', [ApController::class, 'diasPorAnio'])->middleware('modulo:ap')->name('ap.diasPorAnio');
    Route::get('vacaciones/dias-por-anio', [VacacionesController::class, 'diasPorAnio'])->middleware('modulo:vacaciones')->name('vacaciones.diasPorAnio');
    // Año del que gastan días un AP o unas vacaciones (también aprobados): admin y responsables del cuadrante (lo comprueba el servicio).
    Route::post('ap/{id}/anio', [ApController::class, 'cambiarAnio'])->middleware('modulo:ap')->whereNumber('id')->name('ap.anio');
    Route::post('vacaciones/{id}/anio', [VacacionesController::class, 'cambiarAnio'])->middleware('modulo:vacaciones')->whereNumber('id')->name('vacaciones.anio');
    // Planificar las vacaciones de todos: admin y responsables del cuadrante (lo comprueba el servicio).
    Route::prefix('vacaciones/planificacion')->middleware('modulo:vacaciones')->name('vacaciones.')->controller(VacacionesController::class)->group(function () {
        Route::get('/', 'planificacion')->name('planificacion');
        Route::post('/', 'planificacionStore')->name('planificacion.store');
        Route::post('/{id}/aprobar', 'planificacionAprobar')->whereNumber('id')->name('planificacion.aprobar');
        Route::post('/{id}/rechazar', 'planificacionRechazar')->whereNumber('id')->name('planificacion.rechazar');
    });
    // Quién recibe los avisos para aprobar de cada apartado: solo el administrador.
    Route::post('/destinatarios-avisos/{apartado}', [DestinatariosAvisosController::class, 'guardar'])->middleware('rol:admin')
        ->where('apartado', '[a-z-]+')->name('destinatarios-avisos.guardar');
    // Borrar del todo unas vacaciones no aprobadas: admin y responsables del cuadrante (lo comprueba el servicio).
    Route::post('/vacaciones/{id}/eliminar', [VacacionesController::class, 'destroy'])->whereNumber('id')->middleware('modulo:vacaciones')->name('vacaciones.destroy');

    // Cambios de turno
    Route::prefix('cambios')->middleware('modulo:cambios')->name('cambios.')->controller(CambioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::get('/asignaciones', 'asignaciones')->name('asignaciones');
        Route::get('/sugerencias', 'sugerencias')->name('sugerencias');
        Route::get('/historial', 'historial')->middleware(['rol:mando', 'modulo:historialCambios'])->name('historial');
        Route::post('/', 'store')->name('store');
        // Cambio a mano entre dos agentes (admin y responsables del cuadrante): formulario → confirmar → aplicado.
        Route::get('/manual', 'manual')->name('manual');
        Route::post('/manual/revisar', 'revisarManual')->name('manual.revisar');
        Route::post('/manual', 'storeManual')->name('manual.store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        foreach (['aceptar', 'aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });

    // Prolongación de jornada
    Route::prefix('prolongacion')->middleware('modulo:prolongacion')->name('prolongacion.')->controller(ProlongacionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::get('/asignar', 'asignarForm')->name('asignarForm');
        Route::get('/turnos', 'turnos')->name('turnos');
        Route::post('/', 'store')->name('store');
        Route::post('/asignar', 'asignar')->name('asignar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
        foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });

    // Turnos extra (Sa Pobla y otros municipios) y prioridad
    Route::prefix('turnos-extra')->middleware('modulo:turnosExtra')->name('turnos-extra.')->controller(TurnoExtraController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::get('/guia', [GuiaController::class, 'gestionTurnosExtra'])->name('guia');
        Route::get('/vacaciones', 'vacaciones')->name('vacaciones');
        Route::post('/vacaciones', 'publicarVacacion')->middleware('throttle:60,1,turnos-extra.publicarVacacion')->name('publicarVacacion');
        Route::post('/cobertura', 'publicarCobertura')->middleware('throttle:60,1,turnos-extra.publicarCobertura')->name('publicarCobertura');
        Route::post('/lote', 'publicarLote')->middleware('throttle:20,1,turnos-extra.publicarLote')->name('publicarLote');
        Route::post('/lote/plazo', 'cambiarPlazoLote')->middleware('throttle:20,1,turnos-extra.cambiarPlazoLote')->name('cambiarPlazoLote');
        Route::post('/dias-aviso', 'guardarDiasAviso')->middleware('throttle:20,1,turnos-extra.diasAviso')->name('diasAviso');
        Route::post('/apuntarme', 'apuntarme')->middleware('throttle:30,1,turnos-extra.apuntarme')->name('apuntarme');
        Route::post('/mi-orden', 'guardarOrden')->middleware('throttle:60,1,turnos-extra.guardarOrden')->name('guardarOrden');
        Route::get('/reparto', 'reparto')->name('reparto');
        Route::post('/reparto', 'repartoAsignar')->middleware('throttle:120,1,turnos-extra.repartoAsignar')->name('repartoAsignar');
        Route::get('/reparto/propuesta', 'propuesta')->name('propuesta');
        Route::post('/reparto/propuesta', 'confirmarPropuesta')->middleware('throttle:60,1,turnos-extra.confirmarPropuesta')->name('confirmarPropuesta');
        Route::post('/', 'store')->middleware('throttle:20,1,turnos-extra.store')->name('store');
        Route::get('/{ref}', 'show')->where('ref', '(local|mun)-\d+')->name('show');
        Route::get('/plazos', 'plazos')->name('plazos');
        Route::get('/{ref}/quien-puede', 'quienPuede')->where('ref', '(local|mun)-\d+')->name('quienPuede');
        Route::get('/{ref}/editar', 'edit')->where('ref', '(local|mun)-\d+')->name('edit');
        Route::post('/{ref}/editar', 'update')->where('ref', '(local|mun)-\d+')->name('update');
        Route::post('/{ref}/{accion}', 'accion')->where(['ref' => '(local|mun)-\d+', 'accion' => '[a-z]+'])->middleware('throttle:60,1,turnos-extra.accion')->name('accion');
    });
    Route::get('/prioridad', [PrioridadController::class, 'index'])->middleware('modulo:prioridadExtra')->name('prioridad.index');
    Route::get('/prioridad/{id}', [PrioridadController::class, 'show'])->whereNumber('id')->middleware('modulo:prioridadExtra')->name('prioridad.show');
    Route::post('/prioridad/{id}/antiguedad', [PrioridadController::class, 'guardarAntiguedad'])->whereNumber('id')->middleware('modulo:prioridadExtra')->name('prioridad.antiguedad');

    // Turnos específicos (horas de especialidad) y especialidades (admin)
    Route::prefix('turnos-especificos')->middleware('modulo:turnosEspecificos')->name('turnos-especificos.')->controller(TurnoEspecificoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::get('/asignar', 'asignarForm')->name('asignarForm');
        Route::post('/', 'store')->name('store');
        Route::post('/asignar', 'asignar')->name('asignar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
        foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });
    // Mensajes generales: el admin los publica; cada agente los marca como leídos.
    Route::prefix('mensajes-generales')->name('mensajes-generales.')->controller(MensajeGeneralController::class)->group(function () {
        Route::post('/{id}/leer', 'leer')->whereNumber('id')->name('leer');
        Route::middleware('rol:admin')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
            Route::post('/{id}/activar', 'activar')->whereNumber('id')->name('activar');
            Route::post('/{id}/borrar', 'destroy')->whereNumber('id')->name('destroy');
            Route::post('/{id}/no-leido/{policia}', 'quitarLeido')->whereNumber(['id', 'policia'])->name('quitar-leido');
        });
    });
    // Notificaciones enviadas: el admin ve los avisos de la campana mandados a los agentes y los puede borrar.
    Route::prefix('notificaciones-enviadas')->name('notificaciones-enviadas.')->middleware('rol:admin')->controller(NotificacionEnviadaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/borrar', 'destroy')->name('destroy');
    });
    Route::prefix('especialidades')->name('especialidades.')->middleware('rol:admin')->controller(EspecialidadController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'guardar')->name('store');
        Route::post('/{id}', 'guardar')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'eliminar')->whereNumber('id')->name('destroy');
        Route::post('/{id}/asignar', 'asignar')->whereNumber('id')->name('asignar');
        Route::post('/{id}/quitar/{pid}', 'quitar')->whereNumber(['id', 'pid'])->name('quitar');
    });

    // Hojas de horas extra (solo si están encendidas en Configuraciones → Complementos)
    Route::prefix('hojas-horas-extra')->middleware(HojaHorasExtraActiva::class)->name('hojas.')->controller(HojaHorasExtraController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/enviadas', 'pendientes')->name('pendientes');
        Route::get('/{origen}/{ref}', 'form')->whereIn('origen', array_keys(HojaHorasExtraService::ORIGENES))->whereNumber('ref')->name('form');
        Route::post('/{origen}/{ref}', 'guardar')->whereIn('origen', array_keys(HojaHorasExtraService::ORIGENES))->whereNumber('ref')->name('guardar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}/procesar', 'procesar')->whereNumber('id')->name('procesar');
        Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id')->name('cancelar');
        Route::get('/{id}/editar', 'editar')->whereNumber('id')->name('editar');
        Route::post('/{id}/editar', 'corregir')->whereNumber('id')->name('corregir');
    });

    // Hojas de servicio (una por día y turno; cualquier agente las completa)
    Route::prefix('hojas-servicio')->middleware('modulo:hojasServicio')->name('hojas-servicio.')->controller(HojaServicioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        // Prever órdenes e instrucciones en turnos concretos: admin y responsables del cuadrante.
        Route::get('/planificar', 'planificar')->name('planificar');
        Route::post('/planificar', 'prever')->name('prever');
        Route::post('/planificar/{prevista}/quitar', 'quitarPrevista')->whereNumber('prevista')->name('quitar-prevista');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/agentes', 'agentes')->whereNumber('id')->name('agentes');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Informes de fin de semana (comunicado de intervenciones vie–dom)
    Route::prefix('informes-fin-de-semana')->middleware('modulo:informeFinDeSemana')->name('informes-fds.')->controller(InformeFdsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::post('/recordatorio', 'recordatorio')->name('recordatorio');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/importar', 'importar')->whereNumber('id')->name('importar');
        Route::get('/{id}/leer', 'leer')->whereNumber('id')->name('leer');
        Route::get('/{id}/word', 'word')->whereNumber('id')->name('word');
        Route::post('/{id}/notificar', 'notificar')->whereNumber('id')->name('notificar');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Reportes (mismo alcance para todo el plantel)
    Route::prefix('reportes')->middleware('modulo:reportes')->name('reportes.')->controller(ReporteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/balance-servicios', 'balance')->name('balance');
        Route::get('/permisos-ausencias-cambios', 'solicitudes')->name('solicitudes');
        Route::get('/compensacion', 'compensacion')->name('compensacion');
        Route::get('/fin-de-semana', fn () => redirect()->route('informes-fds.index'));
        // Los servicios especiales y las prolongaciones salen en el reporte de horas extra: sus direcciones de antes llevan allí, ya filtrado.
        Route::get('/turnos-especificos', fn () => redirect()->route('reportes.ver', ['turnos-extra', 'tipos' => ['especiales']] + request()->only('desde', 'hasta')));
        Route::get('/prolongacion', fn () => redirect()->route('reportes.ver', ['turnos-extra', 'tipos' => ['prolongaciones']] + request()->only('desde', 'hasta')));
        Route::get('/{tipo}', 'ver')->where('tipo', 'turnos-extra|policia-tutor')->name('ver');
    });

    // Mapa policial (cualquier agente crea y corrige apuntes y tipos)
    Route::prefix('mapa')->middleware('modulo:mapa')->name('mapa.')->controller(MapaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/estado', 'estado')->whereNumber('id')->name('estado');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
        Route::get('/tipos', 'tipos')->name('tipos');
        Route::post('/tipos', 'guardarTipo')->name('tipos.store');
        Route::post('/tipos/{id}', 'guardarTipo')->where('id', '[a-z0-9_]+')->name('tipos.update');
        Route::post('/tipos/{id}/eliminar', 'eliminarTipo')->where('id', '[a-z0-9_]+')->name('tipos.destroy');
    });

    // Lista de policías: el administrador y, para consultarla y cambiar los AP pendientes del año anterior, los responsables del cuadrante.
    Route::get('policias', [PoliciaAdminController::class, 'index'])->middleware('rol:cuadrante')->name('policias.index');
    Route::get('policias/{id}/ap-pendientes', [PoliciaAdminController::class, 'apArrastrados'])->whereNumber('id')->middleware('rol:cuadrante')->name('policias.apArrastrados');
    Route::post('policias/{id}/ap-pendientes', [PoliciaAdminController::class, 'guardarApArrastrados'])->whereNumber('id')->middleware('rol:cuadrante')->name('policias.guardarApArrastrados');
    // Administración de policías (solo admin) e impersonación
    Route::prefix('policias')->name('policias.')->middleware('rol:admin')->controller(PoliciaAdminController::class)->group(function () {
        Route::get('/grupos', 'grupos')->name('grupos');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('/{id}/quitar-cuota-propia', 'quitarCuotaPropia')->whereNumber('id')->name('quitarCuotaPropia');
        Route::post('/{id}/acceso', 'acceso')->whereNumber('id')->middleware('throttle:10,1,policias.acceso')->name('acceso');
        Route::post('/{id}/impersonar', 'impersonar')->whereNumber('id')->name('impersonar');
        Route::post('/{id}/probar-email', 'probarEmail')->whereNumber('id')->middleware('throttle:5,1,policias.probarEmail')->name('probarEmail');
        Route::post('/{id}/tutor', 'tutorCrear')->whereNumber('id')->name('tutorCrear');
        Route::post('/{id}/tutor/{periodo}/quitar', 'tutorQuitar')->whereNumber(['id', 'periodo'])->name('tutorQuitar');
    });
    Route::post('/impersonacion/salir', [PoliciaAdminController::class, 'dejarImpersonar'])->name('impersonacion.salir');

    // Cuadrantes (solo admin)
    Route::prefix('cuadrantes')->name('cuadrantes.')->middleware('rol:admin')->controller(CuadranteAdminController::class)->group(function () {
        Route::get('/', 'index')->name('admin');
        Route::post('/generar', 'generar')->name('generar');
        Route::post('/eliminar', 'eliminar')->name('eliminar');
    });
    // Ajustar días a mano: admin y responsables del cuadrante (lo comprueba el controlador).
    Route::prefix('cuadrantes/ajuste')->name('cuadrantes.')->controller(CuadranteAdminController::class)->group(function () {
        Route::get('/', 'ajuste')->name('ajuste');
        Route::post('/', 'aplicarAjuste')->name('aplicarAjuste');
        Route::post('/quitar', 'quitarAjuste')->name('quitarAjuste');
        Route::get('/horas', 'horas')->name('horas');
        Route::post('/horas', 'anadirHoras')->name('anadirHoras');
        Route::get('/horas/resumen', 'resumenHoras')->name('resumenHoras');
        Route::post('/horas/{vacante}/quitar', 'quitarHoras')->whereNumber('vacante')->name('quitarHoras');
        Route::post('/abrir-plaza/{vacante}', 'abrirPlaza')->whereNumber('vacante')->name('abrirPlaza');
        Route::post('/varios', 'aplicarVarios')->name('aplicarVarios');
        Route::get('/historial', 'historial')->name('historial');
        Route::post('/tutor/{periodo}/quitar', 'quitarTutor')->whereNumber('periodo')->name('quitarTutor');
    });

    // Configuraciones: el administrador y los responsables del cuadrante. Restablecer el cuadrante, solo el administrador.
    Route::middleware('rol:cuadrante')->group(function () {
        Route::get('/configuraciones', [ConfiguracionController::class, 'index'])->name('configuraciones');
        Route::post('/configuraciones', [ConfiguracionController::class, 'guardar'])->name('configuraciones.guardar');
        Route::post('/configuraciones/forzar-codigo', [ConfiguracionController::class, 'forzarCodigo'])->middleware('throttle:5,1,configuraciones.forzar-codigo')->name('configuraciones.forzar-codigo');
        Route::post('/configuraciones/forzar-codigo-agente', [ConfiguracionController::class, 'forzarCodigoAgente'])->middleware('throttle:20,1,configuraciones.forzar-codigo-agente')->name('configuraciones.forzar-codigo-agente');
    });

    // Solo admin
    Route::middleware('rol:admin')->group(function () {
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria');
        // Partes de servicio en blanco para imprimir, mientras no se rellenen en la app.
        Route::get('/plantilla-hojas', [PlantillaHojasController::class, 'index'])->name('plantilla-hojas');
        Route::get('/plantilla-hojas/imprimir', [PlantillaHojasController::class, 'imprimir'])->name('plantilla-hojas.imprimir');
        // Tiempos con la base de datos, para saber por qué va lenta la app.
        Route::get('/diagnostico-base', DiagnosticoBaseController::class)->name('diagnostico-base');
        Route::get('/copias-base', [CopiaBaseController::class, 'index'])->name('copias-base');
        Route::post('/copias-base', [CopiaBaseController::class, 'hacer'])->middleware('throttle:5,1,copias-base.hacer')->name('copias-base.hacer');
        Route::get('/logs', [LogController::class, 'index'])->name('logs.index');
        Route::get('/logs/descargar', [LogController::class, 'descargar'])->name('logs.descargar');
        Route::post('/logs/vaciar', [LogController::class, 'vaciar'])->middleware('throttle:10,1,logs.vaciar')->name('logs.vaciar');
        Route::get('/configuracion-web', [WebController::class, 'edit'])->name('web.edit');
        Route::post('/configuracion-web', [WebController::class, 'update'])->name('web.update');
        Route::post('/configuraciones/restablecer', [ConfiguracionController::class, 'restablecer'])->middleware('throttle:5,1,configuraciones.restablecer')->name('configuraciones.restablecer');
    });

    Route::get('/modulo/{modulo}', [DashboardController::class, 'pendiente'])->name('modulo.pendiente');

    Route::get('/sesion/actividad', fn () => response()->noContent())->name('sesion.actividad');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});
