<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AgendaAgentes;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Reglas;
use App\Support\Responsable;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra específicos (turnoEspecificoService.js): horas de una especialidad (VioGén, juicios…)
 * que reporta el agente (pendiente) o asigna el responsable (aprobada). Cuentan para la prioridad.
 */
class TurnoEspecificoService
{
    public const TABLA = 'app_solicitudes_turno_especifico';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos, private EspecialidadService $esp) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public function nombreEsp(int $id): string
    {
        $e = $this->esp->find($id);

        return $e ? ($e->nombre ?: $e->codigo) : '—';
    }

    /** Admin, responsables del cuadrante o asignadores configurados: a cualquiera. */
    public function puedeAsignar(Policia $u): bool
    {
        return ! $u->eliminado && ($u->gestionaCuadrante() || in_array((int) $u->id, $this->reglas->turnoEspecifico()['asignadoresIds'], true));
    }

    /** El administrador y los responsables del cuadrante, también el suyo. */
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

    /** Pendiente: el agente, quien lo registró y quien lo puede aprobar. Aprobado: quien lo puede aprobar. */
    public function puedeEditar(object $s, Policia $u): bool
    {
        if ($s->estado === 'pendiente_aprobacion') {
            return (int) $s->solicitante_id === (int) $u->id || (int) $s->creado_por_id === (int) $u->id
                || $u->gestionaCuadrante();
        }

        return $s->estado === 'aprobada' && $u->gestionaCuadrante();
    }

    private function assertEsp(int $pid, int $espId, bool $propia): object
    {
        $e = $espId ? $this->esp->find($espId) : null;
        if (! $espId) {
            throw new ErrorNegocio('Selecciona la especialidad.');
        }
        if (! $e || ! $e->activo) {
            throw new ErrorNegocio('Especialidad no disponible.');
        }
        if (! $this->esp->tiene($pid, $espId)) {
            throw new ErrorNegocio($propia ? 'No tienes asignada esa especialidad.' : 'Ese agente no tiene asignada esa especialidad.');
        }

        return $e;
    }

    private static function fecha(string $f): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha.');
        }

        return $f;
    }

    /**
     * Días de trabajo de los que el agente aún puede reportar horas de especialidad.
     *
     * @return list<array{fecha: string, limite: DateTimeImmutable}>
     */
    public function diasEnPlazo(int $pid): array
    {
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $h = $this->reglas->turnoEspecifico()['maxHorasPlazoSolicitud'];
        $out = [];
        for ($d = 2; $d >= 0; $d--) {
            $f = $ahora->modify("-{$d} days")->format('Y-m-d');
            $limite = self::finDelTurno($pid, $f)?->modify("+{$h} hours");
            if ($limite && $ahora <= $limite) {
                $out[] = ['fecha' => $f, 'limite' => $limite];
            }
        }

        return $out;
    }

    /** Final del último turno de ese día; cuenta también el que empezó el día antes y acaba ese día (la tarde, a las 06:00). */
    private static function finDelTurno(int $pid, string $f): ?DateTimeImmutable
    {
        $ayer = (new DateTimeImmutable($f))->modify('-1 day')->format('Y-m-d');
        $fines = [
            ...array_map(fn ($t) => Jornada::intervalo($f, $t)[1], Jornada::agenda($pid, $f)),
            ...array_filter(array_map(fn ($t) => Jornada::intervalo($ayer, $t)[1], Jornada::agenda($pid, $ayer)), fn ($fin) => $fin->format('Y-m-d') === $f),
        ];

        return $fines ? max($fines) : null;
    }

    /**
     * Plazo de reporte: N horas tras el final del último turno de ese día (+ lo reportado) o tras acabar las horas, si fue después.
     *
     * @param  array{hora_inicio: string, hora_fin: string, minutos: int}  $horas
     */
    private function assertPlazo(int $pid, string $f, array $horas): void
    {
        $fin = self::finDelTurno($pid, $f) ?? throw new ErrorNegocio('No tienes turno de trabajo el '.Fechas::corta($f).' para calcular el plazo de reporte.');
        $h = $this->reglas->turnoEspecifico()['maxHorasPlazoSolicitud'];
        $limite = max($fin->modify("+{$horas['minutos']} minutes"), Jornada::intervalo($f, "extra@{$horas['hora_inicio']}-{$horas['hora_fin']}")[1])->modify("+{$h} hours");
        if (new DateTimeImmutable('now', Fechas::tz()) > $limite) {
            throw new ErrorNegocio("Fuera de plazo: solo puedes reportar turnos específicos en las {$h} horas posteriores a la finalización del turno (límite: ".$limite->format('d/m/Y, H:i').').');
        }
    }

    private function insertar(array $fila): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesTurnoEspecifico');
        DB::table(self::TABLA)->insert($fila + ['id' => $id, 'creado_en' => now(), 'actualizado_en' => now()]);

        return $id;
    }

    /**
     * Sus horas, que no se pueden pisar con otro servicio. Las que se asignan para más adelante respetan además la jornada
     * máxima y el descanso; las ya hechas se registran igual.
     *
     * @return array{hora_inicio: string, hora_fin: string, minutos: int}
     */
    private function horas(Policia $p, bool $propia, string $f, mixed $desde, mixed $hasta, ?int $id = null): array
    {
        $minutos = ProlongacionService::minutosEntre($desde, $hasta, $f);
        $horas = ['hora_inicio' => trim((string) $desde), 'hora_fin' => trim((string) $hasta), 'minutos' => $minutos];
        $yaEmpezado = new DateTimeImmutable("{$f} {$horas['hora_inicio']}", Fechas::tz()) <= new DateTimeImmutable('now', Fechas::tz());
        AgendaAgentes::assertCabe($p, $propia, $f, $horas['hora_inicio'], $horas['hora_fin'], $id ? ['especial', $id] : null, $yaEmpezado);

        return $horas;
    }

    /** El agente reporta sus horas. Queda pendiente: ni un administrador se la aprueba a sí mismo. */
    public function crear(Policia $u, string $f, int $espId, mixed $desde, mixed $hasta, ?string $motivo): object
    {
        $f = self::fecha($f);
        if ($f > Fechas::hoy()) {
            throw new ErrorNegocio('No puedes reportar horas en fechas futuras.');
        }
        $e = $this->assertEsp((int) $u->id, $espId, true);
        $horas = $this->horas($u, true, $f, $desde, $hasta);
        $this->assertPlazo((int) $u->id, $f, $horas);
        $id = ComoUsuario::run($u, fn () => $this->insertar([
            'especialidad_id' => $espId, 'solicitante_id' => $u->id, 'creado_por_id' => $u->id, 'fecha' => $f, ...$horas,
            'motivo' => trim((string) $motivo), 'cuenta_para_prioridad' => true, 'origen' => 'solicitud', 'estado' => 'pendiente_aprobacion',
        ]));
        if (! Responsable::tiene($u)) {
            try {
                return $this->aprobar($u, $id, true, null);
            } catch (ErrorNegocio) {
            }
        }
        $num = $u->numero_interno ?: $u->id;
        $duracion = ProlongacionService::duracionYHoras((object) $horas);
        $txt = $this->avisos->texto('especifico.pendiente', ['agente' => $num, 'especialidad' => $e->nombre, 'fecha' => Fechas::conDia($f),
            'duracion' => $duracion, 'motivo' => trim((string) $motivo)]);
        $aprobadores = $this->avisos->aprobadores((int) $u->id);
        foreach (DestinatariosAvisos::filtrar('turnos-especificos', 'app', $aprobadores) as $p) {
            $this->avisos->campana((int) $p->id, 'info', "Nuevo turno específico ({$e->nombre}) de Nº {$num}: {$duracion}".' el '.Fechas::corta($f).'.', "/turnos-especificos/{$id}", 'turnos-especificos');
        }
        foreach (DestinatariosAvisos::filtrar('turnos-especificos', 'telegram', $aprobadores) as $p) {
            $this->avisos->telegram($p, $txt, 'turnos-especificos', ['inline_keyboard' => [
                [['text' => '✅ Aprobar', 'callback_data' => "ty|1|{$id}|{$p->id}"]],
                [['text' => '❌ Rechazar', 'callback_data' => "tn|{$id}|{$p->id}"]],
            ]]);
        }

        return $this->find($id);
    }

    /** El responsable asigna horas directamente (aprobadas). */
    public function asignar(Policia $u, int $pid, string $f, int $espId, mixed $desde, mixed $hasta, ?string $motivo): object
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos específicos.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || ! $p->activo) {
            throw new ErrorNegocio('Agente no encontrado o inactivo.');
        }
        $f = self::fecha($f);
        $e = $this->assertEsp($pid, $espId, false);
        [$id, $horas] = ComoUsuario::autorizado($u, function () use ($u, $p, $pid, $f, $espId, $desde, $hasta, $motivo) {
            // En la misma cola que los turnos extra: ve lo que se acaba de asignar.
            Bloqueo::tomar(TurnoExtraService::COLA);
            $horas = $this->horas($p, false, $f, $desde, $hasta);

            return [$this->insertar([
                'especialidad_id' => $espId, 'solicitante_id' => $pid, 'creado_por_id' => $u->id, 'fecha' => $f, ...$horas,
                'motivo' => trim((string) $motivo), 'cuenta_para_prioridad' => true, 'origen' => 'asignacion',
                'estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
            ]), $horas];
        });
        $duracion = ProlongacionService::duracionYHoras((object) $horas);
        $this->avisos->campana($pid, 'info', 'Se te han asignado '.$duracion." de {$e->nombre} el ".Fechas::corta($f).'. Cuando estén hechas, rellena y envía su hoja de horas extra.', "/turnos-especificos/{$id}", 'turnos-especificos');
        $this->avisos->telegram($p, $this->avisos->texto('especifico.asignado', ['especialidad' => $e->nombre, 'fecha' => Fechas::conDia($f),
            'duracion' => $duracion]), 'turnos-especificos');

        return $this->find($id);
    }

    public function aprobar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para aprobar esta solicitud.');
        }
        $this->actualizar($u, $id, 'pendiente_aprobacion', ['estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
            'cuenta_para_prioridad' => true]);
        $s = $this->find($id);
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        $this->avisos->campana((int) $s->solicitante_id, 'success', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido aprobado. Rellena y envía su hoja de horas extra.', "/turnos-especificos/{$id}", 'turnos-especificos');
        if ((int) $u->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('especifico.aprobado', ['especialidad' => $esp, 'fecha' => Fechas::conDia($s->fecha),
                'duracion' => ProlongacionService::duracion((int) $s->minutos)]), 'turnos-especificos');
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
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido rechazado. Motivo: '.trim($motivo), "/turnos-especificos/{$id}", 'turnos-especificos');
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('especifico.rechazado', ['especialidad' => $esp, 'fecha' => Fechas::conDia($s->fecha), 'motivo_rechazo' => trim($motivo)]), 'turnos-especificos');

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
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        if ((int) $u->id === (int) $s->solicitante_id) {
            $num = $u->numero_interno ?: $u->id;
            foreach (DestinatariosAvisos::filtrar('turnos-especificos', 'app', $this->avisos->aprobadores((int) $u->id)) as $p) {
                $this->avisos->campana((int) $p->id, 'warning', "Turno específico ({$esp}) cancelado por el agente Nº {$num} (".Fechas::corta($s->fecha).').', "/turnos-especificos/{$id}", 'turnos-especificos');
            }
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido cancelado.', "/turnos-especificos/{$id}", 'turnos-especificos');
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('especifico.cancelado', ['especialidad' => $esp, 'fecha' => Fechas::conDia($s->fecha), 'motivo_cancelacion' => trim($motivo)]), 'turnos-especificos');
        }

        return $s;
    }

    public function editar(Policia $u, int $id, string $f, int $espId, mixed $desde, mixed $hasta, ?string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para editar este turno específico.');
        }
        $f = self::fecha($f);
        $propia = (int) $s->solicitante_id === (int) $u->id;
        $this->assertEsp((int) $s->solicitante_id, $espId, $propia);
        $horas = $this->horas($propia ? $u : Policia::findOrFail($s->solicitante_id), $propia, $f, $desde, $hasta, $id);
        if ($s->estado === 'pendiente_aprobacion' && $propia) {
            // El agente corrige el suyo: mismas reglas que al reportarlo.
            if ($f > Fechas::hoy()) {
                throw new ErrorNegocio('No puedes reportar horas en fechas futuras.');
            }
            $this->assertPlazo((int) $u->id, $f, $horas);
        }
        $this->actualizar($u, $id, $s->estado, ['fecha' => $f, 'especialidad_id' => $espId, ...$horas, 'motivo' => trim((string) $motivo),
            'cuenta_para_prioridad' => true]);
        if (! $propia) {
            $this->avisos->campana((int) $s->solicitante_id, 'info', 'Han actualizado tu turno específico del '.Fechas::corta($f).': '.ProlongacionService::duracionYHoras((object) $horas).'.', "/turnos-especificos/{$id}", 'turnos-especificos');
        }

        return $this->find($id);
    }

    private function actualizar(Policia $u, int $id, string $estado, array $cambios): void
    {
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', $estado)->update($cambios + ['actualizado_en' => now()]))
            || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
    }
}
