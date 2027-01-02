<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\TextoCifrado;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hojas de servicio (hojaServicioService.js): una por día y turno, 14 actuaciones (anverso 1 a 5, reverso 6 a 14),
 * órdenes ejecutadas y notas. Cualquier agente puede completarla; cada uno firma solo su casilla y
 * solo si está de turno ese día. Borrar: mandos o quien la creó.
 */
class HojaServicioService
{
    public const TABLA = 'app_hojas_servicio';

    public const TABLA_PREVISTAS = 'app_hojas_servicio_previstas';

    /** Actuaciones que caben en el parte en papel. */
    public const ACTUACIONES = 14;

    public function __construct(private Ausencias $ausencias) {}

    /** Una lista de la hoja: en la base va cifrada. */
    public static function json(mixed $v): array
    {
        $a = is_string($v) ? json_decode((string) TextoCifrado::leer($v), true) : (array) $v;

        return is_array($a) ? $a : [];
    }

    public function find(int $id): ?object
    {
        $h = DB::table(self::TABLA)->where('id', $id)->first();
        if ($h) {
            $h->notas = TextoCifrado::leer($h->notas);
        }

        return $h;
    }

    /**
     * Días de trabajo del cuadrante entre dos fechas. No salen los de quien ese día está de policía tutor (salvo el turno extra
     * que tenga asignado) ni, desde hoy, los de un agente desactivado: igual que en el cuadrante.
     */
    private static function trabajoEntre(string $desde, string $hasta): Builder
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereBetween('d.fecha', [$desde, $hasta])->where('d.tipo', 'trabajo')->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->where(fn ($q) => $q->whereNull('p.activo')->orWhere('p.activo', true)->orWhere('d.fecha', '<', Fechas::hoy()))
            ->where(fn ($q) => $q
                ->whereNotExists(fn ($t) => $t->from('app_policia_tutor as t')->whereColumn('t.policia_id', 'p.id')->whereColumn('t.fecha_inicio', '<=', 'd.fecha')->whereColumn('t.fecha_fin', '>=', 'd.fecha'))
                ->orWhereExists(fn ($v) => $v->from('app_vacantes as v')->whereColumn('v.policia_asignado_id', 'p.id')->whereColumn('v.fecha', 'd.fecha')->whereColumn('v.turno', 'd.turno')))
            ->whereRaw(Policia::sqlSinCuentaAdmin('p.'));
    }

    /** Agentes de trabajo ese día y turno según el cuadrante. */
    public function deTurno(string $f, string $turno): Collection
    {
        return self::trabajoEntre($f, $f)->get(['p.id', 'p.numero_interno', 'p.nombre', 'd.turno'])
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
        return array_map(fn ($i) => ['numero' => $i + 1, 'cara' => $i < 5 ? 'anverso' : 'reverso', 'hora' => '', 'lugar' => '', 'descripcion' => '', 'actualizadoEn' => null, 'actualizadoPorId' => null], range(0, self::ACTUACIONES - 1));
    }

    /**
     * Las actuaciones de una hoja, siempre todas: las de antes tenían 10 y sin lugar.
     *
     * @return list<array<string, mixed>>
     */
    public static function servicios(object $h): array
    {
        $guardados = array_values(self::json($h->servicios));

        return array_map(fn (array $vacio, int $i) => array_merge($vacio, array_filter((array) ($guardados[$i] ?? []), fn ($v) => $v !== null)), self::serviciosVacios(), array_keys(self::serviciosVacios()));
    }

    /**
     * Una hoja tal como sale en papel.
     *
     * @return array{fecha: string, turno: string, agentes: list<array{num: string, firma: string}>, ordres: list<array{inici: string, final: string, servei: string}>, actuacions: array<int, array{hora: string, lloc: string, text: string}>, notas: string}
     */
    public function parteDeHoja(object $h): array
    {
        $fecha = substr((string) $h->fecha, 0, 10);
        $titulos = DB::table('ordenes_servicio')->whereIn('id', array_filter(array_column(self::json($h->ordenes_ejecutadas), 'ordenId')) ?: [0])->pluck('titulo', 'id');
        $ordres = array_map(fn (array $o) => ['inici' => (string) ($o['horaInicio'] ?? ''), 'final' => (string) ($o['horaFinal'] ?? ''),
            'servei' => implode(' · ', array_filter([$titulos[$o['ordenId'] ?? 0] ?? $o['ordenTitulo'] ?? '', $o['ordenTexto'] ?? '', $o['lugar'] ?? '', $o['descripcion'] ?? '']))], self::json($h->ordenes_ejecutadas));
        foreach ($this->previstas($fecha, (string) $h->turno)->whereNull('orden_id') as $v) {
            $ordres[] = ['inici' => '', 'final' => '', 'servei' => (string) $v->instruccion];
        }
        $actuacions = [];
        foreach (self::servicios($h) as $i => $s) {
            $actuacions[$i + 1] = ['hora' => (string) $s['hora'], 'lloc' => (string) $s['lugar'], 'text' => (string) $s['descripcion']];
        }

        return ['fecha' => $fecha, 'turno' => (string) $h->turno, 'ordres' => array_values($ordres), 'actuacions' => $actuacions, 'notas' => trim((string) $h->notas),
            'agentes' => array_map(fn (array $a) => ['num' => (string) ($a['numeroInterno'] ?? ''), 'firma' => empty($a['firmado']) ? '' : 'Signat'], array_values(self::json($h->agentes)))];
    }

    /**
     * Partes para rellenar a mano, con la fecha, el turno, los agentes del cuadrante y lo que los responsables hayan previsto.
     *
     * @param  list<string>  $claves  «2027-01-04|dia»
     * @return list<array<string, mixed>> como parteDeHoja()
     */
    public function partesEnBlanco(array $claves): array
    {
        $claves = array_values(array_unique(array_filter($claves, fn (string $k) => preg_match('/^\d{4}-\d{2}-\d{2}\|(dia|noche)$/', $k) && date('Y-m-d', (int) strtotime(substr($k, 0, 10))) === substr($k, 0, 10))));
        $partes = [];
        foreach ($claves as $clave) {
            [$fecha, $turno] = explode('|', $clave);
            $partes[] = ['fecha' => $fecha, 'turno' => $turno, 'actuacions' => [], 'notas' => '',
                'agentes' => $this->deTurno($fecha, $turno)->map(fn ($p) => ['num' => (string) $p->numero_interno, 'firma' => ''])->all(),
                'ordres' => $this->previstas($fecha, $turno)->map(fn ($v) => ['inici' => '', 'final' => '', 'servei' => (string) ($v->orden_titulo ?? $v->instruccion)])->all()];
        }

        return $partes;
    }

    /**
     * Fechas pedidas para cargar turnos: de entrada, hoy y los 13 días siguientes; como mucho, MAX_DIAS_PLAN.
     *
     * @return array{0: string, 1: string, 2: ?string} desde, hasta y el aviso si se ha recortado
     */
    public static function rangoPedido(mixed $desde, mixed $hasta): array
    {
        $fecha = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $desde = $fecha($desde) ?? Fechas::hoy();
        $hasta = $fecha($hasta) ?? date('Y-m-d', strtotime("{$desde} +13 days"));
        if ($hasta < $desde) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $tope = date('Y-m-d', strtotime($desde.' +'.(self::MAX_DIAS_PLAN - 1).' days'));

        return $hasta > $tope ? [$desde, $tope, 'Se cargan como máximo '.self::MAX_DIAS_PLAN.' días de una vez: se ha recortado hasta el '.Fechas::corta($tope).'.'] : [$desde, $hasta, null];
    }

    public function crear(Policia $u, string $f, string $turno): int
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || ! in_array($turno, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('Indica fecha y turno (día o tarde).');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $f, $turno) {
            Bloqueo::tomar("hoja|{$f}|{$turno}");
            if ($id = DB::table(self::TABLA)->where('fecha', $f)->where('turno', $turno)->value('id')) {
                return (int) $id; // ya existe: se abre la misma
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'hojasServicio');
            DB::table(self::TABLA)->insert(['id' => $id, 'fecha' => $f, 'turno' => $turno, 'agentes' => TextoCifrado::cifrarJson($this->deTurno($f, $turno)->map(fn ($p) => self::agente($p))->all()),
                'servicios' => TextoCifrado::cifrarJson(self::serviciosVacios()), 'ordenes_ejecutadas' => TextoCifrado::cifrarJson($this->ordenesPrecargadas($f, $turno)), 'notas' => '', 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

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
            $serv = self::servicios($h);
            foreach (self::serviciosVacios() as $i => $vacio) {
                $prev = $serv[$i] ?? $vacio;
                $hora = mb_substr(trim((string) ($d['servicios'][$i]['hora'] ?? '')), 0, 20);
                $desc = mb_substr(trim((string) ($d['servicios'][$i]['descripcion'] ?? '')), 0, 2000);
                $lugar = mb_substr(trim((string) ($d['servicios'][$i]['lugar'] ?? '')), 0, 200);
                $cambio = $hora !== (string) ($prev['hora'] ?? '') || $lugar !== (string) ($prev['lugar'] ?? '') || $desc !== (string) ($prev['descripcion'] ?? '');
                $serv[$i] = $vacio;
                $serv[$i]['hora'] = $hora;
                $serv[$i]['lugar'] = $lugar;
                $serv[$i]['descripcion'] = $desc;
                $serv[$i]['actualizadoEn'] = $cambio ? $ahora : ($prev['actualizadoEn'] ?? null);
                $serv[$i]['actualizadoPorId'] = $cambio ? (int) $u->id : ($prev['actualizadoPorId'] ?? null);
            }
            $ord = [];
            // El título de la orden va en la hoja: si se elimina del catálogo, se sigue sabiendo cuál era.
            $pedidas = array_map(fn ($o) => (int) ($o['ordenId'] ?? 0), (array) ($d['ordenes'] ?? []));
            $titulos = DB::table('ordenes_servicio')->whereIn('id', $pedidas ?: [0])->pluck('titulo', 'id')->all() + array_column(self::json($h->ordenes_ejecutadas), 'ordenTitulo', 'ordenId');
            foreach ((array) ($d['ordenes'] ?? []) as $o) {
                $fila = ['ordenId' => is_numeric($o['ordenId'] ?? null) ? (int) $o['ordenId'] : null];
                foreach (['ordenTexto' => 200, 'horaInicio' => 10, 'horaFinal' => 10, 'lugar' => 200, 'descripcion' => 2000] as $k => $max) {
                    $fila[$k] = mb_substr(trim((string) ($o[$k] ?? '')), 0, $max);
                }
                if ($fila['ordenId'] || implode('', array_slice($fila, 1))) {
                    $ord[] = $fila + ($fila['ordenId'] && isset($titulos[$fila['ordenId']]) ? ['ordenTitulo' => (string) $titulos[$fila['ordenId']]] : []) + ['actualizadoEn' => $ahora, 'actualizadoPorId' => (int) $u->id];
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
            DB::table(self::TABLA)->where('id', $id)->update(['servicios' => TextoCifrado::cifrarJson($serv), 'ordenes_ejecutadas' => TextoCifrado::cifrarJson($ord),
                'agentes' => TextoCifrado::cifrarJson($agentes), 'notas' => TextoCifrado::cifrar(mb_substr(trim((string) ($d['notas'] ?? '')), 0, 4000)), 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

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
                if (! $p || $p->eliminado || ! $p->activo || $p->esCuentaAdmin()) {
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
            DB::table(self::TABLA)->where('id', $id)->update(['agentes' => TextoCifrado::cifrarJson($ag->sortBy(fn ($a) => str_pad((string) $a['numeroInterno'], 10, '0', STR_PAD_LEFT))->values()->all()), 'actualizado_en' => now()]);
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
            ->each(function ($v) {
                $v->fecha = substr((string) $v->fecha, 0, 10);
                $v->instruccion = TextoCifrado::leer($v->instruccion);
            });
    }

    /**
     * Turnos (día y noche) de cada fecha del rango, con los agentes del cuadrante, lo previsto y si ya hay hoja.
     *
     * @return list<array{fecha: string, turno: string, clave: string, agentes: list<string>, previstas: list<object>, hojaId: ?int, finde: bool}>
     */
    public function turnosEntre(string $desde, string $hasta): array
    {
        $agentes = self::trabajoEntre($desde, $hasta)->get(['d.fecha', 'd.turno', 'p.id', 'p.numero_interno'])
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
                // Las instrucciones van cifradas: se comparan ya leídas, no en la consulta.
                $previstas = $this->previstas($f, $turno);
                foreach ($elementos as $e) {
                    $igual = $previstas->contains(fn ($v) => $e['orden_id'] ? (int) $v->orden_id === $e['orden_id'] : $v->orden_id === null && $v->instruccion === $e['instruccion']);
                    if ($igual) {
                        continue;
                    }
                    DB::table(self::TABLA_PREVISTAS)->insert(['fecha' => $f, 'turno' => $turno, 'orden_id' => $e['orden_id'], 'instruccion' => TextoCifrado::cifrar($e['instruccion']), 'creado_en' => now(), 'creado_por_id' => $u->id]);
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

    /** Se elimina una orden del catálogo: lo anotado en las hojas y lo previsto en los turnos se queda con su título. */
    public static function guardarTituloDeOrden(int $ordenId, string $titulo): void
    {
        DB::table(self::TABLA_PREVISTAS)->where('orden_id', $ordenId)->update(['instruccion' => TextoCifrado::cifrar($titulo)]);
        foreach (DB::table(self::TABLA)->select(['id', 'ordenes_ejecutadas'])->lazyById(200) as $h) {
            $ordenes = self::json($h->ordenes_ejecutadas);
            $suyas = array_keys(array_filter($ordenes, fn ($o) => (int) ($o['ordenId'] ?? 0) === $ordenId));
            foreach ($suyas as $i) {
                $ordenes[$i]['ordenTitulo'] = $titulo;
            }
            if ($suyas) {
                DB::table(self::TABLA)->where('id', $h->id)->update(['ordenes_ejecutadas' => TextoCifrado::cifrarJson($ordenes)]);
            }
        }
    }

    public function puedeEliminar(object $h, Policia $u): bool
    {
        return $u->gestionaCuadrante() || (int) $h->creado_por_id === (int) $u->id;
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
