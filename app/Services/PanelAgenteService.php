<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Inicio de cada agente: lo que tiene disponible y le toca hacer a él (turnos extra abiertos para
 * apuntarse, los de otros municipios, su lista de preferencia sin ordenar…), con enlace a donde se hace.
 * Es el equivalente, para el plantel, de las alertas de gestión del panel de inicio.
 */
class PanelAgenteService
{
    public function __construct(private AppState $state, private RepartoExtraService $reparto, private TurnoMunicipalService $municipales) {}

    /**
     * @return list<array{num: int, texto: string, detalle: ?string, url: string, destacado: bool}>
     */
    public function avisos(Policia $u): array
    {
        // La cuenta «admin» no es un agente: no se apunta a turnos.
        if (strtolower((string) $u->username) === 'admin') {
            return [];
        }

        $avisos = [];
        if ($this->state->moduloVisible('turnosExtra')) {
            array_push($avisos, ...$this->turnosExtra($u));
        }

        return $avisos;
    }

    /** @return list<array{num: int, texto: string, detalle: ?string, url: string, destacado: bool}> */
    private function turnosExtra(Policia $u): array
    {
        $avisos = [];
        $mis = $this->reparto->misTurnos($u);
        $index = route('turnos-extra.index');

        $paraMi = collect($mis['abiertos'])->filter(fn (array $a) => ! $a['apuntado'] && $a['puede']);
        if ($paraMi->isNotEmpty()) {
            $n = $paraMi->count();
            $avisos[] = [
                'num' => $n,
                'texto' => $n === 1 ? 'turno extra abierto para apuntarte' : 'turnos extra abiertos para apuntarte',
                'detalle' => self::hasta($paraMi->pluck('g.limite')->filter()->min()),
                'url' => "{$index}#te-abiertos",
                'destacado' => true,
            ];
        }

        $otros = $this->municipalesParaMi($u);
        if ($otros) {
            $n = count($otros);
            $avisos[] = [
                'num' => $n,
                'texto' => $n === 1 ? 'turno extra especial (otro municipio) abierto' : 'turnos extra especiales (otros municipios) abiertos',
                'detalle' => self::hasta(collect($otros)->filter()->min()),
                'url' => "{$index}#te-abiertos",
                'destacado' => true,
            ];
        }

        $sinOrden = collect($mis['lista'])->filter(fn (array $x) => $x['orden'] === null && ! $x['plazoTerminado'])->count();
        if ($sinOrden) {
            $avisos[] = [
                'num' => $sinOrden,
                'texto' => $sinOrden === 1 ? 'turno extra apuntado sin ordenar por preferencia' : 'turnos extra apuntados sin ordenar por preferencia',
                'detalle' => 'Los que no ordenes van al final de tu lista',
                'url' => "{$index}#mi-orden",
                'destacado' => false,
            ];
        }

        return $avisos;
    }

    /**
     * Turnos de otros municipios abiertos, en plazo, a los que el agente aún no se ha apuntado y puede.
     *
     * @return list<?string> plazo para apuntarse de cada uno
     */
    private function municipalesParaMi(Policia $u): array
    {
        $turnos = DB::table(TurnoMunicipalService::T)->where('activo', true)->where('fecha_fin', '>=', Fechas::hoy())->get();
        if ($turnos->isEmpty()) {
            return [];
        }
        $inscripciones = DB::table(TurnoMunicipalService::I)->whereIn('turno_municipal_id', $turnos->pluck('id'))->get()->groupBy('turno_municipal_id');
        $plazos = [];
        foreach ($turnos as $t) {
            $insc = $inscripciones[$t->id] ?? collect();
            $yaEsta = $insc->contains(fn ($i) => (int) $i->policia_id === (int) $u->id && in_array($i->estado, ['inscrito', 'asignado'], true));
            if ($yaEsta || TurnoMunicipalService::estado($t, $insc) !== 'abierto' || ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                continue;
            }
            if ($this->municipales->motivoNoPuedeApuntarse($t, $u) === null) {
                $plazos[] = $t->inscripcion_hasta;
            }
        }

        return $plazos;
    }

    private static function hasta(?string $limite): ?string
    {
        return $limite ? 'Apúntate hasta el '.(new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m H:i') : null;
    }
}
