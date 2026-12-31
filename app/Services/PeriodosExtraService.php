<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Periodos de inscripción de los turnos extra: los turnos cuyo plazo acaba el mismo día forman un periodo, con su propia lista
 * de preferencia, su propio «con cuántos te conformas» y su propio reparto. Nunca se mezclan dos.
 *
 * En cada turno («periodo» en TurnoExtraService::armar()) la clave del periodo es su id; 0 si el turno no tiene plazo y, si lo
 * tiene pero no está en ningún periodo, el día en que acaba en negativo (-20270120).
 */
class PeriodosExtraService
{
    public const TABLA = 'app_turnos_extra_periodos';

    /** Abrir, cambiar o cerrar un plazo se hace de uno en uno: así no quedan dos periodos abiertos para el mismo día. */
    private const COLA = 'turnos-extra-periodos';

    public function __construct(private Avisos $avisos) {}

    // ---------------------------------------------------------------- lectura

    public static function clave(?int $periodoId, ?string $limite): int
    {
        return $limite === null ? 0 : ($periodoId ?? -(int) str_replace('-', '', TurnoExtraService::diaDelPlazo($limite)));
    }

    /** ¿Es el mismo plazo? En el formulario va sin segundos. */
    public static function mismo(?string $antes, string $limite): bool
    {
        return $antes !== null && substr($antes, 0, 16) === substr($limite, 0, 16);
    }

    /** No se cierra un plazo poniéndole una fecha pasada: para eso está «Cerrar plazo», que lo cierra entero. */
    public static function assertFuturo(string $limite): void
    {
        if (! TurnoExtraService::plazoAbierto($limite)) {
            throw new ErrorNegocio('El plazo para apuntarse ya habría terminado. Para cerrarlo ya, usa «Cerrar plazo».');
        }
    }

    /** El id que se guarda en la base, o null si esa clave no es de un periodo guardado. */
    public static function id(int $clave): ?int
    {
        return $clave > 0 ? $clave : null;
    }

    private static function local(string $limite): DateTimeImmutable
    {
        return (new DateTimeImmutable($limite))->setTimezone(Fechas::tz());
    }

    /** «20 de enero», en hora local. */
    public static function dia(string $limite): string
    {
        $d = self::local($limite);

        return $d->format('j').' de '.mb_strtolower(CuadranteMensual::MESES[(int) $d->format('n')]);
    }

    /** Cómo se le nombra a un agente un plazo abierto: «Turnos a los que te puedes apuntar hasta el miércoles 20 de enero a las 14:00» (o «hasta hoy a las…»). */
    public static function paraApuntarse(?string $limite): string
    {
        if ($limite === null) {
            return 'Turnos a los que te puedes apuntar, sin plazo';
        }

        return 'Turnos a los que te puedes apuntar hasta '.(self::acabaHoy($limite) ? 'hoy a las '.self::local($limite)->format('H:i') : 'el '.self::texto($limite));
    }

    public static function acabaHoy(?string $limite): bool
    {
        return $limite !== null && self::local($limite)->format('Y-m-d') === Fechas::hoy();
    }

    /** «miércoles 20 de enero a las 14:00», en hora local. */
    public static function texto(string $limite): string
    {
        $d = self::local($limite);

        return explode(' ', Fechas::conDia($d->format('Y-m-d')))[0].' '.self::dia($limite).' a las '.$d->format('H:i');
    }

    /**
     * De esos periodos, los que se cerraron antes de tiempo, con el día en que tenían que acabar («20 de enero»). Con él los
     * conocen los agentes, y así se distinguen dos que se hayan cerrado el mismo día.
     *
     * @param  iterable<int>  $claves
     * @return array<int, string>
     */
    public static function cerradosAntes(iterable $claves): array
    {
        $ids = collect($claves)->filter(fn (int $c) => $c > 0)->unique();

        return $ids->isEmpty() ? [] : DB::table(self::TABLA)->whereIn('id', $ids)->whereNotNull('cerrado_en')->pluck('dia', 'id')->map(fn ($dia) => self::dia(substr((string) $dia, 0, 10).' 12:00'))->all();
    }

    /**
     * Cómo se llama en pantalla un plazo que ya ha terminado.
     *
     * @param  ?string  $diaPrevisto  cerradosAntes(), si se cerró antes de tiempo
     */
    public static function titulo(string $limite, ?string $diaPrevisto, string $acabo = 'Plazo que acabó el '): string
    {
        return $diaPrevisto !== null ? "Plazo del {$diaPrevisto}, cerrado antes" : $acabo.self::dia($limite);
    }

    /** «el plazo que acaba el 20 de enero» (o «acabó») y, si no tiene, «los turnos sin plazo». */
    public static function nombre(?string $limite): string
    {
        return $limite === null ? 'los turnos sin plazo' : 'el plazo que '.(TurnoExtraService::plazoAbierto($limite) ? 'acaba' : 'acabó').' el '.self::dia($limite);
    }

    /** «del plazo que…», «de los turnos…». */
    public static function del(?string $limite): string
    {
        return preg_replace('/^de el /', 'del ', 'de '.self::nombre($limite));
    }

    /**
     * Periodos abiertos que acaban ese día.
     *
     * @return Collection<int, object>
     */
    private function abiertosEl(string $dia, ?int $menos = null): Collection
    {
        return DB::table(self::TABLA)->where('dia', $dia)->whereNull('cerrado_en')->where('limite', '>', now()->format('Y-m-d H:i:s'))
            ->when($menos, fn ($q) => $q->where('id', '!=', $menos))->orderByDesc('limite')->get();
    }

    private function vacio(int $id): bool
    {
        foreach ([TurnoExtraService::TABLA, TurnoMunicipalService::T, TurnoMunicipalService::I] as $tabla) {
            if (DB::table($tabla)->where('periodo_id', $id)->exists()) {
                return false;
            }
        }

        return true;
    }

    /**
     * El periodo en el que está ahora un turno de Sa Pobla, para una plaza suya que vuelve a quedar libre o se añade.
     *
     * @param  array<string, mixed>  $g
     */
    public function deTurno(array $g): ?int
    {
        $suyo = $g['pendientes']->first(fn ($v) => ($v->periodo_id ?? null) !== null)?->periodo_id;
        if ($g['limite'] === null) {
            return null;
        }

        return $suyo !== null ? (int) $suyo : DB::table(self::TABLA)->where('limite', $g['limite'])->orderByDesc('id')->value('id');
    }

    // ---------------------------------------------------------------- abrir y cambiar

    /**
     * El periodo para un turno que se publica con ese plazo: el que ya está abierto y acaba ese día (con su hora) o uno nuevo.
     * Dentro de una transacción.
     *
     * @param  DateTimeImmutable  $inicio  cuándo empieza el turno (el primero, si son varios)
     * @param  bool  $aparte  si el que hay acaba después de que empiece el turno, abre otro (plazas que se publican solas)
     * @return array{id: int, limite: string}
     */
    public function para(string $limite, DateTimeImmutable $inicio, ?int $autorId, bool $aparte = false): array
    {
        Bloqueo::tomar(self::COLA);
        $dia = TurnoExtraService::diaDelPlazo($limite);
        $abiertos = $this->abiertosEl($dia);
        $vale = $abiertos->first(fn ($p) => new DateTimeImmutable($p->limite) <= $inicio);
        if ($vale) {
            return ['id' => (int) $vale->id, 'limite' => (string) $vale->limite];
        }
        if ($abiertos->isNotEmpty() && ! $aparte) {
            throw new ErrorNegocio('Ese día ya acaba otro plazo, el '.self::texto($abiertos[0]->limite).', después de que empiece este turno. Elige otro día.');
        }
        $id = DB::table(self::TABLA)->insertGetId(['dia' => $dia, 'limite' => $limite, 'creado_por_id' => $autorId, 'creado_en' => now()]);

        return ['id' => $id, 'limite' => $limite];
    }

    /**
     * Pone otro plazo a turnos ya publicados. Si son todos los de su periodo y ese día está libre, se mueve el periodo entero y
     * se conserva todo. Si no, pasan al periodo de ese día (abierto o nuevo): sus apuntados siguen apuntados, pero el turno
     * queda sin ordenar en la otra lista y tienen que volver a decir con cuántos se conforman. Siempre se les avisa.
     *
     * @param  list<array<string, mixed>>  $grupos
     * @return string el plazo que ha quedado (el del periodo al que se unen puede tener otra hora)
     */
    public function poner(Policia $u, array $grupos, string $limite, bool $aparte = false): string
    {
        return ComoUsuario::autorizado($u, function () use ($u, $grupos, $limite, $aparte) {
            Bloqueo::tomar(self::COLA);
            $queda = $limite;
            $abiertas = app(RepartoExtraService::class)->abiertas();
            [$conPlazas, $cubiertos] = collect($grupos)->partition(fn ($g) => $g['pendientes']->isNotEmpty());
            foreach ($cubiertos as $g) {
                $this->fijar($g, $limite, null); // ya no se reparte: solo cambia la fecha
            }
            foreach ($conPlazas->groupBy('periodo') as $clave => $gs) {
                $actual = $gs->first()['limite'];
                $abierto = $actual !== null && TurnoExtraService::plazoAbierto($actual);
                if ($abierto && self::mismo($actual, $limite)) {
                    $queda = $actual;

                    continue;
                }
                $dia = TurnoExtraService::diaDelPlazo($limite);
                $entero = $abierto && $clave > 0 && $abiertas->where('periodo', $clave)->pluck('clave')->diff($gs->pluck('clave'))->isEmpty();
                $otros = $this->abiertosEl($dia, $entero ? (int) $clave : null)->filter(function ($p) {
                    if (! $this->vacio((int) $p->id)) {
                        return true;
                    }
                    DB::table(self::TABLA)->where('id', $p->id)->delete();

                    return false;
                });
                if ($entero && $otros->isEmpty()) {
                    $this->moverEntero($u, (int) $clave, $gs, $actual, $limite);

                    continue;
                }
                if ($abierto && TurnoExtraService::diaDelPlazo($actual) === $dia && $otros->contains('id', $clave)) {
                    throw new ErrorNegocio('Todos los turnos que acaban el mismo día comparten el plazo ('.self::texto($actual).'). Para cambiar la hora, cambia el plazo entero.');
                }
                $queda = $this->traspasar($u, $gs, $limite, $aparte);
            }

            return $queda;
        });
    }

    /** @param  Collection<int, array<string, mixed>>  $gs */
    private function moverEntero(Policia $u, int $id, Collection $gs, string $antes, string $limite): void
    {
        DB::table(self::TABLA)->where('id', $id)->update(['dia' => TurnoExtraService::diaDelPlazo($limite), 'limite' => $limite]);
        foreach ($gs as $g) {
            $this->fijar($g, $limite, $id);
        }
        // También los que ya están cubiertos, por si alguno vuelve a quedar libre.
        foreach ([TurnoExtraService::TABLA, TurnoMunicipalService::T] as $tabla) {
            DB::table($tabla)->where('periodo_id', $id)->where('inscripcion_hasta', $antes)->update(['inscripcion_hasta' => $limite]);
        }
        $this->auditar($u, $id, 'extra_plazo_cambiar', 'Plazo de turnos extra cambiado', 'Acababa el '.self::texto($antes).' y ahora acaba el '.self::texto($limite).'.');
        $texto = 'Ha cambiado el plazo de tus turnos extra que acababa el '.self::dia($antes).': ahora acaba el '.self::texto($limite).'. Tu orden y tu número siguen igual.';
        $this->avisar($gs->flatMap(fn ($g) => array_keys(TurnoExtraService::apuntados($g)))->unique()->mapWithKeys(fn ($pid) => [$pid => $texto])->all());
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $conPlazas  del mismo periodo
     * @return string el plazo del periodo al que han pasado
     */
    private function traspasar(Policia $u, Collection $conPlazas, string $limite, bool $aparte): string
    {
        $antes = $conPlazas->first();
        $destino = $this->para($limite, $conPlazas->map(fn ($g) => Fechas::inicioTurno($g['fecha'], $g['turno']))->min(), (int) $u->id, $aparte);
        $suyos = [];
        foreach ($conPlazas as $g) {
            $this->fijar($g, $destino['limite'], $destino['id']);
            DB::table(RepartoExtraService::PREFERENCIAS)->where('fecha', $g['fecha'])->where('turno', $g['claveTurno'])->delete();
            foreach (array_keys(TurnoExtraService::apuntados($g)) as $pid) {
                $suyos[$pid][] = RepartoExtraService::turnoCorto($g);
            }
        }
        DB::table(RepartoExtraService::MAXIMOS)->where('periodo_id', $destino['id'])->whereIn('policia_id', array_keys($suyos))->delete();

        $nombres = $conPlazas->map(fn ($g) => RepartoExtraService::turnoCorto($g))->implode(', ');
        $this->auditar($u, $destino['id'], 'extra_plazo_cambiar', 'Turnos extra que cambian de plazo', "Entran en este plazo: {$nombres}. Estaban en ".self::nombre($antes['limite']).'.');
        if ($origen = self::id($antes['periodo'])) {
            if ($this->vacio($origen) && DB::table(self::TABLA)->where('id', $origen)->whereNull('copia')->delete()) {
                DB::table(RepartoExtraService::MAXIMOS)->where('periodo_id', $origen)->delete();
            } else {
                $this->auditar($u, $origen, 'extra_plazo_cambiar', 'Turnos extra que cambian de plazo', "Salen de este plazo: {$nombres}. Pasan al que acaba el ".self::texto($destino['limite']).'.');
            }
        }
        $this->avisar(array_map(fn (array $turnos) => (count($turnos) === 1 ? "El turno extra {$turnos[0]} pasa" : 'Los turnos extra '.implode(', ', $turnos).' pasan')
            .' al plazo que acaba el '.self::texto($destino['limite']).'. Sigues apuntado: '.(count($turnos) === 1 ? 'ordénalo' : 'ordénalos').' otra vez y di con cuántos turnos de ese plazo te conformas.', $suyos));

        return $destino['limite'];
    }

    /**
     * El plazo se guarda en todas las plazas del turno; el periodo, solo en las que están por asignar: las ya asignadas siguen
     * siendo del reparto en el que se dieron.
     *
     * @param  array<string, mixed>  $g
     */
    private function fijar(array $g, string $limite, ?int $periodo): void
    {
        if ($g['municipal']) {
            DB::table(TurnoMunicipalService::T)->where('id', $g['municipal']->id)->update(['inscripcion_hasta' => $limite, 'periodo_id' => $periodo]);

            return;
        }
        $ids = $g['vacantes']->pluck('id');
        DB::table(TurnoExtraService::TABLA)->whereIn('id', $ids)->update(['inscripcion_hasta' => $limite, 'actualizado_en' => now()]);
        DB::table(TurnoExtraService::TABLA)->whereIn('id', $ids)->whereNull('policia_asignado_id')->update(['periodo_id' => $periodo]);
    }

    // ---------------------------------------------------------------- cerrar

    /**
     * Cierra ya un periodo entero, con todos sus turnos de Sa Pobla y de otros municipios, como si su plazo acabara ahora. Los
     * apuntados ya no pueden cambiar su orden ni su número: se guarda cómo lo dejó cada uno y se les avisa.
     *
     * @return int turnos que se han cerrado
     */
    public function cerrar(Policia $u, int $clave): int
    {
        if (! app(TurnoExtraService::class)->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden cerrar el periodo de inscripción.');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $clave) {
            Bloqueo::tomar(self::COLA);
            $gs = app(RepartoExtraService::class)->abiertas()->filter(fn ($g) => $g['periodo'] === $clave && $g['limite'] !== null && TurnoExtraService::plazoAbierto($g['limite']))->values();
            if ($gs->isEmpty()) {
                throw new ErrorNegocio('El periodo de inscripción ya está cerrado.');
            }
            $antes = $gs->first()['limite'];
            $id = self::id($clave) ?? DB::table(self::TABLA)->insertGetId(['dia' => TurnoExtraService::diaDelPlazo($antes), 'limite' => $antes, 'creado_en' => now()]);
            $limite = TurnoExtraService::ahoraCerrado();
            DB::table(self::TABLA)->where('id', $id)->update(['limite' => $limite, 'cerrado_en' => now(), 'cerrado_por_id' => $u->id]);
            foreach ($gs as $g) {
                $this->fijar($g, $limite, $id);
            }
            // Los del mismo periodo que ya están cubiertos: si uno se queda sin nadie, tampoco se vuelve a abrir solo.
            foreach ([TurnoExtraService::TABLA, TurnoMunicipalService::T] as $tabla) {
                DB::table($tabla)->where(fn ($q) => $q->where('periodo_id', $id)->orWhere('inscripcion_hasta', $antes))
                    ->where('inscripcion_hasta', '>', $limite)->update(['inscripcion_hasta' => $limite]);
            }
            if ($id !== $clave) {
                DB::table(RepartoExtraService::MAXIMOS)->where('periodo_id', $clave)->update(['periodo_id' => $id]);
            }
            $this->guardarCopia($id);
            $n = $gs->count();
            $this->auditar($u, $id, 'extra_plazo_cerrar', 'Plazo de turnos extra cerrado antes de tiempo', 'Acababa el '.self::texto($antes).'. '.($n === 1 ? 'Se ha cerrado 1 turno.' : "Se han cerrado {$n} turnos."));
            $texto = 'Se ha cerrado antes de tiempo el plazo de tus turnos extra que acababa el '.self::dia($antes).'. Ya no puedes cambiar tu orden ni tu número: se reparten con lo que tenías puesto.';
            $this->avisar($gs->flatMap(fn ($g) => array_keys(TurnoExtraService::apuntados($g)))->unique()->mapWithKeys(fn ($pid) => [$pid => $texto])->all());

            return $n;
        });
    }

    /**
     * Guarda cómo quedó la lista de cada agente al cerrarse el periodo (su orden y su número), para poder explicar después el
     * reparto. Solo la primera vez: al cerrarlo, en la tarea de cada mañana o, a más tardar, antes de asignar su primer turno.
     */
    public function guardarCopia(int $clave): void
    {
        if ($clave <= 0 || ! DB::table(self::TABLA)->where('id', $clave)->whereNull('copia')->where('limite', '<=', now()->format('Y-m-d H:i:s'))->exists()) {
            return;
        }
        $copia = app(RepartoExtraService::class)->copiaDe($clave);
        if ($copia !== null) {
            DB::table(self::TABLA)->where('id', $clave)->whereNull('copia')->update(['copia' => json_encode($copia, JSON_UNESCAPED_UNICODE), 'copia_en' => now()]);
        }
    }

    /** Copia de los periodos que han acabado solos. */
    public function guardarCopias(): void
    {
        DB::table(self::TABLA)->whereNull('copia')->where('limite', '<=', now()->format('Y-m-d H:i:s'))->where('limite', '>=', now()->subDays(30)->format('Y-m-d H:i:s'))
            ->pluck('id')->each(fn ($id) => $this->guardarCopia((int) $id));
    }

    // ---------------------------------------------------------------- historial y avisos

    /**
     * Los últimos periodos, del más reciente al más antiguo, con quién los ha cerrado o cambiado y cómo quedó la lista de cada
     * agente al cerrarse.
     *
     * @return Collection<int, array{id: int, diaPrevisto: ?string, limite: string, abierto: bool, cerradoEn: ?string, cerradoPor: ?string, copia: ?array<string, mixed>, copiaEn: ?string, cambios: Collection<int, object>}>
     */
    public function historial(int $cuantos = 40): Collection
    {
        $filas = DB::table(self::TABLA)->orderByDesc('limite')->orderByDesc('id')->limit($cuantos)->get()
            ->reject(fn ($p) => $p->copia === null && $p->cerrado_en === null && $this->vacio((int) $p->id))->values();
        $nums = Policia::query()->whereIn('id', $filas->pluck('cerrado_por_id')->filter())->get()->mapWithKeys(fn (Policia $p) => [(int) $p->id => $p->numero_interno ? "Nº {$p->numero_interno}" : $p->etiqueta()]);
        $cambios = DB::table('app_auditoria')->whereIn('accion', ['extra_plazo_cerrar', 'extra_plazo_cambiar'])->whereIn('objetivo_label', $filas->map(fn ($p) => self::etiqueta((int) $p->id)))
            ->orderBy('id')->get()->groupBy('objetivo_label');

        $antes = self::cerradosAntes($filas->pluck('id')->map(fn ($id) => (int) $id));

        return $filas->map(fn ($p) => ['id' => (int) $p->id, 'diaPrevisto' => $antes[(int) $p->id] ?? null, 'limite' => (string) $p->limite, 'abierto' => $p->cerrado_en === null && TurnoExtraService::plazoAbierto($p->limite),
            'cerradoEn' => $p->cerrado_en, 'cerradoPor' => $nums[(int) $p->cerrado_por_id] ?? null, 'copia' => $p->copia === null ? null : json_decode($p->copia, true),
            'copiaEn' => $p->copia_en, 'cambios' => $cambios[self::etiqueta((int) $p->id)] ?? collect()]);
    }

    private static function etiqueta(int $id): string
    {
        return "Plazo {$id}";
    }

    private function auditar(Policia $u, int $id, string $accion, string $resumen, string $detalle): void
    {
        try {
            DB::table('app_auditoria')->insert(['accion' => $accion, 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_label' => self::etiqueta($id),
                'resumen' => $resumen, 'detalle' => $detalle, 'canal' => 'app', 'creado_en' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Al terminar de guardar, para no avisar de algo que al final no se ha guardado.
     *
     * @param  array<int, string>  $mensajes  agente => mensaje
     */
    private function avisar(array $mensajes): void
    {
        DB::afterCommit(function () use ($mensajes) {
            foreach ($mensajes as $pid => $mensaje) {
                $this->avisos->campana((int) $pid, 'info', $mensaje, '/turnos-extra#mi-orden', 'turnos-extra');
            }
        });
    }
}
