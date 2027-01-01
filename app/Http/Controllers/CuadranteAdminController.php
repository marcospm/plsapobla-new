<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ApService;
use App\Services\AusenciaDesdeCuadrante;
use App\Services\BajaService;
use App\Services\CuadranteAdminService;
use App\Services\PoliciaTutorService;
use App\Services\TipoPermisoService;
use App\Services\TurnoExtraService;
use App\Services\VacacionesService;
use App\Support\AnioCupo;
use App\Support\CuadranteMensual;
use App\Support\Deshacer;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;
use App\Support\UnaVez;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Cuadrantes: generar, borrar y ajustar días a mano (solo admin; middleware rol:admin). */
class CuadranteAdminController extends Controller
{
    public function __construct(private CuadranteAdminService $svc) {}

    public function index()
    {
        // De octubre en adelante lo normal es preparar el año que viene.
        $hoy = Fechas::hoy();
        $anio = (int) substr($hoy, 0, 4) + ((int) substr($hoy, 5, 2) >= 10 ? 1 : 0);

        return view('cuadrantes.admin', [
            'grupos' => $this->svc->grupos(), 'resumen' => $this->svc->resumen(), 'fases' => CuadranteAdminService::fases(),
            'desde' => "{$anio}-01-01", 'hasta' => "{$anio}-12-31", 'referencia' => CuadranteAdminService::REFERENCIA,
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->sinCuentaAdmin()->get()
                ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT)),
        ]);
    }

    public function generar(Request $request)
    {
        $d = $request->validate(['grupo' => ['nullable', 'integer'], 'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d'], 'fase' => ['nullable', 'integer', 'min:0', 'max:5']]);
        $r = $this->svc->generar($request->user(), isset($d['grupo']) ? (int) $d['grupo'] : null, $d['desde'], $d['hasta'], isset($d['fase']) ? (int) $d['fase'] : null, $request->boolean('forzar'));
        $empieza = collect($r['inicio'])->map(fn ($f, $g) => "grupo {$g}: ".CuadranteAdminService::nombreFase($f))->implode(' · ');

        return redirect()->route('cuadrantes.admin')
            ->with('status', "Cuadrante generado: {$r['agentes']} agente(s), {$r['dias']} días. El ".Fechas::corta($d['desde'])." empieza {$empieza}.");
    }

    public function eliminar(Request $request)
    {
        $d = $request->validate(['alcance' => ['required', 'in:todo,grupo,agente'], 'grupo' => ['nullable', 'integer'], 'policia_id' => ['nullable', 'integer'], 'confirmacion' => ['required', 'in:BORRAR']],
            ['confirmacion.in' => 'Escribe BORRAR para confirmar.', 'confirmacion.required' => 'Escribe BORRAR para confirmar.']);
        $r = $this->svc->eliminar($request->user(), $d['alcance'], isset($d['grupo']) ? (int) $d['grupo'] : null, isset($d['policia_id']) ? (int) $d['policia_id'] : null);

        return redirect()->route('cuadrantes.admin')->with('status', "Cuadrante eliminado ({$r['agentes']} agente(s), {$r['dias']} días). Las solicitudes no se han modificado.");
    }

    public function ajuste(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $pid = (int) $request->query('policia');
        $f = (string) $request->query('fecha', Fechas::hoy());
        $p = $pid ? Policia::find($pid) : null;

        return view('cuadrantes.ajuste', UnaVez::mientras(fn () => $this->datosAjuste($request, $p, $pid, $f)));
    }

    /**
     * Lo que enseña «Ajustar un día»: solo se lee.
     *
     * @return array<string, mixed>
     */
    private function datosAjuste(Request $request, ?Policia $p, int $pid, string $f): array
    {
        $valida = $p && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);
        $contexto = $valida ? $this->svc->contextoAjuste($pid, $f) : null;
        $estado = CuadranteMensual::estadoDia(collect($contexto['alrededor'] ?? [])->firstWhere('elegido', true)['clase'] ?? null);

        return [
            'accion' => $valida ? self::accion($request, $estado) : null, 'estado' => $estado,
            'solicitud' => $valida && $estado === 'ausente' ? app(AusenciaDesdeCuadrante::class)->solicitudDelDia($pid, $f) : null,
            'extras' => $valida ? TurnoExtraService::asignadosEl($pid, $f) : collect(),
            'computo' => $valida ? Prioridad::textoDia(Prioridad::porDia($f, $f)["{$pid}|{$f}"] ?? null, $estado) : null,
            'plazasLibres' => $this->plazasPorAbrir($request),
            'p' => $p, 'fecha' => $f, 'dias' => $valida ? $this->svc->diasDe($pid, $f) : collect(), 'aj' => $valida ? $this->svc->ajuste($pid, $f) : null,
            'contexto' => $contexto, 'deMas' => $valida ? $this->svc->horasDeMasDe($pid, $f) : collect(),
            // Día o Tarde en un día libre son horas extra, salvo que mueva un turno suyo de otro día.
            'seriaExtra' => $valida && $this->svc->seriaExtra($pid, $f), 'paraMover' => $valida ? $this->svc->turnosParaMover($pid, $f) : [],
            'historial' => $valida ? $this->svc->historialDia($pid, $f) : [],
            'cupos' => $valida ? collect(['ap', 'vacaciones', 'compensacion'])->mapWithKeys(fn ($m) => [$m => $this->svc->cupo($p, $f, $m)])->all() : [],
            // AP y vacaciones: de qué año son los días que gasta (el de la fecha o el anterior) y cuántos quedan de cada uno.
            'anios' => $valida ? ['ap' => app(ApService::class)->opcionesPara($request->user(), $p, $f), 'vacaciones' => app(VacacionesService::class)->opcionesPara($request->user(), $p, $f)] : [],
            'aniosVarios' => AnioCupo::posibles(Fechas::hoy()),
            'esTutor' => PoliciaTutorService::esTutor($p),
            'tiposPermiso' => TipoPermisoService::nombres(),
            'tutor' => $valida ? DB::table('app_policia_tutor')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->first() : null,
            'turnosDelDia' => $valida ? $this->turnosDelDia($f) : [],
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
                ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true)->orWhere('id', $pid))->sinCuentaAdmin()->get()
                ->sortBy(fn ($x) => str_pad((string) $x->numero_interno, 10, '0', STR_PAD_LEFT)),
        ];
    }

    /** Qué se va a hacer con el día (sale solo esa parte), o null para elegirlo. Tras un error, la de lo que se intentó poner. */
    private static function accion(Request $request, string $estado): ?string
    {
        $modo = $request->old('policias') ? '' : (string) $request->old('modo');
        $accion = match (true) {
            in_array($modo, ['dia', 'noche', 'horario', 'tutor'], true) => 'trabajar',
            $modo === 'libre' => 'libre',
            AusenciaDesdeCuadrante::esAusencia($modo) => 'ausencia',
            default => (string) $request->query('accion'),
        };
        if (in_array($accion, ['trabajar', 'turno'], true)) {
            return $estado === 'trabaja' ? 'turno' : 'trabajar';
        }

        return in_array($accion, ['ausencia', 'libre'], true) ? $accion : null;
    }

    /**
     * Lo que tiene cada agente ese día («Libre», «Día»…), para elegir quién cubre una baja.
     *
     * @return array<int, string>
     */
    private function turnosDelDia(string $f): array
    {
        $nombres = ['libre' => 'Libre', 'ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación', 'permiso' => 'Permiso'];

        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('d.fecha', $f)->orderBy('d.id')
            ->get(['c.policia_id', 'd.tipo', 'd.turno', 'd.hora_inicio', 'd.hora_fin'])->groupBy('policia_id')
            ->map(fn ($dias) => $dias->map(fn ($d) => $d->tipo === 'trabajo' ? CuadranteMensual::labelTurno(CuadranteMensual::conHorario($d->turno, $d->hora_inicio, $d->hora_fin)) : ($nombres[$d->tipo] ?? $d->tipo))->unique()->implode(' + '))
            ->all();
    }

    /**
     * Turnos extra que han quedado libres con el último ajuste: aquí mismo se pone el plazo para que la plantilla se apunte.
     *
     * @return list<array{id: int, turno: string, fecha: string, plazo: string}>
     */
    private function plazasPorAbrir(Request $request): array
    {
        $te = app(TurnoExtraService::class);
        if (! $te->puedeAsignar($request->user())) {
            return [];
        }
        $libres = [];
        foreach ((array) session('plazas_libres', []) as $id) {
            $g = $te->grupo((int) $id);
            if ($g && $te->sePuedeReanunciar($g)) {
                $libres[] = ['id' => (int) $id, 'turno' => $g['turno'], 'fecha' => $g['fecha'],
                    'plazo' => (new \DateTimeImmutable(TurnoExtraService::plazoPorDefecto($g['fecha'], $g['turno']), new \DateTimeZone('UTC')))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i')];
            }
        }

        return $libres;
    }

    /** Pone el plazo de una plaza que ha quedado libre con un ajuste, avisa a la plantilla y vuelve al ajuste con las que falten. */
    public function abrirPlaza(Request $request, int $vacante)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $quedan = array_values(array_filter(array_map('intval', (array) $request->input('quedan', []))));
        $volver = redirect()->route('cuadrantes.ajuste', array_filter(['policia' => $request->integer('policia_id'), 'fecha' => (string) $request->input('fecha')]));
        try {
            app(TurnoExtraService::class)->reanunciar($request->user(), $vacante, (string) $request->input('inscripcion_hasta'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput()->with('plazas_libres', [$vacante, ...$quedan]);
        }

        return $volver->with('status', 'Turno extra abierto: se ha avisado a la plantilla para que se apunte.')->with('plazas_libres', $quedan);
    }

    public function aplicarAjuste(Request $request, PoliciaTutorService $tutor)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'], 'modo' => ['required', 'string'], 'motivo' => ['nullable', 'string', 'max:300'],
            'turno' => ['nullable', 'string', 'max:40'], 'anio' => ['nullable', 'integer'],
            'horario_turno' => ['nullable', 'required_if:modo,horario', 'in:dia,noche'], 'jornada_inicio' => ['nullable', 'required_if:modo,horario'], 'jornada_fin' => ['nullable', 'required_if:modo,horario']],
            ['horario_turno.required_if' => 'Elige si ese horario cuenta como Día o como Tarde.', 'jornada_inicio.required_if' => 'Pon a qué hora empieza.', 'jornada_fin.required_if' => 'Pon a qué hora termina.']);
        $volver = redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']]);
        // «Otro horario»: un Día o una Tarde (lo que diga «Cuenta como») con las horas que se ponen.
        $medida = $d['modo'] === 'horario' || $request->boolean('horario_medida');
        if ($d['modo'] === 'horario') {
            $d['modo'] = $d['horario_turno'];
        }

        // Policía tutor no sustituye el día: crea un periodo de un día (en el cuadrante se ve «PT»).
        if ($d['modo'] === 'tutor') {
            $h = $request->validate(['hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i']]);
            try {
                $r = $tutor->crear($request->user(), (int) $d['policia_id'], $d['fecha'], $d['fecha'], $h['hora_inicio'], $h['hora_fin'], $request->boolean('publicar_extras'));
            } catch (ErrorNegocio $e) {
                return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
            }

            return $volver->with('status', 'Día marcado como policía tutor.'.PoliciaTutorService::resumenCrear($r));
        }

        $habiaAjuste = $this->svc->ajuste((int) $d['policia_id'], $d['fecha']) !== null;
        $extrasAntes = TurnoExtraService::asignadosEl((int) $d['policia_id'], $d['fecha'])->pluck('id')->all();
        $habiaAusencia = $this->svc->diasDe((int) $d['policia_id'], $d['fecha'])->contains(fn ($x) => AusenciaDesdeCuadrante::esAusencia((string) $x->tipo));
        // Baja: ¿la cubre alguien por urgencia? Su turno se le asigna como turno extra.
        $cubrir = $d['modo'] === 'baja' && $request->boolean('cubrir');
        $sustitutos = $cubrir ? array_filter(array_map('intval', (array) $request->input('sustitutos', []))) : [];
        if ($cubrir && ! $sustitutos) {
            return $volver->withErrors(['ajuste' => 'Elige quién cubre el turno.'])->withInput();
        }
        try {
            $creadas = $this->svc->aplicarAjuste($request->user(), (int) $d['policia_id'], $d['fecha'], $d['modo'], $d['motivo'] ?? null,
                $medida ? (string) $request->input('jornada_inicio') : null, $medida ? (string) $request->input('jornada_fin') : null, $request->integer('tipo_permiso_id') ?: null,
                $d['turno'] ?? null, isset($d['anio']) ? (int) $d['anio'] : null, $sustitutos, $request->boolean($d['modo'] === 'baja' ? 'cubrir_forzar' : 'forzar'),
                in_array($d['modo'], ['dia', 'noche'], true) && $request->input('como') === 'mover' ? (string) $request->input('mover_de') : null);
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
        }
        // AP, vacaciones, compensación, baja o permiso: registrado como en nombre del agente; deshacer es cancelarlo.
        if ($creadas) {
            $tipo = AusenciaDesdeCuadrante::TIPOS[$d['modo']];
            $volver->with('status', 'Registrado y aprobado como si se hubiera pedido en nombre del agente: ya sale en la lista de '.$tipo['nombre'].'.'
                .($sustitutos ? ' '.BajaService::textoCubierta($sustitutos) : ''));
            if (count($creadas) === 1) {
                $volver->with('deshacer', Deshacer::datos(route($tipo['ruta'].'.cancelar', $creadas[0]->id), ['motivo' => Deshacer::MOTIVO],
                    '¿Deshacer? La solicitud quedará cancelada y el día volverá a como estaba. Se avisará al agente.'
                        .($sustitutos ? ' El turno extra de quien la cubre no se quita solo: quítaselo desde Turnos extra.' : '').($d['modo'] === 'baja' ? ' '.BajaService::AL_DESHACER : '')));
            }

            return $volver;
        }
        if ($extra = $this->svc->extraPuesto) {
            $nuevo = ! in_array($extra->id, $extrasAntes, true);

            return $volver->with('status', $nuevo ? self::textoHoras($extra) : 'Horario del turno extra cambiado: ahora cuenta '.Prioridad::formatoHoras(Prioridad::horasExtraLocal($extra->turno)).' h. Se ha avisado al agente.')
                ->with('deshacer', $nuevo ? self::deshacerHoras($extra) : null);
        }
        // Su jornada pasa de 12 h: lo que sobra se le ha puesto como horas extra, que se van si se quita o se acorta.
        $deMas = collect($this->svc->horasDeMas);
        $horas = match (true) {
            $deMas->isNotEmpty() => ' Lo que pasa de 12 h se suma a sus horas extra: '.Prioridad::formatoHoras($deMas->sum(fn ($x) => Prioridad::horasExtraLocal($x->turno))).' h. Se ha avisado al agente.',
            $this->svc->horasQuitadas > 0 => self::textoHorasQuitadas($this->svc->horasQuitadas),
            default => '',
        };
        $volver->with('status', 'Día cambiado y registrado en auditoría.'.($this->svc->avisado ? ' Se ha avisado al agente del cambio.' : '').$horas.($this->svc->plazasLibres ? ' El turno extra que tenía asignado ha quedado libre y se le ha avisado.' : ''))
            ->with('plazas_libres', $this->svc->plazasLibres);
        // Si el día no tenía ajuste, quitarlo lo deja exactamente como estaba.
        if (! $habiaAjuste) {
            $volver->with('deshacer', Deshacer::datos(route('cuadrantes.quitarAjuste'), ['policia_id' => (int) $d['policia_id'], 'fecha' => $d['fecha']],
                $habiaAusencia ? '¿Deshacer el ajuste? Vuelve su turno de trabajo. La ausencia que tenía ya está anulada: si hace falta, ponla otra vez.'
                    : '¿Deshacer el ajuste? El día vuelve a como estaba.'.($deMas->isNotEmpty() ? ' Las horas extra que se le han sumado se quitan.' : '').($this->svc->plazasLibres ? ' El turno extra que tenía no vuelve: habría que asignárselo otra vez.' : '')));
        }

        return $volver;
    }

    /** El mismo ajuste para varios agentes y/o un tramo de días. */
    public function aplicarVarios(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate([
            'policias' => ['required', 'array', 'min:1'], 'policias.*' => ['integer'],
            'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'modo' => ['required', 'string'], 'motivo' => ['nullable', 'string', 'max:300'],
        ], [
            'policias.required' => 'Elige al menos un agente.', 'hasta.after_or_equal' => 'La fecha de fin no puede ser anterior a la de inicio.',
        ]);
        $volver = redirect()->route('cuadrantes.ajuste', array_filter(['policia' => $request->input('volver_policia'), 'fecha' => $request->input('volver_fecha')]))->withFragment('ajuste-varios');
        try {
            $r = $this->svc->aplicarVarios($request->user(), array_map('intval', $d['policias']), $d['desde'], $d['hasta'], $d['modo'], $d['motivo'] ?? null,
                $request->input('jornada_inicio'), $request->input('jornada_fin'), $request->integer('tipo_permiso_id') ?: null, $request->integer('anio') ?: null, $request->boolean('forzar'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
        }
        $volver->with('status', AusenciaDesdeCuadrante::esAusencia($d['modo'])
            ? ($r['solicitudes'] === 1 ? '1 solicitud registrada y aprobada' : "{$r['solicitudes']} solicitudes registradas y aprobadas").' como en nombre de los agentes: ya salen en la lista de '.AusenciaDesdeCuadrante::TIPOS[$d['modo']]['nombre'].'.'
            : ($r['hechos'] === 1 ? '1 día cambiado y registrado en auditoría.' : "{$r['hechos']} días cambiados y registrados en auditoría.").($this->svc->avisado ? ' Se ha avisado a los agentes del cambio.' : '').($this->svc->plazasLibres ? ' Los turnos extra que tenían asignados han quedado libres y se les ha avisado.' : ''))
            ->with('plazas_libres', $this->svc->plazasLibres);

        return $r['errores'] ? $volver->withErrors(['ajuste' => "No se han podido cambiar:\n".implode("\n", $r['errores'])])->withInput() : $volver;
    }

    private static function textoHorasQuitadas(float $horas): string
    {
        return ' Se han quitado las '.Prioridad::formatoHoras($horas).' h extra que tenía por alargar la jornada y se ha avisado al agente.';
    }

    private static function textoHoras(object $extra): string
    {
        return 'Horas extra añadidas: '.CuadranteMensual::labelTurno($extra->turno).'. Se suman '.Prioridad::formatoHoras(Prioridad::horasExtraLocal($extra->turno)).' h a sus horas extra y se ha avisado al agente.';
    }

    /** @return array{url: string, campos: array<string, string|int>, pregunta: string, texto: string} */
    private static function deshacerHoras(object $extra): array
    {
        return Deshacer::datos(route('cuadrantes.quitarHoras', $extra->id), [], '¿Deshacer? Se quitan estas horas extra, dejan de contar y se avisa al agente.');
    }

    /** «Añadir horas extra» a un agente un día: en un día libre o además de su turno. */
    public function horas(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d']]);
        $p = Policia::find($d['policia']) ?? abort(404);

        return view('cuadrantes.horas', ['p' => $p, 'fecha' => $d['fecha'], 'alrededor' => $this->svc->contextoAjuste((int) $p->id, $d['fecha'])['alrededor'],
            'extras' => TurnoExtraService::asignadosEl((int) $p->id, $d['fecha']),
            'libre' => $this->svc->diasDe((int) $p->id, $d['fecha'])->every(fn ($x) => $x->tipo === 'libre')]);
    }

    /** Resumen de esas horas antes de guardarlas (JSON): cuánto trabajaría seguido, cuánto suma y si cumple las reglas. */
    public function resumenHoras(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'], 'hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i']]);
        try {
            return response()->json($this->svc->resumenHoras(Policia::findOrFail($d['policia']), $d['fecha'], $d['hora_inicio'], $d['hora_fin']));
        } catch (ErrorNegocio $e) {
            return response()->json(['texto' => '', 'problema' => $e->getMessage(), 'forzable' => false]);
        }
    }

    public function anadirHoras(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'], 'motivo' => ['required', 'string', 'max:300'],
            'hora_inicio' => ['required', 'date_format:H:i'], 'hora_fin' => ['required', 'date_format:H:i']],
            ['motivo.required' => 'Indica el motivo de las horas extra.', 'hora_inicio.*' => 'Indica la hora de inicio.', 'hora_fin.*' => 'Indica la hora de fin.']);
        $volver = redirect()->route('cuadrantes.horas', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']]);
        try {
            $id = $this->svc->anadirHoras($request->user(), (int) $d['policia_id'], $d['fecha'], $d['hora_inicio'], $d['hora_fin'], $d['motivo'], $request->boolean('forzar'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
        }
        $extra = DB::table(TurnoExtraService::TABLA)->where('id', $id)->first();

        return $volver->with('status', self::textoHoras($extra))->with('deshacer', self::deshacerHoras($extra));
    }

    public function quitarHoras(Request $request, int $vacante)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $v = app(TurnoExtraService::class)->quitarHoras($request->user(), $vacante);

        return redirect()->route('cuadrantes.horas', ['policia' => $v->policia_asignado_id, 'fecha' => substr((string) $v->fecha, 0, 10)])
            ->with('status', 'Horas extra quitadas: '.CuadranteMensual::labelTurno($v->turno).'. Ya no cuentan y se ha avisado al agente.');
    }

    /** Lo que ha pasado con un día de un agente (para el panel de la celda del cuadrante). */
    public function historial(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['items' => $this->svc->historialDia((int) $d['policia'], $d['fecha']),
            'solicitud' => app(AusenciaDesdeCuadrante::class)->solicitudDelDia((int) $d['policia'], $d['fecha'])]);
    }

    public function quitarAjuste(Request $request)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d']]);
        $this->svc->quitarAjuste($request->user(), (int) $d['policia_id'], $d['fecha']);

        return redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']])->with('status', 'Ajuste quitado: el día vuelve a como estaba. Si antes tenía una ausencia ya anulada, queda su turno de trabajo. Si era un turno movido, vuelve a su día.'
            .($this->svc->horasQuitadas > 0 ? self::textoHorasQuitadas($this->svc->horasQuitadas) : ''))
            ->with('plazas_libres', $this->svc->plazasLibres);
    }

    /** Quita el policía tutor solo de ese día (si el periodo es más largo, el resto se conserva). */
    public function quitarTutor(Request $request, int $periodo, PoliciaTutorService $tutor)
    {
        abort_unless(CuadranteAdminService::puedeAjustar($request->user()), 403);
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d']]);
        $pid = (int) (DB::table('app_policia_tutor')->where('id', $periodo)->value('policia_id') ?? abort(404));
        $tutor->quitarDia($request->user(), $periodo, $d['fecha']);

        return redirect()->route('cuadrantes.ajuste', ['policia' => $pid, 'fecha' => $d['fecha']])->with('status', 'Policía tutor quitado de ese día: vuelve a contar su turno.');
    }
}
