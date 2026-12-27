<?php

namespace App\Http\Controllers;

use App\Support\AppState;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Guías de uso para los agentes: páginas paso a paso con capturas en public/images/guias.
 * Cada guía va ligada a los botones de Inicio que explica: solo sale (y solo se abre) si un agente ve alguno de ellos
 * en Inicio, es decir, si está activado en Configuraciones (la misma regla que los botones, también para el admin).
 * Las guías sin botón (como «Pasos básicos») salen siempre.
 */
class GuiaController extends Controller
{
    /**
     * Apartados del índice, en orden (los mismos grupos que los botones de Inicio).
     *
     * @var array<string, string>
     */
    public const GRUPOS = [
        'primeros' => 'Primeros pasos',
        'cuadrante' => 'Cuadrante',
        'permisos' => 'Permisos y cambios',
        'refuerzos' => 'Refuerzos y horas',
        'documentacion' => 'Documentación e informes',
        'material' => 'Material y buzón',
        'cuenta' => 'Mi cuenta',
        'ayuda' => 'Ayuda',
    ];

    /**
     * Guías en el orden en que se enseñan (la clave es la vista guias.{clave}). «modulos» son los botones de Inicio
     * (claves de AppState::MODULOS) de los que depende: basta con que uno esté activado. Sin módulos, sale siempre.
     *
     * @var array<string, array{titulo: string, descripcion: string, grupo: string, modulos: list<string>}>
     */
    public const GUIAS = [
        'pasos-basicos' => ['titulo' => 'Pasos básicos', 'grupo' => 'primeros', 'modulos' => [],
            'descripcion' => 'Entrar en la app, poner el email y la antigüedad, volver atrás, tenerla como icono en el móvil y activar los avisos en el teléfono.'],
        'cuadrante' => ['titulo' => 'Cómo consultar el cuadrante', 'grupo' => 'cuadrante', 'modulos' => ['miCuadrante', 'cuadrante'],
            'descripcion' => 'Ver tus turnos de cada mes, quién trabaja cada día, qué significa cada letra y descargarlo en PDF.'],
        'cambio-de-turno' => ['titulo' => 'Cómo pedir un cambio de turno', 'grupo' => 'cuadrante', 'modulos' => ['cambios'],
            'descripcion' => 'Pedir el cambio a un compañero, cómo lo acepta, quién lo aprueba y en qué estado está.'],
        'ap' => ['titulo' => 'Cómo pedir un AP', 'grupo' => 'permisos', 'modulos' => ['ap'],
            'descripcion' => 'Pedir un día de asuntos propios y seguir su aprobación.'],
        'vacaciones' => ['titulo' => 'Cómo pedir vacaciones', 'grupo' => 'permisos', 'modulos' => ['vacaciones'],
            'descripcion' => 'Ver los días que te quedan, pedir un día suelto o varios tramos de una vez y seguir su aprobación.'],
        'bajas' => ['titulo' => 'Cómo comunicar una baja', 'grupo' => 'permisos', 'modulos' => ['bajas'],
            'descripcion' => 'Registrar los días de baja, corregirlos mientras está pendiente y cuándo sale en el cuadrante.'],
        'compensacion' => ['titulo' => 'Cómo pedir un día de compensación', 'grupo' => 'permisos', 'modulos' => ['compensacion'],
            'descripcion' => 'Ver tu saldo de días de compensación y gastar uno en uno de tus turnos.'],
        'permisos' => ['titulo' => 'Cómo pedir un permiso', 'grupo' => 'permisos', 'modulos' => ['permisos'],
            'descripcion' => 'Pedir un permiso (familiar, mudanza, exámenes…) con su tipo y el documento que lo justifica.'],
        'turnos-extra' => ['titulo' => 'Cómo apuntarse a un turno extra', 'grupo' => 'refuerzos', 'modulos' => ['turnosExtra'],
            'descripcion' => 'Apuntarse a un turno suelto, ordenar por preferencia los de un mes (por ejemplo, enero), cómo se reparten y por qué conviene apuntarse a varios.'],
        'prioridad' => ['titulo' => 'La prioridad de horas extra', 'grupo' => 'refuerzos', 'modulos' => ['prioridadExtra'],
            'descripcion' => 'En qué posición estás para los turnos extra, cómo se calcula el orden y cuándo vuelve a cero.'],
        'prolongacion' => ['titulo' => 'Cómo comunicar una prolongación', 'grupo' => 'refuerzos', 'modulos' => ['prolongacion'],
            'descripcion' => 'Comunicar el tiempo que te has quedado al acabar el turno, dentro del plazo, y su aprobación.'],
        'turnos-especificos' => ['titulo' => 'Cómo reportar horas de especialidad', 'grupo' => 'refuerzos', 'modulos' => ['turnosEspecificos'],
            'descripcion' => 'Turnos y horas especiales (VioGén, etc.): reportar las horas hechas y su aprobación.'],
        'hojas-servicio' => ['titulo' => 'Cómo rellenar la hoja de servicio', 'grupo' => 'documentacion', 'modulos' => ['hojasServicio'],
            'descripcion' => 'Crear o abrir la hoja del turno, anotar servicios y órdenes ejecutadas, firmarla e imprimirla.'],
        'ordenes-servicio' => ['titulo' => 'Cómo consultar las órdenes de servicio', 'grupo' => 'documentacion', 'modulos' => ['ordenesServicio'],
            'descripcion' => 'Buscar una orden de servicio y abrir su PDF.'],
        'normativa' => ['titulo' => 'Cómo buscar en las ordenanzas', 'grupo' => 'documentacion', 'modulos' => ['normativa'],
            'descripcion' => 'Saber al momento si algo está recogido en una ordenanza municipal y en qué artículo.'],
        'informe-semanal' => ['titulo' => 'Cómo hacer el informe de fin de semana', 'grupo' => 'documentacion', 'modulos' => ['informeFinDeSemana'],
            'descripcion' => 'Crear el comunicado de intervenciones de viernes a domingo, rellenarlo desde las hojas de servicio y notificarlo.'],
        'material' => ['titulo' => 'Cómo pedir vestuario o armamento', 'grupo' => 'material', 'modulos' => ['vestuario', 'armamento'],
            'descripcion' => 'Hacer la petición de material con talla y cantidad, firmarla y seguir su estado.'],
        'sugerencias' => ['titulo' => 'Cómo usar el buzón de sugerencias', 'grupo' => 'material', 'modulos' => ['sugerencias'],
            'descripcion' => 'Enviar una sugerencia de servicio con tu nombre o anónima, ver si la han leído y editarla o retirarla.'],
        'notificaciones' => ['titulo' => 'Las notificaciones', 'grupo' => 'cuenta', 'modulos' => ['notificaciones'],
            'descripcion' => 'Los avisos de la campana, los mensajes generales y qué avisos quieres recibir en la app y en el móvil.'],
        'avisos-aemet' => ['titulo' => 'Avisos de AEMET en Inicio', 'grupo' => 'ayuda', 'modulos' => ['otros'],
            'descripcion' => 'Qué hacer cuando sale un aviso de mal tiempo para sa Pobla: ver los detalles y marcarlo como leído.'],
        'otros' => ['titulo' => 'Farmacias de guardia y otras consultas', 'grupo' => 'ayuda', 'modulos' => ['otros'],
            'descripcion' => 'Saber qué farmacia está de guardia hoy u otro día y llamarla, y abrir RIACIB, el Catastro y los avisos de AEMET.'],
    ];

    public function index(): View
    {
        $guias = self::visibles();
        $grupos = collect(self::GRUPOS)->map(fn (string $nombre, string $clave) => [
            'nombre' => $nombre,
            'guias' => array_filter($guias, fn (array $g) => $g['grupo'] === $clave),
        ])->filter(fn (array $g) => $g['guias'] !== [])->all();

        return view('guias.index', ['grupos' => $grupos, 'total' => count($guias)]);
    }

    public function show(string $guia): View
    {
        $visibles = self::visibles();
        abort_unless(isset($visibles[$guia]), 404);
        $claves = array_keys($visibles);
        $pos = array_search($guia, $claves, true);
        $anterior = $claves[$pos - 1] ?? null;
        $siguiente = $claves[$pos + 1] ?? null;

        return view('guias.'.$guia, [
            'guia' => $visibles[$guia],
            'anterior' => $anterior ? ['clave' => $anterior] + $visibles[$anterior] : null,
            'siguiente' => $siguiente ? ['clave' => $siguiente] + $visibles[$siguiente] : null,
        ]);
    }

    /**
     * Guía de «Gestión» de turnos extra: solo para el administrador y los responsables del cuadrante. No está en GUIAS (ni en
     * el índice, que ven todos los agentes): se abre desde la portada de Gestión, antes de los tres pasos.
     */
    public function gestionTurnosExtra(Request $request): View
    {
        abort_unless($request->user()->gestionaCuadrante(), 403);

        return view('guias.gestion-turnos-extra', [
            'guia' => ['titulo' => 'Gestión de turnos extra'], 'anterior' => null, 'siguiente' => null,
            'volver' => ['url' => route('turnos-extra.index').'#te-inicio', 'texto' => '← Gestión de turnos extra', 'pie' => '← Volver a la gestión'],
        ]);
    }

    /**
     * Guías que se pueden ver ahora: las que no dependen de ningún botón y las que tienen alguno activado.
     *
     * @return array<string, array{titulo: string, descripcion: string, grupo: string, modulos: list<string>}>
     */
    public static function visibles(): array
    {
        $state = app(AppState::class);

        return array_filter(self::GUIAS, fn (array $g) => $g['modulos'] === []
            || collect($g['modulos'])->contains(fn (string $m) => $state->botonVisibleEnInicio($m)));
    }

    /** Si la guía existe y su botón está activado (para enlazarla desde otra guía). */
    public static function visible(string $guia): bool
    {
        return isset(self::visibles()[$guia]);
    }
}
