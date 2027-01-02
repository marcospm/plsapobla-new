<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AvisosTurnosExtraService;
use App\Services\HojaHorasExtraService;
use App\Services\PeriodosExtraService;
use App\Services\PropuestaRepartoService;
use App\Services\RepartoExtraService;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\AgendaAgentes;
use App\Support\AppState;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\Deshacer;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra: una sola pantalla para los de Sa Pobla (local-ID) y los de otros municipios (mun-ID).
 */
class TurnoExtraController extends Controller
{
    public function __construct(private TurnoExtraService $local, private TurnoMunicipalService $mun, private RepartoExtraService $reparto, private PeriodosExtraService $periodos, private AvisosTurnosExtraService $avisosExtra) {}

    private static function ref(string $ref): array
    {
        if (preg_match('/^(local|mun)-(\d+)$/', $ref, $m)) {
            return [$m[1], (int) $m[2]];
        }
        abort(404);
    }

    private static function nums(iterable $ids): array
    {
        $ids = collect($ids)->filter()->map(fn ($i) => (int) $i)->unique()->values();

        return $ids->isEmpty() ? [] : Policia::query()->whereIn('id', $ids)->pluck('numero_interno', 'id')->all();
    }

    /** Fila de listado común a los dos orígenes. */
    private function itemLocal(array $g, int $yo, ?Collection $insc = null): array
    {
        $insc ??= $this->local->inscritos($g);

        return [
            'ref' => "local-{$g['rep']}", 'origen' => 'local', 'turno' => $g['turno'], 'municipio' => 'Sa Pobla', 'fecha' => $g['fecha'], 'fechaFin' => $g['fecha'],
            'horario' => CuadranteMensual::labelTurno($g['turno']), 'motivo' => TurnoExtraService::motivoVisible($g['motivo']), 'urgente' => $g['urgente'],
            'plazas' => $g['plazasTotales'], 'asignados' => $g['asignadas']->pluck('policia_asignado_id')->map(fn ($i) => (int) $i)->all(),
            'inscritos' => $insc->map(fn ($i) => (int) $i->policia->id)->all(), 'estado' => $g['estado'], 'limite' => $g['limite'],
            'yoInscrito' => $insc->contains(fn ($i) => (int) $i->policia->id === $yo),
            'yoAsignado' => $g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === $yo),
            'fueraDeOrden' => $g['asignadas']->map(fn ($v) => TurnoExtraService::fueraDeOrden($v))->filter()->values()->all(),
        ];
    }

    private function itemMun(object $t, Collection $insc, int $yo): array
    {
        return [
            'ref' => "mun-{$t->id}", 'origen' => 'municipal', 'turno' => null, 'municipio' => $t->municipio, 'fecha' => substr($t->fecha_inicio, 0, 10), 'fechaFin' => substr($t->fecha_fin, 0, 10),
            'horario' => "{$t->hora_inicio}–{$t->hora_fin}", 'motivo' => $t->detalle, 'urgente' => (bool) $t->urgente,
            'plazas' => $t->plazas === null ? null : (int) $t->plazas,
            'asignados' => $insc->where('estado', 'asignado')->pluck('policia_id')->map(fn ($i) => (int) $i)->all(),
            'inscritos' => $insc->where('estado', 'inscrito')->pluck('policia_id')->map(fn ($i) => (int) $i)->all(),
            'estado' => TurnoMunicipalService::estado($t, $insc), 'limite' => $t->inscripcion_hasta,
            'yoInscrito' => $insc->contains(fn ($i) => (int) $i->policia_id === $yo && $i->estado === 'inscrito'),
            'yoAsignado' => $insc->contains(fn ($i) => (int) $i->policia_id === $yo && $i->estado === 'asignado'),
            'fueraDeOrden' => TurnoMunicipalService::armar($t, $insc)['asignadas']->map(fn ($v) => TurnoExtraService::fueraDeOrden($v))->filter()->values()->all(),
        ];
    }

    /**
     * Por qué el usuario no podría apuntarse a un turno abierto que aún no ha empezado (jornada, ausencias,
     * cuadrante), para avisar antes de pulsar «Apuntarme». Null si puede o si no viene al caso.
     *
     * @param  Collection<int, object>  $municipales  los de otros municipios, por id
     * @param  AgendaAgentes|null  $agenda  la del usuario en los días de todos los turnos
     */
    private function bloqueo(array $it, Policia $u, Collection $municipales, ?AgendaAgentes $agenda): ?string
    {
        if ($u->esCuentaAdmin() || $it['estado'] !== 'abierto' || $it['yoInscrito'] || $it['yoAsignado'] || $it['fechaFin'] < Fechas::hoy() || ! TurnoExtraService::plazoAbierto($it['limite'])) {
            return null;
        }
        [$origen, $id] = self::ref($it['ref']);
        if ($origen === 'local') {
            $val = $this->local->validar($it['fecha'], $it['turno'], $u, $agenda);

            return $val['ok'] ? null : $val['self'];
        }
        $t = $municipales[$id] ?? null;

        return $t ? $this->mun->motivoNoPuedeApuntarse($t, $u, $agenda) : null;
    }

    /** Lista única como turnosExtra.js: todos los turnos, del más reciente al más antiguo, con filtros. */
    public function index(Request $request)
    {
        $u = $request->user();
        $yo = (int) $u->id;
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        $q = ['estado' => in_array($request->query('estado'), ['abierto', 'cubierto', 'cerrado'], true) ? $request->query('estado') : 'all',
            'plazo' => in_array($request->query('plazo'), ['abierto', 'cerrado'], true) ? $request->query('plazo') : 'all',
            'desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta')),
            'agente' => (string) $request->query('agente', 'all'), 'texto' => trim((string) $request->query('texto', ''))];

        // Filtro por agente (solo gestión): sus turnos son los que cubren sus ausencias, en los que está asignado y a los que se ha apuntado.
        $filtroAgente = ctype_digit($q['agente']) ? Policia::find((int) $q['agente']) : null;
        $agente = $filtroAgente ? (object) ['id' => (int) $filtroAgente->id, 'numero' => (string) ($filtroAgente->numero_interno ?: $filtroAgente->id)] : null;

        $items = [];
        $vac = DB::table(TurnoExtraService::TABLA)->when($q['desde'], fn ($w) => $w->where('fecha', '>=', $q['desde']))->when($q['hasta'], fn ($w) => $w->where('fecha', '<=', $q['hasta']))
            ->orderBy('fecha')->orderBy('id')->get();
        $grupos = $vac->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.$v->turno)->map(fn ($filas) => $this->local->armar($filas->values()));
        $apuntados = $this->local->agentesApuntados($grupos);
        foreach ($grupos as $g) {
            $generadas = $agente ? $g['vacantes']->filter(fn ($v) => TurnoExtraService::generadaPor($v, $agente)) : collect();
            $items[] = $this->itemLocal($g, $yo, $this->local->inscritos($g, $apuntados)) + ['generadas' => $generadas->count(),
                'generadasCubiertas' => $generadas->whereNotNull('policia_asignado_id')->count()];
        }
        $turnos = DB::table(TurnoMunicipalService::T)->when($q['desde'], fn ($w) => $w->where('fecha_fin', '>=', $q['desde']))->when($q['hasta'], fn ($w) => $w->where('fecha_inicio', '<=', $q['hasta']))->get();
        $insc = $turnos->isEmpty() ? collect() : DB::table(TurnoMunicipalService::I)->whereIn('turno_municipal_id', $turnos->pluck('id'))->get()->groupBy('turno_municipal_id');
        foreach ($turnos as $t) {
            $items[] = $this->itemMun($t, $insc[$t->id] ?? collect(), $yo);
        }
        $todos = count($items);
        $municipales = $turnos->keyBy('id');
        $agenda = $items ? new AgendaAgentes([$yo], array_merge(array_column($items, 'fecha'), array_column($items, 'fechaFin'))) : null;
        $vigentes = collect($items)->filter(fn ($it) => $it['fechaFin'] >= Fechas::hoy())->sortBy(fn ($it) => $it['fecha'].' '.$it['horario'])->values();
        $nums = self::nums(collect($items)->flatMap(fn ($it) => array_merge($it['asignados'], $it['inscritos'])));
        $items = collect($items)->filter(function ($it) use ($q, $nums) {
            if ($q['estado'] !== 'all' && $it['estado'] !== $q['estado']) {
                return false;
            }
            if ($q['plazo'] !== 'all' && self::plazoDe($it) !== $q['plazo']) {
                return false;
            }
            if (is_numeric($q['agente']) && ! in_array((int) $q['agente'], array_merge($it['asignados'], $it['inscritos']), true) && ! ($it['generadas'] ?? 0)) {
                return false;
            }
            if ($q['texto'] !== '') {
                $hay = mb_strtolower(implode(' ', [$it['municipio'], $it['motivo'], $it['estado'], $it['horario'], ...array_map(fn ($i) => $nums[$i] ?? '', array_merge($it['asignados'], $it['inscritos']))]));

                return str_contains($hay, mb_strtolower($q['texto']));
            }

            return true;
        })->sortByDesc(fn ($it) => $it['fecha'].' '.$it['horario'])->values();
        $pagina = max(1, (int) $request->query('page', 1));
        $paginas = max(1, (int) ceil($items->count() / 10));
        $pagina = min($pagina, $paginas);

        $porCubrir = $this->local->puedeEnlaceDotacion($u) ? $this->local->turnosPorCubrir() : [];
        $resumenAgente = $agente ? self::resumenAgente($items, $agente, $porCubrir) : null;

        $puedeRepartir = $this->local->puedeAsignar($u);
        $gestiona = $puedeRepartir || $this->local->puedeEnlaceDotacion($u);
        $abiertas = $gestiona || ! $u->esCuentaAdmin() ? $this->reparto->abiertas() : collect();
        $gestionAbiertos = $gestiona ? $this->gestionAbiertos($abiertas) : ['enPlazo' => [], 'terminados' => [], 'periodos' => [], 'sinContestar' => []];

        $visibles = $items->slice(($pagina - 1) * 10, 10)->map(fn ($it) => $it + ['bloqueo' => $this->bloqueo($it, $u, $municipales, $agenda)])->values();

        return view('turnos-extra.index', [
            'items' => $visibles, 'total' => $items->count(), 'todos' => $todos, 'pagina' => $pagina, 'paginas' => $paginas,
            'q' => $q, 'nums' => $nums, 'yo' => $yo, 'agentes' => ProlongacionController::agentesFiltro(),
            'puedeCrear' => $this->local->puedeGestionar($u), 'puedeMunicipal' => $this->mun->puedeCrear($u),
            'hojasPendientes' => HojaHorasExtraService::activa() && $this->local->puedeGestionar($u) ? DB::table('app_hojas_horas_extra')->where('estado', 'enviada')->count() : 0,
            'crearFecha' => $fecha($request->query('crearFecha')),
            'crearTurno' => in_array($request->query('crearTurno'), ['dia', 'noche'], true) ? $request->query('crearTurno') : null,
            'crearPlazas' => max(1, min(50, (int) $request->query('crearPlazas', 1))),
            'crearMotivo' => mb_substr(trim((string) $request->query('crearMotivo', '')), 0, 500) ?: null,
            'puedeRevisar' => $this->local->puedeEnlaceDotacion($u),
            'porCubrir' => $porCubrir, 'filtroAgente' => $filtroAgente, 'resumenAgente' => $resumenAgente,
            'puedeRepartir' => $puedeRepartir,
            // Con ese apartado desactivado solo lo abre el administrador (ModuloActivo).
            'verComputo' => $u->isAdmin() || app(AppState::class)->moduloVisible('prioridadExtra'),
            'porRepartir' => $puedeRepartir ? count($gestionAbiertos['terminados']) : 0, 'gestionAbiertos' => $gestionAbiertos,
            'plazoTexto' => self::plazoTexto(...),
            'mis' => $u->esCuentaAdmin() ? null : $this->misTurnos($u, $abiertas),
            'misProximos' => $vigentes->where('yoAsignado', true)->values(),
            'noTocados' => $u->esCuentaAdmin() ? collect() : app(AvisosTurnosExtraService::class)->noTocados($u),
            'conFiltros' => $q !== ['estado' => 'all', 'plazo' => 'all', 'desde' => '', 'hasta' => '', 'agente' => 'all', 'texto' => ''] || $request->has('page'),
            'textoWhatsapp' => $this->local->puedeEnlaceDotacion($u) || $this->local->puedeGestionar($u) || $this->local->puedeAsignar($u)
                ? self::textoWhatsapp($items, $nums, $q) : '',
        ]);
    }

    /**
     * Inscripción de un turno del listado: «cerrado» si su plazo ya ha terminado (esté cubierto o no), «abierto» si
     * todavía se puede apuntar alguien, null en los demás (cubiertos antes de tiempo o ya pasados sin plazo).
     *
     * @param  array<string, mixed>  $it
     */
    private static function plazoDe(array $it): ?string
    {
        if (! TurnoExtraService::plazoAbierto($it['limite'])) {
            return 'cerrado';
        }

        return $it['estado'] === 'abierto' && $it['fechaFin'] >= Fechas::hoy() ? 'abierto' : null;
    }

    /** «viernes 25 de diciembre a las 14:00», en hora local. */
    public static function plazoTexto(string $limite): string
    {
        return PeriodosExtraService::texto($limite);
    }

    /**
     * Turnos publicados que aún no han empezado y tienen plazas libres, con quién se ha apuntado: los que
     * siguen en plazo (paso 2 de la gestión), también agrupados por periodo («periodos», del que antes acaba al último), y los que
     * ya se pueden repartir (paso 3). «valor» es lo que se marca para cambiarles el plazo.
     *
     * «sinContestar» son los números de los apuntados a más de un turno del mismo plazo abierto que no han dicho con cuántos se conforman.
     *
     * @param  Collection<int, array<string, mixed>>  $grupos  RepartoExtraService::abiertas()
     * @return array{enPlazo: list<array<string, mixed>>, terminados: list<array<string, mixed>>, periodos: list<array{periodo: int, limite: ?string, filas: Collection}>, sinContestar: list<string>}
     */
    private function gestionAbiertos(Collection $grupos): array
    {
        $apuntados = $grupos->map(fn ($g) => $g['pendientes']->flatMap(fn ($v) => TurnoExtraService::inscripciones($v))
            ->filter(fn ($i) => ($i['estado'] ?? 'inscrito') === 'inscrito')->pluck('policiaId')->map(fn ($i) => (int) $i)->filter()->unique()->values());
        $nums = self::nums($apuntados->flatten());
        $cobertura = $this->reparto->cobertura($grupos);
        $faltan = $this->reparto->faltanPorContestar($grupos);
        $filas = $grupos->map(fn ($g, $k) => [
            'cobertura' => $cobertura[$k],
            'ref' => $g['ref'], 'fecha' => $g['fecha'], 'fechaFin' => $g['fechaFin'], 'turno' => $g['turno'], 'municipio' => $g['municipio'], 'mes' => substr($g['fecha'], 0, 7), 'limite' => $g['limite'],
            'valor' => self::valor($g), 'periodo' => $g['periodo'],

            'inicio' => Fechas::inicioTurno($g['fecha'], $g['turno'])->format('Y-m-d\TH:i'), 'libres' => $g['sinLimite'] ? null : $g['pendientes']->count(),
            'apuntados' => $apuntados[$k]->map(fn ($i) => $nums[$i] ?? null)->filter()->values()->all(), 'terminado' => RepartoExtraService::plazoTerminado($g),
            'sinContestar' => $apuntados[$k]->intersect($faltan[$g['periodo']] ?? [])->map(fn ($i) => $nums[$i] ?? null)->filter()->values()->all(),
        ]);

        [$terminados, $enPlazo] = $filas->partition(fn ($f) => $f['terminado']);

        return ['enPlazo' => $enPlazo->values()->all(), 'terminados' => $terminados->values()->all(),
            'periodos' => $enPlazo->groupBy('periodo')->map(fn ($suyas, $periodo) => ['periodo' => (int) $periodo, 'limite' => $suyas->max('limite'), 'filas' => $suyas->values()])->sortBy('limite')->values()->all(),
            'sinContestar' => $enPlazo->pluck('sinContestar')->flatten()->unique()->sort(SORT_NATURAL)->values()->all()];
    }

    /**
     * Lo que se marca en «Turnos abiertos» para cambiarle el plazo.
     *
     * @param  array<string, mixed>  $g
     */
    private static function valor(array $g): string
    {
        return $g['municipal'] !== null ? "mun|{$g['municipal']->id}" : "tur|{$g['fecha']}|{$g['turno']}";
    }

    /**
     * Recuento de los turnos extra de un agente (con los filtros de estado y fechas): los que han generado sus ausencias
     * (turnos y plazas, y cuántas ya tienen a alguien), en los que está asignado, a los que está apuntado sin asignar y
     * sus ausencias que aún esperan en «Turnos por cubrir».
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  object{id:int, numero:string}  $agente
     * @param  list<array<string, mixed>>  $porCubrir
     * @return array{generados:int, plazas:int, cubiertas:int, asignado:int, apuntado:int, porPublicar:int}
     */
    public static function resumenAgente(Collection $items, object $agente, array $porCubrir): array
    {
        $generados = $items->filter(fn ($it) => ($it['generadas'] ?? 0) > 0);

        return [
            'generados' => $generados->count(),
            'plazas' => (int) $generados->sum('generadas'),
            'cubiertas' => (int) $generados->sum('generadasCubiertas'),
            'asignado' => $items->filter(fn ($it) => in_array($agente->id, $it['asignados'], true))->count(),
            'apuntado' => $items->filter(fn ($it) => in_array($agente->id, $it['inscritos'], true) && ! in_array($agente->id, $it['asignados'], true))->count(),
            'porPublicar' => collect($porCubrir)->filter(fn ($f) => $f['pendientes'] > 0
                && collect($f['ausentes'])->contains(fn ($a) => str_starts_with($a, "Nº {$agente->numero} ·")))->count(),
        ];
    }

    /**
     * Mensaje corto para el grupo de WhatsApp del cuartel con los turnos que deja el filtro (un aviso más: no
     * sustituye a las notificaciones). Dos bloques, por fecha: los que siguen en plazo, para que se apunten (plazas y plazo),
     * y los que ya tienen agentes, con quién va a cada uno.
     *
     * @param  Collection<int, array<string, mixed>>  $items
     * @param  array<int, string>  $nums
     * @param  array{estado: string, plazo: string, desde: string, hasta: string, agente: string, texto: string}  $q
     */
    public static function textoWhatsapp(Collection $items, array $nums, array $q): string
    {
        $ordenados = $items->sortBy(fn ($it) => $it['fecha'].' '.$it['horario'])->values();
        $abiertos = $ordenados->filter(fn ($it) => self::plazoDe($it) === 'abierto')->values();
        $asignados = $ordenados->filter(fn ($it) => $it['estado'] !== 'abierto' && $it['asignados'])->values();
        if ($abiertos->isEmpty() && $asignados->isEmpty()) {
            return '';
        }
        $desde = $q['desde'] ?: $ordenados->first()['fecha'];
        $hasta = $q['hasta'] ?: $ordenados->max('fechaFin');
        // «enero 2027» si todo cae en un mismo mes; si no, «del 03/01 al 15/02/2027».
        $periodo = mb_strtoupper(substr($desde, 0, 7) === substr($hasta, 0, 7)
            ? CuadranteMensual::MESES[(int) substr($desde, 5, 2)].' '.substr($desde, 0, 4)
            : 'del '.date('d/m', strtotime($desde)).' al '.date('d/m/Y', strtotime($hasta)));
        $diaCorto = fn (string $f) => mb_convert_case(mb_substr(Fechas::conDia($f), 0, 3), MB_CASE_TITLE).' '.date('d/m', strtotime($f));
        $cuando = fn (array $it) => $diaCorto($it['fecha']).($it['fechaFin'] !== $it['fecha'] ? ' – '.$diaCorto($it['fechaFin']) : '');
        $turno = function (array $it): string {
            if ($it['origen'] !== 'local') {
                return "{$it['municipio']} {$it['horario']}";
            }
            $h = CuadranteMensual::horario($it['turno']);
            $nombre = ['dia' => 'Día', 'noche' => 'Tarde'][CuadranteMensual::normalizar($it['turno'])] ?? $it['horario'];

            return $nombre.($h ? " {$h[0]}–{$h[1]}" : '');
        };
        $quien = fn (array $it) => collect($it['asignados'])->map(fn ($i) => 'Nº '.($nums[$i] ?? $i))->implode(', ');
        $plazo = fn (?string $limite) => $limite ? (new \DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m \a \l\a\s H:i') : null;

        $bloques = [];
        if ($abiertos->isNotEmpty()) {
            $plazos = $abiertos->map(fn ($it) => $plazo($it['limite']))->unique()->values();
            $comun = $plazos->count() === 1 ? $plazos->first() : null;
            $lineas = ["*TURNOS EXTRA ABIERTOS · {$periodo}*"];
            foreach ($abiertos as $it) {
                $libres = $it['plazas'] === null ? null : max(0, $it['plazas'] - count($it['asignados']));
                $detalle = $libres === null ? 'plazas sin límite' : ($libres === 1 ? '1 plaza' : "{$libres} plazas");
                if ($it['asignados']) {
                    $detalle .= ' (ya va '.$quien($it).')';
                }
                if (! $comun && $plazo($it['limite'])) {
                    $detalle .= ' · hasta el '.$plazo($it['limite']);
                }
                $lineas[] = "- {$cuando($it)} · {$turno($it)}: {$detalle}";
            }
            if ($comun) {
                $lineas[] = "Plazo para apuntarse: hasta el {$comun}.";
            }
            $lineas[] = 'Apuntaos desde la app, en Turnos extra.';
            $bloques[] = implode("\n", $lineas);
        }
        if ($asignados->isNotEmpty()) {
            $lineas = ["*TURNOS EXTRA ASIGNADOS · {$periodo}*"];
            foreach ($asignados as $it) {
                $faltan = $it['plazas'] === null ? 0 : max(0, $it['plazas'] - count($it['asignados']));
                $lineas[] = "- {$cuando($it)} · {$turno($it)}: {$quien($it)}".($faltan ? ($faltan === 1 ? ' (falta 1)' : " (faltan {$faltan})") : '');
            }
            $lineas[] = 'Cada uno tiene el detalle en la app.';
            $bloques[] = implode("\n", $lineas);
        }

        return implode("\n\n", $bloques);
    }

    /** El agente se apunta a varios turnos de una vez (van al final de su lista de preferencia). */
    public function apuntarme(Request $request)
    {
        $volver = redirect()->to(route('turnos-extra.index').'#mis-turnos');
        try {
            $r = $this->reparto->apuntarseVarios($request->user(), (array) $request->input('turnos', []));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['mis' => $e->getMessage()]);
        }
        session()->flash('avisoNumero', $r['apuntados'] ? $this->reparto->avisoNumero($request->user(), $r['ronda'], $r['ids']) : null);
        // Apuntado a uno solo: vuelve a ese turno, que ya sale como «Estás apuntado», para seguir apuntándose.
        if ($r['apuntados'] === 1 && count($r['ids']) === 1 && ! $r['errores']) {
            return redirect()->to(route('turnos-extra.index').'#te-turno-'.$r['ids'][0])
                ->with('status', 'Te has apuntado.')->with('recienEn', $r['ids'][0]);
        }
        // Apuntado a varios: directo a «Mi orden de preferencia», con los nuevos resaltados, para ordenarlos.
        if ($r['apuntados']) {
            $volver = redirect()->to(route('turnos-extra.index').'#mi-orden')->with('recienApuntados', $r['ids']);
        }

        return $r['errores'] ? $volver->withErrors(['mis' => "No te has podido apuntar a:\n".implode("\n", $r['errores'])]) : $volver;
    }

    /** @return array<string, mixed> RepartoExtraService::misTurnos() con su lista de cada periodo y lo que le falta por hacer */
    private function misTurnos(Policia $u, Collection $abiertas): array
    {
        $mis = $this->reparto->misTurnos($u, $abiertas);
        $mis['puestos'] = $this->reparto->puestos($u, $mis['abiertos']);
        $mis['choques'] = $this->reparto->choques($u, $mis['lista']);

        $periodos = $this->reparto->porPeriodo($u, $mis['lista']);

        return $mis + ['periodos' => $periodos, 'sinContestar' => collect($periodos)->where('sinContestar', true)->count(), 'sinOrdenar' => (int) collect($periodos)->sum('sinOrdenar')];
    }

    /** El agente guarda el orden de preferencia de sus turnos de un periodo y con cuántos se conforma. */
    public function guardarOrden(Request $request)
    {
        $volver = redirect()->to(route('turnos-extra.index').($request->filled('periodo') ? '#te-periodo-'.(int) $request->input('periodo') : '#mi-orden'));
        try {
            if (! $request->filled('quiere') && ! $request->filled('orden')) {
                throw new ErrorNegocio('Elige con cuántos turnos te conformas, o «Todos los que me toquen».');
            }
            $numero = $this->reparto->guardarCuantosQuiere($request->user(), $request->input('quiere'), $request->filled('periodo') ? (int) $request->input('periodo') : null);
            $this->reparto->guardarOrden($request->user(), (array) $request->input('orden', []), $request->boolean('tal_cual'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['mis' => $e->getMessage()]);
        }

        $volver = $volver->with('guardadoPeriodo', (int) $request->input('periodo'));
        if ($numero) {
            $n = $numero['quiere'];

            return $volver->with('guardadoNumero', true)->with('guardado', $n === null ? 'Quieres todos los turnos que te toquen.'
                : 'Te conformas con '.($n === 1 ? '1 turno' : "{$n} turnos").'. Cuando los tengas, no te tocarán más.');
        }

        // Con «Subir» / «Bajar» se guarda al momento: la página resalta el turno movido y lo dice ahí mismo, sin tapar nada.
        return $volver->with('guardado', 'Orden guardado.')->with('movido', (int) $request->input('movido'));
    }

    /** Publica a la vez los turnos marcados en las listas de turnos por cubrir, con el mismo plazo. */
    public function publicarLote(Request $request)
    {
        $volver = redirect()->to(route('turnos-extra.index').'#te-inicio');
        try {
            $r = $this->local->publicarLote($request->user(), (array) $request->input('turnos', []), $request->input('inscripcion_hasta'));
        } catch (ErrorNegocio $e) {
            return redirect()->to(route('turnos-extra.index').'#card-por-cubrir')->withErrors(['lote' => $e->getMessage()])->withInput();
        }
        $n = count($r['publicados']);
        $volver = $n
            ? $volver->with('status', $n === 1 ? 'Turno extra publicado. Se ha avisado a la plantilla.' : "Se han publicado {$n} turnos extra. La plantilla ha recibido un único aviso para apuntarse y ordenarlos.")
            : $volver;

        return $r['errores'] ? $volver->withErrors(['lote' => "No se han podido publicar:\n".implode("\n", $r['errores'])]) : $volver;
    }

    /**
     * Nuevo plazo para apuntarse a los turnos marcados en «Turnos abiertos», o cerrar ya un periodo entero (cerrar = su clave).
     */
    public function cambiarPlazoLote(Request $request)
    {
        $volver = redirect()->to(route('turnos-extra.index').'#card-plazo');
        if ($request->filled('cerrar')) {
            return $this->cerrarPeriodo($request, $volver);
        }
        try {
            $r = $this->local->cambiarPlazoLote($request->user(), (array) $request->input('plazo_turnos', []), $request->input('nuevo_plazo'), (array) $request->input('plazo_grupo', []), $request->filled('aplicar_grupo') ? (string) $request->input('aplicar_grupo') : null);
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['plazo' => $e->getMessage()])->withInput();
        }
        $n = $r['cambiados'];
        $volver = $n ? $volver->with('status', ($n === 1 ? 'Plazo para apuntarse cambiado en 1 turno.' : "Plazo para apuntarse cambiado en {$n} turnos.").' Se ha avisado a los apuntados.')->with('te_movidos', (array) $request->input('plazo_turnos', [])) : $volver;

        return $r['errores'] ? $volver->withErrors(['plazo' => "No se ha podido cambiar el plazo de:\n".implode("\n", $r['errores'])])->withInput() : $volver;
    }

    /** Días antes desde los que se avisa de los turnos sin asignar: el mismo ajuste que en Configuraciones → Turnos extra. */
    public function guardarDiasAviso(Request $request, AppState $state): RedirectResponse
    {
        $volver = redirect()->to(route('turnos-extra.index').'#card-plazo');
        if (! $request->user()->gestionaCuadrante()) {
            return $volver->withErrors(['permiso' => 'Solo el administrador o un responsable del cuadrante pueden cambiar los días de aviso.']);
        }
        [, $min, $max] = ConfiguracionController::NUMEROS['turnosExtra.diasAvisoSinAsignar'];
        $dias = filter_var($request->input('dias_aviso'), FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($dias === false) {
            return $volver->withErrors(['plazo' => "Los días de aviso tienen que ser un número entre {$min} y {$max}."])->withInput();
        }
        $state->actualizar($request->user(), function (array &$pl) use ($dias) {
            $pl['meta']['rules']['turnosExtra']['diasAvisoSinAsignar'] = $dias;
        });

        return $volver->with('status', $dias === 0 ? 'Ya no se avisa de los turnos sin asignar.' : 'Se avisará de los turnos sin asignar desde '.($dias === 1 ? '1 día' : "{$dias} días").' antes.');
    }

    /** Cierra ya un periodo de inscripción, entero: nunca turnos sueltos ni dos periodos a la vez. */
    private function cerrarPeriodo(Request $request, RedirectResponse $volver): RedirectResponse
    {
        try {
            $n = $this->periodos->cerrar($request->user(), (int) $request->input('cerrar'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['plazo' => $e->getMessage()]);
        }

        return $volver->with('status', 'Plazo cerrado, con '.($n === 1 ? 'su turno' : "sus {$n} turnos").'. Se ha avisado a los apuntados. Ya puedes repartirlo.');
    }

    /** Historial de plazos: quién los ha cerrado o cambiado y cómo quedó la lista de cada agente. */
    public function plazos(Request $request)
    {
        $u = $request->user();
        if (! $this->local->puedeAsignar($u) && ! $this->local->puedeEnlaceDotacion($u)) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'Solo el administrador o un responsable de turnos extra pueden ver los plazos.']);
        }

        return view('turnos-extra.plazos', ['plazos' => $this->periodos->historial()]);
    }

    /** Un reparto por cada periodo terminado (y por año, si tiene turnos de dos), empezando por el que antes acabó. */
    public function reparto(Request $request)
    {
        $u = $request->user();
        if (! $this->local->puedeAsignar($u)) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'Solo el administrador o un responsable de turnos extra pueden repartir.']);
        }
        $abiertas = $this->reparto->abiertas();
        $repartos = $this->reparto->repartos($abiertas);
        $este = RepartoExtraService::elegido($repartos, (int) $request->query('anio') ?: null, $request->filled('periodo') ? (int) $request->query('periodo') : null);
        $estado = $este ? $this->reparto->estado($este['anio'], periodo: $este['periodo']) : null;

        return view('turnos-extra.reparto', [
            'repartos' => $repartos, 'este' => $este, 'nEnPlazo' => $abiertas->reject(fn ($g) => RepartoExtraService::plazoTerminado($g))->count(),
            'estado' => $estado, 'pierde' => $estado ? $this->reparto->pierdeSiSeLeDa($estado) : [],
            'sinNinguno' => $estado ? $this->reparto->dejaSinNinguno($estado) : [],
        ]);
    }

    /** Asigna al agente al que le toca uno de sus turnos posibles (la app comprueba que sea él y que pueda hacerlo). */
    public function repartoAsignar(Request $request)
    {
        $d = $request->validate(['anio' => ['required', 'integer'], 'periodo' => ['nullable', 'integer'], 'vacante_id' => ['required', 'integer'], 'policia_id' => ['required', 'integer'],
            'motivo' => ['nullable', 'string', 'max:500']], ['motivo.max' => 'El motivo no puede pasar de 500 caracteres.']);
        $periodo = isset($d['periodo']) ? (int) $d['periodo'] : null;
        $volver = redirect()->route('turnos-extra.reparto', ['anio' => $d['anio'], 'periodo' => $periodo]);
        try {
            $this->reparto->asignar($request->user(), (int) $d['vacante_id'], (int) $d['policia_id'], $d['motivo'] ?? null);
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['reparto' => $e->getMessage()])->withInput();
        }
        $p = Policia::find($d['policia_id']);
        $g = $this->reparto->grupo((int) $d['vacante_id']);
        $sinTurno = $this->avisarSinTurno((int) $d['vacante_id']);
        $total = Prioridad::stats((int) $d['anio'])[(int) $d['policia_id']]['total'] ?? 0;

        return $volver->with('status', 'Asignado a Nº '.($p?->numero_interno ?: $d['policia_id']).': suma '.Prioridad::formatoHoras(RepartoExtraService::horas($g))
            .' h y ahora lleva '.Prioridad::formatoHoras($total).' h este año. Se le ha avisado y la lista se ha reordenado.'.$sinTurno)
            ->with('deshacer', $this->deshacerAsignacion((int) $d['vacante_id'], (int) $d['policia_id'], (int) $d['anio'], $periodo));
    }

    /**
     * El reparto que se pide en la dirección o en el formulario; null si ya no queda nada en él. Sin periodo, el primero de ese año.
     *
     * @return array{periodo: int, anio: int}|null
     */
    private function repartoPedido(Request $request): ?array
    {
        $repartos = collect($this->reparto->repartos())->where('anio', (int) $request->input('anio'));

        return $request->filled('periodo') ? $repartos->firstWhere('periodo', (int) $request->input('periodo')) : $repartos->first();
    }

    /** Borrador con todo el reparto, que se puede cambiar antes de confirmarlo. No asigna nada. */
    public function propuesta(Request $request, PropuestaRepartoService $propuestas)
    {
        if (! $this->local->puedeAsignar($request->user())) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'Solo el administrador o un responsable de turnos extra pueden repartir.']);
        }
        $este = $this->repartoPedido($request);
        if (! $este) {
            return redirect()->route('turnos-extra.reparto')->withErrors(['reparto' => 'No hay turnos listos para repartir.']);
        }

        return view('turnos-extra.propuesta', ['p' => $propuestas->calcular($este['anio'], [], $este['periodo']), 'diaPrevisto' => $este['diaPrevisto'], 'motivos' => []]);
    }

    /**
     * Recalcula la propuesta con los cambios de quien reparte o, si confirma, asigna todos los turnos. La propuesta con cambios se
     * enseña aquí mismo, sin pasar por la sesión: va en una cookie y con muchos turnos no caben, así que se perderían.
     */
    public function confirmarPropuesta(Request $request, PropuestaRepartoService $propuestas)
    {
        $d = $request->validate(['anio' => ['required', 'integer'], 'periodo' => ['nullable', 'integer'], 'huella' => ['nullable', 'string', 'max:64'], 'agente' => ['nullable', 'array'], 'agente.*' => ['nullable', 'integer'],
            'propuesto' => ['nullable', 'array'], 'fija' => ['nullable', 'array'], 'motivos' => ['nullable', 'array'], 'motivos.*' => ['nullable', 'string', 'max:500']], ['motivos.*.max' => 'El motivo no puede pasar de 500 caracteres.']);
        $u = $request->user();
        if (! $this->local->puedeAsignar($u)) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'Solo el administrador o un responsable de turnos extra pueden repartir.']);
        }
        $este = $this->repartoPedido($request);
        if (! $este) {
            return redirect()->route('turnos-extra.reparto')->withErrors(['reparto' => 'No hay turnos listos para repartir.']);
        }
        ['anio' => $anio, 'periodo' => $periodo] = $este;
        $cambios = self::cambiosPropuesta($d['agente'] ?? [], $d['propuesto'] ?? [], $d['fija'] ?? []);
        $propuesta = fn () => view('turnos-extra.propuesta', ['p' => $propuestas->calcular($anio, $cambios, $periodo), 'diaPrevisto' => $este['diaPrevisto'], 'motivos' => $d['motivos'] ?? []]);
        if ($request->input('hacer') === 'recalcular') {
            return $propuesta();
        }
        try {
            $n = $propuestas->confirmar($u, $anio, $cambios, $d['motivos'] ?? [], (string) ($d['huella'] ?? ''), $periodo);
        } catch (ErrorNegocio $e) {
            return response($propuesta()->withErrors(['reparto' => $e->getMessage()]), 422);
        }
        $this->avisosExtra->alAsignar($periodo, $anio);

        return redirect()->route('turnos-extra.reparto', ['anio' => $anio, 'periodo' => $periodo])->with('status', ($n === 1 ? 'Se ha asignado 1 turno' : "Se han asignado {$n} turnos")
            .' y se ha avisado a los agentes. Si tienes que corregir alguno, abre su ficha y toca «Desasignar».');
    }

    /**
     * Las plazas que ha cambiado quien reparte: las que ya había cambiado antes y las que no tienen el agente propuesto.
     *
     * @return array<string, int>
     */
    private static function cambiosPropuesta(array $agente, array $propuesto, array $fija): array
    {
        return collect($agente)->filter(fn ($pid, $k) => ! empty($fija[$k]) || (int) $pid !== (int) ($propuesto[$k] ?? 0))->map(fn ($pid) => (int) $pid)->all();
    }

    /**
     * «Deshacer» tras asignar una plaza: la desasigna (vuelve a quedar apuntado) y regresa al reparto.
     *
     * @param  int  $vacanteId  la plaza o, de otro municipio, el id del turno en negativo
     * @return array{url: string, campos: array<string, string|int>, pregunta: string, texto: string}|null
     */
    private function deshacerAsignacion(int $vacanteId, int $pid, ?int $anio = null, ?int $periodo = null): ?array
    {
        if ($vacanteId < 0) {
            $inscripcion = DB::table(TurnoMunicipalService::I)->where('turno_municipal_id', -$vacanteId)->where('policia_id', $pid)->where('estado', 'asignado')->value('id');

            return $inscripcion ? Deshacer::datos(route('turnos-extra.accion', ['mun-'.-$vacanteId, 'desasignar']),
                array_filter(['deshacer' => 1, 'inscripcion_id' => (int) $inscripcion, 'volver_anio' => $anio, 'volver_periodo' => $periodo]),
                '¿Deshacer la asignación? El agente volverá a quedar apuntado.') : null;
        }
        $rep = DB::table(TurnoExtraService::TABLA)->where('id', $vacanteId)->first(['fecha', 'turno']);
        $plaza = $rep ? DB::table(TurnoExtraService::TABLA)->where('fecha', $rep->fecha)->where('turno', $rep->turno)->where('policia_asignado_id', $pid)->value('id') : null;
        if (! $plaza) {
            return null;
        }

        return Deshacer::datos(route('turnos-extra.accion', ['local-'.$plaza, 'desasignar']),
            array_filter(['deshacer' => 1, 'vacante_id' => (int) $plaza, '_fecha' => (string) $rep->fecha, '_turno' => (string) $rep->turno, 'volver_anio' => $anio, 'volver_periodo' => $periodo]),
            '¿Deshacer la asignación? Se quitará del cuadrante del agente y volverá a quedar apuntado.');
    }

    public function create(Request $request)
    {
        return redirect()->route('turnos-extra.index', array_filter(['crearFecha' => $request->query('fecha')]))->withFragment('card-publicar-extra');
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'municipio' => ['nullable', 'string', 'max:120'], 'modalidad' => ['required', 'in:turno12,rango'],
            'fecha' => ['required', 'date_format:Y-m-d'], 'fecha_fin' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'in:dia,noche'], 'hora_inicio' => ['nullable', 'date_format:H:i'], 'hora_fin' => ['nullable', 'date_format:H:i'],
            'plazas' => ['nullable', 'integer', 'min:1', 'max:50'], 'motivo' => ['required', 'string', 'max:500'],
            'inscripcion_hasta' => ['nullable', 'date'], 'urgente' => ['nullable'],
        ], [
            'modalidad.required' => 'Elige turno de 12 h o un rango de horas.', 'motivo.required' => 'Indica el motivo o detalle del turno extra.',
            'plazas.min' => 'Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).', 'plazas.max' => 'Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).',
        ]) + ['urgente' => $request->boolean('urgente')];
    }

    /** Datos del formulario en el formato del servicio municipal. No se sabe qué turnos tiene otro municipio: siempre de una hora a otra. */
    private static function datosMunicipal(array $d): array
    {
        if ($d['modalidad'] === 'turno12') {
            throw new ErrorNegocio('En otro municipio pon a qué hora empieza y a qué hora termina el turno.');
        }

        return ['municipio' => $d['municipio'], 'plazas' => $d['plazas'] ?? null, 'fecha_inicio' => $d['fecha'], 'fecha_fin' => ($d['fecha_fin'] ?? null) ?: $d['fecha'],
            'hora_inicio' => $d['hora_inicio'] ?? null, 'hora_fin' => $d['hora_fin'] ?? null, 'detalle' => $d['motivo'],
            'inscripcion_hasta' => $d['inscripcion_hasta'] ?? null, 'urgente' => $d['urgente']];
    }

    private static function esSaPobla(?string $m): bool
    {
        $m = mb_strtolower(trim((string) $m));

        return $m === '' || $m === 'sa pobla';
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $u = $request->user();
        if (self::esSaPobla($d['municipio'] ?? null)) {
            if (($d['fecha_fin'] ?? null) && $d['fecha_fin'] !== $d['fecha']) {
                throw new ErrorNegocio('En Sa Pobla el turno entra en el cuadrante y debe ser de un solo día. Si son varios días, crea un turno para cada uno.');
            }
            $ref = 'local-'.$this->local->crear($u, $d);
        } else {
            $ref = 'mun-'.$this->mun->crear($u, self::datosMunicipal($d));
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', 'Turno extra publicado. Se ha avisado a la plantilla.');
    }

    /**
     * «Ver mi semana en el cuadrante»: los 5 días de antes y los 5 de después del turno. Solo se lee al pulsar el botón.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function semana(Request $request, string $desde, string $hasta): ?array
    {
        if (! $request->boolean('semana')) {
            return null;
        }
        $dia = fn (string $f, string $n) => (new \DateTimeImmutable($f))->modify($n)->format('Y-m-d');

        return app(CuadranteRepository::class)->diasDelAgente((int) $request->user()->id, $dia($desde, '-5 days'), $dia($hasta, '+5 days'), Fechas::hoy());
    }

    /**
     * Ficha de un turno extra: solo lee lo que enseña. A los apuntados ya se les comprobó al apuntarse; se vuelve a
     * mirar (puede haber cambiado su cuadrante) únicamente cuando quien la abre puede asignar la plaza en ese momento.
     */
    public function show(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        $base = ['ref' => $ref, 'puedeAsignar' => $this->local->puedeAsignar($u), 'puedeApuntarOtros' => TurnoExtraService::puedeApuntarOtros($u), 'puedeEditar' => $origen === 'local' ? $this->local->puedeEliminar($u) : $this->mun->puedeCrear($u),
            // Para «Apuntar a un agente» y «Asignar por urgencia».
            'agentes' => ! $this->local->puedeAsignar($u) && ! TurnoExtraService::puedeApuntarOtros($u) ? collect() : Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
                ->sinCuentaAdmin()->get()->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values()];

        if ($origen === 'local') {
            $g = $this->local->grupo($id) ?? abort(404);
            $stats = Prioridad::stats((int) substr($g['fecha'], 0, 4));
            $empezado = Fechas::inicioTurno($g['fecha'], $g['turno']) <= new \DateTimeImmutable('now', Fechas::tz());
            $otros = $base['puedeAsignar'] && $g['asignadas']->isNotEmpty() ? DB::table(TurnoExtraService::TABLA)->whereNotNull('policia_asignado_id')->where('fecha', '>=', Fechas::hoy())
                ->whereNotIn('id', $g['asignadas']->pluck('id'))->orderBy('fecha')->limit(60)->get() : collect();

            $plazoAbierto = TurnoExtraService::plazoAbierto($g['limite']);
            $reparto = $this->repartoDe($g, $stats, $base['puedeAsignar'], $empezado);
            $inscritos = $this->local->inscritos($g);
            $item = $this->itemLocal($g, (int) $u->id, $inscritos);
            $puedeApuntarse = $g['estado'] === 'abierto' && $plazoAbierto && ! $empezado && ! $item['yoInscrito'] && ! $item['yoAsignado'];

            $candidatos = $this->local->candidatos($g, $stats, $inscritos, $reparto['seReparte'], $reparto['datos']);

            return view('turnos-extra.show-local', $base + $reparto + [
                'avisoPreferencias' => RepartoExtraService::avisoPreferencias($candidatos, $reparto['preferencias']),
                'semana' => self::semana($request, $g['fecha'], $g['fecha']),
                'g' => $g, 'item' => $item, 'candidatos' => $candidatos, 'stats' => $stats, 'noTocado' => app(AvisosTurnosExtraService::class)->noTocado($g, (int) $u->id),
                'miValidacion' => $puedeApuntarse ? $this->local->validar($g['fecha'], $g['turno'], $u) : null, 'empezado' => $empezado,
                'plazoAbierto' => $plazoAbierto, 'puedeCerrarPlazo' => $this->local->puedeEliminar($u), 'otrosAsignados' => $otros,
                'delPlazo' => $plazoAbierto && $g['estado'] === 'abierto' && $this->local->puedeEliminar($u) ? $this->reparto->abiertas()->where('periodo', $g['periodo'])->count() : 0,
                'puedeReanunciar' => $base['puedeAsignar'] && $this->local->sePuedeReanunciar($g), 'plazasLibres' => $g['sinLimite'] ? null : $g['pendientes']->count(),
                'nums' => self::nums($g['asignadas']->pluck('policia_asignado_id')->merge($otros->pluck('policia_asignado_id'))->push($g['creadoPorId'])
                    ->merge($g['asignadas']->pluck('asignado_por_id'))->merge($g['asignadas']->map(fn ($v) => TurnoExtraService::fueraDeOrden($v)['tocabaId'] ?? null))->filter()),
            ]);
        }

        $t = $this->mun->find($id) ?? abort(404);
        $insc = $this->mun->inscripciones($id);
        $g = TurnoMunicipalService::armar($t, $insc);
        $stats = Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
        $estado = TurnoMunicipalService::estado($t, $insc);
        $mia = $insc->firstWhere('policia_id', $u->id);
        $empezado = new \DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) <= new \DateTimeImmutable('now', Fechas::tz());
        $plazoAbierto = TurnoExtraService::plazoAbierto($t->inscripcion_hasta);
        $puedeApuntarse = $estado === 'abierto' && $plazoAbierto && ! $empezado && ! in_array($mia?->estado, ['inscrito', 'asignado', 'rechazado'], true);

        $reparto = $this->repartoDe($g, $stats, $base['puedeAsignar'], $empezado);
        $candidatos = $this->mun->candidatos($t, $insc, $stats, $reparto['seReparte'], $reparto['datos']);

        return view('turnos-extra.show-mun', $base + $reparto + [
            'g' => $g, 'avisoPreferencias' => RepartoExtraService::avisoPreferencias($candidatos, $reparto['preferencias']),
            'semana' => self::semana($request, substr($t->fecha_inicio, 0, 10), substr($t->fecha_fin, 0, 10)),
            't' => $t, 'insc' => $insc, 'item' => $this->itemMun($t, $insc, (int) $u->id), 'candidatos' => $candidatos, 'stats' => $stats,
            'mia' => $mia, 'estado' => $estado, 'noTocado' => app(AvisosTurnosExtraService::class)->noTocado($g, (int) $u->id),
            'miBloqueo' => $puedeApuntarse ? $this->mun->motivoNoPuedeApuntarse($t, $u) : null,
            'empezado' => $empezado,
            'plazoAbierto' => $plazoAbierto, 'puedeCerrarPlazo' => $this->mun->puedeCrear($u),
            'delPlazo' => $plazoAbierto && $estado === 'abierto' && $this->mun->puedeCrear($u) ? $this->reparto->abiertas()->where('periodo', $g['periodo'])->count() : 0,
            'puedeReanunciar' => $this->mun->puedeAsignar($u) && $this->mun->sePuedeReanunciar($t), 'plazasLibres' => $this->mun->plazasLibres($t),
            'nums' => self::nums($insc->pluck('policia_id')->merge($insc->pluck('asignado_por_id'))->merge($insc->pluck('tocaba_id'))->push($t->creado_por_id)),
        ]);
    }

    /**
     * Lo que la ficha enseña del reparto a quien asigna: a quién le toca, qué prefiere cada apuntado y qué conviene mirar antes de darlo.
     *
     * @param  array<string, mixed>  $g
     * @param  array<int, array<string, float>>  $stats
     * @return array<string, mixed>
     */
    private function repartoDe(array $g, array $stats, bool $puedeAsignar, bool $empezado): array
    {
        $plazoTerminado = RepartoExtraService::plazoTerminado($g);
        $abierto = $puedeAsignar && $g['estado'] === 'abierto' && ! $empezado;
        $anio = (int) substr($g['fecha'], 0, 4);
        $estado = $abierto && $plazoTerminado ? $this->reparto->estado($anio, $stats, periodo: $g['periodo']) : null;

        return ['seReparte' => $estado !== null, 'datos' => $estado['datos'] ?? null, 'plazoTerminado' => $plazoTerminado, 'esteReparto' => ['anio' => $anio, 'periodo' => $g['periodo']],
            'repartoSiguiente' => $estado['siguiente'] ?? null, 'preferencias' => $abierto ? $this->reparto->preferenciasEn($g, $estado['abiertas'] ?? null) : [],
            'pierde' => $estado ? $this->reparto->pierdeSiSeLeDa($estado, $g['clave']) : [],
            'sinNinguno' => $estado ? $this->reparto->dejaSinNinguno($estado)[$g['clave']] ?? null : null];
    }

    /** «Quién puede hacerlo» de un turno abierto: la lista que se abre debajo de su fila en «Turnos abiertos». */
    public function quienPuede(Request $request, string $ref)
    {
        abort_unless(TurnoExtraService::puedeApuntarOtros($request->user()), 403);
        // Sin JavaScript se va a la ficha, donde también se apunta a un agente.
        if (! $request->ajax()) {
            return redirect()->to(route('turnos-extra.show', $ref).'#apuntar-agente');
        }
        [$origen, $id] = self::ref($ref);
        $g = $this->reparto->grupo($origen === 'local' ? $id : -$id) ?? abort(404);

        return view('turnos-extra._quien-puede', $this->reparto->quienPuede($g) + ['ref' => $ref, 'anio' => (int) substr($g['fecha'], 0, 4),
            'abierto' => $g['estado'] === 'abierto' && TurnoExtraService::plazoAbierto($g['limite'])]);
    }

    public function edit(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        if ($origen === 'local') {
            if (! $this->local->puedeEliminar($u)) {
                return redirect()->route('turnos-extra.show', $ref)->withErrors(['permiso' => 'Solo el administrador o un responsable del cuadrante pueden editar turnos extra.']);
            }
            $g = $this->local->grupo($id) ?? abort(404);
            $rango = preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', $g['turno'], $m);
            $d = ['municipio' => 'Sa Pobla', 'modalidad' => $rango ? 'rango' : 'turno12', 'fecha' => $g['fecha'], 'turno' => $rango ? null : $g['turno'],
                'hora_inicio' => $m[1] ?? null, 'hora_fin' => $m[2] ?? null, 'plazas' => $g['plazasTotales'], 'motivo' => $g['motivo'], 'urgente' => $g['urgente'], 'limite' => $g['limite']];
        } else {
            if (! $this->mun->puedeCrear($u)) {
                return redirect()->route('turnos-extra.show', $ref)->withErrors(['permiso' => 'Solo el administrador o un responsable del cuadrante pueden editar turnos extra.']);
            }
            $t = $this->mun->find($id) ?? abort(404);
            $d = ['municipio' => $t->municipio, 'modalidad' => 'rango', 'fecha' => substr($t->fecha_inicio, 0, 10), 'fecha_fin' => substr($t->fecha_fin, 0, 10),
                'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin, 'plazas' => $t->plazas, 'motivo' => $t->detalle, 'urgente' => (bool) $t->urgente, 'limite' => $t->inscripcion_hasta];
        }
        if (! empty($d['limite'])) {
            $d['inscripcion_hasta'] = (new \DateTimeImmutable($d['limite']))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i');
        }

        return view('turnos-extra.form', ['modo' => 'editar', 'd' => $d, 'puedeMunicipal' => false, 'origen' => $origen, 'ref' => $ref]);
    }

    public function update(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $d = $this->datos($request);
        if ($origen === 'local') {
            $ref = 'local-'.$this->local->actualizar($request->user(), $id, $d);
        } else {
            $this->mun->actualizar($request->user(), $id, self::datosMunicipal($d));
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', 'Turno extra actualizado.');
    }

    private const APUNTADO = 'Agente apuntado. Se le ha avisado y se asignará por prioridad entre los apuntados, como si se hubiera apuntado él.';

    private const ANULADA = 'Asignación anulada. La plaza ha quedado libre y no se ha avisado a nadie: si quieres que la plantilla se apunte, pulsa «Avisar de nuevo a la plantilla».';

    private const PLAZO_CERRADO = 'Plazo cerrado, con todos los turnos que acababan a la vez. Se ha avisado a los apuntados. Ya puedes repartirlo.';

    /** Acciones POST sobre una convocatoria; los errores de negocio vuelven al detalle. */
    public function accion(Request $request, string $ref, string $accion)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        $pid = (int) $request->input('policia_id');
        $acciones = $origen === 'local' ? [
            'apuntarse' => [fn () => $this->local->inscribirse($u, $id), 'Te has apuntado. Se asignará por prioridad entre los apuntados.'],
            'desapuntarse' => [fn () => $this->local->cancelarInscripcion($u, $id), 'Ya no estás apuntado a este turno.'],
            'apuntar' => [fn () => $this->local->inscribirEnNombreDe($u, $id, $pid), self::APUNTADO],
            'asignar' => [fn () => $this->local->asignar($u, $id, $pid, $request->boolean('manual'), $request->boolean('forzar'), mb_substr(trim((string) $request->input('motivo')), 0, 500)), 'Plaza asignada.'],
            'desasignar' => [fn () => $this->local->desasignar($u, $this->plazaDe($id, (int) $request->input('vacante_id')), $request->boolean('deshacer')), self::ANULADA],
            'reanunciar' => [fn () => $this->local->reanunciar($u, $id, $request->input('inscripcion_hasta')), 'Se ha avisado de nuevo a la plantilla para que se apunte.'],
            'cubrir' => [fn () => $this->local->cubrir($u, $id), 'Turno extra marcado como cubierto.'],
            'cerrarplazo' => [fn () => $this->local->cerrarPlazo($u, $id), self::PLAZO_CERRADO],
            'intercambiar' => [fn () => $this->local->intercambiar($u, $this->plazaDe($id, (int) $request->input('vacante_id')), (int) $request->input('otra_id')), 'Intercambio realizado.'],
            'eliminar' => [fn () => $this->local->eliminar($u, $id), null],
        ] : [
            'apuntarse' => [fn () => $this->mun->inscribirse($u, $id), 'Te has apuntado. Se asignará por prioridad entre los apuntados.'],
            'desapuntarse' => [fn () => $this->mun->cancelarInscripcion($u, $id), 'Ya no estás apuntado a este turno.'],
            'apuntar' => [fn () => $this->mun->inscribirEnNombreDe($u, $id, $pid), self::APUNTADO],
            'asignar' => [fn () => $request->boolean('manual')
                ? $this->mun->asignarManual($u, $id, $pid, $request->boolean('forzar'))
                : $this->mun->asignar($u, $this->mun->inscripcionDe($id, $pid), mb_substr(trim((string) $request->input('motivo')), 0, 500)), 'Plaza asignada.'],
            'desasignar' => [fn () => $this->mun->desasignar($u, $this->inscripcionDe($id, (int) $request->input('inscripcion_id')), $request->boolean('deshacer')), self::ANULADA],
            'reanunciar' => [fn () => $this->mun->reanunciar($u, $id, $request->input('inscripcion_hasta')), 'Se ha avisado de nuevo a la plantilla para que se apunte.'],
            'rechazar' => [fn () => $this->mun->rechazar($u, $this->inscripcionDe($id, (int) $request->input('inscripcion_id'))), 'Inscripción rechazada.'],
            'cubrir' => [fn () => $this->mun->cubrir($u, $id), 'Turno extra marcado como cubierto.'],
            'cerrar' => [fn () => $this->mun->cerrar($u, $id), 'Convocatoria cerrada.'],
            'cerrarplazo' => [fn () => $this->mun->cerrarPlazo($u, $id), self::PLAZO_CERRADO],
        ];
        [$fn, $ok] = $acciones[$accion] ?? abort(404);
        // «Apuntar» desde «Quién puede hacerlo»: se queda en «Turnos abiertos», con la lista de ese turno abierta.
        $enAbiertos = $accion === 'apuntar' && $request->input('volver') === 'abiertos'
            ? redirect()->to(route('turnos-extra.index').'#card-plazo')->with('te_quien', $ref) : null;
        try {
            $r = $fn();
        } catch (ErrorNegocio $e) {
            return $enAbiertos ? $enAbiertos->withErrors(['plazo' => $e->getMessage()])
                : redirect()->route('turnos-extra.show', $ref)->withErrors(['turno' => $e->getMessage()])->withInput();
        }
        if ($enAbiertos) {
            return $enAbiertos->with('status', $ok);
        }
        if ($accion === 'apuntarse' && ($numero = $this->reparto->avisoNumero($u, (bool) $r, [$origen === 'local' ? $id : -$id]))) {
            $ok .= ' '.$numero.' Lo tienes en «Turnos extra», debajo de tu orden de ese plazo.';
        }
        if (in_array($accion, ['asignar', 'cubrir'], true)) {
            $ok .= $this->avisarSinTurno($origen === 'local' ? $id : -$id);
        }
        // «Quitarme» desde la pantalla del agente: se queda en ella, en sus turnos.
        if ($accion === 'desapuntarse' && $request->input('volver') === 'mis') {
            return redirect()->to(route('turnos-extra.index').($request->filled('periodo') ? '#te-plazo-'.(int) $request->input('periodo') : '#te-abiertos'))->with('status', $ok);
        }
        if ($accion === 'eliminar') {
            return redirect()->route('turnos-extra.index')->with('status', "Turno extra eliminado ({$r['eliminadas']} plaza(s); {$r['desasignados']} asignación(es) anulada(s)).");
        }
        // «Deshacer» desde el reparto: volver allí.
        $volverAnio = (int) $request->input('volver_anio');
        if ($accion === 'desasignar' && $volverAnio > 0) {
            return redirect()->route('turnos-extra.reparto', array_filter(['anio' => $volverAnio, 'periodo' => (int) $request->input('volver_periodo')]))->with('status', 'Asignación deshecha: la plaza vuelve a estar libre y el agente sigue apuntado.');
        }
        if ($accion === 'asignar' && $pid) {
            session()->flash('deshacer', $this->deshacerAsignacion($origen === 'local' ? $id : -$id, $pid));
        }
        // Tras desasignar, la plaza puede haberse borrado: volver por otra del mismo turno.
        if ($origen === 'local' && ! DB::table(TurnoExtraService::TABLA)->where('id', $id)->exists()) {
            $g = $this->local->grupoDe((string) $request->input('_fecha'), (string) $request->input('_turno'));
            if (! $g) {
                return redirect()->route('turnos-extra.index')->with('status', $ok);
            }
            $ref = "local-{$g['rep']}";
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', $ok);
    }

    /**
     * Si con ese turno se acaba el reparto, avisa a los que no les ha tocado y lo dice.
     *
     * @param  int  $rep  la plaza o, de otro municipio, el id del turno en negativo
     */
    private function avisarSinTurno(int $rep): string
    {
        $g = $this->reparto->grupo($rep);

        return $g && $this->avisosExtra->alAsignar((int) $g['periodo'], (int) substr($g['fecha'], 0, 4)) ? ' También se ha avisado a los apuntados que no lo tienen.' : '';
    }

    /** La plaza tiene que ser de la misma convocatoria que la URL. */
    private function plazaDe(int $repId, int $vacanteId): int
    {
        $a = DB::table(TurnoExtraService::TABLA)->where('id', $repId)->first(['fecha', 'turno']);
        $b = DB::table(TurnoExtraService::TABLA)->where('id', $vacanteId)->first(['fecha', 'turno']);
        if (! $a || ! $b || $a->fecha !== $b->fecha || $a->turno !== $b->turno) {
            throw new ErrorNegocio('Plaza no encontrada en este turno extra.');
        }

        return $vacanteId;
    }

    /** La inscripción tiene que pertenecer a este turno (evita manipular otro desde la URL). */
    private function inscripcionDe(int $turnoId, int $inscripcionId): int
    {
        if (! DB::table(TurnoMunicipalService::I)->where('id', $inscripcionId)->where('turno_municipal_id', $turnoId)->exists()) {
            throw new ErrorNegocio('Inscripción no encontrada.');
        }

        return $inscripcionId;
    }

    /** Sugerencias de turnos extra para cubrir vacaciones aprobadas. */
    public function vacaciones(Request $request)
    {
        if (! $this->local->puedeGestionar($request->user())) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'No tienes permiso para crear turnos extra.']);
        }
        $desde = (string) $request->query('desde', Fechas::hoy());
        $hasta = (string) $request->query('hasta', date('Y-m-d', strtotime(Fechas::hoy().' +30 days')));
        try {
            $r = $this->local->sugerenciasVacaciones($desde, $hasta);
        } catch (ErrorNegocio $e) {
            $r = ['sugerencias' => [], 'sinIdentificar' => 0, 'error' => $e->getMessage()];
        }

        return view('turnos-extra.vacaciones', $r + ['desde' => $desde, 'hasta' => $hasta, 'hoy' => Fechas::hoy()]);
    }

    /** Crea el turno extra de una vacación, un AP, un día de compensación, una baja o un permiso ya aprobado. */
    public function publicarCobertura(Request $request)
    {
        $d = $request->validate([
            'tipo' => ['required', 'in:vacaciones,ap,compensacion,baja,permiso'],
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'in:dia,noche'],
            'policia_id' => ['required', 'integer'],
        ]);
        try {
            $this->local->publicarCobertura($request->user(), $d['tipo'], $d['fecha'], $d['turno'], (int) $d['policia_id'], $request->input('inscripcion_hasta'));
        } catch (ErrorNegocio $e) {
            return redirect()->route('turnos-extra.index')->withErrors(['cobertura' => $e->getMessage()]);
        }
        $etiq = ['vacaciones' => 'vacaciones', 'ap' => 'AP', 'compensacion' => 'compensación', 'baja' => 'una baja', 'permiso' => 'un permiso'][$d['tipo']];

        return redirect()->route('turnos-extra.index')->with('status', 'Turno extra publicado el '.Fechas::corta($d['fecha']).' ('.CuadranteMensual::labelTurno($d['turno']).") para cubrir {$etiq}.");
    }

    public function publicarVacacion(Request $request)
    {
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'turno' => ['required', 'in:dia,noche'], 'policia_id' => ['required', 'integer']]);
        $volver = redirect()->route('turnos-extra.vacaciones', $request->only('desde', 'hasta'));
        try {
            $this->local->publicarVacacion($request->user(), $d['fecha'], $d['turno'], (int) $d['policia_id'], $request->input('inscripcion_hasta'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['vac' => $e->getMessage()]);
        }

        return $volver->with('status', 'Turno extra publicado el '.Fechas::corta($d['fecha']).' ('.CuadranteMensual::labelTurno($d['turno']).').');
    }
}
