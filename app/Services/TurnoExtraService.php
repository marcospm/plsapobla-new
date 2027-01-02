<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\CuadranteRepository;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Prioridad;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Turnos extra de Sa Pobla (turnoExtraService.js). Cada plaza es una fila de app_vacantes; las plazas
 * del mismo día y turno forman una convocatoria («grupo»). Los agentes se apuntan (inscripciones JSON)
 * y se asigna por prioridad entre los apuntados.
 */
class TurnoExtraService
{
    public const TABLA = 'app_vacantes';

    /**
     * Asignar, quitar o mover un turno extra (de aquí o de otro municipio) se hace de uno en uno: así quien va segundo ve lo
     * que acaba de hacer el primero y no se dan a la vez dos turnos que no caben en la misma jornada.
     */
    public const COLA = 'turnos-extra-asignar';

    /** Marca de las horas extra añadidas a un agente desde el cuadrante: no son una convocatoria y, al quitarlas, la plaza desaparece. */
    private const VIA_CUADRANTE = 'cuadrante';

    /** Empieza así el aviso al agente que no puede apuntarse; detrás va la razón. */
    public const NO_PUEDES = 'No puedes apuntarte a este turno extra: ';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos) {}

    // ---------------------------------------------------------------- permisos

    /**
     * El aviso del plantel enlaza a crear el turno solo para el admin, los responsables del cuadrante
     * o quien esté autorizado en Configuraciones. El supervisor lo ve, sin enlace.
     */
    public function puedeEnlaceDotacion(?Policia $u): bool
    {
        if (! $u || $u->eliminado) {
            return false;
        }

        return $u->gestionaCuadrante() || in_array((int) $u->id, $this->reglas->turnosExtra()['creadoresIds'], true);
    }

    /** Crear convocatorias: admin, responsables del cuadrante o autorizados en configuración. */
    public function puedeGestionar(?Policia $u): bool
    {
        if (! $u || $u->eliminado) {
            return false;
        }

        return $u->gestionaCuadrante() || in_array((int) $u->id, $this->reglas->turnosExtra()['creadoresIds'], true);
    }

    /** Asignar / desasignar a terceros: admin, responsables del cuadrante o autorizados en configuración. */
    public function puedeAsignar(?Policia $u): bool
    {
        return $u && ! $u->eliminado && ($u->gestionaCuadrante() || in_array((int) $u->id, $this->reglas->turnosExtra()['asignadoresIds'], true));
    }

    /** Editar y eliminar convocatorias: admin o responsable del cuadrante. */
    public function puedeEliminar(?Policia $u): bool
    {
        return $u && ! $u->eliminado && $u->gestionaCuadrante();
    }

    /** El botón que lleva a la ficha de un turno extra: quien no puede cambiar nada solo la ve. */
    public function textoFicha(?Policia $u): string
    {
        return $this->puedeEliminar($u) ? 'Ver y editar' : 'Ver';
    }

    // ---------------------------------------------------------------- lectura

    public static function inscripciones(object $v): array
    {
        $l = is_string($v->inscripciones ?? null) ? json_decode($v->inscripciones, true) : ($v->inscripciones ?? []);

        return is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
    }

    private static function bool(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1';
    }

    /** Convocatoria completa a partir de cualquiera de sus plazas. */
    public function grupo(int $vacanteId, bool $bloquear = false): ?array
    {
        $v = DB::table(self::TABLA)->where('id', $vacanteId)->first();
        if (! $v) {
            return null;
        }

        return $this->grupoDe(substr($v->fecha, 0, 10), (string) $v->turno, $bloquear);
    }

    public function grupoDe(string $fecha, string $turno, bool $bloquear = false): ?array
    {
        $todas = DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->orderBy('id')
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get();

        return $todas->isEmpty() ? null : $this->armar($todas);
    }

    /**
     * Convocatoria a partir de todas sus plazas (mismo día y turno). Las de otros municipios tienen la misma forma
     * (TurnoMunicipalService::armar()): «clave» las distingue y «claveTurno» es como se guarda su orden de preferencia.
     */
    public function armar(Collection $todas): array
    {
        $pend = $todas->filter(fn ($v) => $v->policia_asignado_id === null && ! self::bool($v->cubierto_manual))->values();
        $asig = $todas->filter(fn ($v) => $v->policia_asignado_id !== null)->values();
        $sinLimite = $todas->contains(fn ($v) => self::bool($v->sin_limite_plazas));
        $manual = $todas->contains(fn ($v) => self::bool($v->cubierto_manual));
        $base = $todas->first();
        $origen = $base->motivo ?: ($base->solicitud_ap_id ? 'AP' : ($base->solicitud_baja_id ? 'Baja' : ($base->solicitud_vacaciones_id ? 'Vacaciones' : 'Necesidad especial')));
        $limite = $todas->first(fn ($v) => $v->inscripcion_hasta)?->inscripcion_hasta;
        $snap = $todas->first(fn ($v) => $v->prioridad_snapshot)?->prioridad_snapshot;

        $rep = (int) ($pend->first()->id ?? $asig->first()->id ?? $base->id);

        return [
            'clave' => substr($base->fecha, 0, 10).'|'.$base->turno, 'claveTurno' => (string) $base->turno, 'ref' => "local-{$rep}", 'municipio' => null, 'municipal' => null,
            'fecha' => substr($base->fecha, 0, 10), 'fechaFin' => substr($base->fecha, 0, 10), 'turno' => (string) $base->turno,
            'vacantes' => $todas, 'pendientes' => $pend, 'asignadas' => $asig,
            'sinLimite' => $sinLimite, 'cubiertoManual' => $manual,
            'urgente' => $todas->contains(fn ($v) => self::bool($v->urgente ?? false)),
            'motivo' => $origen, 'limite' => $limite,
            'periodo' => PeriodosExtraService::clave(($p = $pend->concat($asig)->first(fn ($v) => ($v->periodo_id ?? null) !== null)?->periodo_id) === null ? null : (int) $p, $limite),
            'plazasTotales' => $sinLimite ? null : $todas->count(),
            'estado' => ($manual || $pend->isEmpty()) ? 'cubierto' : 'abierto',
            'rep' => $rep,
            'creadoPorId' => $base->creado_por_id ? (int) $base->creado_por_id : null,
            'snapshot' => is_string($snap) ? json_decode($snap, true) : $snap,
        ];
    }

    /**
     * Inscripción activa de cada agente en la convocatoria: su id y cuándo se apuntó. Sin los que ya tienen una plaza de este
     * mismo turno, aunque sigan apuntados en otra que se ha añadido después.
     *
     * @return array<int, ?string>
     */
    public static function apuntados(array $g): array
    {
        $vistos = [];
        $asignados = $g['asignadas']->mapWithKeys(fn ($v) => [(int) $v->policia_asignado_id => true])->all();
        foreach ($g['pendientes'] as $v) {
            foreach (self::inscripciones($v) as $i) {
                $pid = (int) ($i['policiaId'] ?? 0);
                if ($pid && ($i['estado'] ?? 'inscrito') === 'inscrito' && ! isset($vistos[$pid]) && ! isset($asignados[$pid])) {
                    $vistos[$pid] = $i['inscritoEn'] ?? null;
                }
            }
        }

        return $vistos;
    }

    /**
     * Los que siguen apuntados en una plaza, también si ya está asignada a otro.
     *
     * @return list<int>
     */
    public static function apuntadosEn(object $plaza): array
    {
        return collect(self::inscripciones($plaza))->filter(fn ($i) => ($i['estado'] ?? 'inscrito') === 'inscrito')
            ->map(fn ($i) => (int) ($i['policiaId'] ?? 0))->filter()->unique()->values()->all();
    }

    /**
     * Agentes apuntados a alguna de estas convocatorias, leídos de una vez.
     *
     * @param  iterable<array>  $grupos
     * @return Collection<int, Policia>
     */
    public function agentesApuntados(iterable $grupos): Collection
    {
        $ids = collect($grupos)->flatMap(fn ($g) => array_keys(self::apuntados($g)))->unique()->values();

        return $ids->isEmpty() ? collect()
            : Policia::query()->whereIn('id', $ids)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()->keyBy('id');
    }

    /**
     * Inscritos activos (únicos) de la convocatoria, con su fecha de inscripción.
     *
     * @param  Collection<int, Policia>|null  $agentes  agentesApuntados(), si ya se han leído
     */
    public function inscritos(array $g, ?Collection $agentes = null): Collection
    {
        $ps = $agentes ?? $this->agentesApuntados([$g]);

        return collect(self::apuntados($g))->filter(fn ($_, $pid) => $ps->has($pid))
            ->map(fn ($en, $pid) => (object) ['policia' => $ps[$pid], 'inscritoEn' => $en])->values();
    }

    public function estaInscrito(array $g, int $pid): bool
    {
        return $this->inscritos($g)->contains(fn ($i) => (int) $i->policia->id === $pid);
    }

    public static function plazoAbierto(?string $limite): bool
    {
        if (! $limite) {
            return true;
        }
        $t = strtotime($limite);

        return ! $t || time() <= $t;
    }

    /** «Tu turno ese día» para avisos y selectores. */
    public static function resumenDia(int $pid, string $f): string
    {
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->orderBy('d.id')->get(['d.tipo', 'd.turno']);
        if ($dias->isEmpty()) {
            return 'Sin asignación';
        }
        $txt = ['libre' => 'Libre', 'ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación', 'permiso' => 'Permiso'];

        return $dias->map(fn ($d) => $d->tipo === 'trabajo' ? CuadranteMensual::labelTurno($d->turno) : ($txt[$d->tipo] ?? ucfirst((string) $d->tipo)))->unique()->implode(' · ');
    }

    // ---------------------------------------------------------------- validación

    private function auditar(Policia $u, string $accion, ?int $objId, ?string $objLabel, string $resumen, string $detalle): void
    {
        try {
            DB::table('app_auditoria')->insert(['accion' => $accion, 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_id' => $objId,
                'objetivo_label' => $objLabel, 'resumen' => $resumen, 'detalle' => $detalle, 'canal' => 'app']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Asignación hecha fuera del orden del reparto, si la plaza la tiene: motivo y a quién le tocaba.
     *
     * @return array{motivo: string, tocabaId: ?int}|null
     */
    public static function fueraDeOrden(object $plaza): ?array
    {
        foreach (self::inscripciones($plaza) as $i) {
            if ((int) ($i['policiaId'] ?? 0) === (int) $plaza->policia_asignado_id && ($i['via'] ?? null) === 'fuera_orden') {
                return ['motivo' => (string) ($i['motivoAsignacion'] ?? ''), 'tocabaId' => isset($i['tocabaId']) ? (int) $i['tocabaId'] : null];
            }
        }

        return null;
    }

    private static function num(object $p): string
    {
        return (string) ($p->numero_interno ?: ($p->username ?: '#'.$p->id));
    }

    /**
     * ¿Puede el agente cubrir este turno? ['ok', 'error' (3.ª persona), 'self' (2.ª persona), 'porque' (solo la razón, en 2.ª persona), 'motivo', 'cuadrante'].
     *
     * @param  AgendaAgentes|null  $datos  cuadrantes y ausencias ya leídos, al comprobar a varios agentes o turnos seguidos
     */
    public function validar(string $fecha, string $turno, ?Policia $p, ?AgendaAgentes $datos = null): array
    {
        $no = fn (string $motivo, string $porque) => ['ok' => false, 'motivo' => $motivo, 'error' => ($p ? 'Nº '.self::num($p).' no puede cubrir este turno extra: ' : '').lcfirst($motivo).'.',
            'self' => self::NO_PUEDES.lcfirst($porque).'.', 'porque' => ucfirst($porque).'.'];
        if (! $p || $p->eliminado || ! $p->activo) {
            return $no('Agente no disponible', 'tu usuario no está disponible');
        }
        $n = CuadranteMensual::normalizar($turno);
        if (! in_array($n, ['dia', 'noche', 'extra'], true) || ($n === 'extra' && ! preg_match('/^extra@\d{2}:\d{2}-\d{2}:\d{2}$/', $turno))) {
            return $no('Turno no válido', 'el turno extra no es válido');
        }
        $pid = (int) $p->id;
        $datos = $datos?->cubre($pid, $fecha) ? $datos : new AgendaAgentes([$pid], [$fecha]);
        $tiene = collect($datos->turnosTrabajo($pid, $fecha))->contains(fn ($t) => $n === 'extra' ? $t === $turno : CuadranteMensual::normalizar($t) === $n);
        if ($tiene) {
            return $no('Ya trabaja en ese mismo turno', 'ya trabajas en ese mismo turno');
        }
        if ($aus = $datos->ausencia($pid, $fecha)) {
            return $no("Ese día está de {$aus}", "ese día estás de {$aus}");
        }
        if ($choque = $datos->choque($pid, $fecha, $turno)) {
            return $no(($choque['tutor'] ? 'Es ' : 'Tiene ').$choque['motivo'], ($choque['tutor'] ? 'eres ' : 'tienes ').$choque['motivo']);
        }
        try {
            Jornada::assertAlAnadir($p, $fecha, $turno, $datos);
        } catch (ErrorNegocio $e) {
            $m = rtrim(preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.');

            return $no(ucfirst($m), $m);
        }
        $cuad = $datos->cuadrante($pid, $fecha);
        if (! $cuad) {
            return $no('Todavía no tiene cuadrante para ese día', 'todavía no tienes cuadrante para ese día');
        }

        return ['ok' => true, 'cuadrante' => $cuad];
    }

    /**
     * Inscritos ordenados: elegibles por prioridad y después los no elegibles.
     *
     * @param  Collection|null  $inscritos  inscritos(), si ya se han leído
     * @param  bool  $comprobar  false: solo se enseña quién está apuntado (ya se comprobó al apuntarse); true si se va a asignar
     * @param  AgendaAgentes|null  $datos  cuadrantes y ausencias ya leídos
     */
    public function candidatos(array $g, ?array $stats = null, ?Collection $inscritos = null, bool $comprobar = true, ?AgendaAgentes $datos = null): Collection
    {
        $stats ??= Prioridad::stats((int) substr($g['fecha'], 0, 4));
        $apuntados = ($inscritos ?? $this->inscritos($g))->filter(fn ($i) => (bool) $i->policia->activo && ! $i->policia->esCuentaAdmin());
        $datos ??= new AgendaAgentes($apuntados->map(fn ($i) => (int) $i->policia->id)->all(), [$g['fecha']]);
        $lista = $apuntados
            ->map(function ($i) use ($g, $stats, $comprobar, $datos) {
                $val = $comprobar ? $this->validar($g['fecha'], $g['turno'], $i->policia, $datos) : ['ok' => true];

                return (object) ['policia' => $i->policia, 'inscritoEn' => $i->inscritoEn, 'ok' => $val['ok'], 'motivo' => $val['ok'] ? null : $val['motivo'],
                    'stats' => $stats[(int) $i->policia->id] ?? Prioridad::vacio()];
            });
        $eleg = collect(Prioridad::ordenar($lista->filter(fn ($c) => $c->ok), $stats, fn ($c) => $c->policia));
        $no = $lista->reject(fn ($c) => $c->ok)->sortBy(fn ($c) => str_pad((string) $c->policia->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return $eleg->concat($no);
    }

    // ---------------------------------------------------------------- inscripción

    /** Apuntar a otro agente a un turno extra abierto: el administrador y los responsables del cuadrante. */
    public static function puedeApuntarOtros(?Policia $u): bool
    {
        return $u !== null && ! $u->eliminado && $u->gestionaCuadrante();
    }

    /**
     * Agente activo (no la cuenta técnica «admin») al que quien gestiona el cuadrante apunta en su nombre.
     */
    public static function agenteParaApuntar(Policia $autor, int $pid): Policia
    {
        if (! self::puedeApuntarOtros($autor)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede apuntar a otro agente.');
        }

        return Policia::query()->whereKey($pid)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->sinCuentaAdmin()->first()
            ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
    }

    /** «Ya estás apuntado…» → «Nº 105: ya está apuntado…», para quien apunta a otro agente. */
    public static function enTercera(Policia $agente, string $msg): string
    {
        return 'Nº '.self::num($agente).': '.strtr($msg, [
            'Ya estás ' => 'ya está ', 'No puedes apuntarte' => 'no se puede apuntar', 'No estás ' => 'no está ', 'Tu inscripción' => 'su inscripción',
            ' ya tienes ' => ' ya tiene ', ' ya trabajas ' => ' ya trabaja ', ' tienes ' => ' tiene ', ' eres ' => ' es ', ' estás de ' => ' está de ', 'tu usuario' => 'su usuario', 'no tienes ' => 'no tiene ',
        ]);
    }

    /**
     * Quien gestiona el cuadrante apunta a un agente mientras el plazo está abierto, con las mismas reglas que si
     * se apuntara él. Queda como un apuntado más (se reparte igual) y se le avisa.
     */
    public function inscribirEnNombreDe(Policia $autor, int $vacanteId, int $pid): void
    {
        $agente = self::agenteParaApuntar($autor, $pid);
        try {
            $ronda = $this->inscribirse($agente, $vacanteId, $autor);
        } catch (ErrorNegocio $e) {
            throw new ErrorNegocio(self::enTercera($agente, $e->getMessage()));
        }
        $g = $this->grupo($vacanteId);
        $label = CuadranteMensual::labelTurno($g['turno']);
        $numero = app(RepartoExtraService::class)->avisoNumero($agente, $ronda, [$vacanteId]);
        $this->avisos->campana((int) $agente->id, 'info', 'Nº '.self::num($autor)." te ha apuntado al turno extra {$label} del ".Fechas::corta($g['fecha']).'. Se asignará por prioridad entre los apuntados. Si no puedes, desapúntate.'.($numero ? " {$numero}" : ''),
            "/turnos-extra/local-{$vacanteId}", 'turnos-extra');
        $this->auditar($autor, 'extra_apuntar_otro', (int) $agente->id, self::num($agente), "Apuntado al turno extra {$label} del ".Fechas::corta($g['fecha']),
            'Nº '.self::num($autor).' apunta a Nº '.self::num($agente).'.');
    }

    /**
     * @param  Policia|null  $autor  quien lo apunta en su nombre (null si se apunta él)
     * @return bool si empieza una ronda nueva: tiene que volver a decir con cuántos se conforma
     */
    public function inscribirse(Policia $u, int $vacanteId, ?Policia $autor = null): bool
    {
        if ($u->eliminado || ! $u->activo) {
            throw new ErrorNegocio('Usuario no válido.');
        }

        return ComoUsuario::run($autor ?? $u, function () use ($u, $vacanteId, $autor): bool {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if ($g['estado'] === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $u->id)) {
                throw new ErrorNegocio('Ya estás asignado a este turno extra.');
            }
            if ($this->estaInscrito($g, (int) $u->id)) {
                throw new ErrorNegocio('Ya estás apuntado a este turno extra.');
            }
            if (! self::plazoAbierto($g['limite'])) {
                throw new ErrorNegocio('El plazo para apuntarse a este turno extra ha terminado.');
            }
            if (Fechas::inicioTurno($g['fecha'], $g['turno']) <= new DateTimeImmutable('now', Fechas::tz())) {
                throw new ErrorNegocio('Este turno extra ya ha empezado.');
            }
            $val = $this->validar($g['fecha'], $g['turno'], $u);
            if (! $val['ok']) {
                throw new ErrorNegocio($val['self']);
            }
            $ronda = app(RepartoExtraService::class)->empezarRonda((int) $u->id, $g['periodo']);
            $ahora = date(DATE_ATOM);
            foreach ($g['pendientes'] as $v) {
                $l = array_values(array_filter(self::inscripciones($v), fn ($i) => (int) ($i['policiaId'] ?? 0) !== (int) $u->id || ($i['estado'] ?? '') === 'asignado'));
                $l[] = ['policiaId' => (int) $u->id, 'estado' => 'inscrito', 'inscritoEn' => $ahora] + ($autor ? ['apuntadoPorId' => (int) $autor->id] : []);
                DB::table(self::TABLA)->where('id', $v->id)->update(['inscripciones' => json_encode($l), 'actualizado_en' => now()]);
            }

            return $ronda;
        });
    }

    public function cancelarInscripcion(Policia $u, int $vacanteId): void
    {
        ComoUsuario::run($u, function () use ($u, $vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if (! $this->estaInscrito($g, (int) $u->id)) {
                throw new ErrorNegocio('No estás apuntado a este turno.');
            }
            app(PeriodosExtraService::class)->guardarCopia($g['periodo']);
            $this->marcarCancelado($g['pendientes'], (int) $u->id);
            DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $u->id)->where('fecha', $g['fecha'])->where('turno', $g['turno'])->delete();
        });
    }

    /**
     * Plazas de turnos extra por empezar que tiene un agente.
     *
     * @return Collection<int, object>
     */
    public static function plazasPorHacer(int $pid): Collection
    {
        $ahora = new DateTimeImmutable('now', Fechas::tz());

        return DB::table(self::TABLA)->where('policia_asignado_id', $pid)->where('fecha', '>=', Fechas::hoy())->orderBy('fecha')->get()
            ->filter(fn ($v) => Fechas::inicioTurno(substr((string) $v->fecha, 0, 10), (string) $v->turno) > $ahora)->values();
    }

    /** Se elimina al agente: sus turnos extra por empezar quedan libres y deja de estar apuntado a los demás. */
    public function soltarTodo(Policia $u, int $pid): void
    {
        foreach (self::plazasPorHacer($pid) as $v) {
            $this->desasignar($u, (int) $v->id);
        }
        $this->marcarCancelado(DB::table(self::TABLA)->where('fecha', '>=', Fechas::hoy())->where('inscripciones', 'like', '%policiaId%')->get(), $pid);
        DB::table(RepartoExtraService::PREFERENCIAS)->where('policia_id', $pid)->where('fecha', '>=', Fechas::hoy())->delete();
    }

    private function marcarCancelado(iterable $vacantes, int $pid, bool $tambienAsignado = false): void
    {
        foreach ($vacantes as $v) {
            $cambio = false;
            $l = array_map(function ($i) use ($pid, $tambienAsignado, &$cambio) {
                $e = $i['estado'] ?? 'inscrito';
                if ((int) ($i['policiaId'] ?? 0) === $pid && ($e === 'inscrito' || ($tambienAsignado && $e !== 'cancelado'))) {
                    $i['estado'] = 'cancelado';
                    $cambio = true;
                }

                return $i;
            }, self::inscripciones($v));
            if ($cambio) {
                DB::table(self::TABLA)->where('id', $v->id)->update(['inscripciones' => json_encode($l), 'actualizado_en' => now()]);
            }
        }
    }

    // ---------------------------------------------------------------- creación

    /** Normaliza el turno pedido: 'dia' | 'noche' (turno12) o 'extra@HH:MM-HH:MM' (rango). */
    public static function turnoDe(string $modalidad, ?string $turno, ?string $hIni, ?string $hFin, ?string $fecha = null): string
    {
        if ($modalidad === 'rango') {
            if (! preg_match('/^\d{2}:\d{2}$/', (string) $hIni) || ! preg_match('/^\d{2}:\d{2}$/', (string) $hFin)) {
                throw new ErrorNegocio('Indica hora de inicio y fin (HH:MM).');
            }
            $h = Prioridad::horasEntre($hIni, $hFin);
            $reglas = app(Reglas::class);
            $tope = $fecha !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? $reglas->jornada("{$fecha} {$hIni}")['maxHoras'] : $reglas->maxHorasPosible();
            $minimo = $reglas->turnosExtra()['minMinutosRango'];
            if ($h > $tope && $hIni === $hFin) {
                throw new ErrorNegocio('La hora de inicio y la de fin son la misma. Cambia una de las dos.');
            }
            if ($h > $tope) {
                throw new ErrorNegocio("Un turno extra no puede superar {$tope} horas (Art. 1).");
            }
            if ($h * 60 < $minimo || $h <= 0) {
                throw new ErrorNegocio("El rango debe ser de al menos {$minimo} minutos.");
            }

            return "extra@{$hIni}-{$hFin}";
        }
        if ($modalidad !== 'turno12') {
            throw new ErrorNegocio('Elige turno de 12 h o un rango de horas.');
        }
        $t = CuadranteMensual::normalizar((string) $turno);
        if ($t !== 'dia' && $t !== 'noche') {
            throw new ErrorNegocio('El turno debe ser día (06-18) o tarde (18-06).');
        }

        return $t;
    }

    /** Plazas: vacío = sin límite; si no, 1..50. */
    public static function plazas(mixed $v): ?int
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (! ctype_digit(trim((string) $v)) || (int) $v < 1 || (int) $v > 50) {
            throw new ErrorNegocio('Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).');
        }

        return (int) $v;
    }

    /**
     * Plazo de inscripción (datetime-local en hora de Madrid) → ISO, validado contra el inicio del turno.
     * En Sa Pobla es obligatorio: el reparto se hace cuando termina.
     */
    public static function limite(?string $v, DateTimeImmutable $inicio, bool $nuevo = true, bool $obligatorio = false): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            if ($obligatorio) {
                throw new ErrorNegocio('Indica hasta cuándo se pueden apuntar (fecha y hora). El reparto se hace cuando termina ese plazo.');
            }

            return null;
        }
        try {
            $d = new DateTimeImmutable($v, Fechas::tz());
        } catch (\Exception) {
            throw new ErrorNegocio('El plazo para apuntarse no es una fecha válida.');
        }
        if ($d > $inicio) {
            throw new ErrorNegocio('El plazo para apuntarse no puede terminar después de que empiece el turno.');
        }
        if ($nuevo && $d <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('El plazo para apuntarse ya habría terminado.');
        }

        // En UTC y sin zona: la columna es DATETIME y MySQL movería una fecha con «+00:00» a la zona de su sesión
        // (en un servidor con hora local, una hora más tarde). Se lee en UTC, que es la zona de la app.
        return $d->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** @return int id de la plaza representativa */
    public function crear(Policia $u, array $d): int
    {
        $r = $this->crearSinAviso($u, $d);
        $this->anunciar($r['fecha'], $r['turno'], $r['plazas'], $r['motivo'], false, $r['id'], (int) $u->id);

        return $r['id'];
    }

    /**
     * Crea la convocatoria sin avisar a nadie (el aviso lo da quien llama: uno por turno o uno por lote).
     * Sin «urgente»: un turno con prisa es un turno normal con un plazo corto.
     *
     * @return array{id: int, fecha: string, turno: string, plazas: ?int, motivo: string, limite: string}
     */
    private function crearSinAviso(Policia $u, array $d): array
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }
        $fecha = (string) ($d['fecha'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new ErrorNegocio('Indica una fecha válida.');
        }
        $turno = self::turnoDe((string) ($d['modalidad'] ?? ''), $d['turno'] ?? null, $d['hora_inicio'] ?? null, $d['hora_fin'] ?? null, $fecha);
        $inicio = Fechas::inicioTurno($fecha, $turno);
        if ($inicio <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('No se puede convocar un turno extra que ya ha empezado.');
        }
        $plazas = self::plazas($d['plazas'] ?? null);
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }
        $limite = self::limite($d['inscripcion_hasta'] ?? null, $inicio, true, true);

        [$ids, $limite] = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $plazas, $motivo, $limite, $inicio) {
            Bloqueo::tomar("vacantes|{$fecha}|{$turno}");
            if (DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->exists()) {
                throw new ErrorNegocio('Ya existe una convocatoria de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'. Edítala para cambiar las plazas.');
            }
            $periodo = app(PeriodosExtraService::class)->para($limite, $inicio, (int) $u->id);
            $ids = [];
            for ($i = 0; $i < ($plazas ?? 1); $i++) {
                $ids[] = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $periodo['limite'], $plazas === null, false, periodo: $periodo['id']);
            }

            return [$ids, $periodo['limite']];
        });

        return ['id' => $ids[0], 'fecha' => $fecha, 'turno' => $turno, 'plazas' => $plazas, 'motivo' => $motivo, 'limite' => $limite];
    }

    /**
     * Publica varios turnos a la vez con el mismo plazo. Si sale más de uno, la plantilla recibe un único
     * aviso; si sale uno solo, el aviso normal de ese turno.
     *
     * Cada elemento es 'dot|fecha|turno' (turno con menos policías del mínimo) o 'aus|tipo|fecha|turno|agente'
     * (vacaciones, AP o compensación por cubrir). Lo que no se puede publicar se devuelve con su motivo.
     *
     * @param  list<string>  $elementos
     * @return array{publicados: list<array{fecha: string, turno: string}>, errores: list<string>}
     */
    public function publicarLote(Policia $u, array $elementos, ?string $plazo): array
    {
        if (! $this->puedeEnlaceDotacion($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }
        $elementos = array_values(array_unique(array_filter(array_map('strval', $elementos))));
        if (! $elementos) {
            throw new ErrorNegocio('Marca al menos un turno para publicar.');
        }
        if (trim((string) $plazo) === '') {
            throw new ErrorNegocio('Indica hasta cuándo se pueden apuntar (fecha y hora). Es el mismo plazo para todos los turnos que publiques.');
        }
        // Una fila de «Turnos por cubrir» (tur|fecha|turno) se publica como lo que le falta: las plazas de dotación
        // o una plaza por cada ausencia sin cubrir.
        $porCubrir = null;
        $errores = [];
        $sueltos = [];
        foreach ($elementos as $el) {
            if (! str_starts_with($el, 'tur|')) {
                $sueltos[] = $el;

                continue;
            }
            $porCubrir ??= collect($this->turnosPorCubrir())->keyBy('valor');
            $fila = $porCubrir[$el] ?? null;
            if (! $fila || ! $fila['elementos']) {
                $partes = explode('|', $el);
                $errores[] = (isset($partes[1], $partes[2]) ? Fechas::corta($partes[1]).' '.CuadranteMensual::labelTurno($partes[2]).': ' : '').'ya no le falta nadie o ya está publicado';

                continue;
            }
            array_push($sueltos, ...$fila['elementos']);
        }
        $elementos = array_values(array_unique($sueltos));
        // Los de dotación primero: una cobertura del mismo día y turno se suma después a esa convocatoria.
        usort($elementos, fn ($a, $b) => [str_starts_with($a, 'aus|'), $a] <=> [str_starts_with($b, 'aus|'), $b]);
        $dotacion = null;
        $hechos = [];
        foreach ($elementos as $el) {
            $partes = explode('|', $el);
            try {
                if ($partes[0] === 'dot' && count($partes) === 3) {
                    [, $fecha, $turno] = $partes;
                    $dotacion ??= collect($this->turnosConPocosAgentes())->keyBy(fn ($t) => $t['fecha'].'|'.$t['turno']);
                    $t = $dotacion[$fecha.'|'.$turno] ?? null;
                    if (! $t || $t['faltan'] < 1) {
                        throw new ErrorNegocio('ya no le faltan policías o ya tiene turnos extra publicados');
                    }
                    $r = $this->reabrirCubierta($u, $fecha, $turno, $t['faltan'], $t['motivo'], $plazo)
                        ?? $this->crearSinAviso($u, ['fecha' => $fecha, 'modalidad' => 'turno12', 'turno' => $turno, 'plazas' => $t['faltan'], 'motivo' => $t['motivo'], 'inscripcion_hasta' => $plazo]);
                    $hechos[] = $r + ['cobertura' => false];
                } elseif ($partes[0] === 'aus' && count($partes) === 5) {
                    [, $tipo, $fecha, $turno, $pid] = $partes;
                    $hechos[] = $this->crearCobertura($u, $tipo, $fecha, $turno, (int) $pid, $plazo, false) + ['cobertura' => true];
                } else {
                    throw new ErrorNegocio('el turno marcado no es válido');
                }
            } catch (ErrorNegocio $e) {
                $fechaTxt = isset($partes[1], $partes[2]) ? ($partes[0] === 'aus' ? Fechas::corta($partes[2] ?? '').' '.CuadranteMensual::labelTurno($partes[3] ?? '') : Fechas::corta($partes[1]).' '.CuadranteMensual::labelTurno($partes[2])) : $el;
                $errores[] = $fechaTxt.': '.rtrim($e->getMessage(), '.');
            }
        }
        if (count($hechos) === 1) {
            $r = $hechos[0];
            $this->anunciar($r['fecha'], $r['turno'], $r['plazas'], $r['motivo'], false, $r['id'], (int) $u->id);
        } elseif ($hechos) {
            $this->anunciarLote($hechos, $hechos[0]['limite'], (int) $u->id);
        }

        return ['publicados' => array_map(fn ($r) => ['fecha' => $r['fecha'], 'turno' => $r['turno']], $hechos), 'errores' => $errores];
    }

    /**
     * Un turno que se dio por cubierto a mano y al que le siguen faltando policías: su convocatoria se vuelve a abrir con las
     * plazas que faltan y el plazo nuevo (los que ya la tenían asignada o estaban apuntados siguen). Null si no es el caso.
     *
     * @return array{id: int, fecha: string, turno: string, plazas: int, motivo: string, limite: string}|null
     */
    private function reabrirCubierta(Policia $u, string $fecha, string $turno, int $plazas, string $motivo, ?string $plazo): ?array
    {
        if (! ($this->grupoDe($fecha, $turno)['cubiertoManual'] ?? false)) {
            return null;
        }
        $limite = self::limite($plazo, Fechas::inicioTurno($fecha, $turno), true, true);
        [$id, $limite] = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $plazas, $motivo, $limite) {
            Bloqueo::tomar("vacantes|{$fecha}|{$turno}");
            $g = $this->grupoDe($fecha, $turno, true);
            if (! ($g['cubiertoManual'] ?? false)) {
                throw new ErrorNegocio('otra persona lo acaba de publicar');
            }
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))
                ->update(['cubierto_manual' => false, 'sin_limite_plazas' => false, 'prioridad_snapshot' => null, 'actualizado_en' => now()]);
            $libres = $g['vacantes']->whereNull('policia_asignado_id')->pluck('id');
            DB::table(self::TABLA)->whereIn('id', $libres->slice($plazas))->delete();
            DB::table(self::TABLA)->whereIn('id', $libres->take($plazas))->update(['motivo' => $motivo]);
            for ($i = $libres->count(); $i < $plazas; $i++) {
                $libres->push($this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'], false, false, periodo: app(PeriodosExtraService::class)->deTurno($g)));
            }
            $queda = app(PeriodosExtraService::class)->poner($u, [$this->grupoDe($fecha, $turno)], $limite);

            return [(int) $libres->first(), $queda];
        });

        return ['id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'plazas' => $plazas, 'motivo' => $motivo, 'limite' => $limite];
    }

    /** Aviso único de un lote a toda la plantilla. */
    private function anunciarLote(array $hechos, string $limite, int $excluir): void
    {
        $dias = collect($hechos)->unique(fn ($r) => $r['fecha'].'|'.$r['turno'])->sortBy(fn ($r) => $r['fecha'].'|'.Fechas::inicioTurno($r['fecha'], $r['turno'])->format('H:i'))->values();
        $meses = $dias->map(fn ($r) => CuadranteMensual::MESES[(int) substr($r['fecha'], 5, 2)].' '.substr($r['fecha'], 0, 4))->unique()->implode(', ');
        $hasta = (new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m/Y H:i');
        $n = $dias->count();
        $texto = "Se han publicado {$n} turnos extra ({$meses}). Apúntate y ordénalos por preferencia antes del {$hasta}.";
        $this->avisos->campanaPlantel('info', $texto, '/turnos-extra#mis-turnos', 'turnos-extra', $excluir);
    }

    private function insertarPlaza(string $fecha, string $turno, ?string $motivo, ?int $creador, ?string $limite, bool $sinLimite, bool $urgente, array $inscripciones = [], ?int $periodo = null): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'vacantes');
        DB::table(self::TABLA)->insert([
            'id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'motivo' => $motivo, 'creado_por_id' => $creador,
            'inscripcion_hasta' => $limite, 'periodo_id' => $periodo, 'sin_limite_plazas' => $sinLimite, 'cubierto_manual' => false, 'urgente' => $urgente,
            'inscripciones' => json_encode(array_values($inscripciones)), 'creado_en' => now(), 'actualizado_en' => now(),
        ]);

        return $id;
    }

    /** Avisa de un turno extra a toda la plantilla, a cada uno con el turno que tiene ese día. */
    private function anunciar(string $fecha, string $turno, ?int $plazas, ?string $motivo, bool $urgente, int $vacanteId, ?int $excluir, bool $reabierto = false): void
    {
        $label = CuadranteMensual::labelTurno($turno);
        $pref = $urgente ? '🚨 URGENTE · ' : '';
        $mot = $motivo ? " · {$motivo}" : '';
        $base = $plazas === null ? "{$pref}Nuevo turno extra (sin límite de plazas): {$label} el ".Fechas::corta($fecha)."{$mot}."
            : ($plazas === 1 ? "{$pref}Nuevo turno extra: {$label} el ".Fechas::corta($fecha)."{$mot}." : "{$pref}{$plazas} turnos extra: {$label} el ".Fechas::corta($fecha)."{$mot}.");
        if ($reabierto) {
            $base = "{$pref}Plaza libre de nuevo en turno extra: {$label} el ".Fechas::corta($fecha)."{$mot}.";
        }
        $suf = $urgente ? 'Se necesita cobertura lo antes posible. Apúntate si puedes.' : 'Apúntate si puedes cubrirlo.';
        foreach ($this->avisos->plantel($excluir) as $p) {
            $this->avisos->campana((int) $p->id, $urgente ? 'warning' : 'info', "{$base} Tu turno ese día: ".self::resumenDia((int) $p->id, $fecha).". {$suf}", "/turnos-extra/local-{$vacanteId}", 'turnos-extra');
        }
    }

    // ---------------------------------------------------------------- asignación

    /**
     * Asigna una plaza. Normal: solo a apuntados y respetando la prioridad. Manual (urgencia): a cualquier
     * agente; si no cumple la jornada hay que confirmar con $forzar. Si no quedan plazas libres, abre una.
     * Con $motivoFueraDeOrden, la asignación normal puede darse a cualquier apuntado aunque no le toque por el
     * reparto: el motivo queda en la plaza y en la auditoría.
     *
     * @param  array<string, int>  $enBlanco  plazas que la propuesta deja sin asignar (RepartoExtraService::estado())
     * @param  bool  $estaPlaza  por urgencia: justo la plaza $vacanteId, no otra libre del mismo turno
     * @param  string  $via  por urgencia: cómo se le ha asignado (VIA_CUADRANTE si son horas añadidas desde el cuadrante)
     */
    public function asignar(Policia $u, int $vacanteId, int $pid, bool $manual = false, bool $forzar = false, ?string $motivoFueraDeOrden = null, array $enBlanco = [], bool $estaPlaza = false, string $via = 'urgencia'): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || ! $p->activo) {
            throw new ErrorNegocio('El policía indicado no existe o no está activo.');
        }
        $motivoFueraDeOrden = trim((string) $motivoFueraDeOrden);
        $res = ComoUsuario::autorizado($u, function () use ($u, $vacanteId, $p, $manual, $forzar, $motivoFueraDeOrden, $enBlanco, $estaPlaza, $via) {
            Bloqueo::tomar(self::COLA);
            $fueraDeOrden = null;
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $p->id)) {
                throw new ErrorNegocio('Nº '.self::num($p).' ya está asignado a este turno extra.');
            }
            $stats = Prioridad::stats((int) substr($g['fecha'], 0, 4));
            $candidatos = collect();
            $periodos = app(PeriodosExtraService::class);
            $periodos->guardarCopia($g['periodo']);
            $periodo = $periodos->deTurno($g);
            $cuenta = ! $manual || $this->estaInscrito($g, (int) $p->id); // por urgencia, solo si estaba apuntado
            if (! $manual) {
                if ($g['estado'] === 'cubierto') {
                    throw new ErrorNegocio('Este turno extra ya está cubierto.');
                }
                if (! $this->estaInscrito($g, (int) $p->id)) {
                    throw new ErrorNegocio('Solo se puede asignar a alguien que se haya apuntado. Para otro agente usa «Asignar por urgencia».');
                }
                if ($g['limite'] !== null && self::plazoAbierto($g['limite'])) {
                    throw new ErrorNegocio('El plazo para apuntarse todavía no ha terminado (hasta el '.(new DateTimeImmutable($g['limite']))->setTimezone(Fechas::tz())->format('d/m/Y H:i').'). Se reparte cuando termine.');
                }
                // Reparto: en el orden de prioridad. Saltárselo exige un motivo, que queda registrado.
                $fueraDeOrden = app(RepartoExtraService::class)->comprobarOrden($g, $p, $motivoFueraDeOrden, $enBlanco);
                $candidatos = $this->candidatos($g, $stats);
                $val = $this->validar($g['fecha'], $g['turno'], $p);
                if (! $val['ok']) {
                    throw new ErrorNegocio($val['error']);
                }
                $cuad = $val['cuadrante'];
                $plaza = $g['pendientes']->first();
            } else {
                self::assertSinAusencia($p, $g['fecha'], $g['fecha']);
                $val = $this->validar($g['fecha'], $g['turno'], $p);
                if (! $val['ok'] && ($imposible = (new AgendaAgentes([(int) $p->id], [$g['fecha']]))->imposible((int) $p->id, $g['fecha'], $g['turno']))) {
                    throw new ErrorNegocio('Nº '.self::num($p).": {$imposible}. No se puede asignar ni por urgencia.");
                }
                $cuad = $val['cuadrante'] ?? DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $g['fecha'])->where('fecha_fin', '>=', $g['fecha'])->orderBy('id')->value('id');
                if (! $cuad) {
                    throw new ErrorNegocio('Nº '.self::num($p).' no tiene cuadrante el '.Fechas::corta($g['fecha']).'. Primero hay que generarle el cuadrante de esas fechas.');
                }
                if (! $val['ok'] && ! $forzar) {
                    throw new ErrorNegocio($val['error'].' Marca «Asignar igualmente» para hacerlo por urgencia.');
                }
                if (collect(Jornada::turnosTrabajo((int) $p->id, $g['fecha']))->contains($g['turno'])) {
                    throw new ErrorNegocio('Nº '.self::num($p).' ya tiene '.CuadranteMensual::labelTurno($g['turno']).' el '.Fechas::corta($g['fecha']).'.');
                }
                if (! $val['ok']) {
                    Log::notice('Turno extra asignado por urgencia saltando validación', ['vacante' => $vacanteId, 'agente' => $p->id, 'por' => $u->id, 'motivo' => $val['motivo']]);
                }
                $plaza = $estaPlaza ? $g['vacantes']->first(fn ($v) => (int) $v->id === $vacanteId && $v->policia_asignado_id === null) : $g['pendientes']->first();
                if (! $plaza) { // Plaza de urgencia aunque el turno esté cubierto.
                    $base = $g['vacantes']->first();
                    $nid = $this->insertarPlaza($g['fecha'], $g['turno'], $base->motivo, (int) $u->id, $base->inscripcion_hasta, $g['sinLimite'], false, periodo: $periodo);
                    if ($g['cubiertoManual']) { // sigue cubierto: la plaza de urgencia no reabre la convocatoria
                        DB::table(self::TABLA)->where('id', $nid)->update(['cubierto_manual' => true]);
                    }
                    $plaza = DB::table(self::TABLA)->where('id', $nid)->first();
                }
            }

            $this->ponerEnCuadrante((int) $cuad, (int) $p->id, $g['fecha'], $g['turno']);
            $l = self::inscripciones($plaza);
            $hay = false;
            foreach ($l as &$i) {
                if ((int) ($i['policiaId'] ?? 0) === (int) $p->id) {
                    $i['estado'] = 'asignado';
                    $hay = true;
                    if ($manual) {
                        $i['via'] ??= $via;
                    }
                    if ($fueraDeOrden) {
                        $i['via'] = 'fuera_orden';
                        $i['motivoAsignacion'] = $fueraDeOrden['motivo'];
                        $i['tocabaId'] = $fueraDeOrden['tocaba'] ? (int) $fueraDeOrden['tocaba']->id : null;
                    }
                }
            }
            unset($i);
            if (! $hay) {
                $l[] = ['policiaId' => (int) $p->id, 'estado' => 'asignado', 'inscritoEn' => date(DATE_ATOM)] + ($manual ? ['via' => $via] : []);
            }
            DB::table(self::TABLA)->where('id', $plaza->id)->whereNull('policia_asignado_id')->update([
                'policia_asignado_id' => $p->id, 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'periodo_id' => $cuenta ? $g['periodo'] : null, 'inscripciones' => json_encode($l), 'actualizado_en' => now(),
            ]) || throw new ErrorNegocio('La plaza ha cambiado mientras tanto. Recarga la página.');
            // Ya no puede repetir en las demás plazas del mismo turno.
            $this->marcarCancelado($g['pendientes']->reject(fn ($v) => $v->id === $plaza->id), (int) $p->id);

            $g = $this->grupoDe($g['fecha'], $g['turno']);
            if ($g['sinLimite'] && ! $g['cubiertoManual'] && $g['pendientes']->isEmpty()) {
                $act = $this->inscritosActivosDe($g['vacantes']);
                $this->insertarPlaza($g['fecha'], $g['turno'], $g['vacantes']->first()->motivo, $g['creadoPorId'], $g['limite'], true, $g['urgente'], $act, $periodo);
            }
            $cubierto = ! $g['sinLimite'] && $g['pendientes']->isEmpty();
            if ($cubierto) {
                $this->guardarSnapshot($g, $stats, $candidatos);
            }

            return ['g' => $g, 'cubierto' => $cubierto, 'fueraDeOrden' => $fueraDeOrden, 'saltado' => $val['ok'] ? null : $val['motivo']];
        });

        $g = $res['g'];
        $label = CuadranteMensual::labelTurno($g['turno']);
        if ($res['fueraDeOrden']) {
            $tocaba = $res['fueraDeOrden']['tocaba'];
            $this->auditar($u, 'turno_extra_fuera_orden', (int) $p->id, self::num($p),
                'Turno extra fuera de orden · Nº '.self::num($p)." · {$label} ".Fechas::corta($g['fecha']),
                'Asignado a Nº '.self::num($p).' el '.$label.' del '.Fechas::corta($g['fecha'])
                .($tocaba ? '. Por el reparto le tocaba a Nº '.self::num($tocaba) : '').'. Motivo: '.$res['fueraDeOrden']['motivo']);
        }
        if ($res['saltado'] !== null) {
            $this->auditar($u, 'turno_extra_igualmente', (int) $p->id, self::num($p),
                'Turno extra asignado igualmente · Nº '.self::num($p)." · {$label} ".Fechas::corta($g['fecha']),
                'Asignado por urgencia aunque la app avisaba: '.$res['saltado'].'.');
        }
        $this->avisos->campana($pid, 'success', (match (true) {
            ! $manual => 'Te han asignado un turno extra: ',
            $via === self::VIA_CUADRANTE => 'Te han añadido horas extra: ',
            default => 'Te han asignado por urgencia un turno extra: ',
        })."{$label} el ".Fechas::corta($g['fecha']).'.', "/turnos-extra/local-{$vacanteId}", 'turnos-extra');
    }

    /**
     * El turno de un agente de baja lo hace otro por urgencia: se le asigna como turno extra (cuenta sus horas como
     * cualquier otro) en una plaza propia de esa baja, sin gastar otra que ya estuviera publicada para el mismo turno.
     * Si el de baja lo hacía como turno extra, se da esa misma plaza ($libre), que la baja ha dejado sin asignar.
     */
    public function cubrirBaja(Policia $u, object $baja, Policia $deBaja, string $fecha, string $turno, int $pid, bool $forzar = false, ?int $libre = null): void
    {
        ComoUsuario::autorizado($u, function () use ($u, $baja, $deBaja, $fecha, $turno, $pid, $forzar, $libre) {
            Bloqueo::tomar(self::COLA);
            $g = $this->grupoDe($fecha, $turno, true);
            $id = $libre !== null && $g && $g['vacantes']->contains(fn ($v) => (int) $v->id === $libre && $v->policia_asignado_id === null) ? $libre : null;
            if ($id === null) {
                $id = $this->plazaPropia($u, $g, $fecha, $turno, 'Cobertura por baja · Nº '.self::num($deBaja).' · id '.$deBaja->id);
                DB::table(self::TABLA)->where('id', $id)->update(['solicitud_baja_id' => $baja->id]);
            }
            $this->asignar($u, $id, $pid, true, $forzar, estaPlaza: true);
        });
        $p = Policia::find($pid);
        $label = CuadranteMensual::labelTurno($turno);
        $this->auditar($u, 'baja_cubierta', $pid, self::num($p), 'Baja cubierta por urgencia · Nº '.self::num($p)." · {$label} ".Fechas::corta($fecha),
            'Nº '.self::num($p)." cubre como turno extra {$label} del ".Fechas::corta($fecha).' por la baja de Nº '.self::num($deBaja).'.');
    }

    /** Plaza para un agente concreto, con el plazo ya cerrado: no gasta ni reabre la convocatoria ($g) que hubiera del mismo turno. */
    private function plazaPropia(Policia $u, ?array $g, string $fecha, string $turno, string $motivo): int
    {
        $id = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g ? $g['limite'] : self::ahoraCerrado(), $g['sinLimite'] ?? false, false);
        if ($g['cubiertoManual'] ?? false) {
            DB::table(self::TABLA)->where('id', $id)->update(['cubierto_manual' => true]);
        }

        return $id;
    }

    /**
     * Añade horas extra a un agente desde el cuadrante, en un día libre o además de su turno. Es un turno extra ya asignado:
     * sale en el cuadrante, suma en el cómputo y en el reporte y lleva su hoja, pero no se convoca a nadie.
     *
     * @return int la plaza creada
     */
    public function anadirHoras(Policia $u, int $pid, string $fecha, string $turno, string $motivo, bool $forzar = false): int
    {
        $id = ComoUsuario::autorizado($u, function () use ($u, $pid, $fecha, $turno, $motivo, $forzar) {
            Bloqueo::tomar(self::COLA);
            $id = $this->plazaPropia($u, $this->grupoDe($fecha, $turno, true), $fecha, $turno, trim($motivo) ?: 'Horas extra');
            $this->asignar($u, $id, $pid, true, $forzar, estaPlaza: true, via: self::VIA_CUADRANTE);

            return $id;
        });
        $p = Policia::find($pid);
        $label = CuadranteMensual::labelTurno($turno);
        $this->auditar($u, 'ajuste_horas_extra', $pid, self::num($p), 'Horas extra añadidas · '.self::num($p)." · {$label} · {$fecha}",
            'Añadidas desde el cuadrante a Nº '.self::num($p).": {$label}, día {$fecha}. ".(trim($motivo) !== '' ? 'Motivo: '.trim($motivo) : 'Sin motivo.'));

        return $id;
    }

    /** ¿Son horas añadidas al agente desde el cuadrante (y no una plaza de una convocatoria)? */
    public static function esDelCuadrante(object $plaza): bool
    {
        return $plaza->policia_asignado_id !== null && collect(self::inscripciones($plaza))
            ->contains(fn ($i) => (int) ($i['policiaId'] ?? 0) === (int) $plaza->policia_asignado_id && ($i['via'] ?? null) === self::VIA_CUADRANTE);
    }

    /** Quita unas horas añadidas desde el cuadrante: salen del día y dejan de contar. No queda ninguna plaza por cubrir. */
    public function quitarHoras(Policia $u, int $vacanteId): object
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para quitar horas extra.');
        }
        $v = ComoUsuario::autorizado($u, function () use ($vacanteId) {
            Bloqueo::tomar(self::COLA);
            $v = DB::table(self::TABLA)->where('id', $vacanteId)->lockForUpdate()->first();
            if (! $v || ! self::esDelCuadrante($v)) {
                throw new ErrorNegocio('Esas horas extra ya no están o son de una convocatoria: quítalas desde Turnos extra.');
            }
            $this->quitarDeCuadrante((int) $v->policia_asignado_id, substr((string) $v->fecha, 0, 10), (string) $v->turno);
            DB::table(self::TABLA)->where('id', $vacanteId)->delete();

            return $v;
        });
        $fecha = substr((string) $v->fecha, 0, 10);
        $p = Policia::find($v->policia_asignado_id);
        $label = CuadranteMensual::labelTurno($v->turno);
        $this->avisos->campana((int) $v->policia_asignado_id, 'warning', "Te han quitado las horas extra: {$label} el ".Fechas::corta($fecha).'.', '/turnos-extra', 'turnos-extra');
        $this->auditar($u, 'ajuste_quitar_horas', (int) $p->id, self::num($p), 'Horas extra quitadas · '.self::num($p)." · {$label} · {$fecha}",
            'Quitadas desde el cuadrante a Nº '.self::num($p).": {$label}, día {$fecha}.");

        return $v;
    }

    /**
     * Cambia el horario de un turno extra ya asignado: esa plaza pasa a tener esas horas y son las que suman.
     *
     * @param  object  $plaza  fila de app_vacantes asignada
     */
    public function cambiarHorarioExtra(Policia $u, object $plaza, string $turno, bool $forzar = false): void
    {
        $pid = (int) $plaza->policia_asignado_id;
        $fecha = substr((string) $plaza->fecha, 0, 10);
        $viejo = (string) $plaza->turno;
        $p = Policia::findOrFail($pid);
        ComoUsuario::autorizado($u, function () use ($plaza, $p, $pid, $fecha, $viejo, $turno, $forzar) {
            Bloqueo::tomar(self::COLA);
            $datos = new AgendaAgentes([$pid], [$fecha]);
            $resto = $datos->agenda($pid, $fecha);
            if (($i = array_search($viejo, $resto, true)) !== false) {
                unset($resto[$i]);
            }
            self::assertCabeEnCuadrante($datos->conDia($pid, $fecha, array_values($resto)), $p, $fecha, $turno, $forzar);
            DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id'))
                ->where('fecha', $fecha)->where('tipo', 'trabajo')->where('turno', $viejo)
                ->update(['turno' => $turno, 'hora_inicio' => null, 'hora_fin' => null, 'actualizado_en' => now()]);
            // Sale de su convocatoria: las demás plazas siguen como estaban. Si ya hay otra a esas horas, sigue con su plazo.
            $g = $this->grupoDe($fecha, $turno, true);
            DB::table(self::TABLA)->where('id', $plaza->id)->update(['turno' => $turno, 'sin_limite_plazas' => $g['sinLimite'] ?? false, 'cubierto_manual' => $g['cubiertoManual'] ?? false,
                'inscripcion_hasta' => $g ? $g['limite'] : self::ahoraCerrado(), 'prioridad_snapshot' => null, 'actualizado_en' => now()]);
        });
        $this->avisos->campana($pid, 'info', 'Ha cambiado el horario de tu turno extra del '.Fechas::corta($fecha).': ahora es '.CuadranteMensual::labelTurno($turno).'.', "/turnos-extra/local-{$plaza->id}", 'turnos-extra');
        $this->auditar($u, 'ajuste_horas_extra', $pid, self::num($p), 'Turno extra con otro horario · '.self::num($p).' · '.CuadranteMensual::labelTurno($turno)." · {$fecha}",
            'Nº '.self::num($p).", día {$fecha}: de ".CuadranteMensual::labelTurno($viejo).' a '.CuadranteMensual::labelTurno($turno).'.');
    }

    /** Las reglas de poner un turno desde el cuadrante: $forzar solo salta el descanso y las horas máximas. */
    public static function assertCabeEnCuadrante(AgendaAgentes $datos, Policia $p, string $fecha, string $turno, bool $forzar): void
    {
        $no = $datos->motivoNoCabe($p, $fecha, $turno);
        if (! $no || ($no['forzable'] && $forzar)) {
            return;
        }
        throw new ErrorNegocio('Nº '.self::num($p).": {$no['motivo']}.".($no['forzable'] ? ' Marca «Asignar igualmente» para ponerlo de todas formas.' : ' No se puede poner ni por urgencia.'));
    }

    /**
     * Turnos extra que tiene asignados el agente ese día: lo que en su cuadrante no es su turno.
     *
     * @return Collection<string, object> por turno, tal como sale en el cuadrante
     */
    public static function asignadosEl(int $pid, string $fecha): Collection
    {
        return DB::table(self::TABLA)->where('policia_asignado_id', $pid)->where('fecha', $fecha)->orderBy('id')->get()->keyBy(fn ($v) => trim((string) $v->turno));
    }

    /** La plaza que tiene asignada el agente ese día y a esas horas, o null. */
    public static function plazaDelAgente(int $pid, string $fecha, string $turno): ?object
    {
        return self::asignadosEl($pid, $fecha)->get(trim($turno));
    }

    /** Ni por urgencia se asigna a quien está ausente: primero se cancela la ausencia y después se asigna. */
    public static function assertSinAusencia(Policia $p, string $ini, string $fin): void
    {
        $agenda = new AgendaAgentes([(int) $p->id], [$ini, $fin]);
        for ($f = $ini, $i = 0; $f <= $fin && $i < 31; $i++, $f = date('Y-m-d', strtotime("{$f} +1 day"))) {
            if ($ausencia = $agenda->ausencia((int) $p->id, $f)) {
                throw new ErrorNegocio('Nº '.self::num($p)." está de {$ausencia} el ".Fechas::corta($f).'. Primero hay que cancelar esa ausencia; después ya se le puede asignar.');
            }
        }
    }

    private function inscritosActivosDe(Collection $vacantes): array
    {
        $out = [];
        foreach ($vacantes as $v) {
            foreach (self::inscripciones($v) as $i) {
                $pid = (int) ($i['policiaId'] ?? 0);
                if ($pid && ($i['estado'] ?? 'inscrito') === 'inscrito' && ! isset($out[$pid])) {
                    $out[$pid] = ['policiaId' => $pid, 'estado' => 'inscrito', 'inscritoEn' => $i['inscritoEn'] ?? date(DATE_ATOM)];
                }
            }
        }

        return array_values($out);
    }

    private function guardarSnapshot(array $g, array $stats, ?Collection $candidatos = null): void
    {
        $part = [];
        foreach ($candidatos ?? $this->candidatos($g, $stats) as $c) {
            $part[(int) $c->policia->id] = ['policia' => $c->policia, 'ok' => $c->ok, 'motivo' => $c->motivo, 'estado' => 'inscrito'];
        }
        foreach ($g['asignadas'] as $v) {
            if ($p = Policia::find($v->policia_asignado_id)) {
                $part[(int) $p->id] = ['policia' => $p, 'ok' => true, 'motivo' => null, 'estado' => 'asignado'];
            }
        }
        $snap = Prioridad::snapshot((int) substr($g['fecha'], 0, 4), $stats, array_values($part));
        DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['prioridad_snapshot' => json_encode($snap), 'actualizado_en' => now()]);
    }

    /** Añade el día de trabajo extra (sustituye un «libre» de ese día). */
    private function ponerEnCuadrante(int $cuad, int $pid, string $f, string $turno): void
    {
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id'))
            ->where('fecha', $f)->where('tipo', 'libre')->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => 'trabajo', 'turno' => $turno, 'actualizado_en' => now(),
        ]);
    }

    /** Quita el día extra; si el agente se queda sin nada ese día, vuelve a «libre». */
    private function quitarDeCuadrante(int $pid, string $f, string $turno): void
    {
        $cuads = DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id');
        $id = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $f)->where('tipo', 'trabajo')->where('turno', $turno)->orderByDesc('id')->value('id');
        if ($id) {
            DB::table('app_cuadrante_dias')->where('id', $id)->delete();
        }
        if (! DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $f)->exists()) {
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
            if ($cuad) {
                DB::table('app_cuadrante_dias')->insert(['id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'), 'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => 'libre', 'turno' => null, 'actualizado_en' => now()]);
            }
        }
    }

    /** Convocatoria sin número de plazas: se da por cubierta a mano. */
    public function cubrir(Policia $u, int $vacanteId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para cubrir turnos extra.');
        }
        ComoUsuario::autorizado($u, function () use ($vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if (! $g['sinLimite']) {
                throw new ErrorNegocio('Este turno tiene plazas fijas: se cubre al asignar todas las plazas.');
            }
            if ($g['estado'] === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            $borrar = $g['asignadas']->isNotEmpty() ? $g['pendientes'] : $g['pendientes']->slice(1);
            DB::table(self::TABLA)->whereIn('id', $borrar->pluck('id'))->delete();
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['cubierto_manual' => true, 'sin_limite_plazas' => true, 'actualizado_en' => now()]);
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            $this->guardarSnapshot($g, Prioridad::stats((int) substr($g['fecha'], 0, 4)));
        });
    }

    /**
     * Quita al agente de la plaza (admin o responsable). Si se la quita a sí mismo es una renuncia: deja de estar
     * apuntado. Con $deshacer (botón «Deshacer» tras asignar) no lo es: sigue apuntado y el plazo queda como estaba.
     */
    public function desasignar(Policia $u, int $vacanteId, bool $deshacer = false): void
    {
        $v = DB::table(self::TABLA)->where('id', $vacanteId)->first() ?? throw new ErrorNegocio('Turno extra no encontrado.');
        if ($v->policia_asignado_id === null) {
            throw new ErrorNegocio('Esta plaza no tiene agente asignado.');
        }
        // Horas añadidas desde el cuadrante: no eran de ninguna convocatoria, así que no queda una plaza por cubrir.
        if (self::esDelCuadrante($v)) {
            $this->quitarHoras($u, $vacanteId);

            return;
        }
        $pid = (int) $v->policia_asignado_id;
        $propio = (int) $u->id === $pid;
        // El agente no puede renunciar por su cuenta: desasigna el administrador o un responsable.
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('Si necesitas cambiar tu turno extra asignado, habla con el responsable del cuadrante.');
        }
        $renuncia = $propio && ! $deshacer;
        $g = ComoUsuario::autorizado($u, function () use ($vacanteId, $pid, $renuncia) {
            Bloqueo::tomar(self::COLA);
            $g = $this->grupo($vacanteId, true);
            $v = $g['vacantes']->firstWhere('id', $vacanteId);
            if ((int) $v->policia_asignado_id !== $pid) {
                throw new ErrorNegocio('La plaza ha cambiado mientras tanto. Recarga la página.');
            }
            $periodo = app(PeriodosExtraService::class)->deTurno($g);
            $this->quitarDeCuadrante($pid, $g['fecha'], $g['turno']);
            $l = array_map(function ($i) use ($pid, $renuncia) {
                if ((int) ($i['policiaId'] ?? 0) === $pid && ($i['estado'] ?? '') === 'asignado') {
                    $i['estado'] = $renuncia ? 'cancelado' : 'inscrito';
                    // La marca de «fuera de orden» era de esa asignación; queda en la auditoría.
                    if (($i['via'] ?? null) === 'fuera_orden') {
                        unset($i['via'], $i['motivoAsignacion'], $i['tocabaId']);
                    }
                }

                return $i;
            }, self::inscripciones($v));
            if ($g['sinLimite'] && $g['pendientes']->isNotEmpty()) {
                DB::table(self::TABLA)->where('id', $vacanteId)->delete(); // ya hay una plaza abierta
            } else {
                DB::table(self::TABLA)->where('id', $vacanteId)->update([
                    'policia_asignado_id' => null, 'asignado_por_id' => null, 'asignado_en' => null, 'periodo_id' => $periodo, 'inscripciones' => json_encode($l), 'actualizado_en' => now(),
                ]);
            }
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            if ($renuncia) {
                $this->marcarCancelado($g['vacantes'], $pid);
                if (! self::plazoAbierto($g['limite'])) {
                    DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['inscripcion_hasta' => null]);
                    DB::table(self::TABLA)->whereIn('id', $g['pendientes']->pluck('id'))->update(['periodo_id' => null]);
                }
            }
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['prioridad_snapshot' => null, 'cubierto_manual' => false, 'actualizado_en' => now()]);

            return $this->grupoDe($g['fecha'], $g['turno']);
        });

        $label = CuadranteMensual::labelTurno($g['turno']);
        if (! $propio) {
            $this->avisos->campana($pid, 'warning', "Te han desasignado del turno extra {$label} del ".Fechas::corta($g['fecha']).'.', '/turnos-extra', 'turnos-extra');
        }
        // No se vuelve a avisar a la plantilla: la plaza queda libre y el responsable decide si reanunciarla.
    }

    /**
     * Baja aprobada en un día en que el agente tenía asignado este turno extra: la plaza vuelve a quedar libre
     * y el día sale de su cuadrante (en la baja ese día queda como libre). Se avisa al agente y a quien creó o
     * asignó el turno, que decide si vuelve a avisar a la plantilla. Si la baja se cancela, el extra no vuelve.
     * Devuelve si había plaza que liberar.
     */
    public function liberarPorBaja(Policia $autor, Policia $agente, string $fecha, string $turno): bool
    {
        return $this->liberar($autor, $agente, $fecha, $turno, 'Por tu baja', 'está de baja') !== null;
    }

    /**
     * Día cambiado a mano en el cuadrante: se le quitan los turnos extra que tenía asignados ese día. Los avisos piden a los
     * responsables un plazo nuevo para que se apunten; las horas añadidas desde el cuadrante se quitan sin más.
     *
     * @return list<int> una plaza de cada turno que ha quedado libre
     */
    public function liberarPorAjuste(Policia $autor, Policia $agente, string $fecha): array
    {
        $libres = [];
        foreach (self::asignadosEl((int) $agente->id, $fecha) as $turno => $plaza) {
            if (self::esDelCuadrante($plaza)) {
                $this->quitarHoras($autor, (int) $plaza->id);
            } elseif (($id = $this->liberar($autor, $agente, $fecha, (string) $turno, 'Por un cambio en tu cuadrante', 'ya no lo hace por un cambio en su cuadrante', true)) !== null) {
                $libres[] = $id;
            }
        }

        return $libres;
    }

    /** Quita el extra al agente, deja la plaza libre y avisa. Devuelve una plaza del turno, o null si no lo tenía. */
    private function liberar(Policia $autor, Policia $agente, string $fecha, string $turno, string $porque, string $motivo, bool $avisarAutor = false): ?int
    {
        $pid = (int) $agente->id;
        $v = DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->where('policia_asignado_id', $pid)->orderBy('id')->first();
        if (! $v) {
            return null;
        }
        $g = ComoUsuario::autorizado($autor, function () use ($v, $pid, $fecha, $turno) {
            $cuads = DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id');
            DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $fecha)->where('turno', $turno)->delete();
            if (! DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $fecha)->exists()) {
                $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->value('id');
                if ($cuad) {
                    DB::table('app_cuadrante_dias')->insert(['id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'), 'cuadrante_id' => $cuad, 'fecha' => $fecha, 'tipo' => 'libre', 'turno' => null, 'actualizado_en' => now()]);
                }
            }
            $g = $this->grupoDe($fecha, $turno, true);
            // De baja: ni sigue asignado ni cuenta como apuntado para volver a dárselo.
            $l = array_map(function ($i) use ($pid) {
                if ((int) ($i['policiaId'] ?? 0) === $pid && in_array($i['estado'] ?? '', ['asignado', 'inscrito'], true)) {
                    $i['estado'] = 'cancelado';
                }

                return $i;
            }, self::inscripciones($v));
            if ($g['sinLimite'] && $g['pendientes']->isNotEmpty()) {
                DB::table(self::TABLA)->where('id', $v->id)->delete(); // ya hay una plaza abierta
            } else {
                DB::table(self::TABLA)->where('id', $v->id)->update([
                    'policia_asignado_id' => null, 'asignado_por_id' => null, 'asignado_en' => null, 'periodo_id' => app(PeriodosExtraService::class)->deTurno($g), 'inscripciones' => json_encode($l), 'actualizado_en' => now(),
                ]);
            }
            $g = $this->grupoDe($fecha, $turno);
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['prioridad_snapshot' => null, 'cubierto_manual' => false, 'actualizado_en' => now()]);

            return $this->grupoDe($fecha, $turno);
        });

        $label = CuadranteMensual::labelTurno($turno);
        $dia = Fechas::corta($fecha);
        $num = $agente->numero_interno ?: $agente->username;
        $this->avisos->campana($pid, 'info', "{$porque}, se te ha quitado el turno extra {$label} del {$dia}. La plaza queda libre para otro compañero.", '/turnos-extra', 'turnos-extra');
        $ref = $g ? (int) $g['vacantes']->first()->id : (int) $v->id;
        foreach (array_unique(array_filter([(int) $v->creado_por_id, (int) $v->asignado_por_id, $avisarAutor ? (int) $autor->id : 0])) as $resp) {
            if ($resp !== $pid) {
                $this->avisos->campana($resp, 'warning', "Plaza libre en el turno extra {$label} del {$dia}: Nº {$num} {$motivo}. Si hace falta cubrirla, pon un plazo para que la plantilla se apunte.", "/turnos-extra/local-{$ref}", 'turnos-extra');
            }
        }

        return $ref;
    }

    /** ¿Tiene plazas libres y aún no ha empezado? Entonces se puede volver a avisar a la plantilla. */
    public function sePuedeReanunciar(array $g): bool
    {
        return ! $g['cubiertoManual'] && $g['pendientes']->isNotEmpty() && Fechas::inicioTurno($g['fecha'], $g['turno']) > new DateTimeImmutable('now', Fechas::tz());
    }

    /**
     * Un responsable decide volver a avisar a toda la plantilla de las plazas libres. Si el plazo para apuntarse
     * ya terminó, hay que poner uno nuevo (la plaza se vuelve a publicar).
     */
    public function reanunciar(Policia $u, int $vacanteId, ?string $plazo = null): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable de turnos extra pueden volver a avisar a la plantilla.');
        }
        $g = $this->grupo($vacanteId) ?? throw new ErrorNegocio('Turno extra no encontrado.');
        if (! $this->sePuedeReanunciar($g)) {
            throw new ErrorNegocio('No hay plazas libres o el turno ya ha empezado: no se ha avisado a nadie.');
        }
        $limite = $g['limite'];
        if (trim((string) $plazo) !== '' || ! self::plazoAbierto($limite)) {
            $limite = self::limite($plazo, Fechas::inicioTurno($g['fecha'], $g['turno']), true, true);
            app(PeriodosExtraService::class)->poner($u, [$g], $limite);
        }
        $this->anunciar($g['fecha'], $g['turno'], $g['sinLimite'] ? null : $g['pendientes']->count(), $g['motivo'], false, (int) $g['pendientes']->first()->id, (int) $u->id, true);
    }

    /**
     * Cierra ya el periodo de inscripción de este turno, entero: con todos los turnos que acaban a la vez. Lo puede quien
     * puede editar el turno.
     */
    public function cerrarPlazo(Policia $u, int $vacanteId): void
    {
        if (! $this->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden cerrar el periodo de inscripción.');
        }
        app(PeriodosExtraService::class)->cerrar($u, ($this->grupo($vacanteId) ?? throw new ErrorNegocio('Turno extra no encontrado.'))['periodo']);
    }

    /**
     * Turno marcado en «Turnos abiertos», de Sa Pobla ('tur|fecha|turno') o de otro municipio ('mun|id'), para cambiarle el plazo.
     *
     * @param  string  $txt  se rellena con el nombre del turno, para los mensajes
     * @return array{limite: ?string, inicio: DateTimeImmutable, grupos: list<array<string, mixed>>}
     */
    private function convocado(string $el, string &$txt): array
    {
        $partes = explode('|', $el);
        if ($partes[0] === 'mun') {
            $municipal = app(TurnoMunicipalService::class);
            $id = (int) ($partes[1] ?? 0);
            $g = $municipal->grupo($id) ?? throw new ErrorNegocio('el turno marcado no es válido');
            $txt = Fechas::corta($g['fecha']).' '.RepartoExtraService::nombreTurno($g);
            if ($g['estado'] !== 'abierto') {
                throw new ErrorNegocio('no tiene plazas publicadas sin asignar');
            }

            return ['limite' => $g['limite'], 'inicio' => Fechas::inicioTurno($g['fecha'], $g['turno']), 'grupos' => [$g]];
        }
        if (isset($partes[1], $partes[2])) {
            $txt = Fechas::corta($partes[1]).' '.CuadranteMensual::labelTurno($partes[2]);
        }
        $plazas = $this->plazasSinAsignar($partes);

        return ['limite' => $plazas->whereNotNull('inscripcion_hasta')->min('inscripcion_hasta'), 'inicio' => Fechas::inicioTurno($partes[1], $partes[2]),
            'grupos' => $plazas->pluck('turno')->unique()->map(fn ($t) => $this->grupoDe($partes[1], (string) $t))->values()->all()];
    }

    /**
     * Plazas publicadas sin asignar de un turno marcado en «Turnos por cubrir».
     *
     * @param  list<string>  $partes  ['tur', fecha, turno]
     */
    private function plazasSinAsignar(array $partes): Collection
    {
        if (count($partes) !== 3 || $partes[0] !== 'tur' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $partes[1])) {
            throw new ErrorNegocio('el turno marcado no es válido');
        }
        [, $fecha, $turno] = $partes;
        $plazas = DB::table(self::TABLA)->where('fecha', $fecha)->whereNull('policia_asignado_id')->get()
            ->filter(fn ($v) => ($v->turno === $turno || CuadranteMensual::normalizar($v->turno) === $turno) && ! self::bool($v->cubierto_manual))->values();
        if ($plazas->isEmpty()) {
            throw new ErrorNegocio('no tiene plazas publicadas sin asignar');
        }

        return $plazas;
    }

    /** Límite para dar el plazo por terminado ya: un segundo antes de ahora, en UTC y sin zona como limite(). */
    public static function ahoraCerrado(): string
    {
        return gmdate('Y-m-d H:i:s', time() - 1);
    }

    /** Elimina toda la convocatoria (desasigna y quita los días del cuadrante). */
    public function eliminar(Policia $u, int $vacanteId): array
    {
        if (! $this->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden eliminar turnos extra.');
        }
        $g = ComoUsuario::autorizado($u, function () use ($vacanteId) {
            Bloqueo::tomar(self::COLA);
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            foreach ($g['asignadas'] as $v) {
                $this->quitarDeCuadrante((int) $v->policia_asignado_id, $g['fecha'], $g['turno']);
            }
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->delete();
            DB::table(RepartoExtraService::PREFERENCIAS)->where('fecha', $g['fecha'])->where('turno', $g['turno'])->delete();

            return $g;
        });
        $label = CuadranteMensual::labelTurno($g['turno']);
        foreach ($g['asignadas'] as $v) {
            $this->avisos->campana((int) $v->policia_asignado_id, 'warning', "Se ha eliminado el turno extra {$label} del ".Fechas::corta($g['fecha']).' (estabas asignado).', '/turnos-extra', 'turnos-extra');
        }
        // De un turno que ya ha pasado, a los que solo estaban apuntados no les dice nada.
        foreach ($g['fecha'] >= Fechas::hoy() ? array_keys(self::apuntados($g)) : [] as $pid) {
            if ($pid !== (int) $u->id) {
                $this->avisos->campana($pid, 'warning', "Se ha eliminado el turno extra {$label} del ".Fechas::corta($g['fecha']).' al que te habías apuntado.', '/turnos-extra', 'turnos-extra');
            }
        }

        return ['eliminadas' => $g['vacantes']->count(), 'desasignados' => $g['asignadas']->count()];
    }

    /** Editar fecha, horario, plazas, motivo y plazo (admin / responsable del cuadrante). */
    public function actualizar(Policia $u, int $vacanteId, array $d): int
    {
        if (! $this->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden editar turnos extra.');
        }
        $fecha = (string) ($d['fecha'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new ErrorNegocio('Indica una fecha válida.');
        }
        $turno = self::turnoDe((string) ($d['modalidad'] ?? ''), $d['turno'] ?? null, $d['hora_inicio'] ?? null, $d['hora_fin'] ?? null, $fecha);
        $plazas = self::plazas($d['plazas'] ?? null);
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }
        $limite = self::limite($d['inscripcion_hasta'] ?? null, Fechas::inicioTurno($fecha, $turno), false, true);
        $urgente = false;
        $periodos = app(PeriodosExtraService::class);

        [$antes, $g, $rep, $cambioHorario] = ComoUsuario::autorizado($u, function () use ($u, $vacanteId, $fecha, $turno, $plazas, $motivo, $limite, $urgente, $periodos) {
            Bloqueo::tomar(self::COLA);
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            $cambio = $fecha !== $g['fecha'] || $turno !== $g['turno'];
            $ahora = new DateTimeImmutable('now', Fechas::tz());
            if ($cambio && Fechas::inicioTurno($fecha, $turno) <= $ahora && ($fecha !== $g['fecha'] || Fechas::inicioTurno($g['fecha'], $g['turno']) > $ahora)) {
                throw new ErrorNegocio('No se puede mover un turno extra a un día u hora que ya ha pasado.');
            }
            if ($cambio && DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->exists()) {
                throw new ErrorNegocio('Ya existe otra convocatoria de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
            }
            $nAsig = $g['asignadas']->count();
            if ($plazas !== null && $plazas < $nAsig) {
                throw new ErrorNegocio("Hay {$nAsig} plaza(s) ya asignada(s). No puedes bajar de ese número.");
            }
            if ($cambio && $nAsig) {
                $conflictos = [];
                foreach ($g['asignadas'] as $v) {
                    $p = Policia::find($v->policia_asignado_id);
                    try {
                        $this->assertSustitucion($p, $g['fecha'], $g['turno'], $fecha, $turno);
                    } catch (ErrorNegocio $e) {
                        $conflictos[] = '· '.$e->getMessage();
                    }
                }
                if ($conflictos) {
                    throw new ErrorNegocio("No se puede cambiar fecha/horario: hay agentes asignados con conflicto. Desasígnalos primero y vuelve a editar.\n".implode("\n", $conflictos));
                }
            }
            $ids = $g['vacantes']->pluck('id');
            DB::table(self::TABLA)->whereIn('id', $ids)->update([
                'fecha' => $fecha, 'turno' => $turno, 'motivo' => $motivo,
                'sin_limite_plazas' => $plazas === null, 'urgente' => $urgente, 'actualizado_en' => now(),
            ] + ($plazas !== null ? ['cubierto_manual' => false] : []));
            if ($cambio) {
                // El orden de preferencia de los apuntados sigue al turno.
                DB::table(RepartoExtraService::PREFERENCIAS)->where('fecha', $g['fecha'])->where('turno', $g['turno'])->update(['fecha' => $fecha, 'turno' => $turno]);
                foreach ($g['asignadas'] as $v) {
                    $pid = (int) $v->policia_asignado_id;
                    $this->quitarDeCuadrante($pid, $g['fecha'], $g['turno']);
                    $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->value('id');
                    $this->ponerEnCuadrante((int) $cuad, $pid, $fecha, $turno);
                }
            }
            $g2 = $this->grupoDe($fecha, $turno);
            $objetivo = $plazas === null ? ($g2['cubiertoManual'] ? 0 : 1) : $plazas - $nAsig;
            $pend = $g2['vacantes']->filter(fn ($v) => $v->policia_asignado_id === null)->values();
            if ($pend->count() > $objetivo) {
                DB::table(self::TABLA)->whereIn('id', $pend->slice($objetivo)->pluck('id'))->delete();
            }
            $act = $this->inscritosActivosDe($g2['vacantes']);
            for ($i = $pend->count(); $i < $objetivo; $i++) {
                $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'], $plazas === null, $urgente, $act, $periodos->deTurno($g));
            }
            if (! PeriodosExtraService::mismo($g['limite'], $limite)) {
                PeriodosExtraService::assertFuturo($limite);
                $periodos->poner($u, [$this->grupoDe($fecha, $turno)], $limite);
            }
            $g2 = $this->grupoDe($fecha, $turno);

            return [$g, $g2, $g2['rep'], $cambio];
        });

        $label = CuadranteMensual::labelTurno($g['turno']);
        $plz = $g['sinLimite'] ? 'sin límite de plazas' : $g['plazasTotales'].' plaza'.($g['plazasTotales'] > 1 ? 's' : '');
        // Del plazo ya avisa PeriodosExtraService: aquí, solo si cambia el turno, las plazas o el motivo.
        if ($cambioHorario || $antes['plazasTotales'] !== $g['plazasTotales'] || trim((string) $antes['motivo']) !== trim((string) $g['motivo'])) {
            $era = $cambioHorario ? ' Antes era '.CuadranteMensual::labelTurno($antes['turno']).' el '.Fechas::corta($antes['fecha']).'.' : '';
            foreach (array_keys(self::apuntados($antes)) as $pid) {
                if ($pid !== (int) $u->id) {
                    $this->avisos->campana($pid, 'info', "Ha cambiado un turno extra al que te apuntaste: {$label} el ".Fechas::corta($g['fecha'])." ({$plz}).{$era}", "/turnos-extra/local-{$rep}", 'turnos-extra');
                }
            }
        }
        if ($cambioHorario) {
            foreach ($g['asignadas'] as $v) {
                $this->avisos->campana((int) $v->policia_asignado_id, 'info', 'Han actualizado tu turno extra asignado al '.Fechas::corta($g['fecha'])." ({$label}).", "/turnos-extra/local-{$v->id}", 'turnos-extra');
            }
        }

        return $rep;
    }

    /**
     * Ausencias y jornada del agente si su turno extra ($f1,$t1) pasa a ser ($f2,$t2). Lo demás que tenga esos días (su turno
     * normal, otro extra) sigue contando.
     *
     * @param  AgendaAgentes|null  $datos  cuadrante ya leído, al comprobar a varios agentes seguidos
     */
    public static function assertSustitucion(?Policia $p, string $f1, string $t1, string $f2, string $t2, ?AgendaAgentes $datos = null): void
    {
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Agente (asignación inválida: desasígnalo antes)');
        }
        $pid = (int) $p->id;
        $datos = $datos?->cubre($pid, $f2) ? $datos : new AgendaAgentes([$pid], [$f2]);
        if (! $datos->cuadrante($pid, $f2)) {
            throw new ErrorNegocio('Nº '.self::num($p).' no tiene cuadrante el '.Fechas::corta($f2).'.');
        }
        if ($aus = $datos->ausencia($pid, $f2)) {
            throw new ErrorNegocio('Nº '.self::num($p)." está de {$aus} el ".Fechas::corta($f2).'.');
        }
        if ($choque = $datos->choque($pid, $f2, $t2)) {
            throw new ErrorNegocio('Nº '.self::num($p).($choque['tutor'] ? ' es ' : ' tiene ').$choque['motivo'].'.');
        }
        // Solo alrededor del que recibe: quitarse un turno no puede dejarle sin descanso ni pasarle de horas.
        $fechas = array_map(fn (int $i) => (new DateTimeImmutable($f2))->modify("{$i} day")->format('Y-m-d'), range(-2, 2));
        Jornada::assertAgenda(self::num($p), $fechas, function ($f) use ($datos, $pid, $f1, $t1, $f2, $t2) {
            $t = $datos->agenda($pid, $f);
            if ($f === $f1 && ($k = array_search($t1, $t, true)) !== false) {
                unset($t[$k]);
            }
            if ($f === $f2) {
                $t[] = $t2;
            }

            return array_values($t);
        });
    }

    /** Art. 13: intercambio entre dos extras ya asignados a agentes distintos. */
    public function intercambiar(Policia $u, int $idA, int $idB): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para intercambiar turnos extra.');
        }
        if ($idA === $idB) {
            throw new ErrorNegocio('Selecciona dos turnos extra distintos.');
        }
        [$a, $b] = ComoUsuario::autorizado($u, function () use ($u, $idA, $idB) {
            Bloqueo::tomar(self::COLA);
            $rows = DB::table(self::TABLA)->whereIn('id', [$idA, $idB])->lockForUpdate()->get()->keyBy('id');
            $a = $rows[$idA] ?? null;
            $b = $rows[$idB] ?? null;
            if (! $a || ! $b) {
                throw new ErrorNegocio('Turno extra no encontrado.');
            }
            if ($a->policia_asignado_id === null || $b->policia_asignado_id === null) {
                throw new ErrorNegocio('Ambos servicios extraordinarios deben estar asignados.');
            }
            $pa = Policia::find($a->policia_asignado_id);
            $pb = Policia::find($b->policia_asignado_id);
            if ((int) $pa->id === (int) $pb->id) {
                throw new ErrorNegocio('Los dos extras son del mismo agente.');
            }
            $fa = substr($a->fecha, 0, 10);
            $fb = substr($b->fecha, 0, 10);
            foreach ([[$pb, $fa, $a->turno], [$pa, $fb, $b->turno]] as [$p, $f, $t]) {
                $grupo = $this->grupoDe($f, $t);
                if ($grupo['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $p->id)) {
                    throw new ErrorNegocio('Nº '.self::num($p).' ya está asignado a ese turno extra.');
                }
            }
            self::assertSustitucion($pa, $fa, $a->turno, $fb, $b->turno);
            self::assertSustitucion($pb, $fb, $b->turno, $fa, $a->turno);
            $this->permutar($a, $b);
            DB::table(self::TABLA)->whereIn('id', [$idA, $idB])->update(['asignado_por_id' => $u->id]);

            return [[$pa, $fa, $a->turno], [$pb, $fb, $b->turno]];
        });
        foreach ([[$a, $b], [$b, $a]] as [[$p, $fAntes], [, $fDesp]]) {
            $this->avisos->campana((int) $p->id, 'info', 'Se ha intercambiado tu turno extra del '.Fechas::corta($fAntes).' por el del '.Fechas::corta($fDesp).'.', '/turnos-extra', 'turnos-extra');
        }
    }

    /**
     * Cada plaza pasa al agente de la otra, con su día en el cuadrante: solo se mueve ese turno, lo demás que tengan ese día
     * se queda como está. Las reglas se comprueban antes. Volver a permutarlas lo deja todo como estaba.
     *
     * @param  object  $a  fila de app_vacantes asignada
     * @param  object  $b  fila de app_vacantes asignada a otro agente
     */
    public function permutar(object $a, object $b): void
    {
        Bloqueo::tomar(self::COLA);
        $filas = DB::table(self::TABLA)->whereIn('id', [$a->id, $b->id])->lockForUpdate()->get()->keyBy('id');
        foreach ([$a, $b] as $v) {
            $ahora = $filas[$v->id] ?? null;
            if (! $ahora || (int) $ahora->policia_asignado_id !== (int) $v->policia_asignado_id || $ahora->turno !== $v->turno || $ahora->fecha !== $v->fecha) {
                throw new ErrorNegocio('Los turnos extra han cambiado mientras tanto. Recarga la página.');
            }
        }
        [$a, $b] = [$filas[$a->id], $filas[$b->id]];
        $lados = [[$a, $b], [$b, $a]];
        foreach ($lados as [$cede]) {
            $this->quitarDeCuadrante((int) $cede->policia_asignado_id, substr((string) $cede->fecha, 0, 10), (string) $cede->turno);
        }
        foreach ($lados as [$cede, $recibe]) {
            [$pid, $f] = [(int) $cede->policia_asignado_id, substr((string) $recibe->fecha, 0, 10)];
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id')
                ?? throw new ErrorNegocio('Nº '.self::num(Policia::findOrFail($pid)).' no tiene cuadrante el '.Fechas::corta($f).'.');
            $this->ponerEnCuadrante((int) $cuad, $pid, $f, (string) $recibe->turno);
            // Cada uno conserva la fecha de asignación y el periodo del que da: el intercambio no altera los que cuentan para su número.
            DB::table(self::TABLA)->where('id', $recibe->id)->update(['policia_asignado_id' => $pid, 'asignado_en' => $cede->asignado_en, 'periodo_id' => $cede->periodo_id,
                'inscripciones' => json_encode(self::inscripcionesTrasCeder($recibe, $pid)), 'actualizado_en' => now()]);
        }
    }

    /**
     * La lista de la plaza cuando pasa de quien la tenía a $nuevo. Quien la cede queda como «cambiado» (ni asignado ni apuntado);
     * si la recupera, los dos vuelven a como estaban.
     *
     * @return list<array<string, mixed>>
     */
    private static function inscripcionesTrasCeder(object $plaza, int $nuevo): array
    {
        $viejo = (int) $plaza->policia_asignado_id;
        $todas = collect(self::inscripciones($plaza));
        $de = fn (int $pid) => $todas->first(fn ($i) => (int) ($i['policiaId'] ?? 0) === $pid);
        $resto = $todas->reject(fn ($i) => in_array((int) ($i['policiaId'] ?? 0), [$viejo, $nuevo], true));
        $suya = $de($viejo) ?? ['policiaId' => $viejo, 'estado' => 'asignado'];
        $anterior = $de($nuevo);
        if (($anterior['estado'] ?? null) === 'cambiado') {
            $vuelven = [['estado' => 'asignado'] + $anterior, $suya['antes'] ?? null];
        } else {
            $vuelven = [['estado' => 'cambiado'] + $suya, ['policiaId' => $nuevo, 'estado' => 'asignado', 'antes' => $anterior] + $suya];
        }

        return $resto->concat(array_filter($vuelven))->values()->all();
    }

    // ---------------------------------------------------------------- cobertura de vacaciones

    /**
     * El motivo de una cobertura lleva « · id N» (vacacionesService.js) para saber a quién cubre.
     * En pantalla sobra: se quita al mostrarlo, pero se guarda tal cual.
     */
    public static function motivoVisible(?string $motivo): string
    {
        return trim((string) preg_replace('/\s*·\s*id\s+\d+(?=\s*(?:·|,|$))/iu', '', (string) $motivo));
    }

    private static function cubreA(object $v, object $agente): bool
    {
        $partes = array_map(fn ($x) => trim($x), preg_split('/[,·]/u', (string) $v->motivo));
        if (in_array('id '.$agente->id, array_map('mb_strtolower', $partes), true)) {
            return true;
        }
        if (preg_match('/(?:^|[·,])\s*id\s+\d+/iu', (string) $v->motivo)) {
            return false;
        }
        foreach ($partes as $p) {
            if (trim(preg_replace(['/cobertura por vacaciones/iu', '/^nº\s*/iu'], '', trim($p))) === (string) $agente->numero) {
                return true;
            }
        }

        return false;
    }

    /**
     * Plaza que cubre una ausencia de un agente: la cobertura propia («Cobertura por baja · Nº 64 · id 9») o un turno de
     * dotación publicado cuando faltaba esa gente, que lo nombra en su motivo («Cubrir baja (Nº 64, Nº 12)», motivoCobertura()).
     */
    private static function cubreAusencia(object $v, string $tipo, object $agente): bool
    {
        if (self::esCoberturaDe($v, $tipo) && self::cubreA($v, $agente)) {
            return true;
        }
        $nombre = ['baja' => 'baja', 'ap' => 'AP', 'vacaciones' => 'vacaciones', 'compensacion' => 'compensación', 'permiso' => 'permiso'][$tipo] ?? null;
        if ($nombre === null || (self::bool($v->cubierto_manual) && $v->policia_asignado_id === null)
            || ! preg_match('/Cubrir '.preg_quote($nombre, '/').' \(([^)]*)\)/iu', (string) $v->motivo, $m)) {
            return false;
        }
        $nums = array_map(fn ($x) => trim((string) preg_replace('/^nº\s*/iu', '', trim($x))), explode(',', $m[1]));

        return in_array((string) $agente->numero, $nums, true);
    }

    private static function esCoberturaVacaciones(object $v): bool
    {
        return self::esCoberturaDe($v, 'vacaciones');
    }

    /** Plaza publicada para cubrir una ausencia concreta (no un turno extra genérico ni uno cerrado a mano). */
    /**
     * La plaza se publicó para cubrir una ausencia (vacaciones, AP, compensación, baja o permiso) de ese agente.
     *
     * @param  object{id:int, numero:string}  $agente
     */
    public static function generadaPor(object $v, object $agente): bool
    {
        foreach (['vacaciones', 'ap', 'compensacion', 'baja', 'permiso'] as $tipo) {
            if (self::cubreAusencia($v, $tipo, $agente)) {
                return true;
            }
        }

        return false;
    }

    private static function esCoberturaDe(object $v, string $tipo): bool
    {
        if (self::bool($v->cubierto_manual) && $v->policia_asignado_id === null) {
            return false;
        }
        $motivo = (string) $v->motivo;

        return match ($tipo) {
            'vacaciones' => $v->solicitud_vacaciones_id !== null || str_starts_with($motivo, 'Cobertura por vacaciones'),
            'ap' => $v->solicitud_ap_id !== null || str_starts_with($motivo, 'Cobertura por AP'),
            'compensacion' => str_starts_with($motivo, 'Cobertura por compensación') || str_starts_with($motivo, 'Cobertura por compensacion'),
            'baja' => $v->solicitud_baja_id !== null || str_starts_with($motivo, 'Cobertura por baja'),
            'permiso' => str_starts_with($motivo, 'Cobertura por permiso'),
            default => false,
        };
    }

    /**
     * Turnos de Día o Noche, aún por empezar, con menos policías de servicio que el mínimo (3 por defecto) (el mismo «!» del
     * cuadrante mensual: no cuentan AP, vacaciones, compensación, baja ni policía tutor).
     * Faltan: los que hay que convocar descontando las plazas ya publicadas sin asignar.
     *
     * @return list<array{fecha:string,turno:string,disponibles:int,minimo:int,motivo:string,publicadas:int,faltan:int}>
     */
    /**
     * Motivo propuesto para el turno extra: lo que realmente se cubre (baja, AP, vacaciones…) y de quién.
     * Ej.: «Cubrir baja (Nº 12) · Cubrir AP (Nº 34)». Si nadie falta, la dotación mínima.
     *
     * @param  list<array{policiaId:int, tipo:string}>  $ausentes
     * @param  Collection<int, ?string>|null  $nums  número de cada agente por id, si ya se han leído
     */
    public static function motivoCobertura(array $ausentes, int $disponibles, int $minimo, ?Collection $nums = null): string
    {
        $nombres = ['baja' => 'baja', 'ap' => 'AP', 'vacaciones' => 'vacaciones', 'compensacion' => 'compensación', 'permiso' => 'permiso', 'tutor' => 'policía tutor'];
        $nums ??= Policia::query()->whereIn('id', array_column($ausentes, 'policiaId'))->pluck('numero_interno', 'id');
        $porTipo = [];
        foreach ($ausentes as $a) {
            $porTipo[$a['tipo']][] = 'Nº '.($nums[$a['policiaId']] ?? $a['policiaId']);
        }
        $partes = [];
        foreach ($nombres as $tipo => $nombre) {
            if (isset($porTipo[$tipo])) {
                $partes[] = "Cubrir {$nombre} (".implode(', ', array_unique($porTipo[$tipo])).')';
            }
        }

        return $partes ? implode(' · ', $partes) : "Cubrir dotación mínima ({$disponibles} de {$minimo} policías)";
    }

    /**
     * Turnos por debajo de la dotación mínima (menos de 3 policías), de hoy hasta el último día con cuadrante
     * (o $meses meses), con cuántas plazas faltan quitando las ya publicadas sin asignar.
     *
     * @param  list<array<string, mixed>>|null  $vistas  las de vistasConCuadrante(), si ya se han leído
     * @return list<array{fecha:string, turno:string, disponibles:int, minimo:int, motivo:string, publicadas:int, faltan:int}>
     */
    public function turnosConPocosAgentes(?int $meses = null, ?array $vistas = null): array
    {
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $hoy = Fechas::hoy();
        $out = [];
        $nums = Policia::query()->pluck('numero_interno', 'id');
        foreach ($vistas ?? $this->vistasConCuadrante($meses) as $vista) {
            foreach ($vista['columnas'] as $col) {
                foreach ($col['dotacion']['partes'] ?? [] as $p) {
                    if ($col['fecha'] >= $hoy && Fechas::inicioTurno($col['fecha'], $p['turno']) > $ahora) {
                        $out[] = ['fecha' => $col['fecha'], 'turno' => $p['turno'], 'disponibles' => (int) $p['disponibles'], 'minimo' => (int) $p['minimo'],
                            'motivo' => self::motivoCobertura($p['ausentes'] ?? [], (int) $p['disponibles'], (int) $p['minimo'], $nums),
                            'tutores' => array_column(array_filter($p['ausentes'] ?? [], fn (array $a) => $a['tipo'] === 'tutor'), 'policiaId')];
                    }
                }
            }
        }
        if (! $out) {
            return [];
        }
        $libres = DB::table(self::TABLA)->whereBetween('fecha', [$out[0]['fecha'], end($out)['fecha']])->whereNull('policia_asignado_id')->get()
            ->reject(fn ($v) => self::bool($v->cubierto_manual))
            ->countBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));

        return array_map(function ($t) use ($libres) {
            $t['publicadas'] = (int) ($libres[$t['fecha'].'|'.$t['turno']] ?? 0);
            $t['faltan'] = max(0, $t['minimo'] - $t['disponibles'] - $t['publicadas']);

            return $t;
        }, $out);
    }

    /**
     * Para cuadrar con las ausencias: policías que faltan en los turnos bajo mínimo de «Turnos por cubrir» (= plazas por
     * publicar + plazas ya convocadas sin asignar) y por qué faltan (ver desglose()).
     * Sale en Gestión de turnos extra y en Inicio.
     *
     * @param  list<array<string, mixed>>  $porCubrir  turnosPorCubrir()
     * @return array{faltan:int, porPublicar:int, convocadas:int, texto:string}
     */
    public static function cuadre(array $porCubrir): array
    {
        $porMotivo = collect($desglose = self::desglose($porCubrir))->flatMap(fn (array $d) => array_column($d['faltanPor'], 'motivo'))->countBy()->sortDesc()->all();
        $convocadas = array_sum(array_column($desglose, 'convocadas'));
        $faltan = array_sum(array_column($desglose, 'faltan'));
        $partes = array_map(fn ($m, $n) => ($m === 'AP' ? $m : mb_strtolower($m))." {$n}", array_keys($porMotivo), $porMotivo);

        return ['faltan' => $faltan, 'porPublicar' => $faltan - $convocadas, 'convocadas' => $convocadas,
            'texto' => $partes ? 'Faltan por: '.implode(' · ', $partes) : ''];
    }

    /** Motivo de «desglose» cuando el grupo que trabaja ya es más pequeño que el mínimo, sin que falte nadie. */
    public const GRUPO_PEQUENO = 'Grupo con menos agentes que el mínimo';

    /**
     * Los turnos bajo mínimo, uno a uno, con cuántos policías faltan y por qué: cada ausencia con su agente, el policía
     * tutor (ese turno no cuenta) y, si aun así no llega, que el grupo es más pequeño que el mínimo. Hay tantos motivos como
     * policías faltan: lo que ya cubre alguien no se cuenta (turnosPorCubrir() deja las ausencias cubiertas al final).
     *
     * @param  list<array<string, mixed>>  $porCubrir  turnosPorCubrir()
     * @return list<array{fecha: string, turno: string, mes: string, disponibles: int, minimo: int, faltan: int, convocadas: int, faltanPor: list<array{quien: ?string, motivo: string}>}>
     */
    public static function desglose(array $porCubrir): array
    {
        return collect($porCubrir)->where('bajo', true)->map(function (array $t) {
            $faltan = max(0, $t['minimo'] - $t['disponibles']);
            $faltanPor = array_map(fn (string $a) => ['quien' => Str::before($a, ' · '), 'motivo' => Str::after($a, ' · ')], array_slice($t['ausentes'], 0, $faltan));
            for ($i = count($faltanPor); $i < $faltan; $i++) {
                $faltanPor[] = ['quien' => null, 'motivo' => self::GRUPO_PEQUENO];
            }

            return ['fecha' => $t['fecha'], 'turno' => $t['turno'], 'mes' => $t['mes'], 'disponibles' => $t['disponibles'], 'minimo' => $t['minimo'],
                'faltan' => $faltan, 'convocadas' => min($t['publicadas'], $faltan), 'faltanPor' => $faltanPor];
        })->values()->all();
    }

    /**
     * Vista de cada mes desde el de hoy hasta el último con cuadrante (o $meses meses), con una sola lectura de la base.
     *
     * @return list<array<string, mixed>>
     */
    public function vistasConCuadrante(?int $meses = null): array
    {
        $hoy = Fechas::hoy();

        return app(CuadranteRepository::class)->vistasMensuales(substr($hoy, 0, 7), $meses ?? $this->mesesConCuadrante($hoy), $hoy);
    }

    /** Meses desde el de hoy hasta el último día con cuadrante generado (al menos 1, como mucho 24). */
    private function mesesConCuadrante(string $hoy): int
    {
        $ultimo = (string) DB::table('app_cuadrante_dias')->where('fecha', '>=', $hoy)->max('fecha');
        if ($ultimo === '') {
            return 1;
        }
        $meses = ((int) substr($ultimo, 0, 4) - (int) substr($hoy, 0, 4)) * 12 + (int) substr($ultimo, 5, 2) - (int) substr($hoy, 5, 2) + 1;

        return max(1, min(24, $meses));
    }

    /**
     * Una sola lista de lo que queda por cubrir, una fila por día y turno: todo turno con menos policías que la
     * dotación mínima (3), en todo el cuadrante que hay generado, pide tantas plazas como le faltan (1 de 3: 2 plazas),
     * quitando las ya publicadas sin asignar. Lleva quién falta (vacaciones, AP, compensación, baja, permiso). Una
     * ausencia en un turno que sigue con su mínimo no pide plazas; solo sale si ya tenía un turno extra publicado.
     * La fila desaparece cuando el turno ya tiene a su gente (con los extras asignados).
     *
     * @param  list<array<string, mixed>>|null  $vistas  las de vistasConCuadrante(), si ya se han leído
     * @return list<array{valor:string, fecha:string, turno:string, mes:string, disponibles:int, minimo:int, bajo:bool,
     *     ausentes:list<string>, motivo:string, pendientes:int, publicadas:int, elementos:list<string>, limite:?string, vacanteId:?int}>
     */
    public function turnosPorCubrir(?array $vistas = null): array
    {
        $filas = [];
        $pocos = $this->turnosConPocosAgentes(null, $vistas);
        // El policía tutor no es una ausencia, pero ese turno no cuenta: también se dice que falta por eso.
        $tutores = Policia::query()->whereIn('id', array_unique(array_merge([], ...array_column($pocos, 'tutores'))))->pluck('numero_interno', 'id');
        foreach ($pocos as $t) {
            $filas[$t['fecha'].'|'.$t['turno']] = ['fecha' => $t['fecha'], 'turno' => $t['turno'], 'disponibles' => $t['disponibles'], 'minimo' => $t['minimo'],
                'bajo' => true, 'ausentes' => array_map(fn ($id) => 'Nº '.($tutores[$id] ?: $id).' · Policía tutor', $t['tutores']), 'motivo' => $t['motivo'], 'pendientes' => $t['faltan'], 'publicadas' => $t['publicadas'],
                'elementos' => $t['faltan'] > 0 ? ["dot|{$t['fecha']}|{$t['turno']}"] : []];
        }

        $ausencias = collect($this->ausenciasPorCubrir())->reject(fn ($a) => $a['pasado'])->groupBy(fn ($a) => $a['fecha'].'|'.$a['turno']);
        // Lo ya publicado sin asignar, por día y turno.
        $abiertas = DB::table(self::TABLA)->where('fecha', '>=', Fechas::hoy())->whereNull('policia_asignado_id')->get(['id', 'fecha', 'turno', 'cubierto_manual', 'inscripcion_hasta'])
            ->reject(fn ($v) => self::bool($v->cubierto_manual))
            ->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));
        foreach ($ausencias as $clave => $lista) {
            $nombres = $lista->map(fn ($a) => "Nº {$a['agente']->numero} · {$a['etiqueta']}")->unique()->values()->all();
            if (isset($filas[$clave])) {
                $yaCubiertas = $lista->where('asignada', true)->map(fn ($a) => "Nº {$a['agente']->numero} · {$a['etiqueta']}")->unique()->values()->all();
                $filas[$clave]['ausentes'] = [...array_diff($nombres, $yaCubiertas), ...$filas[$clave]['ausentes'], ...$yaCubiertas];

                continue;
            }
            $sinCubrir = $lista->where('cubierto', false)->values();
            [$fecha, $turno] = explode('|', $clave);
            $publicadas = count($abiertas[$clave] ?? []);
            if ($sinCubrir->isEmpty() && $publicadas === 0) {
                continue; // cubierto y asignado: ya no hay nada que hacer
            }
            // El turno sigue con su dotación mínima (no salió arriba): la ausencia no pide plazas. Solo se muestra si
            // ya tiene un turno extra publicado sin asignar, para poder cambiarle el plazo.
            if ($publicadas === 0) {
                continue;
            }
            $disponibles = count($this->ausencias->agentesEnTurno($fecha, $turno));
            $minimo = $this->reglas->dotacionMinima($fecha, $turno);
            $filas[$clave] = ['fecha' => $fecha, 'turno' => $turno, 'disponibles' => $disponibles, 'minimo' => $minimo,
                'bajo' => $disponibles < $minimo, 'ausentes' => $nombres,
                'motivo' => self::motivoCobertura($sinCubrir->map(fn ($a) => ['policiaId' => (int) $a['agente']->id, 'tipo' => $a['tipo']])->all(), 0, $minimo),
                'pendientes' => 0, 'publicadas' => $publicadas, 'elementos' => []];
        }

        $filas = array_values($filas);
        usort($filas, fn ($a, $b) => [$a['fecha'], $a['turno'] === 'dia' ? 0 : 1] <=> [$b['fecha'], $b['turno'] === 'dia' ? 0 : 1]);

        // Plazo para apuntarse de lo ya publicado sin asignar (el más temprano, si hubiera varios).
        // Y una plaza de cada convocatoria, para abrir su ficha (ver los apuntados o apuntar a un agente).
        $plazos = $abiertas->map(fn ($vs) => $vs->whereNotNull('inscripcion_hasta')->min('inscripcion_hasta'));
        $plazaDe = $abiertas->map(fn ($vs) => (int) $vs->min('id'));

        return array_map(fn ($f) => $f + ['valor' => "tur|{$f['fecha']}|{$f['turno']}", 'mes' => substr($f['fecha'], 0, 7),
            'limite' => $f['publicadas'] > 0 ? ($plazos[$f['fecha'].'|'.$f['turno']] ?? null) : null,
            'vacanteId' => $f['publicadas'] > 0 ? ($plazaDe[$f['fecha'].'|'.$f['turno']] ?? null) : null], $filas);
    }

    /**
     * Quien gestiona cambia el plazo para apuntarse de turnos ya publicados que siguen sin asignar (por ejemplo, si se
     * equivocó al publicar): marca las filas «Convocado, falta asignar» de «Turnos por cubrir» y les pone un plazo nuevo.
     * Los marcados se agrupan por el día en que termina su plazo actual y cada grupo puede llevar su propio plazo nuevo
     * ($plazosPorDia, clave 'Y-m-d' del plazo actual o 'sin' si no tenía); a los grupos sin plazo propio se les pone $plazo.
     * Con $soloGrupo se aplica solo a los marcados de ese grupo (el botón «Aplicar» de su fila).
     * El nuevo plazo no puede haber pasado ya (para eso está «Cerrar plazo») ni ser posterior al inicio del turno. Se avisa a los
     * apuntados (PeriodosExtraService::poner()). Lo que no se puede cambiar se devuelve con su motivo.
     *
     * @param  list<string>  $elementos  'tur|fecha|turno' o, de otro municipio, 'mun|id'
     * @param  array<string, string|null>  $plazosPorDia
     * @return array{cambiados: int, errores: list<string>}
     */
    public function cambiarPlazoLote(Policia $u, array $elementos, ?string $plazo, array $plazosPorDia = [], ?string $soloGrupo = null): array
    {
        if (! $this->puedeEnlaceDotacion($u)) {
            throw new ErrorNegocio('No tienes permiso para cambiar turnos extra.');
        }
        $elementos = array_values(array_unique(array_filter(array_map('strval', $elementos))));
        if (! $elementos) {
            throw new ErrorNegocio('Marca al menos un turno convocado para cambiarle el plazo.');
        }
        $plazo = trim((string) $plazo);
        $plazosPorDia = array_filter(array_map(fn ($p) => trim((string) $p), $plazosPorDia), fn ($p) => $p !== '');
        if ($plazo === '' && ! $plazosPorDia) {
            throw new ErrorNegocio('Indica el nuevo plazo para apuntarse (fecha y hora).');
        }
        if ($soloGrupo !== null && ($plazosPorDia[$soloGrupo] ?? $plazo) === '') {
            throw new ErrorNegocio('Indica el nuevo plazo de ese grupo (fecha y hora).');
        }
        // Una fecha que no se entiende se rechaza entera, antes de tocar nada: un solo motivo, y ningún turno a medias.
        foreach (array_filter([$plazo, ...array_values($plazosPorDia)], fn ($p) => $p !== '') as $p) {
            try {
                new DateTimeImmutable($p, Fechas::tz());
            } catch (\Exception) {
                throw new ErrorNegocio('El nuevo plazo para apuntarse no es una fecha válida.');
            }
        }
        $cambiados = 0;
        $errores = [];
        $porPlazo = [];
        foreach ($elementos as $el) {
            $txt = $el;
            try {
                $c = $this->convocado($el, $txt);
                $grupo = self::diaDelPlazo($c['limite']);
                if ($soloGrupo !== null && $grupo !== $soloGrupo) {
                    continue;
                }
                if ($c['inicio'] <= new DateTimeImmutable('now', Fechas::tz())) {
                    throw new ErrorNegocio('el turno ya ha empezado');
                }
                $nuevo = $plazosPorDia[$grupo] ?? $plazo;
                if ($nuevo === '') {
                    throw new ErrorNegocio('falta el nuevo plazo de su grupo');
                }
                $limite = self::limite($nuevo, $c['inicio'], false, true);
                PeriodosExtraService::assertFuturo($limite);
                $porPlazo[$limite][$txt] = $c['grupos'];
            } catch (ErrorNegocio $e) {
                $errores[] = $txt.': '.rtrim($e->getMessage(), '.');
            }
        }
        // Todos los que van al mismo plazo, juntos: si es un periodo entero, se mueve entero.
        foreach ($porPlazo as $limite => $turnos) {
            try {
                app(PeriodosExtraService::class)->poner($u, array_merge(...array_values($turnos)), (string) $limite);
                $cambiados += count($turnos);
            } catch (ErrorNegocio $e) {
                $errores[] = implode(', ', array_keys($turnos)).': '.rtrim($e->getMessage(), '.');
            }
        }

        return ['cambiados' => $cambiados, 'errores' => $errores];
    }

    /** Día (Y-m-d, hora local) en que termina un plazo para apuntarse, o 'sin' si no tiene: agrupa los convocados al cambiarles el plazo. */
    public static function diaDelPlazo(?string $limite): string
    {
        return $limite ? (new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('Y-m-d') : 'sin';
    }

    /**
     * Vacaciones, AP, compensación y bajas ya aplicadas en el cuadrante, de hoy en adelante.
     * Cubierto: ya hay un turno extra publicado para ese agente, día y turno. Asignada: además, ya lo tiene alguien.
     *
     * @return list<array{tipo:string,etiqueta:string,fecha:string,turno:string,agente:object,cubierto:bool,asignada:bool,pasado:bool}>
     */
    public function ausenciasPorCubrir(): array
    {
        $hoy = Fechas::hoy();
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $tipos = ['vacaciones' => 'Vacaciones', 'ap' => 'AP', 'compensacion' => 'Compensación', 'baja' => 'Baja', 'permiso' => 'Permiso'];
        $dias = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereIn('d.tipo', array_keys($tipos))
            ->where('d.fecha', '>=', $hoy)
            ->whereIn('d.turno', ['dia', 'noche'])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->get(['d.fecha', 'd.turno', 'd.tipo', 'p.id', 'p.numero_interno', 'p.nombre']);
        $vac = DB::table(self::TABLA)->where('fecha', '>=', $hoy)->get()
            ->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));
        $out = [];
        $vistos = [];
        foreach ($dias as $d) {
            $fecha = substr($d->fecha, 0, 10);
            $turno = (string) CuadranteMensual::normalizar($d->turno);
            $tipo = (string) $d->tipo;
            if (! isset($tipos[$tipo]) || ! in_array($turno, ['dia', 'noche'], true)) {
                continue;
            }
            $clave = "{$tipo}|{$fecha}|{$turno}|{$d->id}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $agente = (object) [
                'id' => (int) $d->id,
                'numero' => (string) ($d->numero_interno ?: $d->id),
                'nombre' => (string) ($d->nombre ?? ''),
            ];
            $plazas = collect($vac[$fecha.'|'.$turno] ?? [])->filter(fn ($v) => self::cubreAusencia($v, $tipo, $agente));
            $out[] = [
                'tipo' => $tipo,
                'etiqueta' => $tipos[$tipo],
                'fecha' => $fecha,
                'turno' => $turno,
                'agente' => $agente,
                'cubierto' => $plazas->isNotEmpty(),
                'asignada' => $plazas->contains(fn ($v) => $v->policia_asignado_id !== null),
                'pasado' => Fechas::inicioTurno($fecha, $turno) <= $ahora,
            ];
        }
        usort($out, fn ($a, $b) => [$a['fecha'], $a['turno'], str_pad($a['agente']->numero, 10, '0', STR_PAD_LEFT)]
            <=> [$b['fecha'], $b['turno'], str_pad($b['agente']->numero, 10, '0', STR_PAD_LEFT)]);

        return $out;
    }

    /** retirarCoberturas() de todos los días de un periodo (bajas, permisos y vacaciones). */
    public function retirarCoberturasDelPeriodo(Policia $u, string $tipo, int $pid, string $inicio, string $fin): void
    {
        $dias = [];
        // Después del último turno extra publicado no hay nada que retirar, aunque el periodo acabe en un año imposible.
        $tope = min(substr($fin, 0, 10), substr((string) DB::table(self::TABLA)->max('fecha'), 0, 10));
        for ($f = substr($inicio, 0, 10); $f <= $tope; $f = date('Y-m-d', strtotime($f.' +1 day'))) {
            $dias[] = [$f, 'dia'];
            $dias[] = [$f, 'noche'];
        }
        $this->retirarCoberturas($u, $tipo, $pid, $dias);
    }

    /**
     * Se ha deshecho una ausencia aprobada: su cobertura ya no hace falta. Las plazas de ese agente
     * sin nadie asignado se quitan; si alguna ya estaba asignada, se deja y se avisa a quien aprueba
     * al agente para que decida.
     *
     * @param  list<array{0:string,1:string}>  $dias  [fecha, turno]
     */
    public function retirarCoberturas(Policia $u, string $tipo, int $pid, array $dias): void
    {
        $p = Policia::find($pid);
        $agente = (object) ['id' => $pid, 'numero' => (string) ($p?->numero_interno ?: $pid)];
        $etiqueta = ['vacaciones' => 'las vacaciones', 'ap' => 'el AP', 'compensacion' => 'la compensación', 'baja' => 'la baja', 'permiso' => 'el permiso'][$tipo] ?? 'la ausencia';
        if (! $dias) {
            return;
        }
        // Una sola consulta para saber qué días tienen plazas; solo esos se revisan uno a uno.
        $fechas = array_column($dias, 0);
        $hay = DB::table(self::TABLA)->whereBetween('fecha', [min($fechas), max($fechas)])->get(['fecha', 'turno'])
            ->map(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno))->flip();
        $dias = array_values(array_filter($dias, fn ($d) => isset($hay[$d[0].'|'.$d[1]])));
        foreach ($dias as [$fecha, $turno]) {
            try {
                [$quitadas, $asignadas, $inscritos] = ComoUsuario::autorizado($u, function () use ($fecha, $turno, $tipo, $agente) {
                    Bloqueo::tomar("vacantes|{$fecha}|{$turno}");
                    $g = $this->grupoDe($fecha, $turno, true);
                    $mias = $g ? $g['vacantes']->filter(fn ($v) => self::esCoberturaDe($v, $tipo) && self::cubreA($v, $agente)) : collect();
                    $libres = $mias->whereNull('policia_asignado_id');
                    $quedan = $g ? $g['vacantes']->count() - $libres->count() : 0;
                    // Si no queda ninguna plaza en ese día y turno, los apuntados se quedan sin convocatoria: se les avisa.
                    $inscritos = $quedan === 0 && $fecha >= Fechas::hoy() ? array_column($this->inscritosActivosDe($libres), 'policiaId') : [];
                    if ($libres->isNotEmpty()) {
                        DB::table(self::TABLA)->whereIn('id', $libres->pluck('id'))->delete();
                    }

                    return [$libres->count(), $mias->whereNotNull('policia_asignado_id')->values(), $inscritos];
                });
            } catch (\Throwable $e) {
                // La ausencia ya está deshecha: un fallo aquí no debe deshacer eso.
                Log::warning('Ausencia deshecha, pero no se pudo quitar su cobertura', ['tipo' => $tipo, 'agente' => $pid, 'fecha' => $fecha, 'error' => $e->getMessage()]);

                continue;
            }
            $label = CuadranteMensual::labelTurno($turno);
            foreach ($inscritos as $i) {
                $this->avisos->campana((int) $i, 'info', "Ya no hace falta cubrir el turno extra {$label} del ".Fechas::corta($fecha).': se ha retirado la convocatoria.', '/turnos-extra', 'turnos-extra');
            }
            foreach ($asignadas as $v) {
                $quien = Policia::find($v->policia_asignado_id);
                $texto = "Se ha deshecho {$etiqueta} del Nº {$agente->numero} del ".Fechas::corta($fecha)." ({$label}), pero su turno extra de cobertura ya está asignado a Nº ".($quien?->numero_interno ?: $v->policia_asignado_id).'. Revisa si sigue haciendo falta.';
                foreach ($this->avisos->aprobadores($pid) as $a) {
                    $this->avisos->campana((int) $a->id, 'warning', $texto, '/turnos-extra/local-'.$v->id, 'turnos-extra');
                }
            }
            if ($quitadas) {
                Log::info('Cobertura retirada al deshacer una ausencia', ['tipo' => $tipo, 'agente' => $pid, 'fecha' => $fecha, 'turno' => $turno, 'plazas' => $quitadas]);
            }
        }
    }

    /** Publica la plaza que cubre una vacación, un AP o un día de compensación ya aprobado. */
    public function publicarCobertura(Policia $u, string $tipo, string $fecha, string $turno, int $pid, ?string $plazo): int
    {
        if (! $this->puedeEnlaceDotacion($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }

        return $this->crearCobertura($u, $tipo, $fecha, $turno, $pid, $plazo)['id'];
    }

    /** Un turno sugerido por cada servicio de vacaciones aprobado en el periodo (no crea nada). */
    public function sugerenciasVacaciones(string $ini, string $fin): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica la fecha de inicio y la de fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior al inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 365) {
            throw new ErrorNegocio('El periodo no puede superar 366 días. Hazlo por tramos.');
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.tipo', 'vacaciones')->whereBetween('d.fecha', [$ini, $fin])->whereIn('d.turno', ['dia', 'noche'])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->get(['d.fecha', 'd.turno', 'p.id', 'p.numero_interno']);
        $vac = DB::table(self::TABLA)->whereBetween('fecha', [$ini, $fin])->get()->filter(fn ($v) => self::esCoberturaVacaciones($v))
            ->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));
        $out = [];
        $sinId = 0;
        foreach ($dias->groupBy(fn ($d) => substr($d->fecha, 0, 10).'|'.$d->turno)->sortKeys() as $k => $filas) {
            [$f, $t] = explode('|', $k);
            $agentes = $filas->unique('id')->map(fn ($d) => (object) ['id' => (int) $d->id, 'numero' => (string) ($d->numero_interno ?: $d->id)])
                ->sortBy(fn ($a) => str_pad($a->numero, 10, '0', STR_PAD_LEFT))->values();
            $usadas = [];
            foreach ($vac[$k] ?? [] as $v) {
                $a = $agentes->first(fn ($a) => self::cubreA($v, $a));
                $a ? $usadas[$a->id] = true : $sinId++;
            }
            foreach ($agentes as $a) {
                $out[] = ['fecha' => $f, 'turno' => $t, 'agente' => $a, 'publicado' => isset($usadas[$a->id])];
            }
        }

        return ['sugerencias' => $out, 'sinIdentificar' => $sinId];
    }

    /** Publica una plaza para cubrir a un agente de vacaciones (se suma a la convocatoria de ese día y turno si ya existe). */
    public function publicarVacacion(Policia $u, string $fecha, string $turno, int $pid, ?string $plazo): int
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }

        return $this->crearCobertura($u, 'vacaciones', $fecha, $turno, $pid, $plazo)['id'];
    }

    /**
     * Crea la plaza de cobertura (y avisa a la plantilla salvo que se publique dentro de un lote).
     * El plazo vale para toda la convocatoria de ese día y turno.
     *
     * @return array{id: int, fecha: string, turno: string, plazas: int, motivo: string, limite: string}
     */
    private function crearCobertura(Policia $u, string $tipo, string $fecha, string $turno, int $pid, ?string $plazo, bool $avisar = true): array
    {
        $tipos = [
            'vacaciones' => ['dia' => 'vacaciones', 'falta' => 'vacaciones aprobadas', 'motivo' => 'Cobertura por vacaciones'],
            'ap' => ['dia' => 'ap', 'falta' => 'un AP aprobado', 'motivo' => 'Cobertura por AP'],
            'compensacion' => ['dia' => 'compensacion', 'falta' => 'compensación aprobada', 'motivo' => 'Cobertura por compensación'],
            'baja' => ['dia' => 'baja', 'falta' => 'una baja aprobada', 'motivo' => 'Cobertura por baja'],
            'permiso' => ['dia' => 'permiso', 'falta' => 'un permiso aprobado', 'motivo' => 'Cobertura por permiso'],
        ];
        $cfg = $tipos[$tipo] ?? throw new ErrorNegocio('El turno sugerido no es válido.');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! in_array($turno, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('El turno sugerido no es válido.');
        }
        if (Fechas::inicioTurno($fecha, $turno) <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('Ese turno ya ha empezado.');
        }
        $limite = self::limite($plazo, Fechas::inicioTurno($fecha, $turno), true, true);
        $p = Policia::find($pid);
        $agente = (object) ['id' => $pid, 'numero' => (string) ($p?->numero_interno ?: $pid)];
        [$id, $plazas, $motivo, $limite] = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $agente, $tipo, $cfg, $limite) {
            Bloqueo::tomar("vacantes|{$fecha}|{$turno}");
            $tiene = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
                ->where('c.policia_id', $agente->id)->where('d.fecha', $fecha)->where('d.tipo', $cfg['dia'])->where('d.turno', $turno)->exists();
            if (! $tiene) {
                throw new ErrorNegocio("El Nº {$agente->numero} no tiene {$cfg['falta']} de ".CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
            }
            $g = $this->grupoDe($fecha, $turno, true);
            if ($g && $g['vacantes']->contains(fn ($v) => self::cubreAusencia($v, $tipo, $agente))) {
                throw new ErrorNegocio("El turno extra del Nº {$agente->numero} el ".Fechas::corta($fecha).' ya está publicado.');
            }
            $motivo = "{$cfg['motivo']} · Nº {$agente->numero} · id {$agente->id}";
            if (mb_strlen($motivo) > 180) {
                $motivo = "{$cfg['motivo']} · id {$agente->id}";
            }
            $periodos = app(PeriodosExtraService::class);
            if (! $g) {
                $periodo = $periodos->para($limite, Fechas::inicioTurno($fecha, $turno), (int) $u->id);

                return [$this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $periodo['limite'], false, false, periodo: $periodo['id']), 1, $motivo, $periodo['limite']];
            }
            $id = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'], false, false, $this->inscritosActivosDe($g['vacantes']), $periodos->deTurno($g));
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['sin_limite_plazas' => false, 'cubierto_manual' => false, 'prioridad_snapshot' => null]);

            return [$id, $g['vacantes']->count() + 1, $motivo, $periodos->poner($u, [$this->grupoDe($fecha, $turno)], $limite)];
        });
        if ($avisar) {
            $this->anunciar($fecha, $turno, $plazas, $motivo, false, $id, (int) $u->id);
        }

        return ['id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'plazas' => $plazas, 'motivo' => $motivo, 'limite' => $limite];
    }

    /**
     * Plazo de una plaza que se publica sola (cobertura de policía tutor): hasta 24 h antes de empezar el turno;
     * si ya queda menos, la mitad del tiempo que falta (para que haya tiempo de apuntarse y de repartir).
     */
    public static function plazoPorDefecto(string $fecha, string $turno): string
    {
        $inicio = Fechas::inicioTurno($fecha, $turno);
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $plazo = $inicio->modify('-24 hours');
        if ($plazo <= $ahora) {
            $plazo = $ahora->modify('+'.max(1, intdiv($inicio->getTimestamp() - $ahora->getTimestamp(), 2)).' seconds');
        }

        return $plazo->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    /** Plaza para cubrir los turnos que tapa un periodo de policía tutor (marca [[PT:id]] para no duplicar). */
    public function publicarCoberturaTutor(Policia $u, Policia $agente, string $fecha, string $turno): ?int
    {
        if (Fechas::inicioTurno($fecha, $turno) <= new DateTimeImmutable('now', Fechas::tz())) {
            return null;
        }
        $marca = "[[PT:{$agente->id}]]";
        $num = $agente->numero_interno ?: $agente->id;
        $r = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $marca, $num) {
            Bloqueo::tomar("vacantes|{$fecha}|{$turno}");
            $g = $this->grupoDe($fecha, $turno, true);
            if ($g && $g['vacantes']->contains(fn ($v) => str_contains((string) $v->motivo, $marca))) {
                return null;
            }
            $motivo = "Cobertura por policía tutor · Nº {$num} {$marca}";
            $limite = self::plazoPorDefecto($fecha, $turno);
            $periodos = app(PeriodosExtraService::class);
            if (! $g) {
                $periodo = $periodos->para($limite, Fechas::inicioTurno($fecha, $turno), (int) $u->id, true);

                return [$this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $periodo['limite'], false, false, periodo: $periodo['id']), 1, $motivo];
            }
            $id = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'], false, false, $this->inscritosActivosDe($g['vacantes']), $periodos->deTurno($g));
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['sin_limite_plazas' => false, 'cubierto_manual' => false, 'prioridad_snapshot' => null]);
            // Ya estaba repartido, o no tenía plazo: se vuelve a abrir con uno nuevo.
            if ($g['limite'] === null || ($g['pendientes']->isEmpty() && ! self::plazoAbierto($g['limite']))) {
                $periodos->poner($u, [$this->grupoDe($fecha, $turno)], $limite, true);
            }

            return [$id, $g['vacantes']->count() + 1, $motivo];
        });
        if (! $r) {
            return null;
        }
        $this->anunciar($fecha, $turno, $r[1], $r[2], false, $r[0], (int) $u->id);

        return $r[0];
    }
}
