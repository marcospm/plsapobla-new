<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Antiguedad;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;

/**
 * «Proponer reparto»: propone de una vez un agente para cada turno por cubrir de un año, sea del mes que sea, con las mismas reglas que la lista (RepartoExtraService):
 * menos horas, más antigüedad y el turno preferido de cada uno. Es un borrador: quien reparte puede cambiar plazas (quedan
 * fijas y el resto se recalcula) y no se asigna nada hasta que confirma.
 */
class PropuestaRepartoService
{
    public function __construct(private RepartoExtraService $reparto, private TurnoExtraService $te) {}

    /**
     * @param  array<string, int>  $cambios  plaza («fecha|turno|n») => agente elegido a mano (0 = dejar sin asignar)
     * @return array{nombre: string, anio: int, enPlazo: int, plazas: array<string, array<string, mixed>>, agentes: list<array<string, mixed>>, orden: list<string>, enBlanco: array<string, int>, sinNinguno: array<string, ?string>, errores: int, huella: string}
     */
    public function calcular(int $anio, array $cambios = []): array
    {
        $estado = $this->reparto->estado($anio);
        $stats = $estado['stats'];
        $datos = $estado['datos'];
        $agentes = collect($estado['agentes'])->keyBy(fn ($a) => (int) $a['policia']->id)->map(fn ($a) => $a + ['suman' => 0])->all();
        $antes = array_map(fn ($a) => (float) $a['stats']['total'], $agentes);

        $plazas = [];
        $libres = [];
        foreach ($estado['repartibles'] as $g) {
            $clave = RepartoExtraService::clave($g['fecha'], $g['turno']);
            $n = $this->reparto->plazasPorRepartir($g);
            $apuntados = [];
            foreach ($agentes as $pid => $a) {
                foreach ($a['opciones'] as $i => $o) {
                    if ($o['g']['rep'] === $g['rep']) {
                        $apuntados[$pid] = ['policia' => $a['policia'], 'opcion' => self::opcion($a['opciones'], $i),
                            'no' => $this->te->validar($g['fecha'], $g['turno'], $a['policia'], $datos)['motivo'] ?? null];
                    }
                }
            }
            for ($i = 1; $i <= $n; $i++) {
                $plazas["{$clave}|{$i}"] = ['g' => $g, 'clave' => $clave, 'n' => $i, 'de' => $n, 'apuntados' => $apuntados,
                    'agente' => null, 'cambiada' => false, 'porque' => null, 'error' => null];
                $libres[$clave][] = "{$clave}|{$i}";
            }
        }

        $orden = [];
        $enTurno = [];
        $asignar = function (string $k, int $pid) use (&$plazas, &$agentes, &$stats, &$datos, &$orden, &$enTurno) {
            ['g' => $g, 'clave' => $clave] = $plazas[$k];
            $plazas[$k]['agente'] = $pid;
            $enTurno[$clave][$pid] = true;
            $agentes[$pid]['tiene']++;
            $agentes[$pid]['suman']++;
            $stats[$pid] ??= Prioridad::vacio();
            $stats[$pid]['total'] = Prioridad::redondear($stats[$pid]['total'] + Prioridad::horasExtraLocal($g['turno']));
            $datos = $datos->conTurno($pid, $g['fecha'], $g['turno']);
            $orden[] = $k;
        };

        // Primero lo que ha cambiado quien reparte: queda fijo y cuenta para el resto.
        $enBlanco = [];
        foreach (array_intersect_key($cambios, $plazas) as $k => $pid) {
            $p = $plazas[$k];
            if ($pid && ! isset($p['apuntados'][$pid])) {
                continue;
            }
            $plazas[$k]['cambiada'] = true;
            $libres[$p['clave']] = array_values(array_diff($libres[$p['clave']], [$k]));
            if (! $pid) {
                $plazas[$k]['porque'] = 'La has dejado sin asignar';
                $enBlanco[$p['clave']] = ($enBlanco[$p['clave']] ?? 0) + 1;

                continue;
            }
            $val = isset($enTurno[$p['clave']][$pid]) ? ['ok' => false, 'motivo' => 'Ya está en otra plaza de este turno']
                : $this->te->validar($p['g']['fecha'], $p['g']['turno'], $p['apuntados'][$pid]['policia'], $datos);
            if (! $val['ok']) {
                $plazas[$k]['agente'] = $pid;
                $plazas[$k]['error'] = 'Nº '.self::num($p['apuntados'][$pid]['policia'])." no puede: {$val['motivo']}. Elige a otro.";

                continue;
            }
            $asignar($k, $pid);
            $plazas[$k]['porque'] = 'Lo has cambiado tú · '.$p['apuntados'][$pid]['opcion'];
        }

        // El resto, como en la lista: al primero en el orden de prioridad, su preferido de los que quedan y puede hacer.
        $puede = [];
        while (true) {
            $siguen = [];
            foreach ($agentes as $pid => $a) {
                if ($a['quiere'] !== null && $a['tiene'] >= $a['quiere']) {
                    continue;
                }
                foreach ($a['opciones'] as $o) {
                    $clave = RepartoExtraService::clave($o['g']['fecha'], $o['g']['turno']);
                    if (empty($libres[$clave]) || isset($enTurno[$clave][$pid])) {
                        continue;
                    }
                    if ($puede[$pid][$clave] ??= $this->te->validar($o['g']['fecha'], $o['g']['turno'], $a['policia'], $datos)['ok']) {
                        $siguen[] = ['pid' => $pid, 'policia' => $a['policia'], 'clave' => $clave];
                        break;
                    }
                }
            }
            if (! $siguen) {
                break;
            }
            $siguen = Prioridad::ordenar($siguen, $stats, fn ($a) => $a['policia']);
            ['pid' => $pid, 'clave' => $clave] = $siguen[0];
            $k = array_shift($libres[$clave]);
            $plazas[$k]['porque'] = self::porque($siguen[0]['policia'], $siguen[1]['policia'] ?? null, $stats).' · '.$plazas[$k]['apuntados'][$pid]['opcion'];
            $asignar($k, $pid);
            unset($puede[$pid]);
        }

        $resumen = collect($agentes)->map(fn ($a, $pid) => ['policia' => $a['policia'], 'antes' => $antes[$pid], 'despues' => (float) ($stats[$pid]['total'] ?? 0),
            'suman' => $a['suman'], 'quiere' => $a['quiere'], 'tiene' => $a['tiene'], 'sinContestar' => $a['sinContestar']])
            ->sortBy(fn ($a) => Antiguedad::numero($a['policia']))->values()->all();

        return ['nombre' => $estado['nombre'], 'anio' => $estado['anio'], 'enPlazo' => $estado['enPlazo']->count(), 'plazas' => $plazas,
            'agentes' => $resumen, 'orden' => $orden, 'enBlanco' => $enBlanco, 'sinNinguno' => $this->sinNinguno($estado, $plazas), 'errores' => collect($plazas)->whereNotNull('error')->count(),
            'huella' => md5((string) json_encode([$orden, array_map(fn ($p) => [$p['agente'], $p['cambiada'], $p['error']], $plazas)]))];
    }

    /**
     * Agentes que con la propuesta se quedan sin ningún turno de este reparto cuando podrían tener uno, y el cambio que lo
     * evita: un turno suyo que va para alguien con más de uno (null si hay que mover varios). Solo informa.
     *
     * @param  array<string, mixed>  $estado  RepartoExtraService::estado()
     * @param  array<string, array<string, mixed>>  $plazas  las de la propuesta, ya con su agente
     * @return array<string, ?string> número del agente => cambio
     */
    private function sinNinguno(array $estado, array $plazas): array
    {
        ['puede' => $puede, 'plazas' => $libres] = $this->reparto->sinTurnoTodavia($estado);
        $van = collect($plazas)->whereNull('error')->pluck('agente')->filter()->countBy()->all();
        foreach ($plazas as $x) {
            if ($x['cambiada'] && $x['agente'] === null && $libres[$x['clave']] !== PHP_INT_MAX) {
                $libres[$x['clave']]--;
            }
        }
        // Con turno: los de la propuesta y los que aún pueden tener uno de los que siguen en plazo.
        $enPlazo = $estado['enPlazo']->map(fn ($g) => RepartoExtraService::clave($g['fecha'], $g['turno']))->all();
        $con = array_filter($puede, fn ($claves, $pid) => isset($van[$pid]) || array_intersect($claves, $enPlazo), ARRAY_FILTER_USE_BOTH);
        $caben = RepartoExtraService::cuantosConTurno($con, $libres);
        $out = [];
        foreach (array_diff_key($puede, $con) as $pid => $claves) {
            if (RepartoExtraService::cuantosConTurno($con + [$pid => $claves], $libres) <= $caben) {
                continue;
            }
            $x = collect($plazas)->first(fn ($x) => $x['agente'] && ! $x['cambiada'] && in_array($x['clave'], $claves, true)
                && ($van[$x['agente']] > 1 || ! isset($puede[$x['agente']])));
            $policia = collect($estado['agentes'])->first(fn ($a) => (int) $a['policia']->id === $pid)['policia'];
            $out['Nº '.self::num($policia)] = $x ? 'Puedes darle el '.RepartoExtraService::turnoCorto($x['g']).', que ahora va para Nº '.self::num($x['apuntados'][$x['agente']]['policia']).', que tiene más de uno.' : null;
        }
        ksort($out, SORT_NATURAL);

        return $out;
    }

    /**
     * Asigna todo lo propuesto, en su orden. Cada plaza pasa por TurnoExtraService::asignar(), con todas sus comprobaciones.
     *
     * @param  array<string, int>  $cambios
     * @param  array<string, ?string>  $motivos  motivo de cada plaza cambiada
     * @param  string  $huella  la de la propuesta que ha visto quien confirma
     * @return int plazas asignadas
     */
    public function confirmar(Policia $u, int $anio, array $cambios, array $motivos, string $huella): int
    {
        $p = $this->calcular($anio, $cambios);
        if (! hash_equals($p['huella'], $huella)) {
            throw new ErrorNegocio('La propuesta ha cambiado mientras la revisabas. No se ha asignado nada: vuelve a mirarla y confirma otra vez.');
        }
        if ($p['errores']) {
            throw new ErrorNegocio('Hay turnos con un agente que no puede hacerlos. No se ha asignado nada: elige a otro.');
        }
        if (! $p['orden']) {
            throw new ErrorNegocio('No hay ningún turno que asignar.');
        }
        $motivo = fn (string $k) => trim((string) ($motivos[$k] ?? ''));
        $faltan = collect($p['orden'])->filter(fn ($k) => $p['plazas'][$k]['cambiada'] && mb_strlen($motivo($k)) < 10);
        if ($faltan->isNotEmpty()) {
            throw new ErrorNegocio('Explica el motivo de cada cambio (al menos 10 caracteres). Falta en: '
                .$faltan->map(fn ($k) => Fechas::corta($p['plazas'][$k]['g']['fecha']))->implode(', ').'. No se ha asignado nada.');
        }
        $hechas = 0;
        foreach ($p['orden'] as $k) {
            try {
                $this->te->asignar($u, (int) $p['plazas'][$k]['g']['rep'], $p['plazas'][$k]['agente'],
                    motivoFueraDeOrden: $p['plazas'][$k]['cambiada'] ? $motivo($k) : null, enBlanco: $p['enBlanco']);
            } catch (ErrorNegocio $e) {
                throw new ErrorNegocio(($hechas ? "Se han asignado {$hechas} de ".count($p['orden']).' turnos y se ha avisado a sus agentes. El resto, no: ' : 'No se ha asignado nada: ').$e->getMessage());
            }
            $hechas++;
        }

        return $hechas;
    }

    private static function num(Policia $p): string
    {
        return (string) ($p->numero_interno ?: $p->id);
    }

    /** @param  list<array{orden: ?int}>  $opciones  los turnos del agente, en su orden */
    private static function opcion(array $opciones, int $i): string
    {
        return match (true) {
            count($opciones) === 1 => 'su único turno',
            $opciones[$i]['orden'] === null => 'sin ordenar',
            default => 'su '.($i + 1).'.ª opción',
        };
    }

    /** Por qué le toca a $este: las horas o, si empata con el que va detrás, la antigüedad. */
    public static function porque(Policia $este, ?Policia $detras, array $stats): string
    {
        $h = fn (Policia $p) => (float) ($stats[(int) $p->id]['total'] ?? 0);
        $horas = Prioridad::formatoHoras($h($este)).' h';
        if (! $detras) {
            return "Es el único que queda para hacerlo ({$horas})";
        }
        if ($h($este) != $h($detras)) {
            return "Es quien menos horas tiene ({$horas})";
        }
        $motivo = (string) Antiguedad::motivo($este, $detras);

        return "Empata a {$horas} con Nº ".self::num($detras).' y '.match (true) {
            str_starts_with($motivo, 'por antigüedad') => 'tiene más antigüedad',
            str_starts_with($motivo, 'por el número') => 'tiene el número más bajo',
            default => 'va delante',
        };
    }
}
