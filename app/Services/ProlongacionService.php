<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Reglas;
use App\Support\Responsable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prolongación de jornada. Quien la comunica la deja pendiente; la aprueba un administrador o un
 * responsable del cuadrante (también la suya). Ellos pueden asignarla ya aprobada. Por defecto no cuenta para las horas extra: lo marca quien la aprueba.
 */
class ProlongacionService
{
    public const TABLA = 'app_solicitudes_prolongacion';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public static function duracion(int $min): string
    {
        $h = intdiv(max(0, $min), 60);
        $m = max(0, $min) % 60;

        return $h <= 0 ? "{$m} min" : ($m <= 0 ? "{$h} h" : "{$h} h {$m} min");
    }

    /** Minutos que van de una hora a otra; si acaba antes de empezar, acaba al día siguiente. */
    public static function minutosEntre(mixed $desde, mixed $hasta, ?string $fecha = null): int
    {
        $partes = [];
        foreach ([[$desde, 'inicio'], [$hasta, 'fin']] as [$hora, $cual]) {
            if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', trim((string) $hora), $m)) {
                throw new ErrorNegocio("Indica la hora de {$cual}.");
            }
            $partes[] = (int) $m[1] * 60 + (int) $m[2];
        }
        $total = ($partes[1] - $partes[0] + 24 * 60) % (24 * 60);
        if ($total === 0) {
            throw new ErrorNegocio('La hora de fin tiene que ser distinta de la de inicio.');
        }
        $tope = $fecha !== null ? app(Reglas::class)->jornada($fecha)['maxHoras'] : app(Reglas::class)->maxHorasPosible();
        if ($total > $tope * 60) {
            throw new ErrorNegocio("De {$desde} a {$hasta} son ".self::duracion($total).": no pueden superar {$tope} horas. Revisa la hora de inicio y la de fin.");
        }

        return $total;
    }

    /** «18:00–19:30», o null en lo registrado antes de que se pidieran las horas. */
    public static function horario(object $s): ?string
    {
        return ($s->hora_inicio ?? null) ? "{$s->hora_inicio}–{$s->hora_fin}" : null;
    }

    /** «1 h 30 min (18:00–19:30)», para una prolongación o un turno especial. */
    public static function duracionYHoras(object $s): string
    {
        return self::duracion((int) $s->minutos).(($h = self::horario($s)) ? " ({$h})" : '');
    }

    /**
     * Las horas de la prolongación, que va pegada al turno: empieza cuando acaba (o acaba cuando empieza, si se entró antes).
     *
     * @return array{dia_inicio: string, hora_inicio: string, hora_fin: string, minutos: int}
     */
    private function horas(int $pid, string $f, string $turno, mixed $desde, mixed $hasta): array
    {
        $minutos = self::minutosEntre($desde, $hasta, $f);
        [$ini, $fin] = Jornada::intervalo($f, $this->turnoCuadrante($pid, $f, $turno) ?? $turno);
        $empieza = match (true) {
            trim((string) $desde) === $fin->format('H:i') => $fin,
            trim((string) $hasta) === $ini->format('H:i') => $ini->modify("-{$minutos} minutes"),
            default => throw new ErrorNegocio('La prolongación va seguida del turno, que es de '.$ini->format('H:i').' a '.$fin->format('H:i').': tiene que empezar a las '.$fin->format('H:i')
                .' (o acabar a las '.$ini->format('H:i').', si se entró antes).'),
        };

        return ['dia_inicio' => $empieza->format('Y-m-d'), 'hora_inicio' => trim((string) $desde), 'hora_fin' => trim((string) $hasta), 'minutos' => $minutos];
    }

    private static function turno(?string $t): string
    {
        $n = CuadranteMensual::normalizar(trim((string) $t));
        if (! $n) {
            throw new ErrorNegocio('Debes indicar el turno que se prolonga (día o tarde).');
        }
        if (! in_array($n, ['dia', 'noche', 'extra'], true)) {
            throw new ErrorNegocio('Indica un turno de trabajo válido (día o tarde).');
        }

        return $n;
    }

    private static function motivo(?string $m): string
    {
        $m = trim((string) $m);
        if (mb_strlen($m) < 5) {
            throw new ErrorNegocio('Indica un motivo (mínimo 5 caracteres).');
        }

        return $m;
    }

    /** Turno del cuadrante que se prolonga, con su horario real (o null si no lo tiene). */
    private function turnoCuadrante(int $pid, string $f, string $turno): ?string
    {
        foreach (Jornada::agenda($pid, $f) as $t) {
            if (CuadranteMensual::normalizar($t) === $turno) {
                return $t;
            }
        }

        return null;
    }

    /** El turno más la prolongación no pueden pasar de la jornada máxima (16 h por defecto). */
    private function assertMax16(int $pid, string $f, string $turno, int $min): void
    {
        $t = $this->turnoCuadrante($pid, $f, $turno);
        $base = 12 * 60;
        if ($t) {
            [$ini, $fin] = Jornada::intervalo($f, $t);
            $base = intdiv($fin->getTimestamp() - $ini->getTimestamp(), 60);
        }
        $tope = $this->reglas->jornada($t ? Fechas::inicioTurno($f, $t) : $f)['maxHoras'];
        if ($base + $min > $tope * 60) {
            $max = max(0, $tope * 60 - $base);
            throw new ErrorNegocio("El turno más la prolongación no pueden superar {$tope} horas seguidas (en este turno caben como máximo ".self::duracion($max).').');
        }
    }

    /**
     * Turnos del agente que ya han empezado y que aún puede prolongar (los de los últimos días).
     *
     * @return list<array{fecha: string, turno: string, limite: DateTimeImmutable}>
     */
    public function turnosEnPlazo(int $pid): array
    {
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $horas = $this->reglas->prolongacion()['maxHorasPlazoSolicitud'];
        $out = [];
        for ($d = 2; $d >= 0; $d--) {
            $f = $ahora->modify("-{$d} days")->format('Y-m-d');
            foreach (Jornada::agenda($pid, $f) as $t) {
                [$ini, $fin] = Jornada::intervalo($f, $t);
                $limite = $fin->modify("+{$horas} hours");
                if ($ahora >= $ini && $ahora <= $limite) {
                    // Con horario a medida («noche@14:00-18:00») se sigue pidiendo por el turno («noche»).
                    $out[] = ['fecha' => $f, 'turno' => CuadranteMensual::horario($t) ? strstr($t, '@', true) : $t, 'limite' => $limite];
                }
            }
        }

        return $out;
    }

    /** Plazo: hasta N horas después del final del turno prolongado. */
    private function assertPlazo(int $pid, string $f, string $turno, int $min): void
    {
        $t = $this->turnoCuadrante($pid, $f, $turno)
            ?? throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' en el cuadrante el '.Fechas::corta($f).'.');
        [$ini, $fin] = Jornada::intervalo($f, $t);
        if (new DateTimeImmutable('now', Fechas::tz()) < $ini) {
            throw new ErrorNegocio('Ese turno todavía no ha empezado: la prolongación se comunica cuando se ha producido.');
        }
        $horas = $this->reglas->prolongacion()['maxHorasPlazoSolicitud'];
        $limite = $fin->modify("+{$min} minutes")->modify("+{$horas} hours");
        if (new DateTimeImmutable('now', Fechas::tz()) > $limite) {
            throw new ErrorNegocio("Fuera de plazo: solo puedes solicitar la prolongación en las {$horas} horas posteriores a la finalización del turno prolongado (límite: ".$limite->format('d/m/Y, H:i').').');
        }
    }

    private function assertSinDuplicado(int $pid, string $f, string $turno, ?int $excluir = null): void
    {
        $hay = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('fecha', $f)->whereIn('estado', Ausencias::ACTIVOS)
            ->when($excluir, fn ($q) => $q->where('id', '!=', $excluir))->get(['turno'])
            ->contains(fn ($x) => CuadranteMensual::normalizar($x->turno) === $turno);
        if ($hay) {
            throw new ErrorNegocio('Duplicado no permitido: ya existe una prolongación activa o pendiente para ese agente en '.Fechas::corta($f).' ('.CuadranteMensual::labelTurno($turno).').');
        }
    }

    /** El administrador y los responsables del cuadrante. */
    public function puedeAsignar(Policia $u): bool
    {
        return $u->gestionaCuadrante();
    }

    public function puedeVer(Policia $u, object $s): bool
    {
        return true; // como en la app original: todo el plantel puede consultarlas
    }

    /** El administrador y los responsables del cuadrante, también la suya. */
    public function puedeAprobar(object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_aprobacion' && $u->gestionaCuadrante();
    }

    public function puedeCancelar(object $s, Policia $u): bool
    {
        if (! in_array($s->estado, Ausencias::ACTIVOS, true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return $u->gestionaCuadrante();
        }

        return (int) $s->solicitante_id === (int) $u->id
            || (int) $s->creado_por_id === (int) $u->id
            || $u->gestionaCuadrante();
    }

    /** Pendiente: el agente, quien la registró y quien la puede aprobar. Aprobada: quien la puede aprobar. */
    public function puedeEditar(object $s, Policia $u): bool
    {
        if ($s->estado === 'pendiente_aprobacion') {
            return (int) $s->solicitante_id === (int) $u->id || (int) $s->creado_por_id === (int) $u->id
                || $u->gestionaCuadrante();
        }

        return $s->estado === 'aprobada' && $u->gestionaCuadrante();
    }

    public function crear(Policia $u, string $f, string $turno, mixed $desde, mixed $hasta, string $motivo): object
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $turno = self::turno($turno);
        $horas = $this->horas((int) $u->id, $f, $turno, $desde, $hasta);
        $minutos = $horas['minutos'];
        $motivo = self::motivo($motivo);
        $this->assertMax16((int) $u->id, $f, $turno, $minutos);
        $this->assertPlazo((int) $u->id, $f, $turno, $minutos);
        $this->assertSinDuplicado((int) $u->id, $f, $turno);
        AgendaAgentes::assertCabe($u, true, $horas['dia_inicio'], $horas['hora_inicio'], $horas['hora_fin'], null, true);

        $id = ComoUsuario::run($u, fn () => $this->insertar([
            'solicitante_id' => $u->id, 'creado_por_id' => $u->id, 'fecha' => $f, 'turno' => $turno, ...$horas,
            'motivo' => $motivo, 'cuenta_para_prioridad' => false, 'origen' => 'solicitud', 'estado' => 'pendiente_aprobacion',
        ]));

        $s = $this->find($id);
        $duracion = self::duracionYHoras($s);
        $num = $u->numero_interno ?: $u->id;
        if (! Responsable::tiene($u)) {
            try {
                return $this->aprobar($u, $id);
            } catch (ErrorNegocio) {
            }
        }
        $aprobadores = $this->avisos->aprobadores((int) $u->id);
        $texto = $this->avisos->texto('prolongacion.pendiente', ['agente' => $num, 'fecha' => Fechas::conDia($f), 'turno' => CuadranteMensual::labelTurno($turno),
            'duracion' => $duracion, 'motivo' => $motivo]);
        foreach (DestinatariosAvisos::filtrar('prolongacion', 'app', $aprobadores) as $p) {
            $this->avisos->campana((int) $p->id, 'info', "Nueva prolongación de jornada de Nº {$num}: {$duracion}".' el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
        }
        foreach (DestinatariosAvisos::filtrar('prolongacion', 'telegram', $aprobadores) as $p) {
            $this->avisos->telegram($p, $texto, 'prolongacion', ['inline_keyboard' => [
                [['text' => '✅ Aprobar', 'callback_data' => "py|1|{$id}|{$p->id}"]],
                [['text' => '❌ Rechazar', 'callback_data' => "pn|{$id}|{$p->id}"]],
            ]]);
        }
        $responsable = $this->avisos->responsable($u, "Nueva prolongación de jornada de Nº {$num}: {$duracion}".' el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
        $ids = array_map(fn ($p) => (int) $p->id, $aprobadores);
        if ($u->grupo !== null) {
            $comp = Policia::query()->where('grupo', $u->grupo)->where('id', '!=', $u->id)
                ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
                ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
                ->reject(fn ($p) => in_array((int) $p->id, $ids, true) || $p->esCuentaAdmin());
            foreach ($comp as $p) {
                // Su responsable, si es de su grupo, ya tiene el suyo en la campana.
                if ((int) $p->id !== (int) $responsable?->id) {
                    $this->avisos->campana((int) $p->id, 'info', "Tu compañero de grupo Nº {$num} ha solicitado una prolongación de jornada (".self::duracion($minutos).') el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
                }
                if ($this->reglas->telegram()['notifyGrupoProlongacion']) {
                    $this->avisos->telegram($p, $this->avisos->texto('prolongacion.grupo', ['agente' => $num, 'fecha' => Fechas::conDia($f), 'duracion' => self::duracion($minutos)]), 'prolongacion');
                }
            }
        }

        return $s;
    }

    /**
     * El administrador o un responsable del cuadrante la asigna directamente (queda aprobada).
     * $cuentaHorasExtra: si suma para la prioridad de horas extra (por defecto, no).
     */
    public function asignar(Policia $u, int $pid, string $f, string $turno, mixed $desde, mixed $hasta, string $motivo, bool $cuentaHorasExtra = false): object
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar prolongaciones de jornada.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || ! $p->activo) {
            throw new ErrorNegocio('Agente no encontrado o inactivo.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $turno = self::turno($turno);
        $horas = $this->horas($pid, $f, $turno, $desde, $hasta);
        $motivo = self::motivo($motivo);
        $this->assertMax16($pid, $f, $turno, $horas['minutos']);
        $this->assertSinDuplicado($pid, $f, $turno);
        AgendaAgentes::assertCabe($p, false, $horas['dia_inicio'], $horas['hora_inicio'], $horas['hora_fin'], null, true);

        // Permiso comprobado arriba.
        $id = ComoUsuario::autorizado($u, fn () => $this->insertar([
            'solicitante_id' => $pid, 'creado_por_id' => $u->id, 'fecha' => $f, 'turno' => $turno, ...$horas,
            'motivo' => $motivo, 'cuenta_para_prioridad' => $cuentaHorasExtra, 'origen' => 'asignacion', 'estado' => 'aprobada',
            'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
        ]));
        $duracion = self::duracionYHoras((object) $horas);
        $this->avisos->campana($pid, 'info', 'Se te ha asignado una prolongación de jornada de '.$duracion.' el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
        $this->avisos->telegram($p, $this->avisos->texto('prolongacion.asignada', ['fecha' => Fechas::conDia($f), 'turno' => CuadranteMensual::labelTurno($turno),
            'duracion' => $duracion, 'motivo' => $motivo]), 'prolongacion');

        return $this->find($id);
    }

    private function insertar(array $fila): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesProlongacion');
        DB::table(self::TABLA)->insert($fila + ['id' => $id, 'creado_en' => now(), 'actualizado_en' => now()]);

        return $id;
    }

    /** $cuentaHorasExtra: quien aprueba decide si suma para la prioridad de horas extra (por defecto, no). */
    public function aprobar(Policia $u, int $id, bool $cuentaHorasExtra = false): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para aprobar esta solicitud.');
        }
        $this->assertSinDuplicado((int) $s->solicitante_id, substr($s->fecha, 0, 10), CuadranteMensual::normalizar($s->turno), $id);
        $this->actualizar($u, $id, 'pendiente_aprobacion', [
            'estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(), 'cuenta_para_prioridad' => $cuentaHorasExtra,
        ]);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'success', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ('.self::duracion((int) $s->minutos).') ha sido aprobada.', "/prolongacion/{$id}", 'prolongacion');
        if ((int) $u->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('prolongacion.aprobada', ['fecha' => Fechas::conDia($s->fecha), 'duracion' => self::duracion((int) $s->minutos)]), 'prolongacion');
        }

        return $s;
    }

    public function rechazar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->actualizar($u, $id, 'pendiente_aprobacion', ['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)]);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ha sido rechazada. Motivo: '.trim($motivo), "/prolongacion/{$id}", 'prolongacion');
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('prolongacion.rechazada', ['fecha' => Fechas::conDia($s->fecha), 'motivo_rechazo' => trim($motivo)]), 'prolongacion');

        return $s;
    }

    public function cancelar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
        }
        if (trim($motivo) === '' && Ausencias::pideMotivoCancelacion($s, $u)) {
            throw new ErrorNegocio('Indica el motivo de la cancelación.');
        }
        $this->actualizar($u, $id, $s->estado, ['estado' => 'cancelada', 'motivo_cancelacion' => trim($motivo) ?: null, 'cancelada_en' => now(), 'cancelada_por_id' => $u->id]);
        $s = $this->find($id);
        $num = Policia::whereKey($s->solicitante_id)->value('numero_interno') ?: $s->solicitante_id;
        if ((int) $u->id === (int) $s->solicitante_id) {
            foreach (DestinatariosAvisos::filtrar('prolongacion', 'app', $this->avisos->aprobadores((int) $s->solicitante_id)) as $p) {
                $this->avisos->campana((int) $p->id, 'warning', "Prolongación cancelada por el agente Nº {$num} (".Fechas::corta($s->fecha).').', "/prolongacion/{$id}", 'prolongacion');
            }
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ha sido cancelada.', "/prolongacion/{$id}", 'prolongacion');
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('prolongacion.cancelada', ['fecha' => Fechas::conDia($s->fecha), 'motivo_cancelacion' => trim($motivo)]), 'prolongacion');
        }

        return $s;
    }

    /** $cuentaHorasExtra null: lo deja como estaba. */
    public function editar(Policia $u, int $id, string $f, string $turno, mixed $desde, mixed $hasta, string $motivo, ?bool $cuentaHorasExtra = null): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para editar esta prolongación.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $turno = self::turno($turno);
        $horas = $this->horas((int) $s->solicitante_id, $f, $turno, $desde, $hasta);
        $minutos = $horas['minutos'];
        $motivo = self::motivo($motivo);
        $this->assertMax16((int) $s->solicitante_id, $f, $turno, $minutos);
        $this->assertSinDuplicado((int) $s->solicitante_id, $f, $turno, $id);
        $propia = (int) $s->solicitante_id === (int) $u->id;
        AgendaAgentes::assertCabe($propia ? $u : Policia::findOrFail($s->solicitante_id), $propia, $horas['dia_inicio'], $horas['hora_inicio'], $horas['hora_fin'], ['prolongacion', $id], true);
        if ($s->estado === 'pendiente_aprobacion' && $propia) {
            // El agente corrige la suya: mismo plazo que al comunicarla.
            $this->assertPlazo((int) $u->id, $f, $turno, $minutos);
        }
        $cambios = ['fecha' => $f, 'turno' => $turno, ...$horas, 'motivo' => $motivo];
        if ($s->estado === 'aprobada') {
            $cambios['cuenta_para_prioridad'] = $cuentaHorasExtra ?? (bool) $s->cuenta_para_prioridad;
        }
        $this->actualizar($u, $id, $s->estado, $cambios);
        $s = $this->find($id);
        if (! $propia) {
            $this->avisos->campana((int) $s->solicitante_id, 'info', 'Han actualizado tu prolongación del '.Fechas::corta($f).' ('.self::duracion($minutos).').', "/prolongacion/{$id}", 'prolongacion');
        }

        return $s;
    }

    /** Actualiza solo si sigue en el estado esperado (evita pisar un cambio simultáneo). */
    private function actualizar(Policia $u, int $id, string $estadoEsperado, array $cambios): void
    {
        $n = ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', $estadoEsperado)
            ->update($cambios + ['actualizado_en' => now()]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
    }
}
