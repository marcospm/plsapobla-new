<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Avisos de los turnos extra (campana y móvil). Cada mañana: el recordatorio de la víspera y, a quien reparte, que ha terminado un
 * plazo. Al terminar un reparto: a quien no le ha tocado un turno ya cubierto (también de otros municipios); si se deja a medias,
 * los ya cubiertos se avisan a la mañana siguiente. Cada aviso sale una sola vez.
 */
class AvisosTurnosExtraService
{
    /** Días hacia atrás que se miran, por si algún día no se lanzó la tarea. */
    private const DIAS = 3;

    /** Minutos sin cambios para dar por buena una asignación (da tiempo a «Deshacer»). */
    private const MARGEN = 30;

    public function __construct(private RepartoExtraService $reparto, private PeriodosExtraService $periodos, private TurnoExtraService $te, private TurnoMunicipalService $municipal, private Avisos $avisos, private AppState $state) {}

    /** @return array{recordatorios: int, noAsignados: int, finDePlazo: int} avisos enviados de cada tipo */
    public function enviar(): array
    {
        if (! $this->state->moduloVisible('turnosExtra')) {
            return ['recordatorios' => 0, 'noAsignados' => 0, 'finDePlazo' => 0];
        }

        $this->periodos->guardarCopias();

        return ['recordatorios' => $this->recordarPlazo(), 'noAsignados' => $this->avisarNoAsignados(), 'finDePlazo' => $this->avisarFinDePlazo()];
    }

    private static function unaVez(string $clave): bool
    {
        return Cache::add("turnos-extra:{$clave}", true, now()->addDays(60));
    }

    /**
     * La víspera de que acabe un plazo, avisa (campana y móvil) a los apuntados que no han dicho con cuántos turnos de ese plazo
     * se conforman o tienen alguno sin ordenar. Una sola vez por agente y plazo, aunque se lance más veces.
     *
     * @return int a cuántos agentes se ha avisado
     */
    private function recordarPlazo(): int
    {
        $manana = now(Fechas::tz())->addDay()->format('Y-m-d');
        $grupos = $this->reparto->abiertas()->filter(fn (array $g) => $g['limite'] && TurnoExtraService::diaDelPlazo($g['limite']) === $manana);
        $avisados = 0;
        foreach ($this->te->agentesApuntados($grupos) as $pid => $agente) {
            $avisado = false;
            foreach ($this->reparto->porPeriodo($agente, $this->reparto->miLista($agente)) as $p) {
                $falta = array_filter([
                    $p['sinOrdenar'] ? 'ordenar '.($p['sinOrdenar'] === 1 ? '1 turno' : "{$p['sinOrdenar']} turnos") : null,
                    $p['sinContestar'] ? 'decir con cuántos te conformas' : null,
                ]);
                if (! $falta || TurnoExtraService::diaDelPlazo($p['limite']) !== $manana || ! self::unaVez("recordatorio:{$pid}:{$manana}:{$p['periodo']}")) {
                    continue;
                }
                $hora = (new DateTimeImmutable($p['limite']))->setTimezone(Fechas::tz())->format('H:i');
                $this->avisos->campana((int) $pid, 'info', 'Turnos extra de '.RepartoExtraService::nombreMeses($p['lista']->pluck('g'))." a los que te puedes apuntar hasta mañana a las {$hora}"
                    .': te falta '.implode(' y ', $falta).'.', '/turnos-extra#te-periodo-'.$p['periodo'], 'turnos-extra');
                $avisado = true;
            }
            $avisados += $avisado ? 1 : 0;
        }

        return $avisados;
    }

    /**
     * Tras asignar: si en ese reparto ya no queda a quién darle nada, avisa en el momento a los que no les ha tocado. Un fallo al
     * avisar no estropea la asignación, que ya está hecha.
     *
     * @return int a cuántos agentes se ha avisado
     */
    public function alAsignar(int $periodo, int $anio): int
    {
        try {
            return $this->reparto->estado($anio, periodo: $periodo)['siguiente'] === null ? $this->avisarNoAsignados([$periodo, $anio]) : 0;
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * A quien se apuntó a un turno que ya se ha cubierto y no le ha tocado: un solo aviso con todos los suyos. El motivo se ve al abrirlo.
     *
     * @param  array{int, int}|null  $reparto  periodo y año del reparto que acaba de terminar; null: todos los de hace un rato
     */
    private function avisarNoAsignados(?array $reparto = null): int
    {
        $desde = now()->subDays(self::DIAS)->format('Y-m-d H:i:s');
        $hasta = now()->subMinutes($reparto ? 0 : self::MARGEN)->format('Y-m-d H:i:s');
        $deOtro = fn (array $g): bool => $reparto !== null && [(int) $g['periodo'], (int) substr($g['fecha'], 0, 4)] !== $reparto;
        $turnos = DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', Fechas::hoy())->where('asignado_en', '>=', $desde)
            ->orderBy('fecha')->distinct()->get(['fecha', 'turno']);
        /** @var array<int, list<array<string, mixed>>> $suyos */
        $suyos = [];
        foreach ($turnos as $t) {
            $g = $this->te->grupoDe(substr((string) $t->fecha, 0, 10), (string) $t->turno);
            $ultima = self::ultimaPlaza($g);
            if ($g['estado'] !== 'cubierto' || ! $ultima || $ultima->asignado_en > $hasta || $deOtro($g)) {
                continue;
            }
            foreach (self::sinTurno($g) as $pid) {
                if (self::unaVez("no-asignado:{$pid}:{$g['fecha']}:{$g['turno']}")) {
                    $suyos[$pid][] = $g;
                }
            }
        }
        foreach (DB::table(TurnoMunicipalService::T)->where('fecha_inicio', '>=', Fechas::hoy())->orderBy('fecha_inicio')->get() as $t) {
            $inscripciones = $this->municipal->inscripciones((int) $t->id);
            $cuando = $t->cubierto_en ?? $inscripciones->where('estado', 'asignado')->max('asignado_en');
            if (! TurnoMunicipalService::cubierto($t, $inscripciones) || ! $cuando || $cuando < $desde || $cuando > $hasta) {
                continue;
            }
            $g = TurnoMunicipalService::armar($t, $inscripciones);
            if ($deOtro($g)) {
                continue;
            }
            foreach ($inscripciones->where('estado', 'inscrito') as $i) {
                if (self::unaVez("no-asignado-mun:{$i->policia_id}:{$t->id}")) {
                    $suyos[(int) $i->policia_id][] = $g;
                }
            }
        }
        $activos = Policia::query()->whereIn('id', array_keys($suyos))->where('activo', true)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->pluck('id');
        foreach ($activos as $pid) {
            $gs = collect($suyos[(int) $pid])->sortBy('fecha')->values();
            $this->avisos->campana((int) $pid, 'info', self::textoNoAsignado($gs), $gs->count() === 1 ? '/turnos-extra/'.$gs[0]['ref'] : '/turnos-extra#no-te-han-tocado', 'turnos-extra');
        }

        return $activos->count();
    }

    /**
     * «No te ha tocado el turno extra del martes 26 de enero, Tarde. Es para el Nº 80.» Si son varios, uno por línea.
     *
     * @param  Collection<int, array<string, mixed>>  $gs
     */
    private static function textoNoAsignado(Collection $gs): string
    {
        $dia = fn (array $g, bool $conMes) => Str::before(Fechas::conDia($g['fecha']), ' ').' '.(int) substr($g['fecha'], 8, 2)
            .($conMes ? ' de '.mb_strtolower(CuadranteMensual::MESES[(int) substr($g['fecha'], 5, 2)]) : '');
        if ($gs->count() === 1) {
            $quien = self::quienLoTiene($gs[0]);

            return 'No te ha tocado el turno extra del '.$dia($gs[0], true).', '.self::turnoCorto($gs[0]).'.'.($quien !== '' ? " Es para {$quien}." : '');
        }
        $variosMeses = $gs->map(fn (array $g) => substr($g['fecha'], 0, 7))->unique()->count() > 1;

        return "No te han tocado estos turnos extra a los que te apuntaste:\n".$gs->map(function (array $g) use ($dia, $variosMeses) {
            $quien = self::quienLoTiene($g);

            return '- '.Str::ucfirst($dia($g, $variosMeses)).', '.self::turnoCorto($g).($quien !== '' ? ": para {$quien}" : '');
        })->implode("\n");
    }

    /** «Día», «Tarde», «de 16:00 a 20:00» y, si no es de Sa Pobla, con el municipio. */
    private static function turnoCorto(array $g): string
    {
        $nombre = match (CuadranteMensual::normalizar($g['turno'])) {
            'dia' => 'Día',
            'noche' => 'Tarde',
            default => preg_match('/(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $g['turno'], $m) ? "de {$m[1]} a {$m[2]}" : CuadranteMensual::labelTurno($g['turno']),
        };

        return $nombre.($g['municipio'] ? " en {$g['municipio']}" : '');
    }

    /**
     * «el Nº 80» o «los Nº 75 y 80»; vacío si se dio por cubierto sin asignar a nadie.
     *
     * @param  Collection<int, Policia>|null  $agentes  por id, si ya se han leído
     */
    private static function quienLoTiene(array $g, ?Collection $agentes = null): string
    {
        $ids = $g['asignadas']->pluck('policia_asignado_id')->map(fn ($i) => (int) $i)->unique();
        $suyos = $agentes ? $ids->map(fn (int $i) => $agentes->get($i))->filter() : ($ids->isEmpty() ? collect() : Policia::query()->whereIn('id', $ids)->get());
        $nums = $suyos->map(fn (Policia $p) => (string) ($p->numero_interno ?: $p->id))->sort(SORT_NATURAL)->values();

        return match ($nums->count()) {
            0 => '',
            1 => "el Nº {$nums[0]}",
            default => 'los Nº '.$nums->join(', ', ' y '),
        };
    }

    private static function ultimaPlaza(array $g): ?object
    {
        return $g['asignadas']->sortBy('asignado_en')->last();
    }

    /**
     * Los que siguen apuntados a un turno de Sa Pobla ya cubierto y no lo tienen.
     *
     * @return list<int>
     */
    private static function sinTurno(array $g): array
    {
        $ultima = self::ultimaPlaza($g);

        return $ultima ? array_values(array_diff(TurnoExtraService::apuntadosEn($ultima), $g['asignadas']->pluck('policia_asignado_id')->map(fn ($i) => (int) $i)->all())) : [];
    }

    /**
     * Los turnos extra por hacer a los que se apuntó y que ya son de otro, con el motivo, para verlos en su pantalla.
     *
     * @return Collection<int, array{ref: string, cuando: string, turno: string, quien: string, motivo: ?string}>
     */
    public function noTocados(Policia $u): Collection
    {
        $pid = (int) $u->id;
        $plazas = DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', Fechas::hoy())->orderBy('id')->get()->groupBy(fn ($v) => $v->fecha.'|'.$v->turno);
        $locales = $plazas->filter(fn (Collection $vs) => $vs->contains(fn ($v) => $v->policia_asignado_id !== null && in_array($pid, TurnoExtraService::apuntadosEn($v), true)))
            ->map(fn (Collection $vs) => $this->te->armar($vs->values()))->values();
        $turnos = DB::table(TurnoMunicipalService::T)->where('fecha_inicio', '>=', Fechas::hoy())
            ->whereIn('id', DB::table(TurnoMunicipalService::I)->where('policia_id', $pid)->where('estado', 'inscrito')->select('turno_municipal_id'))->get();
        $inscripciones = $this->municipal->inscripcionesDe($turnos->pluck('id'));
        $grupos = $locales->concat($turnos->map(fn ($t) => TurnoMunicipalService::armar($t, $inscripciones[$t->id] ?? collect())))->sortBy('fecha');
        $ids = $grupos->flatMap(fn (array $g) => $g['asignadas']->pluck('policia_asignado_id'))->unique();
        $tiene = [];
        $leido = ['inscripciones' => $inscripciones, 'agentes' => $ids->isEmpty() ? collect() : Policia::query()->whereIn('id', $ids)->get()->keyBy('id'),
            'tiene' => function (int $periodo) use (&$tiene, $pid): bool {
                return $tiene[$periodo] ??= $this->reparto->tieneLosQueQueria($pid, $periodo);
            }];

        return $grupos->map(fn (array $g) => $this->noTocado($g, $pid, $leido))->filter()->values();
    }

    /**
     * Ese turno, si se apuntó, ya está cubierto y no le ha tocado; null en los demás casos.
     *
     * @param  array<string, mixed>  $g  TurnoExtraService::armar() o TurnoMunicipalService::armar()
     * @param  array{inscripciones: Collection<int, Collection<int, object>>, agentes: Collection<int, Policia>, tiene: \Closure(int): bool}|null  $leido  lo de varios turnos, si ya se ha leído
     * @return array{ref: string, cuando: string, turno: string, quien: string, motivo: ?string}|null
     */
    public function noTocado(array $g, int $pid, ?array $leido = null): ?array
    {
        if ($t = $g['municipal']) {
            $inscripciones = $leido ? ($leido['inscripciones'][$t->id] ?? collect()) : $this->municipal->inscripciones((int) $t->id);
            $suyo = TurnoMunicipalService::cubierto($t, $inscripciones) && $inscripciones->contains(fn ($i) => (int) $i->policia_id === $pid && $i->estado === 'inscrito');
        } else {
            $suyo = $g['estado'] === 'cubierto' && in_array($pid, self::sinTurno($g), true);
        }
        if (! $suyo) {
            return null;
        }
        $ultima = self::ultimaPlaza($g);

        return ['ref' => $g['ref'], 'cuando' => RepartoExtraService::cuando($g), 'turno' => RepartoExtraService::nombreTurno($g), 'quien' => self::quienLoTiene($g, $leido['agentes'] ?? null),
            'motivo' => $ultima ? $this->motivoNoAsignado($g, $ultima, $pid, $leido['tiene'] ?? null) : null];
    }

    /**
     * Por qué no le ha tocado, si se sabe: con las horas que tenía cada uno al cubrirse el turno.
     *
     * @param  array<string, mixed>  $g
     * @param  (\Closure(int): bool)|null  $tiene  si tiene ya los que quería de ese periodo
     */
    private function motivoNoAsignado(array $g, object $ultima, int $pid, ?\Closure $tiene = null): ?string
    {
        if (TurnoExtraService::fueraDeOrden($ultima)) {
            return 'Lo decidió el responsable, fuera del orden habitual.';
        }
        $ranking = collect($g['snapshot']['ranking'] ?? [])->keyBy('policiaId');
        $yo = $ranking[$pid] ?? null;
        if ($yo && ! $yo['elegible']) {
            return 'Ese día no podías hacerlo: '.lcfirst(rtrim((string) $yo['motivoNoElegible'], '.')).'.';
        }
        $tiene ??= fn (int $periodo) => $this->reparto->tieneLosQueQueria($pid, $periodo);
        if ($tiene((int) ($ultima->periodo_id ?? $g['periodo']))) {
            return 'Ya tenías los turnos que querías.';
        }
        $otro = $ranking[(int) $ultima->policia_asignado_id] ?? null;
        if (! $yo || ! $otro || $g['asignadas']->count() !== 1 || $otro['totalCoberturas'] > $yo['totalCoberturas']) {
            return null;
        }
        $h = Prioridad::formatoHoras(...);
        $num = $otro['numeroInterno'] ?: $otro['policiaId'];
        if ($otro['totalCoberturas'] < $yo['totalCoberturas']) {
            return "El Nº {$num} llevaba ".$h((float) $otro['totalCoberturas']).' h extra y tú '.$h((float) $yo['totalCoberturas']).' h.';
        }

        return ! empty($otro['antiguedad']) && ! empty($yo['antiguedad']) && $otro['antiguedad'] !== $yo['antiguedad']
            ? "Llevabais las mismas horas y el Nº {$num} tiene más antigüedad."
            : "Llevabais las mismas horas y el Nº {$num} va delante por su número de agente.";
    }

    /** A quien reparte: un aviso por cada plazo que ha terminado y sigue sin repartir. */
    private function avisarFinDePlazo(): int
    {
        $desde = now()->subDays(self::DIAS)->getTimestamp();
        $terminados = $this->reparto->abiertas()
            ->filter(fn (array $g) => $g['limite'] && RepartoExtraService::plazoTerminado($g) && strtotime($g['limite']) >= $desde)
            ->filter(fn (array $g) => self::unaVez("fin-plazo:{$g['fecha']}:{$g['claveTurno']}:{$g['limite']}"));
        if ($terminados->isEmpty()) {
            return 0;
        }
        $reparten = collect($this->avisos->aprobadores(0))->filter(fn (Policia $p) => $this->te->puedeAsignar($p));
        foreach ($terminados->sortBy('limite')->groupBy(fn (array $g) => $g['periodo'].'|'.substr($g['fecha'], 0, 4)) as $gs) {
            $n = $gs->count();
            $periodo = $gs->first()['periodo'];
            $anio = (int) substr($gs->first()['fecha'], 0, 4);
            $sinDecir = collect($this->reparto->estado($anio, periodo: $periodo)['agentes'])->where('sinContestar', true)->count();
            $texto = 'Ha terminado el plazo de '.($n === 1 ? '1 turno extra' : "{$n} turnos extra").' de '.RepartoExtraService::nombreMeses($gs).' (acabó el '.PeriodosExtraService::dia($gs->max('limite')).'). Ya '.($n === 1 ? 'lo' : 'los').' puedes repartir.'
                .($sinDecir ? ($sinDecir === 1 ? ' 1 agente no ha' : " {$sinDecir} agentes no han").' dicho cuántos quiere'.($sinDecir === 1 ? '' : 'n').'.' : '');
            foreach ($reparten as $p) {
                $this->avisos->campana((int) $p->id, 'info', $texto, '/turnos-extra/reparto', 'turnos-extra');
            }
        }

        return $reparten->count();
    }
}
