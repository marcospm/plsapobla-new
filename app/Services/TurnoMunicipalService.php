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
 * horas para la prioridad y se valida la jornada (Art. 1-2) contra el cuadrante local.
 */
class TurnoMunicipalService
{
    public const T = 'turnos_municipales';

    public const I = 'turnos_municipales_inscripciones';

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

    /**
     * Cuadrante y ausencias de unos agentes en los días de estos turnos, para comprobarlos todos con una sola lectura.
     *
     * @param  list<int>  $pids
     * @param  Collection<int, object>  $turnos
     */
    public static function agendaPara(array $pids, Collection $turnos): ?AgendaAgentes
    {
        $fechas = $turnos->flatMap(fn ($t) => [substr($t->fecha_inicio, 0, 10), substr($t->fecha_fin, 0, 10)])->unique()->values()->all();

        return $fechas ? new AgendaAgentes($pids, $fechas) : null;
    }

    /**
     * Por qué el agente no puede apuntarse por su jornada (16 h seguidas, descanso, solapes) o una ausencia, o null si puede.
     *
     * @param  AgendaAgentes|null  $datos  agendaPara(), al comprobar varios turnos seguidos
     */
    public function motivoNoPuedeApuntarse(object $t, Policia $p, ?AgendaAgentes $datos = null): ?string
    {
        if (self::esCuentaAdmin($p)) {
            return 'No puedes apuntarte a este turno extra: la cuenta «admin» es solo de gestión.';
        }
        try {
            $this->assertJornada($t, $p, $datos);
        } catch (ErrorNegocio $e) {
            return 'No puedes apuntarte a este turno extra: '.rtrim(preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.').'.';
        }

        return null;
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
        $datos ??= new AgendaAgentes([(int) $p->id], [$f, $fin]);
        $pid = (int) $p->id;
        for ($i = 0; $f <= $fin && $i < 31; $i++) {
            $ausencia = $datos->ausencia($pid, $f);
            $motivo = $ausencia ? "{$ausencia} el ".Fechas::corta($f) : ($datos->choque($pid, $f, $b, isset($t->id) ? ['municipal', (int) $t->id] : null)['motivo'] ?? null);
            if ($motivo) {
                throw new ErrorNegocio('Nº '.($p->numero_interno ?: $pid).": {$motivo}");
            }
            Jornada::assertAlAnadir($p, $f, $b, 'el turno extra de otro municipio', $datos);
            $f = (new DateTimeImmutable($f))->modify('+1 day')->format('Y-m-d');
        }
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
        $inicio = new DateTimeImmutable("{$ini} {$hi}", Fechas::tz());
        if ($inicio <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('No se puede convocar un turno extra que ya ha empezado.');
        }
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, $inicio);
        $urgente = (bool) ($d['urgente'] ?? false);
        $id = ComoUsuario::run($u, fn () => DB::table(self::T)->insertGetId([
            'municipio' => $municipio, 'plazas' => $plazas, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf,
            'detalle' => $detalle, 'activo' => true, 'inscripcion_hasta' => $limite, 'urgente' => $urgente, 'creado_por_id' => $u->id, 'creado_en' => now(),
        ]));
        $this->anunciar($this->find($id), $plazas, (int) $u->id);

        return $id;
    }

    private function anunciar(object $t, ?int $plazasLibres, ?int $excluir, bool $reabierto = false): void
    {
        $urg = (bool) $t->urgente;
        $plz = $plazasLibres === null ? 'sin límite de plazas' : "{$plazasLibres} plaza".($plazasLibres > 1 ? 's' : '');
        $f = substr($t->fecha_inicio, 0, 10);
        $base = ($urg ? '🚨 URGENTE · ' : '').($reabierto ? 'Plaza libre de nuevo en turno extra en otro municipio' : 'Nuevo turno extra en otro municipio')
            ." ({$t->municipio}): ".Fechas::corta($f).($t->fecha_fin !== $t->fecha_inicio ? '–'.Fechas::corta($t->fecha_fin) : '')." ({$plz}).";
        $plantel = Policia::query()->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->sinCuentaAdmin()->get()->reject(fn ($p) => (int) $p->id === $excluir);
        foreach ($plantel as $p) {
            $this->avisos->campana((int) $p->id, $urg ? 'warning' : 'info', "{$base} Tu turno ese día: ".TurnoExtraService::resumenDia((int) $p->id, $f).'. '.($urg ? 'Se necesita cobertura lo antes posible. Apúntate si puedes.' : 'Apúntate si puedes cubrirlo.'), "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        }
    }

    public function actualizar(Policia $u, int $id, array $d): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden editar este turno extra.');
        }
        [$municipio, $plazas, $ini, $fin, $hi, $hf, $detalle] = self::validarDatos($d);
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, new DateTimeImmutable("{$ini} {$hi}", Fechas::tz()), false);
        [$antes, $asignados] = ComoUsuario::run($u, function () use ($id, $municipio, $plazas, $ini, $fin, $hi, $hf, $detalle, $limite, $d) {
            Bloqueo::tomar(TurnoExtraService::COLA);
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno extra en otro municipio no encontrado.');
            $asig = $this->inscripciones($id)->where('estado', 'asignado');
            if ($plazas !== null && $plazas < $asig->count()) {
                throw new ErrorNegocio("Hay {$asig->count()} policía(s) asignado(s). Las plazas no pueden ser menos.");
            }
            $nuevo = (object) ['id' => $id, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf];
            $cambio = $ini !== substr($t->fecha_inicio, 0, 10) || $fin !== substr($t->fecha_fin, 0, 10) || $hi !== $t->hora_inicio || $hf !== $t->hora_fin;
            if ($cambio) {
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
                'detalle' => $detalle, 'inscripcion_hasta' => $limite, 'urgente' => (bool) ($d['urgente'] ?? false),
            ] + ($plazas !== null ? ['cubierto_en' => null] : []));

            return [$cambio ? $t : null, $asig];
        });
        $this->avisos->campanaPlantel('info', "Turno extra actualizado ({$municipio}): ".Fechas::corta($ini).($fin !== $ini ? '–'.Fechas::corta($fin) : '')." · {$hi}–{$hf}.", "/turnos-extra/mun-{$id}", 'turnos-extra', (int) $u->id);
        if ($antes) {
            foreach ($asignados as $i) {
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
            $this->inscribirse($agente, $id, $autor);
        } catch (ErrorNegocio $e) {
            throw new ErrorNegocio(TurnoExtraService::enTercera($agente, $e->getMessage()));
        }
        $t = $this->find($id);
        $quien = $autor->numero_interno ?: $autor->username;
        $this->avisos->campana((int) $agente->id, 'info', "Nº {$quien} te ha apuntado al turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio).'. Se asignará por prioridad entre los apuntados. Si no puedes, desapúntate.',
            "/turnos-extra/mun-{$id}", 'turnos-extra');
        try {
            DB::table('app_auditoria')->insert(['accion' => 'extra_apuntar_otro', 'actor_id' => $autor->id, 'actor_label' => $autor->nombre ?: $autor->username,
                'objetivo_id' => $agente->id, 'objetivo_label' => (string) ($agente->numero_interno ?: $agente->username),
                'resumen' => "Apuntado al turno extra en {$t->municipio} del ".Fechas::corta($t->fecha_inicio), 'detalle' => "Nº {$quien} apunta a Nº ".($agente->numero_interno ?: $agente->username).'.', 'canal' => 'app']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @param  Policia|null  $autor  quien lo apunta en su nombre (null si se apunta él) */
    public function inscribirse(Policia $u, int $id, ?Policia $autor = null): void
    {
        ComoUsuario::run($autor ?? $u, function () use ($u, $id) {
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
        ComoUsuario::run($u, fn () => DB::table(self::I)->where('id', $ins->id)->where('estado', 'inscrito')->update(['estado' => 'cancelado']));
    }

    /** Asignación normal: solo inscritos y por orden de prioridad. */
    public function asignar(Policia $u, int $inscripcionId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        [$t, $p] = ComoUsuario::autorizado($u, function () use ($u, $inscripcionId) {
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
            $this->assertJornada($t, $p);
            $stats = Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
            $mejor = $this->candidatos($t, $insc, $stats)->first(fn ($c) => $c->ok);
            if ($mejor && (int) $mejor->policia->id !== (int) $p->id) {
                throw new ErrorNegocio('Por prioridad debe asignarse primero a Nº '.($mejor->policia->numero_interno ?: $mejor->policia->id).' (menos horas; si empatan, más antigüedad; después, número de agente más bajo; después, quien no está en prácticas).');
            }
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'inscrito')->update(['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now()])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $insc = $this->inscripciones((int) $t->id);
            if ($t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas) {
                DB::table(self::T)->where('id', $t->id)->update(['prioridad_snapshot' => json_encode($this->snapshot($t, $stats))]);
            }

            return [$t, $p];
        });
        $this->avisarAsignado($t, $p, false);
    }

    /**
     * Candidatos (inscritos) con elegibilidad y orden de prioridad.
     *
     * @param  bool  $comprobar  false: solo se enseña quién está apuntado (ya se comprobó al apuntarse); true si se va a asignar
     * @param  Collection<int, Policia>|null  $agentes  los apuntados por id, si ya se han leído
     * @param  AgendaAgentes|null  $datos  agendaPara() de esos agentes, al mirar varios turnos seguidos
     */
    public function candidatos(object $t, Collection $insc, ?array $stats = null, bool $comprobar = true, ?Collection $agentes = null, ?AgendaAgentes $datos = null): Collection
    {
        $stats ??= Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
        $inscritos = $insc->where('estado', 'inscrito');
        $agentes ??= $inscritos->isEmpty() ? collect() : Policia::query()->whereIn('id', $inscritos->pluck('policia_id'))->get()->keyBy('id');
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

    /**
     * La misma señal que RepartoExtraService::cobertura(), sin mirar los demás turnos: aquí no se eligen preferencias.
     *
     * @param  Collection<int, Policia>|null  $agentes  ver candidatos()
     * @param  AgendaAgentes|null  $datos  ver candidatos()
     * @return array{nivel: string, faltan: int, noPueden: int}
     */
    public function cobertura(object $t, Collection $insc, ?Collection $agentes = null, ?AgendaAgentes $datos = null): array
    {
        $apuntados = $insc->where('estado', 'inscrito')->count();
        $pueden = $apuntados ? $this->candidatos($t, $insc, [], true, $agentes, $datos)->where('ok', true)->count() : 0;
        $asignados = $insc->where('estado', 'asignado')->count();
        $necesita = $t->plazas === null ? ($asignados ? 0 : 1) : max(0, (int) $t->plazas - $asignados);
        $faltan = max(0, $necesita - $pueden);

        return ['nivel' => $faltan ? 'falta' : 'ok', 'faltan' => $faltan, 'noPueden' => $apuntados - $pueden];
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
                if (! $forzar) {
                    throw new ErrorNegocio($e->getMessage().' Marca «Asignar igualmente» para hacerlo por urgencia.');
                }
                Log::notice('Turno municipal asignado por urgencia saltando la jornada', ['turno' => $id, 'agente' => $pid, 'por' => $u->id]);
            }
            $datos = ['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now()];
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

    /** Cierra ya el periodo para apuntarse (como si el plazo terminara ahora). Lo puede quien puede editar el turno. */
    public function cerrarPlazo(Policia $u, int $id): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante pueden cerrar el periodo de inscripción.');
        }
        ComoUsuario::autorizado($u, function () use ($id) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->inscripcion_hasta || ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                throw new ErrorNegocio('El periodo de inscripción ya está cerrado.');
            }
            DB::table(self::T)->where('id', $id)->update(['inscripcion_hasta' => TurnoExtraService::ahoraCerrado()]);
        });
    }

    /** Quita una asignación (mando, o el propio agente antes de empezar). */
    public function desasignar(Policia $u, int $inscripcionId): void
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
        $t = $this->find((int) $ins->turno_municipal_id) ?? throw new ErrorNegocio('Turno no encontrado.');
        $t = ComoUsuario::autorizado($u, function () use ($inscripcionId, $propio, $t) {
            $t = $this->find((int) $t->id, true);
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'asignado')->update(['estado' => $propio ? 'cancelado' : 'inscrito', 'asignado_por_id' => null, 'asignado_en' => null])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $patch = ['prioridad_snapshot' => null, 'cubierto_en' => null];
            if ($propio && ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                $patch['inscripcion_hasta'] = null;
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
                DB::table(self::I)->where('id', $a->id)->update(['estado' => 'cancelado', 'asignado_por_id' => null, 'asignado_en' => null]);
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

    /** Un responsable decide volver a avisar a toda la plantilla de las plazas libres. */
    public function reanunciar(Policia $u, int $id): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable de turnos extra pueden volver a avisar a la plantilla.');
        }
        $t = $this->find($id) ?? throw new ErrorNegocio('Turno no encontrado.');
        if (! $this->sePuedeReanunciar($t)) {
            throw new ErrorNegocio('No hay plazas libres o el turno ya ha empezado: no se ha avisado a nadie.');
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
