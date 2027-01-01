<?php

namespace App\Http\Controllers;

use App\Support\AccionesAuditoria;
use App\Support\Csv;
use App\Support\Fechas;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditoriaController extends Controller
{
    /** Etiquetas como labelAuditAction del original (+ las acciones nuevas). */
    public const ACCIONES = [
        'create' => 'Crear', 'approve' => 'Aprobar', 'reject' => 'Rechazar', 'cancel' => 'Cancelar', 'accept' => 'Aceptar', 'assign' => 'Asignar',
        'edit' => 'Editar', 'update' => 'Actualizar', 'insert' => 'Alta', 'delete' => 'Borrado', 'enroll' => 'Apuntarse', 'decline' => 'No apuntarse', 'apply' => 'Aplicar',
        'ajuste_manual' => 'Ajuste manual', 'ajuste_dia' => 'Ajuste manual · Día', 'ajuste_noche' => 'Ajuste manual · Tarde', 'ajuste_doble' => 'Ajuste manual · Día y tarde',
        'ajuste_libre' => 'Ajuste manual · Libre', 'ajuste_vacaciones' => 'Ajuste manual · Vacaciones', 'ajuste_ap' => 'Ajuste manual · AP', 'ajuste_baja' => 'Ajuste manual · Baja',
        'ajuste_restaurar' => 'Ajuste manual · Restaurar ciclo', 'eliminar_cuadrante_todo' => 'Eliminar cuadrante · Todo el plantel', 'eliminar_cuadrante_grupo' => 'Eliminar cuadrante · Grupo',
        'eliminar_cuadrante_agente' => 'Eliminar cuadrante · Agente', 'eliminar_cuadrante' => 'Eliminar cuadrante', 'impersonar' => 'Impersonar', 'dejar_impersonar' => 'Dejar de impersonar',
        'accion' => 'Acción', 'configuraciones' => 'Configuraciones', 'eliminar_hoja_servicio' => 'Eliminar hoja de servicio', 'eliminar_punto_mapa' => 'Eliminar apunte del mapa',
        'error_app' => 'Error de la aplicación', 'generar_cuadrante' => 'Generar cuadrante', 'reparto_completo' => 'Reparto completo de turnos extra',
        'vaciar_logs' => 'Vaciar el registro de errores',
        'turno_extra_fuera_orden' => 'Turno extra asignado fuera de orden',
        'baja_cubierta' => 'Baja cubierta por urgencia', 'turno_extra_igualmente' => 'Turno extra asignado sin cumplir la jornada',
        'ajuste_horas_extra' => 'Horas extra desde el cuadrante', 'ajuste_quitar_horas' => 'Horas extra quitadas desde el cuadrante',
        'ajuste_compensacion' => 'Ajuste manual · Compensación', 'ajuste_permiso' => 'Ajuste manual · Permiso',
        'generar_cuadrante_todo' => 'Generar cuadrante · Todo el plantel', 'generar_cuadrante_grupo' => 'Generar cuadrante · Grupo',
        'restablecer_pruebas' => 'Empezar de cero', 'borrar_notificaciones' => 'Borrar notificaciones enviadas', 'extra_apuntar_otro' => 'Apuntar a otro a un turno extra',
        'extra_plazo_cerrar' => 'Cerrar un plazo de turnos extra', 'extra_plazo_cambiar' => 'Cambiar un plazo de turnos extra',
        'cambiar_anio_ap' => 'Cambiar el año de un AP', 'cambiar_anio_vacaciones' => 'Cambiar el año de unas vacaciones', 'ap_pendientes' => 'AP pendientes del año anterior',
        'cambiar_antiguedad' => 'Cambiar la antigüedad', 'hoja_extra_corregir' => 'Corregir una hoja de horas extra procesada',
        'compensacion_dias' => 'Añadir o quitar días de compensación', 'compensacion_anular' => 'Anular días de compensación',
    ];

    /** Cómo acabó: las filas de antes no lo guardaban. */
    public const RESULTADOS = ['hecho' => 'Hecho', 'rechazado' => 'Rechazado', 'error' => 'Error de la aplicación'];

    public static function etiqueta(?string $a): string
    {
        return self::ACCIONES[strtolower((string) $a)] ?? AccionesAuditoria::ETIQUETAS[strtolower((string) $a)] ?? ($a ?: 'Evento');
    }

    /**
     * Fecha del día ajustado («AAAA-MM-DD») de una fila de ajuste manual, para enlazar al ajuste de ese día.
     */
    public static function fechaAjuste(object $r): ?string
    {
        if (! str_starts_with((string) $r->accion, 'ajuste') || ! $r->objetivo_id) {
            return null;
        }

        return preg_match('/(\d{4}-\d{2}-\d{2})/', (string) $r->resumen, $m) ? $m[1] : null;
    }

    public function index(Request $request)
    {
        $q = ['texto' => trim((string) $request->query('texto', '')), 'accion' => (string) $request->query('accion', ''), 'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''), 'agente' => ctype_digit((string) $request->query('agente', '')) ? (string) $request->query('agente') : '',
            'resultado' => isset(self::RESULTADOS[(string) $request->query('resultado', '')]) ? (string) $request->query('resultado') : ''];
        $consulta = $this->consulta($q);

        if ($request->query('formato') === 'csv') {
            return Csv::descargar('auditoria-'.date('Y-m-d'), ['Cuándo', 'Acción', 'Quién', 'Agente', 'Resumen', 'Detalle', 'Resultado', 'Lo hizo el administrador', 'Dispositivo', 'Conexión (IP)', 'Canal'],
                (function () use ($consulta) {
                    $admins = DB::table('policias')->whereIn('id', DB::table('app_auditoria')->whereNotNull('impersonador_id')->distinct()->pluck('impersonador_id'))->pluck('nombre', 'id');
                    foreach ($consulta->limit(20000)->cursor() as $r) {
                        yield [(new DateTimeImmutable($r->creado_en))->setTimezone(Fechas::tz())->format('d/m/Y H:i:s'), self::etiqueta($r->accion),
                            $r->actor_label ?: ($r->actor_id ? '#'.$r->actor_id : ''), $r->canal === 'trigger' ? '' : ($r->objetivo_label ?: ($r->objetivo_id ? '#'.$r->objetivo_id : '')),
                            $r->resumen, $r->detalle, self::RESULTADOS[$r->resultado] ?? '', $r->impersonador_id ? ($admins[$r->impersonador_id] ?? '#'.$r->impersonador_id) : '', $r->dispositivo, $r->ip, $r->canal];
                    }
                })());
        }

        $lista = $consulta->paginate(30)->withQueryString();

        // Filas del trigger: objetivo_id es el id de la fila cambiada (no un agente). El agente en cuyo
        // nombre se actuaba va en detalle.impersonando. Se ponen nombres en vez de números.
        $ids = [];
        foreach ($lista as $r) {
            $r->es_trigger = $r->canal === 'trigger';
            $r->impersonando = null;
            if ($r->es_trigger && preg_match('/"impersonando":\s*(\d+)/', (string) $r->detalle, $m)) {
                $r->impersonando = (int) $m[1];
                $ids[] = $r->impersonando;
            }
            if ($r->impersonador_id) {
                $ids[] = (int) $r->impersonador_id;
            }
            if (! $r->actor_label && $r->actor_id) {
                $ids[] = (int) $r->actor_id;
            }
        }
        $nombres = $ids ? DB::table('policias')->whereIn('id', array_unique($ids))->get(['id', 'numero_interno', 'username', 'nombre'])
            ->mapWithKeys(fn ($p) => [(int) $p->id => trim(($p->numero_interno ?: $p->username).' · '.$p->nombre, ' ·')])->all() : [];
        $agentes = DB::table('policias')->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->orderByRaw('CAST(numero_interno AS UNSIGNED)')->get(['id', 'numero_interno', 'username', 'nombre']);

        return view('auditoria.index', ['lista' => $lista, 'q' => $q, 'nombres' => $nombres, 'agentes' => $agentes,
            'acciones' => DB::table('app_auditoria')->distinct()->pluck('accion')->mapWithKeys(fn ($a) => [$a => self::etiqueta($a)])->sort(SORT_LOCALE_STRING)->all()]);
    }

    /** @param  array{texto: string, accion: string, desde: string, hasta: string, agente: string, resultado: string}  $q */
    private function consulta(array $q): Builder
    {
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        // Lo guardado está en UTC: el día empieza a las 00:00 de aquí.
        $desde = fn (string $dia, int $mas = 0) => (new DateTimeImmutable($dia, Fechas::tz()))->modify("+{$mas} day")->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');

        return DB::table('app_auditoria')
            ->when($q['accion'] !== '', fn ($w) => $w->where('accion', $q['accion']))
            ->when($q['resultado'] !== '', fn ($w) => $w->where('resultado', $q['resultado']))
            ->when($q['agente'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('actor_id', (int) $q['agente'])->orWhere('impersonador_id', (int) $q['agente'])
                ->orWhere(fn ($w) => $w->where('objetivo_id', (int) $q['agente'])->where(fn ($w) => $w->whereNull('canal')->orWhere('canal', '<>', 'trigger')))))
            ->when($f($q['desde']), fn ($w) => $w->where('creado_en', '>=', $desde($q['desde'])))
            ->when($f($q['hasta']), fn ($w) => $w->where('creado_en', '<', $desde($q['hasta'], 1)))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('resumen', 'like', '%'.$q['texto'].'%')->orWhere('detalle', 'like', '%'.$q['texto'].'%')
                ->orWhere('actor_label', 'like', '%'.$q['texto'].'%')->orWhere('objetivo_label', 'like', '%'.$q['texto'].'%')))
            ->orderByDesc('creado_en')->orderByDesc('id');
    }
}
