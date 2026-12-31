<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Avisos de cada mañana de los turnos extra (campana y móvil): el recordatorio de la víspera, a quien no le ha tocado un
 * turno ya cubierto (también de otros municipios) y, a quien reparte, que ha terminado un plazo. Cada aviso sale una sola vez.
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

    /** A quien se apuntó a un turno que ya se ha cubierto y no le ha tocado, con el motivo: un solo aviso con todos los suyos. */
    private function avisarNoAsignados(): int
    {
        $desde = now()->subDays(self::DIAS)->format('Y-m-d H:i:s');
        $hasta = now()->subMinutes(self::MARGEN)->format('Y-m-d H:i:s');
        $turnos = DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', Fechas::hoy())->where('asignado_en', '>=', $desde)
            ->orderBy('fecha')->distinct()->get(['fecha', 'turno']);
        $lineas = [];
        foreach ($turnos as $t) {
            $g = $this->te->grupoDe(substr((string) $t->fecha, 0, 10), (string) $t->turno);
            $ultima = $g['asignadas']->sortBy('asignado_en')->last();
            if ($g['estado'] !== 'cubierto' || ! $ultima || $ultima->asignado_en > $hasta) {
                continue;
            }
            $asignados = $g['asignadas']->pluck('policia_asignado_id')->map(fn ($i) => (int) $i)->all();
            $agentes = Policia::query()->whereIn('id', $asignados)->get()->keyBy('id');
            foreach (TurnoExtraService::apuntadosEn($ultima) as $pid) {
                if (in_array($pid, $asignados, true) || ! self::unaVez("no-asignado:{$pid}:{$g['fecha']}:{$g['turno']}")) {
                    continue;
                }
                $quien = collect($asignados)->map(fn (int $i) => 'Nº '.($agentes[$i]?->numero_interno ?: $i))->implode(', ');
                $motivo = $this->motivoNoAsignado($g, $ultima, $pid);
                $lineas[$pid][] = CuadranteMensual::labelTurno($g['turno']).' del '.Fechas::corta($g['fecha']).': '.(count($asignados) === 1 ? 'lo tiene ' : 'lo tienen ').$quien.($motivo ? " ({$motivo})" : '').'.';
            }
        }
        foreach ($this->noAsignadosMunicipales($desde, $hasta) as $pid => $suyas) {
            $lineas[$pid] = array_merge($lineas[$pid] ?? [], $suyas);
        }
        $activos = Policia::query()->whereIn('id', array_keys($lineas))->where('activo', true)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->pluck('id');
        foreach ($activos as $pid) {
            $suyas = $lineas[(int) $pid];
            $this->avisos->campana((int) $pid, 'info', (count($suyas) === 1 ? 'Ya está cubierto este turno extra y no te ha tocado. ' : 'Ya están cubiertos estos turnos extra y no te han tocado. ').implode(' ', $suyas), '/turnos-extra', 'turnos-extra');
        }

        return $activos->count();
    }

    /**
     * Lo mismo de los turnos extra de otros municipios: los que siguen apuntados a uno que ya se ha cubierto.
     *
     * @return array<int, list<string>> agente => una línea por turno
     */
    private function noAsignadosMunicipales(string $desde, string $hasta): array
    {
        $lineas = [];
        foreach (DB::table(TurnoMunicipalService::T)->where('fecha_inicio', '>=', Fechas::hoy())->orderBy('fecha_inicio')->get() as $t) {
            $inscripciones = $this->municipal->inscripciones((int) $t->id);
            $asignados = $inscripciones->where('estado', 'asignado');
            $cuando = $t->cubierto_en ?? $asignados->max('asignado_en');
            if (! TurnoMunicipalService::cubierto($t, $inscripciones) || ! $cuando || $cuando < $desde || $cuando > $hasta) {
                continue;
            }
            $quien = Policia::query()->whereIn('id', $asignados->pluck('policia_id'))->pluck('numero_interno')->map(fn ($n) => "Nº {$n}")->implode(', ');
            $g = TurnoMunicipalService::armar($t, $inscripciones);
            foreach ($inscripciones->where('estado', 'inscrito') as $i) {
                if (self::unaVez("no-asignado-mun:{$i->policia_id}:{$t->id}")) {
                    $ultima = $g['asignadas']->sortBy('asignado_en')->last();
                    $motivo = $ultima ? $this->motivoNoAsignado($g, $ultima, (int) $i->policia_id) : null;
                    $lineas[(int) $i->policia_id][] = "{$t->municipio} del ".Fechas::corta($t->fecha_inicio)
                        .($quien !== '' ? ': '.($asignados->count() === 1 ? 'lo tiene ' : 'lo tienen ').$quien.($motivo ? " ({$motivo})" : '') : '').'.';
                }
            }
        }

        return $lineas;
    }

    /**
     * Por qué no le ha tocado, si se sabe: con las horas que tenía cada uno al cubrirse el turno.
     *
     * @param  array<string, mixed>  $g
     */
    private function motivoNoAsignado(array $g, object $ultima, int $pid): ?string
    {
        if (TurnoExtraService::fueraDeOrden($ultima)) {
            return 'se asignó fuera de orden, por decisión de quien reparte';
        }
        $ranking = collect($g['snapshot']['ranking'] ?? [])->keyBy('policiaId');
        $yo = $ranking[$pid] ?? null;
        if ($yo && ! $yo['elegible']) {
            return 'ese día no podías hacerlo: '.lcfirst(rtrim((string) $yo['motivoNoElegible'], '.'));
        }
        if ($this->reparto->tieneLosQueQueria($pid, (int) ($ultima->periodo_id ?? $g['periodo']))) {
            return 'ya tenías los turnos que querías';
        }
        $otro = $ranking[(int) $ultima->policia_asignado_id] ?? null;
        if (! $yo || ! $otro || $g['asignadas']->count() !== 1 || $otro['totalCoberturas'] > $yo['totalCoberturas']) {
            return null;
        }
        $h = Prioridad::formatoHoras(...);

        return $otro['totalCoberturas'] < $yo['totalCoberturas']
            ? 'iba delante por horas: '.$h((float) $otro['totalCoberturas']).' h frente a tus '.$h((float) $yo['totalCoberturas']).' h'
            : 'teníais las mismas horas y va delante por antigüedad o número';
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
