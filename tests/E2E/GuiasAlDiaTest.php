<?php

namespace Tests\E2E;

use App\Http\Controllers\GuiaController;
use App\Models\Policia;
use App\Services\PushMovilService;
use App\Services\TurnoExtraService;
use App\Support\Avisos;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Conexión entre las guías y la app: cada guía lista aquí las pantallas que explica y los textos de botones y campos
 * que cita (tal como salen en la app). Si alguien cambia o quita uno de esos textos, esta prueba falla y recuerda que
 * hay que actualizar la guía (y, si cambia lo que se ve, sus capturas: tests/E2E/CapturasGuiasTest.php).
 * Una guía nueva tiene que añadir aquí sus pantallas.
 */
class GuiasAlDiaTest extends E2ETestCase
{
    private const AGENTE = 4;

    /**
     * Guía => [pantalla => textos que la guía cita y deben seguir saliendo]. Se abren como un agente sin cargos.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const PANTALLAS = [
        'pasos-basicos' => [
            '/perfil' => ['Email', 'Guardar email', 'Fecha de antigüedad', 'Guardar antigüedad', 'una vez guardada solo la puede cambiar el administrador o un responsable del cuadrante', 'Cambiar contraseña',
                'Avisos en el móvil', 'Activar en este móvil', 'Probar en 1 minuto'],
        ],
        'cuadrante' => [
            '/inicio' => ['Mi cuadrante', 'Ver cuadrante completo', 'Cambios de turno'],
            '/cuadrante?mine=1' => ['Mi cuadrante', 'Plantilla', 'Más ▾', 'Descargar PDF', 'Ver leyenda', 'D* Día extra', 'T* Tarde extra', 'D+E Dos turnos', '✎ Notas', 'Pasa el ratón o toca un color para ver qué significa.', 'Puedes elegir tus propios colores', 'Pedir cambio de turno', 'Pedir AP', 'Pedir permiso', 'Quién trabaja ese día', 'Mis notas de este día', '+ Nota', 'Recordármelo', 'Días antes', 'A las', 'Añadir nota', 'Guardar nota', 'Editar', 'Borrar', 'Compartir', 'Generar link'],
            '/cuadrante' => ['Cuadrante mensual', 'Descargar PDF', 'Pasa el ratón o toca un color para ver qué significa.', 'Puedes elegir tus propios colores', 'Toca un día para ver solo esa columna', 'Toca la casilla de un agente', 'Cambiado a mano', 'Día 06–18', 'Tarde 18–06', 'Libre de ciclo', 'Vacaciones', 'Asuntos propios', 'Compensación', 'Baja', 'Permiso'],
        ],
        'cambio-de-turno' => [
            '/inicio' => ['Cambios de turno'],
            '/cambios' => ['Cambios de turno', 'Nuevo cambio', 'Mis cambios'],
            '/cambios/nueva' => ['Tu día', 'Tus próximos días con turno', 'Tu turno ese día', 'Ver combinaciones', 'Solo con el agente nº', 'O rellénalo a mano', 'Revisa y envía', 'Dejas de hacer', 'Haces a cambio', 'Motivo (opcional)', 'Enviar propuesta'],
        ],
        'ap' => [
            '/inicio' => ['Permisos y cambios', 'AP'],
            '/cuadrante?mine=1' => ['Mi cuadrante', 'Pedir AP'],
            '/ap' => ['Pedir AP', 'Días por año'],
            '/ap/nueva' => ['Días de AP por año', 'Tus próximos días con turno', 'Turno', 'Año de los AP', 'Motivo (opcional)', 'Enviar'],
        ],
        'vacaciones' => [
            '/inicio' => ['Permisos y cambios', 'Vacaciones'],
            '/vacaciones' => ['Cuota anual', 'Días por año', 'Pedir vacaciones'],
            '/vacaciones/nueva' => ['Días de vacaciones por año', 'Solicitar vacaciones', 'Desde', 'Hasta (vacío: un solo día)', 'Año de las vacaciones', '+ Añadir otro día o tramo', 'Enviar'],
        ],
        'bajas' => [
            '/inicio' => ['Permisos y cambios', 'Bajas'],
            '/bajas' => ['Nueva baja'],
            '/bajas/nueva' => ['Fecha de inicio', 'Fecha de fin', 'Motivo', 'Enviar'],
        ],
        'permisos' => [
            '/inicio' => ['Permisos y cambios', 'Permisos'],
            '/permisos' => ['Pedir permiso', 'Tipo'],
            '/permisos/nueva' => ['Tipo de permiso', 'Fecha de inicio', 'Fecha de fin', 'Documento que justifica el permiso', 'Si no tienes documento, explica por qué', 'Enviar'],
        ],
        'compensacion' => [
            '/inicio' => ['Permisos y cambios', 'Días de compensación'],
            '/compensacion' => ['Saldo', 'No caducan', 'Pedir compensación', 'Ver de qué son mis días'],
            '/compensacion/dias' => ['Acumulado por concepto', 'Días concedidos', 'Días pedidos o disfrutados'],
            '/compensacion/nueva' => ['Tus próximos días con turno', 'Turno', 'Motivo (opcional)', 'Enviar'],
        ],
        'turnos-extra' => [
            '/inicio' => ['Turnos extra', 'por rellenar y enviar', 'Rellenar hoja', 'Te falta terminar tus turnos extra', 'Terminar ahora'],
            '/turnos-extra' => ['Turnos extra', 'Mi histórico de turnos extra', 'Apuntados (1): tú', 'De momento eres el único apuntado', 'Turnos a los que te puedes apuntar hasta el', 'Ver mi lista de este plazo', 'Tu orden de preferencia', 'Sin ordenar', 'turnos sin ordenar', 'Ordenar mis turnos', '▲ Subir', '▼ Bajar', 'Sí, guardar este orden', 'Quitarme', '¿Con cuántos te conformas?', 'te lo volveremos a preguntar', 'Todos los que me toquen', 'Te falta contestar', 'Hasta que no contestes no puedes guardar el orden', 'Se guarda solo', 'Ver detalles', 'Turnos que no puedes hacer', 'Por qué no puedes hacerlo', 'Solo te puede tocar uno de los dos', 'Ya no te puede tocar'],
            '/turnos-extra/local-{ultimo}' => ['Ver mi semana en el cuadrante'],
            '/hojas-horas-extra' => ['Mis hojas de horas extra', 'desde que empieza el turno', 'Editar', 'Cancelar envío'],
        ],
        'prioridad' => [
            '/inicio' => ['Refuerzos y horas', 'Cómputo actual horas extra'],
            '/prioridad' => ['Tu posición', 'Prolongación que cuenta como extra', 'Año natural', 'Buscar'],
            '/turnos-extra' => ['Mi histórico de turnos extra'],
        ],
        'prolongacion' => [
            '/inicio' => ['Refuerzos y horas', 'Prolongación'],
            '/prolongacion' => ['Comunicar prolongación', 'Mis hojas de horas extra', 'Rellenar hoja'],
            '/prolongacion/{prolongacion}' => ['Rellenar hoja de horas extra'],
            '/hojas-horas-extra/prolongacion/{prolongacion}' => ['Hoja de horas extra', 'Prolongación de jornada', 'Enviar'],
            '/prolongacion/nueva' => ['Comunicar prolongación', 'Fecha del turno prolongado', 'Turno', 'Hora de inicio', 'Hora de fin', 'Motivo', 'Guardar'],
            '/reportes' => ['Horas extra'],
            '/reportes/turnos-extra' => ['Qué incluir', 'Turnos extra', 'Servicios especiales', 'Prolongaciones'],
        ],
        'turnos-especificos' => [
            '/inicio' => ['Refuerzos y horas', 'Horas de servicios especiales', 'Rellenar hoja'],
            '/turnos-especificos' => ['Comunicar horas', 'Mis hojas de horas extra', 'Rellenar hoja'],
            '/turnos-especificos/{especifico}' => ['Rellenar hoja de horas extra'],
            '/hojas-horas-extra/especifico/{especifico}' => ['Hoja de horas extra', 'Enviar'],
            '/turnos-especificos/nuevo' => ['Especialidad', 'Fecha', 'Hora de inicio', 'Hora de fin', 'Detalle (opcional)', 'Guardar'],
            '/reportes' => ['Horas extra'],
            '/reportes/turnos-extra' => ['Qué incluir', 'Turnos extra', 'Servicios especiales', 'Prolongaciones'],
        ],
        'hojas-servicio' => [
            '/inicio' => ['Documentación e informes', 'Hojas de servicio'],
            '/hojas-servicio' => ['Nueva hoja', 'Fecha', 'Turno', 'Crear / abrir hoja'],
        ],
        'ordenes-servicio' => [
            '/inicio' => ['Documentación e informes', 'Órdenes de servicio'],
            '/ordenes-servicio' => ['Desde', 'Hasta', 'Buscar'],
        ],
        'avisos-aemet' => [
            '/inicio' => ['Ver mis notificaciones', 'Aviso AEMET', 'Marcar como leída'],
            '/notificaciones' => ['Avisos de AEMET'],
        ],
        'otros' => [
            '/inicio' => ['Ayuda', 'Otros'],
            '/otros' => ['Farmacias de guardia', 'RIACIB', 'Catastro', 'Avisos de AEMET'],
            '/farmacias-guardia' => ['Farmacias de guardia', 'Día', 'Municipio', 'Ver', 'Día anterior', 'Día siguiente'],
            '/farmacias' => ['Farmacias de guardia', 'Día', 'Municipio'],
        ],
        'normativa' => [
            '/inicio' => ['Documentación e informes', 'Normativa'],
            '/normativa' => ['Ordenanza General de Circulación', 'Bon Govern', 'VMP (patinetes)', 'publicidad dinámica'],
            '/normativa/bon-govern' => ['Sí, está en la ordenanza', 'No sale en la ordenanza', 'Modificat', 'Modificados', 'Derogados'],
        ],
        'informe-semanal' => [
            '/inicio' => ['Documentación e informes', 'Informe de fin de semana'],
            '/informes-fin-de-semana' => ['Nuevo informe'],
            '/informes-fin-de-semana/nuevo' => ['Fin de semana', 'Idioma', 'Agente que redacta', 'Nombre (opcional)', 'Crear informe', 'los agentes de servicio el domingo por la tarde'],
        ],
        'material' => [
            '/inicio' => ['Material y buzón', 'Vestuario', 'Armamento'],
            '/vestuario' => ['Mis peticiones', 'Nueva petición'],
            '/vestuario/nueva' => ['Artículos', 'Altre uniformitat', 'Observaciones', 'Firma del agente', 'Firmar', 'Enviar petición'],
            '/armamento/nueva' => ['Otro', 'Firmar', 'Enviar petición'],
        ],
        'sugerencias' => [
            '/inicio' => ['Material y buzón', 'Buzón de sugerencias'],
            '/sugerencias?vista=enviadas' => ['Enviadas', 'Nueva sugerencia'],
            '/sugerencias?vista=nueva' => ['Le llega', 'Anónimo', 'Con mi nombre', 'Enviar'],
        ],
        'notificaciones' => [
            '/inicio' => ['Mi cuenta', 'Mis notificaciones'],
            '/notificaciones' => ['Mis notificaciones', 'Ajustes de las notificaciones', 'Avisos recibidos', 'Borrar leídas', 'Sin leer', 'Qué avisos quiero recibir', 'Recibir avisos en la aplicación', 'App', 'Guardar preferencias',
                'Avisos en el móvil', 'Activar en este móvil', 'Móvil', 'Desmarcar todos los del móvil', 'Probar en 1 minuto', 'Dispositivos activados', 'Quitar'],
            '/perfil' => ['Avisos en el móvil', 'Activar en este móvil'],
        ],
    ];

    /**
     * Lo que las guías explican para el administrador y los responsables del cuadrante. Se abren como administrador.
     *
     * @var array<string, array<string, list<string>>>
     */
    public const PANTALLAS_GESTOR = [
        'informe-semanal' => [
            '/informes-fin-de-semana' => ['Recordatorio del informe de fin de semana', 'Día de la semana', 'Hora', 'Guardar recordatorio'],
        ],
        'cambio-de-turno' => [
            '/cambios' => ['Nuevo cambio', 'Cambio manual entre dos agentes'],
            '/cambios/manual' => ['Primer agente', 'Segundo agente', 'Revisar el cambio'],
        ],
        'prolongacion' => [
            '/prolongacion?ver=otros' => ['Asignar', 'Agente', 'Todos'],
            '/prolongacion/asignar' => ['Agente', 'Cuenta para horas extra'],
            '/reportes/turnos-extra' => ['Qué incluir', 'Prolongaciones marcadas como horas extra'],
            '/reportes/permisos-ausencias-cambios' => ['Permisos, ausencias y cambios', 'Prolongación que no cuenta para horas extra'],
        ],
        'bajas' => [
            '/bajas/nueva' => ['Agente', '¿Se va a cubrir por urgencia?', 'Sí, la cubre otro agente', 'Asignar igualmente'],
        ],
        'ap' => [
            '/cuadrantes/ajuste?policia=4' => ['Año de los AP'],
            '/policias' => ['Gestión de policías', 'AP', 'Vac.'],
        ],
        'vacaciones' => [
            '/cuadrantes/ajuste?policia=4' => ['Año de las vacaciones'],
        ],
        'permisos' => [
            '/permisos' => ['Pedir permiso', 'Tipos de permiso', 'Tipo'],
            '/permisos/tipos' => ['Tipos de permiso', 'Añadir tipo', 'Guardar nombre', 'Eliminar'],
            '/reportes/permisos-ausencias-cambios' => ['Permisos, ausencias y cambios', 'Permiso', 'Tipos de permiso', 'Ninguno'],
            '/permisos/nueva' => ['Agente'],
            '/cuadrante' => ['Poner una ausencia'],
            '/cuadrantes/ajuste?policia=4&accion=ausencia' => ['Poner una ausencia', 'Permiso', 'Tipo de permiso'],
        ],
        'turnos-extra' => [
            '/turnos-extra' => ['Gestión', 'Publicar turnos', 'Seleccionar todos los de', 'Continuar', '3 días', '1 semana', '10 días', 'O escribe los días', 'antes del turno', 'desde hoy', 'Apuntarse hasta', 'Turnos abiertos', 'Cambiar plazo', 'Cerrar este plazo', 'Historial de plazos', 'Se cierra el ', 'Avisar de los turnos sin asignar desde estos días antes',
                'Quién puede hacerlo', 'Ver y editar', 'Consultar turnos', 'Inscripción', 'En plazo', 'Plazo cerrado', 'Crear un turno a mano', 'Crear turno', 'Cuando lo necesites', 'Cuadrar con las ausencias', 'policías faltan en turnos bajo mínimo', 'Ver por agente', 'Desglose'],
            '/turnos-extra?agente=6' => ['generados por sus ausencias', 'ausencias suyas por publicar', 'Todos los turnos convocados'],
        ],
        'compensacion' => [
            '/compensacion' => ['Gestionar días', 'Compensación de cada agente', 'Ver el desglose de su compensación'],
            '/configuraciones' => ['Permisos y ausencias', 'Días de compensación', 'Horas que son un día libre'],
            '/compensacion/dias' => ['Pendientes de horas extra', 'Añadir o quitar días u horas', 'un día libre', 'Días de cada agente', 'Ver su compensación', 'Por', 'Tipos de compensación'],
            '/compensacion/tipos' => ['Tipos de compensación', 'Añadir tipo', 'Guardar nombre'],
            '/reportes' => ['Compensación por tipo'],
            '/reportes/compensacion' => ['Agente', 'Desde', 'Hasta', 'Descargar CSV'],
        ],
        'turnos-especificos' => [
            '/turnos-especificos?ver=otros' => ['Asignar', 'Agente', 'Todos'],
            '/turnos-especificos/asignar' => ['Agente', 'Se registra en nombre del agente'],
        ],
    ];

    public function test_los_botones_de_gestor_que_citan_las_guias_siguen_en_la_app(): void
    {
        // Con un turno abierto, para que salgan los botones de «Turnos abiertos».
        $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => date('Y-m-d', strtotime('+45 days')), 'turno' => 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => date('Y-m-d', strtotime('+10 days')).'T12:00']);
        $turno = $this->ultimo('app_vacantes')->id;
        // Y con un turno bajo mínimo, para que salga «Desglose».
        [$fecha] = $this->diaTrabajo(3, $this->dia(30));
        $this->ok(1, '/cuadrantes/ajuste', ['policia_id' => 3, 'fecha' => $fecha, 'modo' => 'vacaciones']);
        foreach (self::PANTALLAS_GESTOR as $guia => $pantallas) {
            foreach ($pantallas as $url => $textos) {
                $html = html_entity_decode(strip_tags($this->puedeVer(1, $url)->getContent()));
                foreach ($textos as $texto) {
                    $this->assertStringContainsString($texto, $html,
                        "La guía «{$guia}» cita «{$texto}» en {$url} (como administrador), pero la app ya no lo enseña. Actualiza la guía y sus capturas.");
                }
            }
        }
        // Sin dejarlo para las demás pruebas, que podrían convocar ese mismo día.
        DB::table('app_vacantes')->where('id', $turno)->delete();
    }

    public function test_lo_que_las_guias_explican_a_quien_tiene_agentes_a_cargo_sigue_en_la_app(): void
    {
        DB::table('policias')->where('id', self::AGENTE)->update(['depende_de_id' => 3]);
        [$fecha] = $this->diaTrabajo(self::AGENTE, $this->dia(20));
        $this->ok(self::AGENTE, '/bajas', ['fecha_inicio' => $fecha, 'fecha_fin' => $fecha, 'motivo' => 'Gripe fuerte']);
        $this->puedeVer(3, '/inicio')->assertSee('Solicitudes de tus agentes pendientes de aprobación')->assertSee('Marcar como leída');
        $this->puedeVer(3, '/bajas')->assertSee('Marcar como leída')->assertSee('Lo mío')->assertSee('De mis agentes');
        // Quien gestiona el cuadrante, con lo suyo y lo de todos.
        $this->guardarReglas(['cuadrante' => ['ajustadoresIds' => [5]]]);
        foreach (['cambios', 'ap', 'bajas', 'compensacion', 'vacaciones', 'permisos', 'prolongacion', 'turnos-especificos'] as $ruta) {
            $this->puedeVer(5, "/{$ruta}")->assertSee('Lo mío')->assertSee('De todos');
        }
        foreach (['ap', 'bajas', 'compensacion', 'vacaciones', 'permisos', 'prolongacion', 'turnos-especificos'] as $guia) {
            $this->puedeVer(3, "/guias/{$guia}")->assertSee('Solicitudes de tus agentes pendientes de aprobación');
        }
    }

    protected function preparar(): void
    {
        $this->ok(1, '/cuadrantes/generar', ['grupo' => 1, 'desde' => $this->dia(-10), 'hasta' => $this->dia(60), 'fase' => 0]);
        $this->ok(1, '/especialidades', ['codigo' => 'GUIA', 'nombre' => 'Especialidad de prueba']);
        $this->ok(1, '/especialidades/'.$this->ultimo('app_especialidades')->id.'/asignar', ['policia_id' => self::AGENTE]);
        DB::table('policias')->where('id', self::AGENTE)->update(['email' => 'agente@ejemplo.com']);
    }

    /** @return array<string, array{string}> */
    public static function guias(): array
    {
        return array_combine(array_keys(GuiaController::GUIAS), array_map(fn ($k) => [$k], array_keys(GuiaController::GUIAS)));
    }

    #[DataProvider('guias')]
    public function test_los_botones_que_cita_la_guia_siguen_en_la_app(string $guia): void
    {
        $this->assertArrayHasKey($guia, self::PANTALLAS, "La guía «{$guia}» no dice qué pantallas explica: añádelas a GuiasAlDiaTest::PANTALLAS");
        if ($guia === 'avisos-aemet') {
            app(Avisos::class)->campana(self::AGENTE, 'info', 'Aviso AEMET naranja por vientos.', '/avisos-aemet/1', 'avisos-aemet');
        }
        if ($guia === 'turnos-extra') {
            // Uno ya hecho, para que salga la hoja.
            DB::table('app_vacantes')->insert(['fecha' => $this->dia(-3), 'turno' => 'dia', 'policia_asignado_id' => self::AGENTE, 'creado_por_id' => 1, 'creado_en' => now()]);
            // Y otro con la hoja ya enviada.
            $enviada = DB::table('app_vacantes')->insertGetId(['fecha' => $this->dia(-4), 'turno' => 'dia', 'policia_asignado_id' => self::AGENTE, 'creado_por_id' => 1, 'creado_en' => now()]);
            $this->ok(self::AGENTE, "/hojas-horas-extra/local/{$enviada}", ['accion' => 'enviar', 'd' => ['motivoTareas' => 'Refuerzo']]);
            // Apuntado a dos turnos del mismo mes y sin ordenar, para que salga la segunda parte de la guía.
            $desde = date('Y-m-01', strtotime(date('Y-m-01').' +1 month'));
            $plazo = null;
            foreach ([1, 2] as $_) {
                $f = $this->diaLibreHolgado(self::AGENTE, $desde);
                $desde = date('Y-m-d', strtotime("{$f} +4 days"));
                $plazo ??= $f.'T12:00';
                $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => 'noche', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $plazo]);
                $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$this->ultimo('app_vacantes')->id]]);
            }
            // Otro al día siguiente del último, que no puede hacer junto con él.
            $manana = fn (string $d) => date('Y-m-d', strtotime("{$d} +1 day"));
            $crear = function (string $fecha, string $turno) use ($plazo): int {
                $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $fecha, 'turno' => $turno, 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $plazo]);

                return (int) $this->ultimo('app_vacantes')->id;
            };
            $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$crear($manana($f), 'dia')]]);
            // Y otro que ya no le puede tocar: le han asignado el del día siguiente.
            $f = $this->diaLibreHolgado(self::AGENTE, $desde);
            $this->ok(self::AGENTE, '/turnos-extra/apuntarme', ['turnos' => [$crear($f, 'noche')]]);
            app(TurnoExtraService::class)->asignar(Policia::find(1), $crear($manana($f), 'dia'), self::AGENTE, true);
            $desde = date('Y-m-d', strtotime("{$f} +3 days"));
            // Y uno que no puede hacer, porque ese día trabaja.
            [$f, $t] = $this->diaTrabajo(self::AGENTE, $desde);
            $this->ok(1, '/turnos-extra', ['modalidad' => 'turno12', 'fecha' => $f, 'turno' => $t === 'dia' ? 'noche' : 'dia', 'plazas' => 1, 'motivo' => 'Refuerzo', 'inscripcion_hasta' => $f.'T05:00']);
        }
        if (in_array($guia, ['notificaciones', 'pasos-basicos'], true)) {
            // Con un móvil activado, para que salga la prueba.
            DB::table(PushMovilService::MOVILES)->updateOrInsert(['huella' => str_repeat('a', 64)], ['policia_id' => self::AGENTE, 'endpoint' => 'https://fcm.googleapis.com/a', 'p256dh' => 'a', 'auth' => 'a', 'nombre' => 'Chrome en Android', 'creado_en' => now()]);
        }
        $especifico = 0;
        if ($guia === 'turnos-especificos') {
            // Unas horas ya aprobadas, para que salga la hoja de horas extra.
            $this->ok(1, '/turnos-especificos/asignar', ['policia_id' => self::AGENTE, 'fecha' => $this->dia(-2), 'especialidad_id' => $this->ultimo('app_especialidades')->id, ...$this->horasLibres(self::AGENTE, $this->dia(-2), 120), 'motivo' => '']);
            $especifico = $this->ultimo('app_solicitudes_turno_especifico')->id;
        }
        $prolongacion = 0;
        if ($guia === 'prolongacion') {
            // Una ya aprobada, para que salga la hoja de horas extra.
            [$f, $t] = $this->diaTrabajo(self::AGENTE, $this->dia(-8));
            $this->ok(1, '/prolongacion/asignar', ['policia_id' => self::AGENTE, 'fecha' => $f, 'turno' => $t, ...$this->trasTurno($t, 90), 'motivo' => 'Detenido al final del turno']);
            $prolongacion = $this->ultimo('app_solicitudes_prolongacion')->id;
        }
        foreach (self::PANTALLAS[$guia] as $url => $textos) {
            $url = str_replace(['{especifico}', '{prolongacion}'], [(string) $especifico, (string) $prolongacion], $url);
            if (str_contains($url, '{ultimo}')) {
                $url = str_replace('{ultimo}', (string) $this->ultimo('app_vacantes')->id, $url);
            }
            $html = html_entity_decode(strip_tags($this->puedeVer(self::AGENTE, $url)->getContent()));
            foreach ($textos as $texto) {
                $this->assertStringContainsString($texto, $html,
                    "La guía «{$guia}» cita «{$texto}» en {$url}, pero la app ya no lo enseña. Actualiza la guía (resources/views/guias/{$guia}.blade.php) y sus capturas.");
            }
        }
    }

    public function test_no_hay_pantallas_de_guias_que_ya_no_existen(): void
    {
        $this->assertSame([], array_values(array_diff(array_keys(self::PANTALLAS), array_keys(GuiaController::GUIAS))));
    }
}
