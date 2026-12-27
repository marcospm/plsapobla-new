<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Reporte «Compensación por tipo»: los días y las horas que se le han dado (o quitado) a cada agente, de qué son y cuánto suma
 * cada tipo. No lleva lo anulado ni los días ya disfrutados, que están en «Permisos, ausencias y cambios».
 */
class ReporteCompensacionService
{
    public const TITULO = 'Compensación por tipo';

    public const DESCRIPCION = 'Días y horas de compensación dados a cada agente por formación, horas extra y los demás tipos.';

    public function __construct(private DiasCompensacionService $dias) {}

    public static function puedeVer(Policia $user): bool
    {
        return $user->gestionaCuadrante();
    }

    /** @return array<string, string> codigo => nombre, con el saldo inicial al final */
    public static function tipos(): array
    {
        return TipoCompensacionService::nombres() + TipoCompensacionService::SALDO_INICIAL;
    }

    /**
     * Apuntes que cumplen los filtros, el último primero. Las fechas son las del día en que se apuntaron.
     *
     * @param  list<string>|null  $tipos  solo estos tipos (null = todos)
     * @return list<array{agente: int, tipo: string, tipoLabel: string, fecha: string, dias: int, minutos: int, motivo: string, autor: string}>
     */
    public function lineas(?array $tipos, ?int $agente, ?string $desde, ?string $hasta): array
    {
        $nombres = self::tipos();

        return DB::table(DiasCompensacionService::TABLA.' as m')->leftJoin('policias as a', 'a.id', '=', 'm.creado_por_id')->whereNull('m.anulado_en')
            // Una hoja a la que no le correspondía nada no suma.
            ->where(fn ($q) => $q->where('m.dias', '<>', 0)->orWhere('m.minutos', '<>', 0))
            ->when($tipos !== null, fn ($q) => $q->whereIn('m.origen', $tipos))
            ->when($agente, fn ($q) => $q->where('m.policia_id', $agente))
            ->when($desde, fn ($q) => $q->where('m.creado_en', '>=', $desde.' 00:00:00'))
            ->when($hasta, fn ($q) => $q->where('m.creado_en', '<=', $hasta.' 23:59:59'))
            ->orderByDesc('m.id')->get(['m.*', 'a.numero_interno as autor_num', 'a.nombre as autor_nombre'])
            ->map(fn (object $m) => ['agente' => (int) $m->policia_id, 'tipo' => $m->origen, 'tipoLabel' => $nombres[$m->origen] ?? $m->origen, 'fecha' => Fechas::corta($m->creado_en),
                'dias' => (int) $m->dias, 'minutos' => (int) $m->minutos, 'motivo' => $m->motivo ?: ($m->hoja_id ? 'Hoja de horas extra' : ''), 'autor' => (string) ($m->autor_num ?: $m->autor_nombre)])->all();
    }

    /**
     * Cuánto suma cada tipo, en total y por agente, en minutos (los días, con las horas que ahora son un día).
     *
     * @param  list<array<string, mixed>>  $lineas
     * @return array{tipos: array<string, int>, agentes: array<int, array<string, int>>, total: int}
     */
    public function resumen(array $lineas): array
    {
        $tipos = $agentes = [];
        $dia = $this->dias->minutosDia();
        foreach ($lineas as $l) {
            $minutos = $l['dias'] * $dia + $l['minutos'];
            $tipos[$l['tipoLabel']] = ($tipos[$l['tipoLabel']] ?? 0) + $minutos;
            $agentes[$l['agente']][$l['tipoLabel']] = ($agentes[$l['agente']][$l['tipoLabel']] ?? 0) + $minutos;
        }
        ksort($tipos);
        uasort($agentes, fn (array $a, array $b) => array_sum($b) <=> array_sum($a));

        return ['tipos' => $tipos, 'agentes' => $agentes, 'total' => array_sum($tipos)];
    }

    /** «2 días y 3 h», con un menos delante si se ha quitado más de lo que se ha dado. */
    public function texto(int $minutos): string
    {
        $dia = $this->dias->minutosDia();

        return ($minutos < 0 ? '−' : '').DiasCompensacionService::texto(intdiv($minutos, $dia), $minutos % $dia);
    }
}
