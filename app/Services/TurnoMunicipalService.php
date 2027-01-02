<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turnos extra en otros municipios (turnoMunicipalService.js): no entran en el cuadrante, pero cuentan
 * horas para la prioridad y se valida la jornada (Art. 1-2) contra el cuadrante local. Se ordenan y se reparten junto
 * con los de Sa Pobla (RepartoExtraService), con las mismas reglas.
 */
class TurnoMunicipalService
{
    public const T = 'turnos_municipales';

    public const I = 'turnos_municipales_inscripciones';

    private const UN_SOLO_DIA = 'Cada turno extra es de un solo día. Si son varios días, crea un turno para cada uno.';

    /** Municipios de Mallorca, para elegirlos al publicar un turno. */
    public const MUNICIPIOS = ['Alaró', 'Alcúdia', 'Algaida', 'Andratx', 'Ariany', 'Artà', 'Banyalbufar', 'Binissalem', 'Búger', 'Bunyola', 'Calvià', 'Campanet', 'Campos',
        'Capdepera', 'Consell', 'Costitx', 'Deià', 'Escorca', 'Esporles', 'Estellencs', 'Felanitx', 'Fornalutx', 'Inca', 'Lloret de Vistalegre', 'Lloseta', 'Llubí', 'Llucmajor',
        'Manacor', 'Mancor de la Vall', 'Maria de la Salut', 'Marratxí', 'Montuïri', 'Muro', 'Palma', 'Petra', 'Pollença', 'Porreres', 'Puigpunyent', 'Sa Pobla', 'Sant Joan',
        'Sant Llorenç des Cardassar', 'Santa Eugènia', 'Santa Margalida', 'Santa Maria del Camí', 'Santanyí', 'Selva', 'Sencelles', 'Ses Salines', 'Sineu', 'Sóller', 'Son Servera',
        'Valldemossa', 'Vilafranca de Bonany'];

    public function __construct(private TurnoExtraService $local, private Avisos $avisos) {}

    public function puedeCrear(?Policia $u): bool
    {
        return $u && $u->gestionaCuadrante();
    }

    public function puedeAsignar(?Policia $u): bool
    {
        return $this->local->puedeAsignar($u);
    }

    public function find(int $id, bool $bloquear = false): ?object
    {
        // Bloqueo consultivo: un agente no puede hacer SELECT … FOR UPDATE (RLS reserva UPDATE a los mandos).
        if ($bloquear) {
            Bloqueo::tomar("turno_municipal|{$id}");
        }

        return DB::table(self::T)->where('id', $id)->first();
    }

    public function inscripciones(int $turnoId): Collection
    {
        return DB::table(self::I)->where('turno_municipal_id', $turnoId)->orderBy('inscrito_en')->orderBy('id')->get();
    }

    /**
     * Las inscripciones de varios turnos, leídas de una vez.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, Collection<int, object>> por turno, como inscripciones()
     */
    public function inscripcionesDe(Collection $ids): Collection
    {
        return $ids->isEmpty() ? collect() : DB::table(self::I)->whereIn('turno_municipal_id', $ids)->orderBy('inscrito_en')->orderBy('id')->get()->groupBy('turno_municipal_id');
    }

    public static function estado(object $t, Collection $insc): string
    {
        if (! $t->activo) {
            return 'cerrado';
        }

        return self::cubierto($t, $insc) ? 'cubierto' : 'abierto';
    }

    /** ¿Tiene ya todas las plazas, o se ha dado por cubierto a mano? */
    public static function cubierto(object $t, Collection $insc): bool
    {
        return $t->cubierto_en !== null || ($t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas);
    }

    /** Bloque horario con el que se valida la jornada. */
    private static function bloque(object $t): ?string
    {
        return preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_inicio) && preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_fin) ? "extra@{$t->hora_inicio}-{$t->hora_fin}" : null;
    }

    /** Convocatoria completa, con la misma forma que las de Sa Pobla. */
    public function grupo(int $id, bool $bloquear = false): ?array
    {
        $t = $this->find($id, $bloquear);

        return $t ? self::armar($t, $this->inscripciones($id)) : null;
    }

    /**
     * El turno con la misma forma que TurnoExtraService::armar(), para que se ordene y se reparta junto con los de Sa Pobla.
     * Su «rep» es el id en negativo: así no se confunde con el de una plaza de Sa Pobla.
     *
     * @param  Collection<int, object>  $insc  inscripciones()
     * @return array<string, mixed>
     */
    public static function armar(object $t, Collection $insc): array
    {
        $id = (int) $t->id;
        $fecha = substr($t->fecha_inicio, 0, 10);
        $abierto = self::estado($t, $insc) === 'abierto';
        $asignadas = $insc->where('estado', 'asignado')->map(fn ($i) => (object) ['id' => (int) $i->id, 'policia_asignado_id' => (int) $i->policia_id,
            'asignado_por_id' => $i->asignado_por_id, 'asignado_en' => $i->asignado_en, 'periodo_id' => $i->periodo_id, 'inscripciones' => [['policiaId' => (int) $i->policia_id, 'estado' => 'asignado']
                + ($i->motivo_fuera_orden === null ? [] : ['via' => 'fuera_orden', 'motivoAsignacion' => $i->motivo_fuera_orden, 'tocabaId' => $i->tocaba_id])]])->values();
        $apuntados = $insc->where('estado', 'inscrito')->map(fn ($i) => ['policiaId' => (int) $i->policia_id, 'estado' => 'inscrito', 'inscritoEn' => $i->inscrito_en])->values()->all();
        $libres = ! $abierto ? 0 : ($t->plazas === null ? 1 : (int) $t->plazas - $asignadas->count());
        $pendientes = collect($libres > 0 ? range(1, $libres) : [])->map(fn (int $n) => (object) ['id' => $n, 'policia_asignado_id' => null, 'inscripciones' => $apuntados]);

        return [
            'clave' => "{$fecha}|mun-{$id}", 'claveTurno' => "mun-{$id}", 'ref' => "mun-{$id}", 'municipio' => (string) $t->municipio, 'municipal' => $t,
            'fecha' => $fecha, 'fechaFin' => substr($t->fecha_fin, 0, 10), 'turno' => (string) self::bloque($t),
            'vacantes' => $asignadas->concat($pendientes), 'pendientes' => $pendientes, 'asignadas' => $asignadas,
            'sinLimite' => $t->plazas === null, 'cubiertoManual' => $t->cubierto_en !== null, 'urgente' => (bool) $t->urgente,
            'motivo' => (string) $t->detalle, 'limite' => $t->inscripcion_hasta, 'periodo' => PeriodosExtraService::clave($t->periodo_id === null ? null : (int) $t->periodo_id, $t->inscripcion_hasta), 'plazasTotales' => $t->plazas === null ? null : (int) $t->plazas,
            'estado' => $abierto ? 'abierto' : 'cubierto', 'rep' => -$id, 'creadoPorId' => $t->creado_por_id ? (int) $t->creado_por_id : null,
            'snapshot' => is_string($t->prioridad_snapshot) ? json_decode($t->prioridad_snapshot, true) : $t->prioridad_snapshot,
            'rechazados' => $insc->where('estado', 'rechazado')->map(fn ($i) => (int) $i->policia_id)->values()->all(),
        ];
    }

    /**
     * Convocatorias activas de ese día en adelante, con la forma de armar().
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function convocados(string $desde): Collection
    {
        $turnos = DB::table(self::T)->where('activo', true)->where('fecha_inicio', '>=', $desde)->orderBy('fecha_inicio')->orderBy('id')->get();
        $insc = $this->inscripcionesDe($turnos->pluck('id'));

        return $turnos->map(fn ($t) => self::armar($t, $insc[$t->id] ?? collect()));
    }

    /**
     * Turnos asignados a esos agentes en el reparto de esos periodos, con las columnas de las plazas de Sa Pobla.
     *
     * @param  list<int>  $pids
     * @param  list<int>  $periodos
     * @return Collection<int, object>
     */
    public function asignadosA(array $pids, array $periodos): Collection
    {
        return DB::table(self::I.' as i')->join(self::T.' as t', 't.id', '=', 'i.turno_municipal_id')->whereIn('i.policia_id', $pids)->where('i.estado', 'asignado')
            ->whereIn('i.periodo_id', $periodos)->where(fn ($q) => $q->where('i.periodo_id', '!=', 0)->orWhere('t.fecha_inicio', '>=', Fechas::hoy()))
            ->get(['i.policia_id', 'i.periodo_id', 'i.asignado_en', 't.fecha_inicio', 't.hora_inicio', 't.hora_fin', 't.municipio'])
            ->map(fn ($r) => (object) ['policia_asignado_id' => (int) $r->policia_id, 'fecha' => $r->fecha_inicio, 'turno' => (string) self::bloque($r), 'asignado_en' => $r->asignado_en, 'municipio' => $r->municipio, 'periodo_id' => $r->periodo_id]);
    }

    /** Inscripción del agente en el turno. */
    public function inscripcionDe(int $id, int $pid): int
    {
        return (int) (DB::table(self::I)->where('turno_municipal_id', $id)->where('policia_id', $pid)->where('estado', 'inscrito')->value('id')
            ?? throw new ErrorNegocio('Solo se puede asignar a alguien que se haya apuntado. Para otro agente usa «Asignar por urgencia».'));
    }

    /**
     * ¿Puede el agente hacer este turno? Como TurnoExtraService::validar().
     *
     * @return array{ok: bool, motivo?: string, error?: string, self?: string, porque?: string}
     */
    public function validar(object $t, ?Policia $p, ?AgendaAgentes $datos = null): array
    {
        if (! $p || $p->eliminado || ! $p->activo) {
            return ['ok' => false, 'motivo' => 'Agente no disponible', 'error' => 'El policía no está activo.', 'self' => TurnoExtraService::NO_PUEDES.'tu usuario no está disponible.', 'porque' => 'Tu usuario no está disponible.'];
        }
        try {
            $this->assertJornada($t, $p, $datos);
        } catch (ErrorNegocio $e) {
            $motivo = rtrim((string) preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.');

            // «Está de baja…», «Tiene un turno…» → «estás de baja…», «tienes un turno…»
            $porque = lcfirst((string) preg_replace(['/^está /u', '/^tiene /u', '/^es /u'], ['estás ', 'tienes ', 'eres '], $motivo));

            return ['ok' => false, 'motivo' => ucfirst($motivo), 'error' => $e->getMessage(), 'self' => TurnoExtraService::NO_PUEDES."{$porque}.", 'porque' => ucfirst($porque).'.'];
        }

        return ['ok' => true];
    }

    /**
     * Por qué el agente no puede apuntarse por su jornada (16 h seguidas, descanso, solapes) o una ausencia, o null si puede.
     *
     * @param  AgendaAgentes|null  $datos  cuadrante y ausencias ya leídos, al comprobar varios turnos seguidos
     */
    public function motivoNoPuedeApuntarse(object $t, Policia $p, ?AgendaAgentes $datos = null): ?string
    {
        if (self::esCuentaAdmin($p)) {
            return 'No puedes apuntarte a este turno extra: la cuenta «admin» es solo de gestión.';
        }

        return $this->validar($t, $p, $datos)['self'] ?? null;
    }

    /** La cuenta técnica «admin» solo gestiona: ni se apunta ni entra en el orden por horas. */
    private static function esCuentaAdmin(Policia $p): bool
    {
        return $p->esCuentaAdmin();
    }

    private function assertJornada(object $t, Policia $p, ?AgendaAgentes $datos = null): void
    {
        $b = self::bloque($t);
        if (! $b) {
            return;
        }
        $f = substr($t->fecha_inicio, 0, 10);
        $fin = substr($t->fecha_fin, 0, 10);
        $pid = (int) $p->id;
        $datos = $datos?->cubre($pid, $f) && $datos->cubre($pid, $fin) ? $datos : new AgendaAgentes([$pid], [$f, $fin]);
        foreach (Prioridad::diasMunicipal($t) as $f) {
            $ausencia = $datos->ausencia($pid, $f);
            $choque = $ausencia ? null : $datos->choque($pid, $f, $b, isset($t->id) ? ['municipal', (int) $t->id] : null);
            if ($ausencia || $choque) {
                throw new ErrorNegocio('Nº '.($p->numero_interno ?: $pid).': '.($ausencia ? "está de {$ausencia} el ".Fechas::corta($f) : ($choque['tutor'] ? 'es ' : 'tiene ').$choque['motivo']).'.');
            }
            Jornada::assertAlAnadir($p, $f, $b, $datos);
        }
    }

    /** Ni por urgencia se asigna un turno que se pisa con otro servicio. */
    private function assertPosible(object $t, Policia $p): void
    {
        $b = self::bloque($t);
        $datos = new AgendaAgentes([(int) $p->id], [substr($t->fecha_inicio, 0, 10), substr($t->fecha_fin, 0, 10)]);
        foreach ($b ? Prioridad::diasMunicipal($t) : [] as $f) {
            if ($imposible = $datos->imposible((int) $p->id, $f, $b, ['municipal', (int) $t->id])) {
                throw new ErrorNegocio('Nº '.($p->numero_interno ?: $p->id).": {$imposible}. No se puede asignar ni por urgencia.");
            }
        }
    }

    /** El horario de cada día: no puede durar menos del mínimo de un turno extra ni más de la jornada máxima, como los de Sa Pobla. */
    private static function assertHorario(string $fecha, string $inicio, string $fin): void
    {
        if ($inicio === $fin) {
            throw new ErrorNegocio('La hora de inicio y la de fin son la misma. Cambia una de las dos.');
        }
        TurnoExtraService::turnoDe('rango', null, $inicio, $fin, $fecha);
    }

    private static function validarDatos(array $d): array
    {
        $municipio = trim((string) ($d['municipio'] ?? ''));
        if ($municipio === '') {
            throw new ErrorNegocio('Indica el municipio.');
        }
        $ini = (string) ($d['fecha_inicio'] ?? '');
        $fin = (string) ($d['fecha_fin'] ?? '') ?: $ini;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica fecha de inicio y fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 30) {
            throw new ErrorNegocio('Un turno en otro municipio no puede abarcar más de 31 días.');
        }
        $hi = trim((string) ($d['hora_inicio'] ?? ''));
        $hf = trim((string) ($d['hora_fin'] ?? ''));
        if (! preg_match('/^\d{2}:\d{2}$/', $hi) || ! preg_match('/^\d{2}:\d{2}$/', $hf)) {
            throw new ErrorNegocio('Indica hora de inicio y fin (HH:MM).');
        }
        $detalle = trim((string) ($d['detalle'] ?? ''));
        if ($detalle === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }

        return [$municipio, TurnoExtraService::plazas($d['plazas'] ?? null), $ini, $fin, $hi, $hf, $detalle];
    }

    public function crear(Policia $u, array $d): int
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden crear turnos extra en otro municipio.');
        }
        [$municipio, $plazas, $ini, $fin, $hi, $hf, $detalle] = self::validarDatos($d);
        if ($fin !== $ini) {
            throw new ErrorNegocio(self::UN_SOLO_DIA);
        }
        self::assertHorario($ini, $hi, $hf);
        $inicio = new DateTimeImmutable("{$ini} {$hi}", Fechas::tz());
        if ($inicio <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('No se puede convocar un turno extra que ya ha empezado.');
        }
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, $inicio, true, true);
        $urgente = (bool) ($d['urgente'] ?? false);
        $id = ComoUsuario::run($u, function () use ($u, $municipio, $plazas, $ini, $fin, $hi, $hf, $detalle, $limite, $inicio, $urgente) {
            $periodo = app(PeriodosExtraService::class)->para($limite, $inicio, (int) $u->id);

            return DB::table(self::T)->insertGetId([
                'municipio' => $municipio, 'plazas' => $plazas, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf,
                'detalle' => $detalle, 'activo' => true, 'inscripcion_hasta' => $periodo['limite'], 'periodo_id' => $periodo['id'], 'urgente' => $urgente, 'creado_por_id' => $u->id, 'creado_en' => now(),
            ]);
        });
        $this->anunciar($this->find($id), $plazas, (int) $u->id);

        return $id;
    }

    /** Avisa de un turno de otro municipio a toda la plantilla, a cada uno con el turno que tiene ese día. */
    private function anunciar(object $t, ?int $plazasLibres, ?int $excluir, bool $reabierto = false): void
    {
        $urg = (bool) $t->urgente;
        $plz = $plazasLibres === null ? 'sin límite de plazas' : "{$plazasLibres} plaza".($plazasLibres > 1 ? 's' : '');
        $f = substr($t->fecha_inicio, 0, 10);
        $base = ($urg ? '🚨 URGENTE · ' : '').($reabierto ? 'Plaza libre de nuevo en turno extra en otro municipio' : 'Nuevo turno extra en otro municipio')
            ." ({$t->municipio}): ".Fechas::corta($f).($t->fecha_fin !== $t->fecha_inicio ? '–'.Fechas::corta($t->fecha_fin) : '')." ({$plz}).";
        foreach ($this->avisos->plantel($excluir) as $p) {
            $this->avisos->campana((int) $p->id, $urg ? 'warning' : 'info', "{$base} Tu turno ese día: ".TurnoExtraService::resumenDia((int) $p->id, $f).'. '.($urg ? 'Se necesita cobertura lo antes posible. Apúntate si puedes.' : 'Apúntate si puedes cubrirlo.'), "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        }
    }

    public function actualizar(Policia $u, int $id, array $d): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden editar este turno extra.');
        }
        [$municipio, $plazas, $ini, $fin, $hi, $hf, $detalle] = self::validarDatos($d);
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, new DateTimeImmutable("{$ini} {$hi}", Fechas::tz()), false, true);
        [$antes, $cambioHorario, $inscripciones] = ComoUsuario::run($u, function () use ($u, $id, $municipio, $plazas, $ini, $fin, $hi, $hf, $detalle, $limite, $d) {
            Bloqueo::tomar(TurnoExtraService::COLA);
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno extra en otro municipio no encontrado.');
            $asig = $this->inscripciones($id)->where('estado', 'asignado');
            if ($plazas !== null && $plazas < $asig->count()) {
                throw new ErrorNegocio("Hay {$asig->count()} policía(s) asignado(s). Las plazas no pueden ser menos.");
            }
            $nuevo = (object) ['id' => $id, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf];
            $cambio = $ini !== substr($t->fecha_inicio, 0, 10) || $fin !== substr($t->fecha_fin, 0, 10) || $hi !== $t->hora_inicio || $hf !== $t->hora_fin;
            $ahora = new DateTimeImmutable('now', Fechas::tz());
            if ($cambio && new DateTimeImmutable("{$ini} {$hi}", Fechas::tz()) <= $ahora
                && ($ini !== substr($t->fecha_inicio, 0, 10) || new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) > $ahora)) {
                throw new ErrorNegocio('No se puede mover un turno extra a un día u hora que ya ha pasado.');
            }
            // Los de varios días son de antes: se pueden seguir editando, pero ya no se hace ninguno nuevo.
            if ($fin !== $ini && substr($t->fecha_fin, 0, 10) === substr($t->fecha_inicio, 0, 10)) {
                throw new ErrorNegocio(self::UN_SOLO_DIA);
            }
            if ($cambio) {
                self::assertHorario($ini, $hi, $hf);
                $conf = [];
                foreach ($asig as $i) {
                    try {
                        $this->assertJornada($nuevo, Policia::find($i->policia_id));
                    } catch (ErrorNegocio $e) {
                        $conf[] = '· '.$e->getMessage();
                    }
                }
                if ($conf) {
                    throw new ErrorNegocio("No se puede cambiar fecha/horario: hay agentes asignados con conflicto. Desasígnalos primero.\n".implode("\n", $conf));
                }
            }
            DB::table(self::T)->where('id', $id)->update([
                'municipio' => $municipio, 'plazas' => $plazas, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf,
                'detalle' => $detalle, 'urgente' => (bool) ($d['urgente'] ?? false),
            ] + ($plazas !== null ? ['cubierto_en' => null] : []));
            if ($ini !== substr($t->fecha_inicio, 0, 10)) {
                // El orden de preferencia de los apuntados sigue al turno.
                DB::table(RepartoExtraService::PREFERENCIAS)->where('turno', "mun-{$id}")->update(['fecha' => $ini]);
            }
            if (! PeriodosExtraService::mismo($t->inscripcion_hasta, $limite)) {
                PeriodosExtraService::assertFuturo($limite);
                app(PeriodosExtraService::class)->poner($u, [$this->grupo($id)], $limite);
            }

            return [$t, $cambio, $this->inscripciones($id)];
        });
        // Del plazo ya avisa PeriodosExtraService: aquí, solo si cambia el turno, las plazas o el detalle.
        if ($cambioHorario || $antes->municipio !== $municipio || ($antes->plazas === null ? null : (int) $antes->plazas) !== $plazas || trim((string) $antes->detalle) !== trim((string) $detalle)) {
            $era = $cambioHorario ? ' Antes era el '.Fechas::corta($antes->fecha_inicio).", {$antes->hora_inicio}–{$antes->hora_fin}." : '';
            foreach ($inscripciones->where('estado', 'inscrito')->where('policia_id', '!=', $u->id) as $i) {
                $this->avisos->campana((int) $i->policia_id, 'info', "Ha cambiado un turno extra al que te apuntaste en {$municipio}: ".Fechas::corta($ini).($fin !== $ini ? '–'.Fechas::corta($fin) : '').", {$hi}–{$hf}.{$era}", "/turnos-extra/mun-{$id}", 'turnos-extra');
            }
        }
        if ($cambioHorario) {
            foreach ($inscripciones->where('estado', 'asignado') as $i) {
                $this->avisos->campana((int) $i->policia_id, 'info', "Han actualizado tu turno extra asignado en {$municipio}: ".Fechas::corta($ini)." {$hi}–{$hf}.", "/turnos-extra/mun-{$id}", 'turnos-extra');
            }
        }
    }

    /** Cerrar la convocatoria (no admite más inscripciones). Si no estaba cubierta, se avisa a los apuntados. */
    public function cerrar(Policia $u, int $id): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden cerrar este turno extra.');
        }
        $t = ComoUsuario::run($u, function () use ($id) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria ya está cerrada.');
            }
            $patch = ['activo' => false];
            if (! $t->prioridad_snapshot) {
                $patch['prioridad_snapshot'] = json_encode($this->snapshot($t));
            }
            DB::table(self::T)->where('id', $id)->update($patch);

            return $t;
        });
        $insc = $this->inscripciones($id);
        if (self::cubierto($t, $insc)) {
            return; // a quien no le ha tocado se lo dice AvisosTurnosExtraService
        }
        foreach ($insc->where('estado', 'inscrito') as $i) {
            $this->avisos->campana((int) $i->policia_id, 'warning', "Se ha cerrado el turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio).' al que te habías apuntado.', "/turnos-extra/mun-{$id}", 'turnos-extra');
        }
    }

    private function snapshot(object $t, ?array $stats = null): array
    {
        $anio = (int) substr($t->fecha_inicio, 0, 4);
        $stats ??= Prioridad::stats($anio);
        $part = [];
        foreach ($this->inscripciones((int) $t->id)->whereIn('estado', ['inscrito', 'asignado', 'rechazado']) as $i) {
            if (($p = Policia::find($i->policia_id)) && ! self::esCuentaAdmin($p)) {
                $part[] = ['policia' => $p, 'ok' => $i->estado !== 'rechazado', 'motivo' => $i->estado === 'rechazado' ? 'Rechazado' : null, 'estado' => $i->estado === 'asignado' ? 'asignado' : 'inscrito'];
            }
        }

        return Prioridad::snapshot($anio, $stats, $part);
    }

    /**
     * Quien gestiona el cuadrante apunta a un agente mientras el plazo está abierto, con las mismas reglas que si
     * se apuntara él. Queda como un apuntado más y se le avisa.
     */
    public function inscribirEnNombreDe(Policia $autor, int $id, int $pid): void
    {
        $agente = TurnoExtraService::agenteParaApuntar($autor, $pid);
        try {
            $ronda = $this->inscribirse($agente, $id, $autor);
        } catch (ErrorNegocio $e) {
            throw new ErrorNegocio(TurnoExtraService::enTercera($agente, $e->getMessage()));
        }
        $t = $this->find($id);
        $quien = $autor->numero_interno ?: $autor->username;
        $numero = app(RepartoExtraService::class)->avisoNumero($agente, $ronda, [-$id]);
        $this->avisos->campana((int) $agente->id, 'info', "Nº {$quien} te ha apuntado al turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio).'. Se asignará por prioridad entre los apuntados. Si no puedes, desapúntate.'.($numero ? " {$numero}" : ''),
            "/turnos-extra/mun-{$id}", 'turnos-extra');
        try {
            DB::table('app_auditoria')->insert(['accion' => 'extra_apuntar_otro', 'actor_id' => $autor->id, 'actor_label' => $autor->nombre ?: $autor->username,
                'objetivo_id' => $agente->id, 'objetivo_label' => (string) ($agente->numero_interno ?: $agente->username),
                'resumen' => "Apuntado al turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio), 'detalle' => "Nº {$quien} apunta a Nº ".($agente->numero_interno ?: $agente->username).'.', 'canal' => 'app']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  Policia|null  $autor  quien lo apunta en su nombre (null si se apunta él)
     * @return bool si empieza una ronda nueva: tiene que volver a decir con cuántos se conforma
     */
    public function inscribirse(Policia $u, int $id, ?Policia $autor = null): bool
    {
        return ComoUsuario::run($autor ?? $u, function () use ($u, $id): bool {
            $t = $this->find($id, true);
            if (! $t || ! $t->activo) {
                throw new ErrorNegocio('Este turno extra en otro municipio no está disponible.');
            }
            $insc = $this->inscripciones($id);
            if (self::estado($t, $insc) === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            if (! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                throw new ErrorNegocio('El plazo para apuntarse a este turno extra ha terminado.');
            }
            if (new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) <= new DateTimeImmutable('now', Fechas::tz())) {
                throw new ErrorNegocio('Este turno extra ya ha empezado.');
            }
            $ya = $insc->firstWhere('policia_id', $u->id);
            if ($ya && in_array($ya->estado, ['inscrito', 'asignado'], true)) {
                throw new ErrorNegocio('Ya estás apuntado en este turno.');
            }
            if ($ya && $ya->estado === 'rechazado') {
                throw new ErrorNegocio('Tu inscripción a este turno ya fue rechazada.');
            }
            if ($motivo = $this->motivoNoPuedeApuntarse($t, $u)) {
                throw new ErrorNegocio($motivo);
            }
            // La tabla tiene UNIQUE(turno, policía): si se había borrado, se reactiva la fila.
            if ($ya) {
                DB::table(self::I)->where('id', $ya->id)->update(['estado' => 'inscrito', 'inscrito_en' => now(), 'asignado_por_id' => null, 'asignado_en' => null]);
            } else {
                DB::table(self::I)->insert(['turno_municipal_id' => $id, 'policia_id' => $u->id, 'estado' => 'inscrito', 'inscrito_en' => now()]);
            }

            return app(RepartoExtraService::class)->empezarRonda((int) $u->id, self::armar($t, $insc)['periodo']);
        });
    }

    public function cancelarInscripcion(Policia $u, int $id): void
    {
        $ins = DB::table(self::I)->where('turno_municipal_id', $id)->where('policia_id', $u->id)->first();
        if (! $ins || ! in_array($ins->estado, ['inscrito', 'asignado'], true)) {
            throw new ErrorNegocio('No estás apuntado a este turno.');
        }
        if ($ins->estado === 'asignado') {
            $this->desasignar($u, (int) $ins->id);

            return;
        }
        ComoUsuario::run($u, function () use ($u, $ins, $id) {
            app(PeriodosExtraService::class)->guardarCopia($this->grupo($id)['periodo']);
            DB::table(self::I)->where('id', $ins->id)->where('estado', 'inscrito')->update(['estado' => 'cancelado']);
            DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $u->id)->where('turno', "mun-{$id}")->delete();
        });
    }

    /**
     * Asignación normal, como TurnoExtraService::asignar(): solo a apuntados, con el plazo terminado y en el orden del reparto.
     * Con $motivoFueraDeOrden se puede dar a otro apuntado: el motivo queda en su inscripción y en la auditoría.
     *
     * @param  array<string, int>  $enBlanco  plazas que la propuesta deja sin asignar (RepartoExtraService::estado())
     */
    public function asignar(Policia $u, int $inscripcionId, ?string $motivoFueraDeOrden = null, array $enBlanco = []): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        $motivoFueraDeOrden = trim((string) $motivoFueraDeOrden);
        [$t, $p, $fueraDeOrden] = ComoUsuario::autorizado($u, function () use ($u, $inscripcionId, $motivoFueraDeOrden, $enBlanco) {
            Bloqueo::tomar(TurnoExtraService::COLA);
            $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
            $t = $this->find((int) $ins->turno_municipal_id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if ($ins->estado !== 'inscrito') {
                throw new ErrorNegocio('Solo se pueden asignar inscripciones pendientes.');
            }
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            $insc = $this->inscripciones((int) $t->id);
            if (self::estado($t, $insc) === 'cubierto') {
                throw new ErrorNegocio($t->plazas !== null ? "Ya hay {$t->plazas} policía(s) asignado(s) para este turno." : 'Este turno extra ya está cubierto.');
            }
            $p = Policia::find($ins->policia_id);
            if (! $p || $p->eliminado || ! $p->activo) {
                throw new ErrorNegocio('El policía no está activo.');
            }
            if ($t->inscripcion_hasta !== null && TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                throw new ErrorNegocio('El plazo para apuntarse todavía no ha terminado (hasta el '.(new DateTimeImmutable($t->inscripcion_hasta))->setTimezone(Fechas::tz())->format('d/m/Y H:i').'). Se reparte cuando termine.');
            }
            $this->assertJornada($t, $p);
            $periodo = self::armar($t, $insc)['periodo'];
            app(PeriodosExtraService::class)->guardarCopia($periodo);
            $fueraDeOrden = app(RepartoExtraService::class)->comprobarOrden(self::armar($t, $insc), $p, $motivoFueraDeOrden, $enBlanco);
            $stats = Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'inscrito')->update(['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'periodo_id' => $periodo,
                'motivo_fuera_orden' => $fueraDeOrden['motivo'] ?? null, 'tocaba_id' => isset($fueraDeOrden['tocaba']) ? (int) $fueraDeOrden['tocaba']->id : null])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $insc = $this->inscripciones((int) $t->id);
            if ($t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas) {
                DB::table(self::T)->where('id', $t->id)->update(['prioridad_snapshot' => json_encode($this->snapshot($t, $stats))]);
            }

            return [$t, $p, $fueraDeOrden];
        });
        if ($fueraDeOrden) {
            $num = $p->numero_interno ?: $p->username;
            $tocaba = $fueraDeOrden['tocaba'];
            try {
                DB::table('app_auditoria')->insert(['accion' => 'turno_extra_fuera_orden', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
                    'objetivo_id' => $p->id, 'objetivo_label' => (string) $num, 'resumen' => "Turno extra fuera de orden · Nº {$num} · {$t->municipio} ".Fechas::corta($t->fecha_inicio),
                    'detalle' => "Asignado a Nº {$num} el turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio)
                        .($tocaba ? '. Por el reparto le tocaba a Nº '.($tocaba->numero_interno ?: $tocaba->id) : '').". Motivo: {$fueraDeOrden['motivo']}", 'canal' => 'app']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->avisarAsignado($t, $p, false);
    }

    /**
     * Candidatos (inscritos) con elegibilidad y orden de prioridad.
     *
     * @param  bool  $comprobar  false: solo se enseña quién está apuntado (ya se comprobó al apuntarse); true si se va a asignar
     * @param  AgendaAgentes|null  $datos  cuadrante y ausencias de los apuntados, si ya se han leído
     */
    public function candidatos(object $t, Collection $insc, ?array $stats = null, bool $comprobar = true, ?AgendaAgentes $datos = null): Collection
    {
        $stats ??= Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
        $inscritos = $insc->where('estado', 'inscrito');
        $agentes = $inscritos->isEmpty() ? collect() : Policia::query()->whereIn('id', $inscritos->pluck('policia_id'))->get()->keyBy('id');
        $datos ??= new AgendaAgentes($agentes->keys()->all(), [substr($t->fecha_inicio, 0, 10), substr($t->fecha_fin, 0, 10)]);
        $lista = $inscritos->map(function ($i) use ($t, $stats, $comprobar, $agentes, $datos) {
            $p = $agentes[$i->policia_id] ?? null;
            if (! $p || $p->eliminado || ! $p->activo || self::esCuentaAdmin($p)) {
                return null;
            }
            try {
                if ($comprobar) {
                    $this->assertJornada($t, $p, $datos);
                }
                $ok = true;
                $motivo = null;
            } catch (ErrorNegocio $e) {
                $ok = false;
                $motivo = preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage());
            }

            return (object) ['inscripcion' => $i, 'policia' => $p, 'ok' => $ok, 'motivo' => $motivo, 'stats' => $stats[(int) $p->id] ?? Prioridad::vacio()];
        })->filter();
        $eleg = collect(Prioridad::ordenar($lista->filter(fn ($c) => $c->ok), $stats, fn ($c) => $c->policia));

        return $eleg->concat($lista->reject(fn ($c) => $c->ok)->values());
    }

    /** Urgencia: cualquier agente, sin orden de prioridad; con $forzar, aunque choque con la jornada o no queden plazas. */
    public function asignarManual(Policia $u, int $id, int $pid, bool $forzar = false): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        [$t, $p, $saltado] = ComoUsuario::autorizado($u, function () use ($u, $id, $pid, $forzar) {
            Bloqueo::tomar(TurnoExtraService::COLA);
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            $p = Policia::find($pid);
            if (! $p || $p->eliminado || ! $p->activo || self::esCuentaAdmin($p)) {
                throw new ErrorNegocio('El policía no está activo.');
            }
            $insc = $this->inscripciones($id);
            $ya = $insc->firstWhere('policia_id', $pid);
            if ($ya && $ya->estado === 'asignado') {
                throw new ErrorNegocio('Ese agente ya está asignado a este turno.');
            }
            TurnoExtraService::assertSinAusencia($p, substr($t->fecha_inicio, 0, 10), substr($t->fecha_fin, 0, 10));
            if (! $forzar && $t->cubierto_en) {
                throw new ErrorNegocio('Este turno extra ya está cubierto. Marca «Asignar igualmente» para añadirlo por urgencia.');
            }
            if (! $forzar && $t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas) {
                throw new ErrorNegocio("Ya hay {$t->plazas} policía(s) asignado(s). Marca «Asignar igualmente» para añadir una plaza más por urgencia.");
            }
            $saltado = null;
            try {
                $this->assertJornada($t, $p);
            } catch (ErrorNegocio $e) {
                $saltado = rtrim((string) preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.');
                $this->assertPosible($t, $p);
                if (! $forzar) {
                    throw new ErrorNegocio($e->getMessage().' Marca «Asignar igualmente» para hacerlo por urgencia.');
                }
                Log::notice('Turno municipal asignado por urgencia saltando la jornada', ['turno' => $id, 'agente' => $pid, 'por' => $u->id]);
            }
            $periodo = self::armar($t, $insc)['periodo'];
            app(PeriodosExtraService::class)->guardarCopia($periodo);
            // Por urgencia solo cuenta para su número si estaba apuntado.
            $datos = ['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'periodo_id' => $ya?->estado === 'inscrito' ? $periodo : null, 'motivo_fuera_orden' => null, 'tocaba_id' => null];
            $ya ? DB::table(self::I)->where('id', $ya->id)->update($datos)
                : DB::table(self::I)->insert($datos + ['turno_municipal_id' => $id, 'policia_id' => $pid, 'inscrito_en' => now()]);

            return [$t, $p, $saltado];
        });
        if ($saltado !== null) {
            try {
                DB::table('app_auditoria')->insert(['accion' => 'turno_extra_igualmente', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
                    'objetivo_id' => $p->id, 'objetivo_label' => (string) ($p->numero_interno ?: $p->username),
                    'resumen' => 'Turno extra asignado igualmente · Nº '.($p->numero_interno ?: $p->username)." · {$t->municipio} ".Fechas::corta($t->fecha_inicio),
                    'detalle' => "Asignado por urgencia aunque la app avisaba: {$saltado}.", 'canal' => 'app']);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->avisarAsignado($t, $p, true);
    }

    private function avisarAsignado(object $t, Policia $p, bool $urgencia): void
    {
        $this->avisos->campana((int) $p->id, 'success', ($urgencia ? 'Te han asignado por urgencia el turno extra en ' : 'Te han asignado el turno extra en otro municipio de ')."{$t->municipio} (".Fechas::corta($t->fecha_inicio).').', "/turnos-extra/mun-{$t->id}", 'turnos-extra');
    }

    /** Convocatoria sin número de plazas: se da por cubierta a mano. */
    public function cubrir(Policia $u, int $id): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para cubrir turnos extra.');
        }
        ComoUsuario::autorizado($u, function () use ($id) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            if ($t->plazas !== null) {
                throw new ErrorNegocio('Este turno tiene plazas fijas: se cubre al asignar todas las plazas.');
            }
            if ($t->cubierto_en) {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            DB::table(self::T)->where('id', $id)->update(['cubierto_en' => now(), 'prioridad_snapshot' => json_encode($this->snapshot($t))]);
        });
    }

    /** Cierra ya el periodo de inscripción de este turno, entero: con todos los turnos que acaban a la vez. */
    public function cerrarPlazo(Policia $u, int $id): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden cerrar el periodo de inscripción.');
        }
        app(PeriodosExtraService::class)->cerrar($u, ($this->grupo($id) ?? throw new ErrorNegocio('Turno no encontrado.'))['periodo']);
    }

    /**
     * Turnos de otros municipios por empezar que tiene un agente (su inscripción asignada).
     *
     * @return Collection<int, object>
     */
    public static function asignadosPorHacer(int $pid): Collection
    {
        $ahora = new DateTimeImmutable('now', Fechas::tz());

        return DB::table(self::I.' as i')->join(self::T.' as t', 't.id', '=', 'i.turno_municipal_id')->where('i.policia_id', $pid)->where('i.estado', 'asignado')
            ->where('t.fecha_inicio', '>=', Fechas::hoy())->orderBy('t.fecha_inicio')->get(['i.id', 't.municipio', 't.fecha_inicio', 't.hora_inicio'])
            ->filter(fn ($i) => new DateTimeImmutable(substr($i->fecha_inicio, 0, 10)." {$i->hora_inicio}", Fechas::tz()) > $ahora)->values();
    }

    /** Se elimina al agente: sus turnos por empezar quedan libres y deja de estar apuntado a los demás. */
    public function soltarTodo(Policia $u, int $pid): void
    {
        foreach (self::asignadosPorHacer($pid) as $i) {
            $this->desasignar($u, (int) $i->id);
        }
        DB::table(self::I)->where('policia_id', $pid)->where('estado', 'inscrito')
            ->whereIn('turno_municipal_id', DB::table(self::T)->where('fecha_inicio', '>=', Fechas::hoy())->select('id'))->update(['estado' => 'cancelado']);
    }

    /** Quita una asignación. Si quien la quita es el propio agente, renuncia; con $deshacer («Deshacer» tras asignar), sigue apuntado. */
    public function desasignar(Policia $u, int $inscripcionId, bool $deshacer = false): void
    {
        $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
        if ($ins->estado !== 'asignado') {
            throw new ErrorNegocio('Esta plaza no tiene agente asignado.');
        }
        $propio = (int) $u->id === (int) $ins->policia_id;
        // El agente no puede renunciar por su cuenta: desasigna el administrador o un responsable.
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.');
        }
        $renuncia = $propio && ! $deshacer;
        $t = $this->find((int) $ins->turno_municipal_id) ?? throw new ErrorNegocio('Turno no encontrado.');
        $t = ComoUsuario::autorizado($u, function () use ($inscripcionId, $renuncia, $t) {
            $t = $this->find((int) $t->id, true);
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'asignado')->update(['estado' => $renuncia ? 'cancelado' : 'inscrito', 'asignado_por_id' => null, 'asignado_en' => null,
                'periodo_id' => null, 'motivo_fuera_orden' => null, 'tocaba_id' => null])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $patch = ['prioridad_snapshot' => null, 'cubierto_en' => null];
            if ($renuncia && ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                $patch['inscripcion_hasta'] = $patch['periodo_id'] = null;
            }
            DB::table(self::T)->where('id', $t->id)->update($patch);

            return $this->find((int) $t->id);
        });
        if (! $propio && ($p = Policia::find($ins->policia_id))) {
            $this->avisos->campana((int) $p->id, 'warning', "Te han desasignado del turno extra en otro municipio de {$t->municipio} (".Fechas::corta($t->fecha_inicio).').', "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        }
        // No se vuelve a avisar a la plantilla: la plaza queda libre y el responsable decide si reanunciarla.
    }

    /**
     * Baja aprobada: los turnos de otro municipio que tenía asignados en esas fechas y aún no han empezado quedan libres.
     * Se avisa al agente y a quien creó o asignó el turno, que tiene que avisar al otro municipio. Si la baja se
     * cancela, no vuelven.
     */
    public function liberarPorBaja(Policia $autor, Policia $agente, string $ini, string $fin): void
    {
        $asignados = DB::table(self::I.' as i')->join(self::T.' as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $agente->id)->where('i.estado', 'asignado')
            ->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)->where('t.fecha_inicio', '>=', Fechas::hoy())
            ->get(['i.id', 'i.asignado_por_id', 't.id as turno_id', 't.municipio', 't.fecha_inicio', 't.creado_por_id']);
        foreach ($asignados as $a) {
            ComoUsuario::autorizado($autor, function () use ($a) {
                DB::table(self::I)->where('id', $a->id)->update(['estado' => 'cancelado', 'asignado_por_id' => null, 'asignado_en' => null, 'periodo_id' => null, 'motivo_fuera_orden' => null, 'tocaba_id' => null]);
                DB::table(self::T)->where('id', $a->turno_id)->update(['prioridad_snapshot' => null, 'cubierto_en' => null]);
            });
            $dia = Fechas::corta($a->fecha_inicio);
            $this->avisos->campana((int) $agente->id, 'info', "Por tu baja, se te ha quitado el turno extra en {$a->municipio} del {$dia}. La plaza queda libre para otro compañero.", '/turnos-extra', 'turnos-extra');
            foreach (array_unique(array_filter([(int) $a->creado_por_id, (int) $a->asignado_por_id])) as $resp) {
                if ($resp !== (int) $agente->id) {
                    $this->avisos->campana($resp, 'warning', "Plaza libre en el turno extra en {$a->municipio} del {$dia}: Nº {$agente->etiqueta()} está de baja. Avisa a {$a->municipio} y, si hace falta, asígnala a otro.", "/turnos-extra/mun-{$a->turno_id}", 'turnos-extra');
                }
            }
        }
    }

    /** Plazas libres que quedan (null = sin límite). */
    public function plazasLibres(object $t): ?int
    {
        return $t->plazas === null ? null : max(0, (int) $t->plazas - $this->inscripciones((int) $t->id)->where('estado', 'asignado')->count());
    }

    /** ¿Activo, con plazas libres y sin empezar? Entonces se puede volver a avisar a la plantilla. */
    public function sePuedeReanunciar(object $t): bool
    {
        $libres = $this->plazasLibres($t);

        return (bool) $t->activo && $t->cubierto_en === null && ($libres === null || $libres > 0)
            && new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) > new DateTimeImmutable('now', Fechas::tz());
    }

    /** Un responsable decide volver a avisar a toda la plantilla de las plazas libres. Si el plazo ya terminó, hay que poner uno nuevo. */
    public function reanunciar(Policia $u, int $id, ?string $plazo = null): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable de turnos extra pueden volver a avisar a la plantilla.');
        }
        $t = $this->find($id) ?? throw new ErrorNegocio('Turno no encontrado.');
        if (! $this->sePuedeReanunciar($t)) {
            throw new ErrorNegocio('No hay plazas libres o el turno ya ha empezado: no se ha avisado a nadie.');
        }
        if (trim((string) $plazo) !== '' || ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
            $limite = TurnoExtraService::limite($plazo, new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()), true, true);
            app(PeriodosExtraService::class)->poner($u, [$this->grupo($id)], $limite);
        }
        $this->anunciar($t, $this->plazasLibres($t), (int) $u->id, true);
    }

    public function rechazar(Policia $u, int $inscripcionId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar inscripciones.');
        }
        $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
        if ($ins->estado !== 'inscrito') {
            throw new ErrorNegocio('Solo se pueden rechazar inscripciones pendientes.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'inscrito')->update(['estado' => 'rechazado']));
        $t = $this->find((int) $ins->turno_municipal_id);
        $this->avisos->campana((int) $ins->policia_id, 'warning', "Tu inscripción al turno extra en otro municipio de {$t->municipio} ha sido rechazada.", "/turnos-extra/mun-{$t->id}", 'turnos-extra');
    }
}
