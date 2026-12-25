<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\Fechas;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inicio de quien gestiona el cuadrante: la dotación de hoy y los próximos días frente al mínimo,
 * y las alertas de lo que pide actuar (con un enlace a donde se resuelve).
 */
class PanelInicioService
{
    /** Por qué un agente programado no cuenta en la dotación. */
    public const MOTIVOS = ['ap' => 'AP', 'vacaciones' => 'vacaciones', 'baja' => 'baja', 'compensacion' => 'compensación', 'permiso' => 'permiso', 'tutor' => 'policía tutor'];

    /**
     * Meses que han leído las alertas, por «AAAA-MM»: la dotación los aprovecha en lugar de volver a la base.
     *
     * @var array<string, array<string, mixed>>
     */
    private array $vistasLeidas = [];

    public function __construct(private CuadranteRepository $cuadrante, private TurnoExtraService $turnosExtra, private Reglas $reglas) {}

    /** Ve el panel quien ajusta el cuadrante o revisa la dotación para publicar turnos extra. */
    public function puedeVer(Policia $u): bool
    {
        return CuadranteAdminService::puedeAjustar($u) || $this->turnosExtra->puedeEnlaceDotacion($u);
    }

    /**
     * Primer día desde el que enseñar la dotación: hoy, o, si hoy aún no hay cuadrante de nadie, el primer día que lo
     * tiene (p. ej. en diciembre, cuando el cuadrante empieza en enero). Sin ningún cuadrante futuro, hoy.
     */
    public function inicioDotacion(): string
    {
        $hoy = Fechas::hoy();
        if (DB::table('app_cuadrante_dias')->where('fecha', $hoy)->exists()) {
            return $hoy;
        }
        $primero = DB::table('app_cuadrante_dias')->where('fecha', '>', $hoy)->min('fecha');

        return $primero ? substr((string) $primero, 0, 10) : $hoy;
    }

    /**
     * Dotación de Día y Tarde día a día desde inicioDotacion() (hoy, o el primer día con cuadrante).
     *
     * @return list<array{fecha: string, esHoy: bool, festivo: ?string, turnos: array<string, array{disponibles: int, minimo: int, estado: string, faltan: list<string>, publicadas: int}>, convocatorias: list<array<string, mixed>>}>
     */
    public function dotacion(int $dias = 8): array
    {
        $hoy = Fechas::hoy();
        $desde = $this->inicioDotacion();
        $fin = (new DateTimeImmutable($desde))->modify('+'.($dias - 1).' days')->format('Y-m-d');
        $columnas = [];
        $numeros = [];
        foreach (array_unique([substr($desde, 0, 7), substr($fin, 0, 7)]) as $ym) {
            $vista = $this->vistasLeidas[$ym] ?? $this->cuadrante->vistaMensual((int) substr($ym, 0, 4), (int) substr($ym, 5, 2), $hoy);
            foreach ($vista['filas'] as $fila) {
                $numeros[(int) $fila['policiaId']] = $fila['numeroInterno'] ?? '';
            }
            foreach ($vista['columnas'] as $col) {
                if ($col['fecha'] >= $desde && $col['fecha'] <= $fin) {
                    $columnas[$col['fecha']] = $col;
                }
            }
        }
        $publicadas = $this->plazasAbiertas($desde, $fin);
        $convocatorias = $this->convocatoriasPorDia($desde, $fin);

        $salida = [];
        foreach ($columnas as $fecha => $col) {
            $turnos = [];
            foreach (['dia', 'noche'] as $turno) {
                $t = $col['dotacion']['totales'][$turno] ?? null;
                if (! $t) {
                    continue;
                }
                $turnos[$turno] = [
                    'disponibles' => $t['disponibles'],
                    'minimo' => $t['minimo'],
                    // En Inicio solo dos colores: verde si llega al mínimo, rojo si no.
                    'estado' => $t['disponibles'] < $t['minimo'] ? 'bajo' : 'ok',
                    'faltan' => array_map(fn ($a) => 'Nº '.($numeros[$a['policiaId']] ?? $a['policiaId']).' ('.(self::MOTIVOS[$a['tipo']] ?? $a['tipo']).')', $t['ausentes']),
                    'publicadas' => $publicadas["{$fecha}|{$turno}"] ?? 0,
                ];
            }
            $salida[] = ['fecha' => $fecha, 'esHoy' => $fecha === $hoy, 'festivo' => $this->reglas->etiquetaDiaEspecial($fecha), 'turnos' => $turnos,
                'convocatorias' => $convocatorias[$fecha] ?? []];
        }

        return $salida;
    }

    /**
     * Turnos extra publicados de cada día (para la ventana «i» del panel): turno, plazas, apuntados, plazo y estado.
     *
     * @return array<string, list<array{turno: string, letra: string, motivo: string, quedan: int, totales: ?int, apuntados: list<string>,
     *     asignados: list<string>, limite: ?string, plazoAbierto: bool, estado: string, abierta: bool, url: string}>>
     */
    public function convocatoriasPorDia(string $desde, string $hasta): array
    {
        $plazas = DB::table(TurnoExtraService::TABLA)->whereBetween('fecha', [$desde, $hasta])->orderBy('fecha')->orderBy('id')->get();
        $grupos = $plazas->groupBy(fn ($v) => substr((string) $v->fecha, 0, 10).'|'.$v->turno)->map(fn ($vs) => $this->turnosExtra->armar($vs->values()));
        $asignadosIds = $grupos->flatMap(fn ($g) => $g['asignadas']->pluck('policia_asignado_id'))->map(fn ($id) => (int) $id)->unique()->all();
        $agentes = Policia::query()->whereIn('id', $asignadosIds)->get()->keyBy('id');
        $etiqueta = fn (Policia $p) => 'Nº '.($p->numero_interno ?: $p->username).($p->nombre ? ' · '.$p->nombre : '');

        $out = [];
        foreach ($grupos->sortBy(fn ($g) => $g['fecha'].'|'.(CuadranteMensual::normalizar($g['turno']) === 'dia' ? 0 : 1)) as $g) {
            $abierta = $g['estado'] === 'abierto';
            $plazoAbierto = TurnoExtraService::plazoAbierto($g['limite']);
            $out[$g['fecha']][] = [
                'turno' => CuadranteMensual::labelTurno($g['turno']),
                'letra' => CuadranteMensual::codigo($g['turno']),
                'motivo' => (string) $g['motivo'],
                'quedan' => $g['pendientes']->count(),
                'totales' => $g['plazasTotales'],
                'apuntados' => $abierta ? $this->turnosExtra->inscritos($g)->map(fn ($i) => $etiqueta($i->policia))->values()->all() : [],
                'asignados' => $g['asignadas']->map(fn ($v) => $agentes->get((int) $v->policia_asignado_id))->filter()->map($etiqueta)->values()->all(),
                'limite' => $g['limite'] ? (new DateTimeImmutable($g['limite']))->setTimezone(Fechas::tz())->format('d/m/Y H:i') : null,
                'plazoAbierto' => $plazoAbierto,
                'estado' => ! $abierta ? 'Cubierto' : ($plazoAbierto ? 'Plazo para apuntarse abierto' : 'Plazo cerrado: falta repartir'),
                'abierta' => $abierta,
                'url' => route('turnos-extra.show', 'local-'.$g['rep']),
            ];
        }

        return $out;
    }

    /** ok (sobra al menos uno), justo (en el mínimo) o bajo (por debajo). */
    public static function estado(int $disponibles, int $minimo): string
    {
        return $disponibles < $minimo ? 'bajo' : ($disponibles === $minimo ? 'justo' : 'ok');
    }

    /**
     * Lo que pide actuar a este usuario, con su número y a dónde ir. Solo lo que tiene algo pendiente.
     *
     * @param  array<string, int>  $pendientesPorTipo  pendientes de su bandeja por tipo
     * @return list<array{num: int, texto: string, url: string, urgente: bool, cuadre?: bool, detalle?: list<string>, aviso?: list<string>}>
     */
    public function alertas(Policia $u, array $pendientesPorTipo = []): array
    {
        $alertas = [];
        // rescue: justo después de desplegar, la tabla puede no existir todavía.
        if ($u->isAdmin() && ($copia = rescue(fn () => app(CopiaBaseService::class)->aviso()))) {
            $alertas[] = $copia + ['url' => route('copias-base'), 'urgente' => true];
        }
        $puedeRepartir = $this->turnosExtra->puedeAsignar($u);
        $reparto = app(RepartoExtraService::class);
        $repartir = $puedeRepartir ? (int) collect($reparto->anios())->sum('repartibles') : 0;
        // Los que se acercan sin nadie asignado, con el plazo abierto o ya terminado: resaltados en su recuadro.
        $cercanos = $puedeRepartir || $this->turnosExtra->puedeEnlaceDotacion($u) ? RepartoExtraService::cercanosSinAsignar($reparto->abiertas()) : [];
        $nCercanos = (int) array_sum(array_column($cercanos, 'turnos'));
        $aviso = array_column($cercanos, 'texto');
        if ($this->turnosExtra->puedeEnlaceDotacion($u)) {
            $vistas = $this->turnosExtra->vistasConCuadrante();
            $this->vistasLeidas = array_column($vistas, null, 'mes');
            $cubrir = collect($this->turnosExtra->turnosPorCubrir($vistas));
            $porPublicar = $cubrir->where('pendientes', '>', 0)->count();
            $convocados = $cubrir->filter(fn ($t) => $t['pendientes'] === 0 && $t['publicadas'] > 0)->count();
            // Lo mismo que la primera casilla de Gestión de turnos extra: para cuadrar con las ausencias.
            $cuadre = TurnoExtraService::cuadre($cubrir->all());
            $alertas[] = ['num' => $cuadre['faltan'], 'texto' => 'policías faltan en turnos bajo mínimo', 'url' => route('turnos-extra.index').'#te-cuadre',
                'urgente' => false, 'cuadre' => true,
                'detalle' => array_values(array_filter(["{$cuadre['porPublicar']} plazas por publicar · {$cuadre['convocadas']} convocadas sin asignar", $cuadre['texto']]))];
            $alertas[] = ['num' => $porPublicar, 'texto' => $porPublicar === 1 ? 'turno bajo mínimo sin publicar' : 'turnos bajo mínimo sin publicar',
                'url' => route('turnos-extra.index').'#card-por-cubrir', 'urgente' => true];
            // Convocados sin asignar y listos para repartir son casi siempre los mismos: una sola tarjeta.
            // Si ya hay para repartir, lleva al reparto; si aún están en plazo, a los convocados.
            $n = max($convocados, $repartir, $nCercanos);
            $texto = $n === 1 ? 'turno convocado sin asignar' : 'turnos convocados sin asignar';
            if ($repartir > 0 && $repartir !== $n) {
                $texto .= " ({$repartir} ".($repartir === 1 ? 'listo' : 'listos').' para repartir)';
            } elseif ($repartir > 0) {
                $texto .= ', listos para repartir';
            }
            $alertas[] = ['num' => $n, 'texto' => $texto, 'aviso' => $aviso,
                'url' => $repartir > 0 ? route('turnos-extra.reparto') : route('turnos-extra.index').'#card-plazo', 'urgente' => false];
        } elseif ($puedeRepartir) {
            $alertas[] = ['num' => $repartir, 'aviso' => $aviso, 'texto' => $repartir === 1 ? 'turno listo para repartir' : 'turnos listos para repartir', 'url' => route('turnos-extra.reparto'), 'urgente' => false];
        }
        if ($this->turnosExtra->puedeGestionar($u)) {
            $hojas = DB::table('app_hojas_horas_extra')->where('estado', 'enviada')->count();
            $alertas[] = ['num' => $hojas, 'texto' => $hojas === 1 ? 'hoja de horas extra por procesar' : 'hojas de horas extra por procesar', 'url' => route('hojas.pendientes'), 'urgente' => false];
        }
        $vacaciones = $pendientesPorTipo['vacaciones'] ?? 0;
        $alertas[] = ['num' => $vacaciones, 'texto' => $vacaciones === 1 ? 'solicitud de vacaciones por resolver' : 'solicitudes de vacaciones por resolver',
            'url' => route('vacaciones.planificacion'), 'urgente' => false];

        return array_values(array_filter($alertas, fn ($a) => $a['num'] > 0));
    }

    /**
     * Plazas de turno extra ya publicadas y sin asignar, por «fecha|turno».
     *
     * @return array<string, int>
     */
    private function plazasAbiertas(string $desde, string $hasta): array
    {
        $out = [];
        foreach (DB::table(TurnoExtraService::TABLA)->whereNull('policia_asignado_id')->whereBetween('fecha', [$desde, $hasta])->get(['fecha', 'turno', 'cubierto_manual']) as $v) {
            if (in_array($v->cubierto_manual, [true, 't', 1, '1'], true)) {
                continue;
            }
            $clave = substr((string) $v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno);
            $out[$clave] = ($out[$clave] ?? 0) + 1;
        }

        return $out;
    }
}
