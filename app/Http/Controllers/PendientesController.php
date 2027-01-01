<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\BajaService;
use App\Services\CambioTurnoService;
use App\Services\CompensacionService;
use App\Services\MaterialService;
use App\Services\PendientesService;
use App\Services\PermisoService;
use App\Services\ProlongacionService;
use App\Services\TurnoEspecificoService;
use App\Services\VacacionesService;
use App\Support\AppState;
use App\Support\Deshacer;
use Illuminate\Http\Request;

/**
 * Bandeja de pendientes: todo lo que espera respuesta del usuario o le toca hacer en una lista, con aprobar y
 * rechazar sin abrir cada solicitud. Los permisos los comprueba cada servicio, igual que en su pantalla.
 */
class PendientesController extends Controller
{
    /** Títulos de los grupos de la bandeja, en este orden. */
    public const GRUPOS = [
        'cambios' => 'Cambios de turno', 'ap' => 'Asuntos propios', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Días de compensación',
        'bajas' => 'Bajas', 'permisos' => 'Permisos', 'prolongacion' => 'Prolongaciones', 'turnos-especificos' => 'Horas de servicios especiales',
        'vestuario' => 'Vestuario', 'armamento' => 'Armamento', 'hojasHorasExtra' => 'Hojas de horas extra', 'diasCompensacion' => 'Días por horas extra', 'sugerencias' => 'Sugerencias', 'copiaBase' => 'Copia de la base de datos',
        'hojasPorEnviar' => 'Tus hojas de horas extra', 'turnosPorOrdenar' => 'Tus turnos extra', 'cuantosTurnos' => 'Con cuántos turnos extra te conformas',
    ];

    public function index(Request $request, PendientesService $pendientes)
    {
        $porTipo = collect([...$pendientes->visibles($request->user()), ...$pendientes->porHacer($request->user())])->groupBy('tipo');
        $grupos = collect(self::GRUPOS)->filter(fn ($t, $tipo) => $porTipo->has($tipo))
            ->map(fn ($titulo, $tipo) => ['titulo' => $titulo, 'items' => $porTipo[$tipo]->all()]);

        return view('pendientes.index', ['grupos' => $grupos, 'total' => $porTipo->flatten(1)->count()]);
    }

    /** «Marcar como leída»: deja de salirle en Inicio, solo a quien la marca. La solicitud sigue en su apartado. */
    public function leida(Request $request, PendientesService $pendientes, string $tipo, int $id)
    {
        $pendientes->marcarLeidas($request->user(), null, $tipo, $id);

        return back()->with('status', 'Marcada como leída. La sigues teniendo en su apartado.');
    }

    /** «Marcar todas como leídas» de uno de los dos bloques de Inicio. */
    public function leidas(Request $request, PendientesService $pendientes, string $bloque)
    {
        $pendientes->marcarLeidas($request->user(), $bloque);

        return back()->with('status', 'Marcadas como leídas. Las sigues teniendo en su apartado.');
    }

    public function resolver(Request $request, string $tipo, int $id, string $accion)
    {
        $u = $request->user();
        // Igual que el middleware «modulo»: un módulo apagado solo lo usa el admin.
        $modulo = PendientesService::MODULO_DE_TIPO[$tipo] ?? abort(404);
        abort_unless($u->isAdmin() || ! isset(AppState::MODULOS[$modulo]) || app(AppState::class)->moduloVisible($modulo), 403);
        $motivo = trim((string) $request->input('motivo', ''));
        $ausencias = ['ap' => ApService::class, 'compensacion' => CompensacionService::class, 'bajas' => BajaService::class, 'vacaciones' => VacacionesService::class, 'permisos' => PermisoService::class];

        /** @var array<string, array{0: \Closure(): mixed, 1: string}> $acciones «tipo.acción» => [qué hace, mensaje] */
        $acciones = [
            'cambios.aceptar' => [fn () => app(CambioTurnoService::class)->aceptar($u, $id), 'Has aceptado el cambio.'],
            'cambios.aprobar' => [fn () => app(CambioTurnoService::class)->aprobar($u, $id), 'Cambio aprobado y aplicado en el cuadrante.'],
            'cambios.rechazar' => [fn () => app(CambioTurnoService::class)->rechazar($u, $id, $motivo), 'Cambio rechazado.'],
            // Desde la bandeja no se elige: una prolongación no cuenta para las horas extra (se cambia editándola).
            'prolongacion.aprobar' => [fn () => app(ProlongacionService::class)->aprobar($u, $id), 'Prolongación aprobada. No cuenta para las horas extra.'],
            'prolongacion.rechazar' => [fn () => app(ProlongacionService::class)->rechazar($u, $id, $motivo), 'Prolongación rechazada.'],
            'turnos-especificos.aprobar' => [fn () => app(TurnoEspecificoService::class)->aprobar($u, $id), 'Servicio especial aprobado.'],
            'turnos-especificos.rechazar' => [fn () => app(TurnoEspecificoService::class)->rechazar($u, $id, $motivo), 'Servicio especial rechazado.'],
        ];
        foreach ($ausencias as $clave => $servicio) {
            $acciones["{$clave}.aprobar"] = [fn () => app($servicio)->aprobar($u, $id), 'Solicitud aprobada.'];
            $acciones["{$clave}.rechazar"] = [fn () => app($servicio)->rechazar($u, $id, $motivo), 'Solicitud rechazada.'];
        }
        foreach (['vestuario', 'armamento'] as $material) {
            $acciones["{$material}.aprobar"] = [fn () => app(MaterialService::class)->resolver($material, $u, $id, true, null), 'Petición aprobada.'];
            $acciones["{$material}.rechazar"] = [fn () => app(MaterialService::class)->resolver($material, $u, $id, false, $motivo), 'Petición rechazada.'];
        }

        [$hacer, $mensaje] = $acciones["{$tipo}.{$accion}"] ?? abort(404);
        $hacer();
        $respuesta = redirect()->route('pendientes.index')->with('status', $mensaje);
        if ($accion === 'aprobar' && ($deshacer = $this->deshacer($u, $tipo, $id))) {
            $respuesta->with('deshacer', $deshacer);
        }

        return $respuesta;
    }

    /**
     * «Deshacer» tras aprobar desde la bandeja, si la solicitud quedó aprobada y este usuario puede cancelarla.
     *
     * @return array{url: string, campos: array<string, string|int>, pregunta: string, texto: string}|null
     */
    private function deshacer(Policia $u, string $tipo, int $id): ?array
    {
        $servicios = [
            'cambios' => CambioTurnoService::class, 'ap' => ApService::class, 'compensacion' => CompensacionService::class,
            'bajas' => BajaService::class, 'vacaciones' => VacacionesService::class, 'permisos' => PermisoService::class,
            'prolongacion' => ProlongacionService::class, 'turnos-especificos' => TurnoEspecificoService::class,
        ];
        if (! isset($servicios[$tipo])) {
            return null;
        }
        $servicio = app($servicios[$tipo]);
        $s = $servicio->find($id);
        if (! $s || $s->estado !== 'aprobada' || ! $servicio->puedeCancelar($s, $u)) {
            return null;
        }

        return Deshacer::datos(route("{$tipo}.cancelar", $id), ['motivo' => Deshacer::MOTIVO],
            $tipo === 'cambios' ? '¿Deshacer el cambio? El cuadrante volverá a como estaba.' : '¿Deshacer la aprobación? La solicitud quedará cancelada y se avisará al agente.'.($tipo === 'bajas' ? ' '.BajaService::AL_DESHACER : ''));
    }
}
