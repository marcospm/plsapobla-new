<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Qué acciones de los agentes se guardan en Auditoría y cómo se llaman. La clave es el nombre de la ruta en minúsculas
 * o, si la ruta sirve para varias cosas, el apartado y la acción («vestuario.aprobar», «turnos-extra.apuntarse»).
 * Una ruta nueva que guarde algo tiene que estar aquí o en SIN_REGISTRO: lo comprueba AuditoriaDeAccionesTest.
 */
class AccionesAuditoria
{
    public const ETIQUETAS = [
        // Entrar y salir
        'login' => 'Entrar', 'login.verificar' => 'Entrar · Escribir el código', 'login.reenviar' => 'Entrar · Pedir otro código', 'logout' => 'Salir',
        'sesion.cerrada' => 'Sesión cerrada por la aplicación', 'password.email' => 'Contraseña olvidada · Pedir enlace', 'password.update' => 'Contraseña olvidada · Poner una nueva',
        'vista.pin' => 'Cuadrante público · Escribir el PIN', 'farmacias.pin' => 'Farmacias de guardia · Escribir el PIN', 'compartido.pin' => 'Cuadrante compartido · Escribir el PIN',
        // Su perfil, su cuadrante y sus avisos
        'perfil.email' => 'Perfil · Cambiar email', 'perfil.antiguedad' => 'Perfil · Poner antigüedad', 'perfil.colores-cuadrante' => 'Perfil · Colores del cuadrante', 'perfil.password' => 'Perfil · Cambiar contraseña',
        'notas-dia.store' => 'Nota del cuadrante · Crear', 'notas-dia.update' => 'Nota del cuadrante · Editar', 'notas-dia.destroy' => 'Nota del cuadrante · Borrar', 'notas-dia.visto' => 'Nota del cuadrante · Recordatorio visto',
        'cuadrante.enlace.guardar' => 'Compartir cuadrante · Guardar enlace', 'cuadrante.enlace.borrar' => 'Compartir cuadrante · Quitar enlace',
        'calendarios.store' => 'Calendario de Google · Añadir', 'calendarios.actualizar' => 'Calendario de Google · Actualizar', 'calendarios.destroy' => 'Calendario de Google · Quitar',
        'calendarios.propio.crear' => 'Cuadrante en su calendario · Activar', 'calendarios.propio.borrar' => 'Cuadrante en su calendario · Quitar',
        'notificaciones.leer' => 'Notificación · Marcar leída', 'notificaciones.leertodas' => 'Notificaciones · Marcar todas leídas', 'notificaciones.borrarleidas' => 'Notificaciones · Borrar leídas',
        'notificaciones.abrir' => 'Notificación · Abrir', 'notificaciones.preferencias' => 'Notificaciones · Preferencias', 'notificaciones.movil.activar' => 'Avisos al móvil · Activar',
        'notificaciones.movil.probar' => 'Avisos al móvil · Probar', 'notificaciones.movil.quitar' => 'Avisos al móvil · Quitar',
        'leidas.una' => 'Pendientes · Marcar leída', 'leidas.todas' => 'Pendientes · Marcar todas leídas', 'mensajes-generales.leer' => 'Mensaje general · Leído',
        // Solicitudes
        'ap.store' => 'AP · Pedir', 'ap.aprobar' => 'AP · Aprobar', 'ap.rechazar' => 'AP · Rechazar', 'ap.cancelar' => 'AP · Cancelar', 'ap.update' => 'AP · Editar', 'ap.anio' => 'AP · Cambiar de año',
        'vacaciones.store' => 'Vacaciones · Pedir', 'vacaciones.aprobar' => 'Vacaciones · Aprobar', 'vacaciones.rechazar' => 'Vacaciones · Rechazar', 'vacaciones.cancelar' => 'Vacaciones · Cancelar',
        'vacaciones.update' => 'Vacaciones · Editar', 'vacaciones.anio' => 'Vacaciones · Cambiar de año', 'vacaciones.destroy' => 'Vacaciones · Eliminar',
        'vacaciones.planificacion.store' => 'Planificar vacaciones · Añadir', 'vacaciones.planificacion.aprobar' => 'Planificar vacaciones · Aprobar', 'vacaciones.planificacion.rechazar' => 'Planificar vacaciones · Rechazar',
        'compensacion.store' => 'Compensación · Pedir', 'compensacion.aprobar' => 'Compensación · Aprobar', 'compensacion.rechazar' => 'Compensación · Rechazar', 'compensacion.cancelar' => 'Compensación · Cancelar',
        'compensacion.update' => 'Compensación · Editar', 'compensacion.dias.store' => 'Días de compensación · Añadir o quitar', 'compensacion.dias.hoja' => 'Días de compensación · Conceder por una hoja',
        'compensacion.dias.anular' => 'Días de compensación · Anular', 'compensacion.tipos.store' => 'Tipos de compensación · Crear', 'compensacion.tipos.update' => 'Tipos de compensación · Editar', 'compensacion.tipos.destroy' => 'Tipos de compensación · Eliminar',
        'bajas.store' => 'Baja · Registrar', 'bajas.aprobar' => 'Baja · Aprobar', 'bajas.rechazar' => 'Baja · Rechazar', 'bajas.cancelar' => 'Baja · Cancelar', 'bajas.update' => 'Baja · Editar',
        'permisos.store' => 'Permiso · Pedir', 'permisos.aprobar' => 'Permiso · Aprobar', 'permisos.rechazar' => 'Permiso · Rechazar', 'permisos.cancelar' => 'Permiso · Cancelar', 'permisos.update' => 'Permiso · Editar',
        'permisos.documento' => 'Permiso · Descargar documento', 'permisos.tipos.store' => 'Tipos de permiso · Crear', 'permisos.tipos.update' => 'Tipos de permiso · Editar', 'permisos.tipos.destroy' => 'Tipos de permiso · Eliminar',
        'cambios.store' => 'Cambio de turno · Pedir', 'cambios.manual.store' => 'Cambio de turno · Hacer a mano', 'cambios.aceptar' => 'Cambio de turno · Aceptar', 'cambios.aprobar' => 'Cambio de turno · Aprobar',
        'cambios.rechazar' => 'Cambio de turno · Rechazar', 'cambios.cancelar' => 'Cambio de turno · Cancelar',
        'prolongacion.store' => 'Prolongación · Pedir', 'prolongacion.asignar' => 'Prolongación · Poner a otro', 'prolongacion.update' => 'Prolongación · Editar', 'prolongacion.aprobar' => 'Prolongación · Aprobar',
        'prolongacion.rechazar' => 'Prolongación · Rechazar', 'prolongacion.cancelar' => 'Prolongación · Cancelar',
        'turnos-especificos.store' => 'Servicio especial · Pedir', 'turnos-especificos.asignar' => 'Servicio especial · Poner a otro', 'turnos-especificos.update' => 'Servicio especial · Editar',
        'turnos-especificos.aprobar' => 'Servicio especial · Aprobar', 'turnos-especificos.rechazar' => 'Servicio especial · Rechazar', 'turnos-especificos.cancelar' => 'Servicio especial · Cancelar',
        'vestuario.store' => 'Vestuario · Pedir', 'vestuario.articulos.guardar' => 'Vestuario · Cambiar artículos', 'vestuario.aprobar' => 'Vestuario · Aprobar', 'vestuario.rechazar' => 'Vestuario · Rechazar', 'vestuario.cancelar' => 'Vestuario · Cancelar',
        'armamento.store' => 'Armamento · Pedir', 'armamento.articulos.guardar' => 'Armamento · Cambiar artículos', 'armamento.aprobar' => 'Armamento · Aprobar', 'armamento.rechazar' => 'Armamento · Rechazar', 'armamento.cancelar' => 'Armamento · Cancelar',
        'sugerencias.store' => 'Sugerencia · Enviar', 'sugerencias.update' => 'Sugerencia · Editar', 'sugerencias.destroy' => 'Sugerencia · Eliminar',
        // Turnos extra
        'turnos-extra.apuntarme' => 'Turnos extra · Apuntarse', 'turnos-extra.apuntarse' => 'Turnos extra · Apuntarse', 'turnos-extra.desapuntarse' => 'Turnos extra · Quitarse', 'turnos-extra.guardarorden' => 'Turnos extra · Guardar su orden o su número',
        'turnos-extra.apuntar' => 'Turnos extra · Apuntar a otro', 'turnos-extra.asignar' => 'Turnos extra · Asignar', 'turnos-extra.desasignar' => 'Turnos extra · Anular asignación', 'turnos-extra.reanunciar' => 'Turnos extra · Avisar de nuevo',
        'turnos-extra.cubrir' => 'Turnos extra · Marcar cubierto', 'turnos-extra.cerrar' => 'Turnos extra · Cerrar convocatoria', 'turnos-extra.cerrarplazo' => 'Turnos extra · Cerrar plazo', 'turnos-extra.intercambiar' => 'Turnos extra · Intercambiar',
        'turnos-extra.rechazar' => 'Turnos extra · Rechazar apuntado', 'turnos-extra.eliminar' => 'Turnos extra · Eliminar', 'turnos-extra.store' => 'Turnos extra · Publicar', 'turnos-extra.update' => 'Turnos extra · Editar',
        'turnos-extra.publicarvacacion' => 'Turnos extra · Publicar por vacaciones', 'turnos-extra.publicarcobertura' => 'Turnos extra · Publicar por falta de agentes', 'turnos-extra.publicarlote' => 'Turnos extra · Publicar varios',
        'turnos-extra.cambiarplazolote' => 'Turnos extra · Cambiar o cerrar plazo', 'turnos-extra.diasaviso' => 'Turnos extra · Días de aviso', 'turnos-extra.repartoasignar' => 'Turnos extra · Repartir uno',
        'turnos-extra.confirmarpropuesta' => 'Turnos extra · Repartir con la propuesta', 'prioridad.antiguedad' => 'Prioridad · Cambiar antigüedad',
        // Hojas, informes, órdenes y mapa
        'hojas.guardar' => 'Hoja de horas extra · Guardar o enviar', 'hojas.procesar' => 'Hoja de horas extra · Procesar', 'hojas.cancelar' => 'Hoja de horas extra · Cancelar', 'hojas.corregir' => 'Hoja de horas extra · Corregir',
        'hojas-servicio.store' => 'Hoja de servicio · Crear', 'hojas-servicio.prever' => 'Hoja de servicio · Planificar', 'hojas-servicio.quitar-prevista' => 'Hoja de servicio · Quitar lo planificado', 'hojas-servicio.update' => 'Hoja de servicio · Editar',
        'hojas-servicio.agentes' => 'Hoja de servicio · Cambiar agentes', 'hojas-servicio.destroy' => 'Hoja de servicio · Eliminar',
        'informes-fds.store' => 'Informe de fin de semana · Crear', 'informes-fds.recordatorio' => 'Informe de fin de semana · Recordatorio', 'informes-fds.update' => 'Informe de fin de semana · Editar', 'informes-fds.importar' => 'Informe de fin de semana · Importar',
        'informes-fds.notificar' => 'Informe de fin de semana · Avisar', 'informes-fds.destroy' => 'Informe de fin de semana · Eliminar', 'informes-fds.word' => 'Informe de fin de semana · Descargar Word',
        'ordenes.store' => 'Orden de servicio · Subir', 'ordenes.destroy' => 'Orden de servicio · Eliminar', 'ordenes.pdf' => 'Orden de servicio · Abrir PDF',
        'mapa.store' => 'Mapa · Añadir apunte', 'mapa.update' => 'Mapa · Editar apunte', 'mapa.estado' => 'Mapa · Activar o desactivar apunte', 'mapa.destroy' => 'Mapa · Eliminar apunte',
        'mapa.tipos.store' => 'Mapa · Crear tipo', 'mapa.tipos.update' => 'Mapa · Editar tipo', 'mapa.tipos.destroy' => 'Mapa · Eliminar tipo',
        // Gestión
        'mensajes-generales.store' => 'Mensaje general · Enviar', 'mensajes-generales.update' => 'Mensaje general · Editar', 'mensajes-generales.activar' => 'Mensaje general · Activar o parar', 'mensajes-generales.destroy' => 'Mensaje general · Borrar',
        'mensajes-generales.quitar-leido' => 'Mensaje general · Marcar no leído a un agente', 'notificaciones-enviadas.destroy' => 'Notificaciones enviadas · Borrar',
        'especialidades.store' => 'Especialidad · Crear', 'especialidades.update' => 'Especialidad · Editar', 'especialidades.destroy' => 'Especialidad · Eliminar', 'especialidades.asignar' => 'Especialidad · Dar a un agente', 'especialidades.quitar' => 'Especialidad · Quitar a un agente',
        'policias.store' => 'Policías · Crear ficha', 'policias.update' => 'Policías · Editar ficha', 'policias.destroy' => 'Policías · Eliminar', 'policias.acceso' => 'Policías · Poner contraseña', 'policias.quitarcuotapropia' => 'Policías · Quitar cupo propio',
        'policias.guardaraparrastrados' => 'Policías · AP pendientes', 'policias.impersonar' => 'Impersonar', 'impersonacion.salir' => 'Dejar de impersonar', 'policias.probaremail' => 'Policías · Probar email',
        'policias.tutorcrear' => 'Policía tutor · Añadir periodo', 'policias.tutorquitar' => 'Policía tutor · Quitar periodo',
        'cuadrantes.generar' => 'Cuadrante · Generar', 'cuadrantes.eliminar' => 'Cuadrante · Eliminar', 'cuadrantes.aplicarajuste' => 'Cuadrante · Ajustar un día', 'cuadrantes.quitarajuste' => 'Cuadrante · Quitar un ajuste',
        'cuadrantes.anadirhoras' => 'Cuadrante · Añadir horas extra', 'cuadrantes.quitarhoras' => 'Cuadrante · Quitar horas extra', 'cuadrantes.abrirplaza' => 'Cuadrante · Avisar para cubrir una plaza',
        'cuadrantes.aplicarvarios' => 'Cuadrante · Ajustar varios', 'cuadrantes.quitartutor' => 'Cuadrante · Quitar policía tutor',
        'configuraciones.guardar' => 'Configuraciones · Guardar', 'configuraciones.forzar-codigo' => 'Configuraciones · Pedir el código a todos', 'configuraciones.forzar-codigo-agente' => 'Configuraciones · Pedir el código a un agente',
        'configuraciones.restablecer' => 'Configuraciones · Empezar de cero', 'destinatarios-avisos.guardar' => 'Configuraciones · Quién recibe los avisos', 'web.update' => 'Página web · Cambiar',
        'copias-base.hacer' => 'Copia de la base · Hacer', 'logs.vaciar' => 'Registro de errores · Vaciar', 'logs.descargar' => 'Registro de errores · Descargar', 'descargar.csv' => 'Descargar listado (CSV)',
    ];

    /** Rutas que no guardan nada o que lanza la aplicación sola, sin que el agente haga nada. */
    public const SIN_REGISTRO = ['boost.browser-logs', 'storage.local.upload', 'cambios.manual.revisar', 'calendarios.renovar'];

    /** Consultas y descargas con datos de otros: aunque no cambian nada, también se guardan. */
    public const CONSULTAS = ['permisos.documento', 'ordenes.pdf', 'informes-fds.word', 'logs.descargar', 'notificaciones.abrir'];

    /** Lo único que se guarda de quien no ha entrado. */
    public const SIN_SESION = ['login', 'login.verificar', 'login.reenviar', 'password.email', 'password.update', 'vista.pin', 'farmacias.pin', 'compartido.pin'];

    /** Al salir bien ya dejan su propia línea, con todo explicado: no se repite. */
    public const YA_LO_CUENTAN = ['policias.impersonar', 'impersonacion.salir', 'logs.vaciar', 'notificaciones-enviadas.destroy', 'configuraciones.restablecer', 'configuraciones.forzar-codigo',
        'configuraciones.forzar-codigo-agente', 'cuadrantes.generar', 'cuadrantes.eliminar', 'cuadrantes.aplicarajuste', 'cuadrantes.quitarajuste', 'cuadrantes.anadirhoras', 'cuadrantes.quitarhoras',
        'prioridad.antiguedad', 'perfil.antiguedad', 'compensacion.dias.store', 'compensacion.dias.anular', 'hojas-servicio.destroy', 'mapa.destroy', 'ap.anio', 'vacaciones.anio', 'policias.guardaraparrastrados'];

    /** Cambian los ajustes de la aplicación: se guarda qué ajuste ha cambiado, no el formulario entero. */
    public const DE_AJUSTES = ['configuraciones.guardar', 'destinatarios-avisos.guardar', 'web.update', 'turnos-extra.diasaviso', 'vestuario.articulos.guardar', 'armamento.articulos.guardar',
        'mapa.tipos.store', 'mapa.tipos.update', 'mapa.tipos.destroy', 'notificaciones.preferencias', 'informes-fds.recordatorio'];

    /** Clave de la acción que pide $request, o null si no hay que guardarla. */
    public static function clave(Request $request): ?string
    {
        $ruta = $request->route();
        if (! $ruta) {
            return null;
        }
        $nombre = (string) $ruta->getName();
        if ($nombre === '' && $ruta->uri() === 'login') {
            $nombre = 'login';
        }
        if ($request->isMethodSafe()) {
            if ($request->query('formato') === 'csv') {
                return 'descargar.csv';
            }

            return $request->isMethod('GET') && in_array($nombre, self::CONSULTAS, true) ? $nombre : null;
        }
        // «Recalcular» la propuesta solo vuelve a hacer la cuenta en la pantalla.
        if (in_array($nombre, self::SIN_REGISTRO, true) || ($nombre === 'turnos-extra.confirmarPropuesta' && $request->input('hacer') === 'recalcular')) {
            return null;
        }
        $clave = match (true) {
            $nombre === 'turnos-extra.accion' => 'turnos-extra.'.$ruta->parameter('accion'),
            $nombre === 'pendientes.resolver' => $ruta->parameter('tipo').'.'.$ruta->parameter('accion'),
            $nombre === 'material.accion' => $ruta->parameter('tipo').'.'.$ruta->parameter('accion'),
            str_starts_with($nombre, 'material.') => $ruta->parameter('tipo').substr($nombre, 8),
            default => $nombre,
        };
        $clave = mb_strtolower($clave);

        // Una acción inventada en la dirección se guarda con el nombre de la ruta, no con lo que han escrito.
        return isset(self::ETIQUETAS[$clave]) ? $clave : mb_strtolower($nombre !== '' ? $nombre : $ruta->uri());
    }
}
