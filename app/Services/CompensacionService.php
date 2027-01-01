<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorCupo;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Días de compensación. Mismas reglas que js/services/compensacionService.js. */
class CompensacionService extends AusenciaService
{
    public const TABLA = 'app_solicitudes_compensacion';

    public const KIND = 'compensacion';

    public const COLECCION = 'solicitudesCompensacion';

    /**
     * Días concedidos (DiasCompensacionService), gastados y los que quedan. No caducan: cuentan los de todos los años.
     * Pendientes y aprobadas consumen.
     *
     * Las horas sueltas (minutos) aún no llegan a un día: solo se piden días enteros.
     *
     * @return array{total: int, usados: int, restantes: int, minutos: int}
     */
    public function saldo(Policia $p, ?int $usados = null): array
    {
        $total = max(0, (int) $p->dias_compensacion);
        $usados ??= DB::table(self::TABLA)
            ->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->count();

        return ['total' => $total, 'usados' => $usados, 'restantes' => max(0, $total - $usados), 'minutos' => max(0, (int) $p->minutos_compensacion)];
    }

    /** @return array<int, int> días de compensación pedidos o disfrutados de cada agente */
    public static function usadosDeTodos(): array
    {
        return DB::table(self::TABLA)->whereIn('estado', Ausencias::ACTIVOS)->selectRaw('solicitante_id, count(*) as n')->groupBy('solicitante_id')->pluck('n', 'solicitante_id')->map(fn ($n) => (int) $n)->all();
    }

    private function assertSaldo(Policia $p, string $fecha, ?int $excluirId = null): void
    {
        $saldo = $this->saldo($p);
        $propia = $excluirId && DB::table(self::TABLA)->where('id', $excluirId)->where('solicitante_id', $p->id)->whereIn('estado', Ausencias::ACTIVOS)->exists() ? 1 : 0;
        if ($saldo['total'] - $saldo['usados'] + $propia < 1) {
            throw new ErrorCupo("No te quedan días de compensación ({$saldo['usados']} de {$saldo['total']} ya pedidos o disfrutados).", 'compensación', (int) substr($fecha, 0, 4));
        }
    }

    private function assertNochePermitida(string $fecha, string $turno): void
    {
        if (CuadranteMensual::normalizar($turno) !== 'noche') {
            return;
        }
        if (in_array(Fechas::diaSemana($fecha), [5, 6], true) || $this->reglas->esFestivoOAltaAsistencia($fecha)) {
            throw new ErrorNegocio('El turno de tarde (18:00–06:00) no se puede compensar en viernes, sábado, festivo o evento de alta asistencia.');
        }
    }

    /** ¿Tiene ese agente alguna ausencia pendiente ese día? */
    private function ausenciaPendiente(int $pid, string $f): bool
    {
        $pend = fn (string $t) => DB::table($t)->where('solicitante_id', $pid)->where('estado', 'pendiente_aprobacion');

        return $pend('app_solicitudes_ap')->where('fecha', $f)->exists()
            || $pend(self::TABLA)->where('fecha', $f)->exists()
            || $pend('app_solicitudes_baja')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists()
            || $pend('app_solicitudes_vacaciones')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists()
            || $pend('app_solicitudes_permiso')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists();
    }

    private function assertMinimoTrasConcesion(string $fecha, string $turno, int $pid): void
    {
        $min = $this->reglas->compensacion()['minAgentesEnTurno'];
        if ($min <= 0) {
            return;
        }
        $n = count(array_filter(
            $this->ausencias->agentesEnTurno($fecha, $turno, [$pid]),
            fn ($id) => ! $this->ausenciaPendiente($id, $fecha),
        ));
        if ($n < $min) {
            throw new ErrorNegocio("Tras conceder el día quedarían {$n} agentes en el turno. El mínimo es {$min}.");
        }
    }

    public function crear(Policia $user, string $fecha, string $turno, string $motivo): object
    {
        $id = $this->insertar($user, $this->validarNueva($user, $fecha, $turno, $motivo));
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $this->avisarPendiente(
            $user,
            $id,
            "Nº {$num} pide un día de compensación el ".Fechas::corta($s->fecha).' ('.CuadranteMensual::labelTurno($s->turno).').',
            'compensacion',
            'solicita un día de compensación el '.Fechas::corta($s->fecha).' ('.CuadranteMensual::labelTurno($s->turno).').',
        );

        return $this->find($id);
    }

    /**
     * El administrador o un responsable del cuadrante pide un día de compensación en nombre de otro agente: mismas
     * reglas que si lo pidiera él, y queda aprobado y aplicado al guardarlo. El suyo propio va como cualquier solicitud.
     */
    public function crearEnNombreDe(Policia $autor, int $agenteId, string $fecha, string $turno, string $motivo): object
    {
        $agente = $this->agenteEnNombreDe($autor, $agenteId);
        if ((int) $agente->id === (int) $autor->id) {
            return $this->crear($autor, $fecha, $turno, $motivo);
        }

        return $this->registrarEnNombreDe($autor, $agente, fn () => $this->validarNueva($agente, $fecha, $turno, $motivo));
    }

    /** Cambia día, turno o motivo de una compensación pendiente (el agente o quien gestiona el cuadrante), con las mismas reglas. */
    public function editar(Policia $user, int $id, string $fecha, string $turno, string $motivo): object
    {
        return $this->editarPendiente($user, $id, fn (Policia $agente) => $this->validarNueva($agente, $fecha, $turno, $motivo));
    }

    /**
     * Reglas para pedir un día de compensación. Devuelve la fila a guardar.
     *
     * @return array{fecha: string, turno: string, motivo: string}
     */
    private function validarNueva(Policia $user, string $fecha, string $turno, string $motivo): array
    {
        $turno = (string) CuadranteMensual::normalizar($turno);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! $turno || $turno === 'libre') {
            throw new ErrorNegocio('Indica un día y turno de trabajo válidos.');
        }
        if ($fecha < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes pedir un día de compensación para una fecha pasada.');
        }
        if (! $this->ausencias->turnoTrabajo((int) $user->id, $fecha, $turno)) {
            throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
        }
        $this->assertSaldo($user, $fecha);
        $this->ausencias->assertFueraSantAntoni('compensacion', $fecha);
        $this->assertNochePermitida($fecha, $turno);
        $this->assertMinimoTrasConcesion($fecha, $turno, (int) $user->id);
        $this->ausencias->assertSinConflictos('compensacion', (int) $user->id, $fecha);

        return ['fecha' => $fecha, 'turno' => $turno, 'motivo' => trim($motivo)];
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha || ! $s->turno) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $fecha = substr($s->fecha, 0, 10);
        $this->assertSaldo($sol, $fecha, $id);
        $this->ausencias->assertFueraSantAntoni('compensacion', $fecha);
        $this->assertNochePermitida($fecha, $s->turno);
        $this->assertMinimoTrasConcesion($fecha, $s->turno, (int) $sol->id);
        if (! $this->ausencias->turnoTrabajo((int) $sol->id, $fecha, $s->turno)) {
            throw new ErrorNegocio('El turno ya no está asignado en el cuadrante.');
        }

        $this->resolver($user, $id, 'aprobar');
        $s = $this->find($id);
        $cuando = Fechas::corta($fecha).' ('.CuadranteMensual::labelTurno($s->turno).')';
        $this->avisos->campana((int) $s->solicitante_id, 'success',
            $this->textoAprobada("Tu día de compensación del {$cuando} ha sido aprobado.", "Se te ha registrado un día de compensación el {$cuando}"), "/compensacion/{$id}", 'compensacion');

        return $s;
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $this->cargarPendiente($id, $user, 'rechazar');
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu día de compensación del '.Fechas::corta($s->fecha).' ha sido rechazado. Motivo: '.trim($motivo), "/compensacion/{$id}", 'compensacion');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $antes = $this->cargarCancelable($id, $user, $motivo);
        $this->resolver($user, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        if (($antes->estado ?? null) === 'aprobada') {
            app(TurnoExtraService::class)->retirarCoberturas($user, 'compensacion', (int) $s->solicitante_id, [[substr($s->fecha, 0, 10), (string) CuadranteMensual::normalizar($s->turno)]]);
        }
        if ((int) $s->solicitante_id === (int) $user->id) {
            $this->avisarCancelada($user, $id, 'compensacion');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                'Tu día de compensación del '.Fechas::corta($s->fecha).' ha sido cancelado: '.$s->motivo_cancelacion, "/compensacion/{$id}", 'compensacion');
        }

        return $s;
    }
}
