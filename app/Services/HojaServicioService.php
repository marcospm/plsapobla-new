<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hojas de servicio (hojaServicioService.js): una por día y turno, 10 servicios (anverso + reverso),
 * órdenes ejecutadas y notas. Cualquier agente puede completarla; cada uno firma solo su casilla y
 * solo si está de turno ese día. Borrar: mandos o quien la creó.
 */
class HojaServicioService
{
    public const TABLA = 'app_hojas_servicio';

    public const TABLA_PREVISTAS = 'app_hojas_servicio_previstas';

    public function __construct(private Ausencias $ausencias) {}

    public static function json(mixed $v): array
    {
        $a = is_string($v) ? json_decode($v, true) : (array) $v;

        return is_array($a) ? $a : [];
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    /** Agentes de trabajo ese día y turno según el cuadrante. */
    public function deTurno(string $f, string $turno): Collection
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.fecha', $f)->where('d.tipo', 'trabajo')->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->whereRaw("lower(coalesce(p.username,'')) <> 'admin'")->get(['p.id', 'p.numero_interno', 'p.nombre', 'd.turno'])
            ->filter(fn ($r) => CuadranteMensual::normalizar($r->turno) === $turno)->unique('id')
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function estaDeTurno(int $pid, object $h): bool
    {
        return $this->deTurno(substr($h->fecha, 0, 10), $h->turno)->contains('id', $pid);
    }

    private static function agente(object $p, ?array $prev = null): array
    {
        $firmado = ! empty($prev['firmado']);

        return ['policiaId' => (int) $p->id, 'numeroInterno' => (string) $p->numero_interno, 'nombre' => (string) $p->nombre,
            'firma' => $firmado ? 'Signat' : '', 'firmado' => $firmado, 'firmadoEn' => $firmado ? ($prev['firmadoEn'] ?? null) : null, 'firmadoPorId' => $firmado ? ($prev['firmadoPorId'] ?? null) : null];
    }

    public static function serviciosVacios(): array
    {
        return array_map(fn ($i) => ['numero' => $i + 1, 'cara' => $i < 5 ? 'anverso' : 'reverso', 'hora' => '', 'descripcion' => '', 'actualizadoEn' => null, 'actualizadoPorId' => null], range(0, 9));
    }

    public function crear(Policia $u, string $f, string $turno): int
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || ! in_array($turno, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('Indica fecha y turno (día o noche).');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $f, $turno) {
            Bloqueo::tomar("hoja|{$f}|{$turno}");
            if ($id = DB::table(self::TABLA)->where('fecha', $f)->where('turno', $turno)->value('id')) {
                return (int) $id; // ya existe: se abre la misma
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'hojasServicio');
            DB::table(self::TABLA)->insert(['id' => $id, 'fecha' => $f, 'turno' => $turno, 'agentes' => json_encode($this->deTurno($f, $turno)->map(fn ($p) => self::agente($p))->all()),
                'servicios' => json_encode(self::serviciosVacios()), 'ordenes_ejecutadas' => json_encode($this->ordenesPrecargadas($f, $turno), JSON_UNESCAPED_UNICODE), 'notas' => '', 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

            return $id;
        });
    }

    /** Guarda servicios, órdenes ejecutadas, notas y la firma propia. $version evita pisar a otro compañero. */
    public function guardar(Policia $u, int $id, array $d, ?string $version): bool
    {
        if ($u->eliminado || ! $u->activo) {
            throw new ErrorNegocio('Usuario no válido.');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $id, $d, $version) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
            if ($version !== null && $version !== '' && (string) $h->actualizado_en !== $version) {
                throw new ErrorNegocio('Un compañero ha guardado esta hoja mientras la editabas. Recarga para ver sus cambios (lo que escribiste sigue en el formulario: cópialo antes).');
            }
            $ahora = date(DATE_ATOM);
            $serv = self::json($h->servicios) ?: self::serviciosVacios();
            foreach (self::serviciosVacios() as $i => $vacio) {
                $prev = $serv[$i] ?? $vacio;
                $hora = mb_substr(trim((string) ($d['servicios'][$i]['hora'] ?? '')), 0, 20);
                $desc = mb_substr(trim((string) ($d['servicios'][$i]['descripcion'] ?? '')), 0, 2000);
                $cambio = $hora !== (string) ($prev['hora'] ?? '') || $desc !== (string) ($prev['descripcion'] ?? '');
                $serv[$i] = $vacio + ['hora' => $hora, 'descripcion' => $desc];
                $serv[$i]['hora'] = $hora;
                $serv[$i]['descripcion'] = $desc;
                $serv[$i]['actualizadoEn'] = $cambio ? $ahora : ($prev['actualizadoEn'] ?? null);
                $serv[$i]['actualizadoPorId'] = $cambio ? (int) $u->id : ($prev['actualizadoPorId'] ?? null);
            }
            $ord = [];
            foreach ((array) ($d['ordenes'] ?? []) as $o) {
                $fila = ['ordenId' => is_numeric($o['ordenId'] ?? null) ? (int) $o['ordenId'] : null];
                foreach (['ordenTexto' => 200, 'horaInicio' => 10, 'horaFinal' => 10, 'lugar' => 200, 'descripcion' => 2000] as $k => $max) {
                    $fila[$k] = mb_substr(trim((string) ($o[$k] ?? '')), 0, $max);
                }
                if ($fila['ordenId'] || implode('', array_slice($fila, 1))) {
                    $ord[] = $fila + ['actualizadoEn' => $ahora, 'actualizadoPorId' => (int) $u->id];
                }
            }
            // Firma: solo la propia y solo si está de turno ese día.
            $agentes = self::json($h->agentes);
            if (array_key_exists('firmar', $d)) {
                $quiere = (bool) $d['firmar'];
                foreach ($agentes as &$a) {
                    if ((int) $a['policiaId'] === (int) $u->id) {
                        if (! $this->estaDeTurno((int) $u->id, $h)) {
                            throw new ErrorNegocio('Solo puedes firmar tu casilla si estás de turno ese día.');
                        }
                        $a['firmado'] = $quiere;
                        $a['firma'] = $quiere ? 'Signat' : '';
                        $a['firmadoEn'] = $quiere ? ($a['firmadoEn'] ?? null ?: $ahora) : null;
                        $a['firmadoPorId'] = $quiere ? (int) $u->id : null;
                    }
                }
                unset($a);
            }
            DB::table(self::TABLA)->where('id', $id)->update(['servicios' => json_encode($serv, JSON_UNESCAPED_UNICODE), 'ordenes_ejecutadas' => json_encode($ord, JSON_UNESCAPED_UNICODE),
                'agentes' => json_encode($agentes, JSON_UNESCAPED_UNICODE), 'notas' => mb_substr(trim((string) ($d['notas'] ?? '')), 0, 4000), 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

            return true;
        });
    }

    /** Quitar agentes de una hoja (salen los del cuadrante): solo el admin y los «Responsables del cuadrante». */
    public static function puedeQuitarAgentes(?Policia $u): bool
    {
        return CuadranteAdminService::puedeAjustar($u);
    }

    /** Añadir (o quitar) un agente; «sincronizar» añade los de turno que falten conservando las firmas. */
    public function agentes(Policia $u, int $id, string $accion, ?int $pid = null): void
    {
        if ($u->eliminado || ! $u->activo) {
            throw new ErrorNegocio('Usuario no válido.');
        }
        if ($accion === 'quitar' && ! self::puedeQuitarAgentes($u)) {
            throw new ErrorNegocio('Los agentes de la hoja son los del cuadrante. Solo el administrador o un responsable del cuadrante puede quitar a alguien.');
        }
        ComoUsuario::autorizado($u, function () use ($id, $accion, $pid) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
            $ag = collect(self::json($h->agentes))->keyBy('policiaId');
            if ($accion === 'sincronizar') {
                foreach ($this->deTurno(substr($h->fecha, 0, 10), $h->turno) as $p) {
                    $ag[(int) $p->id] ??= self::agente($p);
                }
            } elseif ($accion === 'anadir') {
                $p = Policia::find($pid);
                if (! $p || $p->eliminado || ! $p->activo || strtolower((string) $p->username) === 'admin') {
                    throw new ErrorNegocio('Agente no encontrado.');
                }
                if ($ag->has($pid)) {
                    throw new ErrorNegocio('Ese agente ya está en la hoja.');
                }
                $ag[$pid] = self::agente($p);
            } elseif ($accion === 'quitar') {
                if (! empty($ag[$pid]['firmado'])) {
                    throw new ErrorNegocio('No se puede quitar a un agente que ya ha firmado.');
                }
                $ag->forget($pid);
            }
            DB::table(self::TABLA)->where('id', $id)->update(['agentes' => json_encode($ag->sortBy(fn ($a) => str_pad((string) $a['numeroInterno'], 10, '0', STR_PAD_LEFT))->values()->all(), JSON_UNESCAPED_UNICODE), 'actualizado_en' => now()]);
        });
    }

    // ------------------------------------------------------------ órdenes e instrucciones previstas

    /** Máximo de días que se cargan de una vez al planificar. */
    public const MAX_DIAS_PLAN = 62;

    /** Prever órdenes e instrucciones: el admin y los «Responsables del cuadrante». */
    public static function puedePlanificar(?Policia $u): bool
    {
        return CuadranteAdminService::puedeAjustar($u);
    }

    /**
     * Lo previsto para un día y turno: órdenes (con título y fecha del catálogo) e instrucciones de texto.
     *
     * @return Collection<int, object>
     */
    public function previstas(string $f, string $turno): Collection
    {
        return $this->previstasEntre($f, $f)->where('turno', $turno)->values();
    }

    /** @return Collection<int, object> */
    public function previstasEntre(string $desde, string $hasta): Collection
    {
        return DB::table(self::TABLA_PREVISTAS.' as v')->leftJoin('ordenes_servicio as o', 'o.id', '=', 'v.orden_id')
            ->whereBetween('v.fecha', [$desde, $hasta])->orderBy('v.fecha')->orderBy('v.id')
            ->get(['v.id', 'v.fecha', 'v.turno', 'v.orden_id', 'v.instruccion', 'v.creado_por_id', 'o.titulo as orden_titulo', 'o.fecha as orden_fecha'])
            ->each(fn ($v) => $v->fecha = substr((string) $v->fecha, 0, 10));
    }

    /**
     * Turnos (día y noche) de cada fecha del rango, con los agentes del cuadrante, lo previsto y si ya hay hoja.
     *
     * @return list<array{fecha: string, turno: string, clave: string, agentes: list<string>, previstas: list<object>, hojaId: ?int, finde: bool}>
     */
    public function turnosEntre(string $desde, string $hasta): array
    {
        $agentes = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereBetween('d.fecha', [$desde, $hasta])->where('d.tipo', 'trabajo')->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->whereRaw("lower(coalesce(p.username,'')) <> 'admin'")->get(['d.fecha', 'd.turno', 'p.id', 'p.numero_interno'])
            ->groupBy(fn ($r) => substr((string) $r->fecha, 0, 10).'|'.CuadranteMensual::normalizar($r->turno))
            ->map(fn ($g) => $g->unique('id')->pluck('numero_interno')->map(fn ($n) => (string) $n)->sortBy(fn ($n) => str_pad($n, 10, '0', STR_PAD_LEFT))->values()->all());
        $previstas = $this->previstasEntre($desde, $hasta)->groupBy(fn ($v) => $v->fecha.'|'.$v->turno);
        $hojas = DB::table(self::TABLA)->whereBetween('fecha', [$desde, $hasta])->get(['id', 'fecha', 'turno'])
            ->mapWithKeys(fn ($h) => [substr((string) $h->fecha, 0, 10).'|'.$h->turno => (int) $h->id]);
        $turnos = [];
        for ($t = strtotime($desde); $t <= strtotime($hasta); $t = strtotime('+1 day', $t)) {
            $f = date('Y-m-d', $t);
            foreach (['dia', 'noche'] as $turno) {
                $k = "{$f}|{$turno}";
                $turnos[] = ['fecha' => $f, 'turno' => $turno, 'clave' => $k, 'agentes' => $agentes[$k] ?? [], 'previstas' => ($previstas[$k] ?? collect())->values()->all(),
                    'hojaId' => $hojas[$k] ?? null, 'finde' => in_array(Fechas::diaSemana($f), [0, 6], true)];
            }
        }

        return $turnos;
    }

    /**
     * Deja previstas varias órdenes del catálogo y varias instrucciones en varios turnos («2027-01-04|dia»).
     * No repite lo que ya estuviera previsto igual en ese turno.
     *
     * @param  list<string>  $turnos
     * @param  list<int>  $ordenIds
     * @param  list<string>  $instrucciones
     * @return array{nuevos: int, posibles: int}
     */
    public function prever(Policia $u, array $turnos, array $ordenIds, array $instrucciones): array
    {
        if (! self::puedePlanificar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede prever órdenes e instrucciones.');
        }
        $ordenIds = array_values(array_unique(array_filter(array_map('intval', $ordenIds))));
        $instrucciones = array_values(array_unique(array_filter(array_map(fn ($t) => mb_substr(trim((string) $t), 0, 2000), $instrucciones), fn ($t) => $t !== '')));
        if (! $ordenIds && ! $instrucciones) {
            throw new ErrorNegocio('Elige al menos una orden de servicio o escribe una instrucción.');
        }
        if (count($ordenIds) !== DB::table('ordenes_servicio')->whereIn('id', $ordenIds ?: [0])->count()) {
            throw new ErrorNegocio('Alguna orden de servicio ya no existe. Recarga la página.');
        }
        $claves = [];
        foreach ($turnos as $k) {
            if (! preg_match('/^(\d{4}-\d{2}-\d{2})\|(dia|noche)$/', (string) $k, $m) || ! strtotime($m[1])) {
                throw new ErrorNegocio('Algún turno seleccionado no es válido. Vuelve a cargar los turnos.');
            }
            $claves[$k] = [$m[1], $m[2]];
        }
        if (! $claves) {
            throw new ErrorNegocio('Marca al menos un turno.');
        }

        $elementos = [...array_map(fn ($id) => ['orden_id' => $id, 'instruccion' => null], $ordenIds), ...array_map(fn ($t) => ['orden_id' => null, 'instruccion' => $t], $instrucciones)];

        return ComoUsuario::autorizado($u, function () use ($u, $claves, $elementos) {
            $n = 0;
            foreach ($claves as [$f, $turno]) {
                foreach ($elementos as $e) {
                    $igual = DB::table(self::TABLA_PREVISTAS)->where('fecha', $f)->where('turno', $turno)
                        ->when($e['orden_id'], fn ($q) => $q->where('orden_id', $e['orden_id']), fn ($q) => $q->whereNull('orden_id')->where('instruccion', $e['instruccion']))->exists();
                    if ($igual) {
                        continue;
                    }
                    DB::table(self::TABLA_PREVISTAS)->insert(['fecha' => $f, 'turno' => $turno] + $e + ['creado_en' => now(), 'creado_por_id' => $u->id]);
                    $n++;
                }
            }

            return ['nuevos' => $n, 'posibles' => count($claves) * count($elementos)];
        });
    }

    public function quitarPrevista(Policia $u, int $id): void
    {
        if (! self::puedePlanificar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede quitar lo previsto.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA_PREVISTAS)->where('id', $id)->delete());
    }

    /** Filas de «Órdenes ejecutadas» precargadas con las órdenes previstas para ese turno. */
    private function ordenesPrecargadas(string $f, string $turno): array
    {
        return $this->previstas($f, $turno)->whereNotNull('orden_id')->unique('orden_id')
            ->map(fn ($v) => ['ordenId' => (int) $v->orden_id, 'ordenTexto' => '', 'horaInicio' => '', 'horaFinal' => '', 'lugar' => '', 'descripcion' => '', 'prevista' => true])
            ->values()->all();
    }

    public function puedeEliminar(object $h, Policia $u): bool
    {
        return $u->isAdmin() || $u->isSupervisor() || (int) $h->creado_por_id === (int) $u->id;
    }

    public function eliminar(Policia $u, int $id): void
    {
        $h = $this->find($id) ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
        if (! $this->puedeEliminar($h, $u)) {
            throw new ErrorNegocio('Solo un mando o quien creó la hoja puede eliminarla.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete());
        DB::table('app_auditoria')->insert(['accion' => 'eliminar_hoja_servicio', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Hoja de servicio eliminada · '.Fechas::corta($h->fecha).' · '.CuadranteMensual::labelTurno($h->turno), 'canal' => 'app']);
    }
}
