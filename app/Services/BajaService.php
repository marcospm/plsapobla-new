<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Bajas. Mismas reglas que js/services/bajaService.js (Art. 10, 23 y 25 al aprobar). */
class BajaService extends AusenciaService
{
    public const TABLA = 'app_solicitudes_baja';

    public const KIND = 'baja';

    public const COLECCION = 'solicitudesBaja';

    protected function exigeAprobacionAjena(): bool
    {
        return true;
    }

    private function diasTrabajoEnRango(int $pid, string $ini, string $fin): int
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$ini, $fin])
            ->where('d.tipo', 'trabajo')->whereNotNull('d.turno')->count();
    }

    private function validarDatos(string $ini, string $fin, string $motivo): void
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica fecha de inicio y fin del periodo de baja.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        if (mb_strlen(trim($motivo)) < 5) {
            throw new ErrorNegocio('Debes indicar el motivo (mínimo 5 caracteres).');
        }
    }

    public function crear(Policia $user, string $ini, string $fin, string $motivo): object
    {
        $this->validarDatos($ini, $fin, $motivo);
        if ($ini < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes solicitar baja para fechas pasadas.');
        }
        if (! $this->diasTrabajoEnRango((int) $user->id, $ini, $fin)) {
            throw new ErrorNegocio('No tienes turnos de trabajo asignados en ese periodo.');
        }
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $user->id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio('Ya tienes una solicitud de baja que solapa con esas fechas.');
        }
        $this->ausencias->assertSinConflictos('baja', (int) $user->id, $ini, $fin);

        $id = $this->insertar($user, ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo)]);
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $this->avisarPendiente(
            $user,
            $id,
            "Nueva solicitud de baja de Nº {$num}: ".$this->rango($s).'.',
            $this->avisos->texto('baja.pendiente', $this->datosTelegram($s)),
            'bajas',
        );

        return $this->find($id);
    }

    /** Registrar bajas de otros agentes (quedan aprobadas al guardarlas): el admin y los «Responsables del cuadrante». */
    public static function puedeRegistrarDeOtros(?Policia $user): bool
    {
        return CuadranteAdminService::puedeAjustar($user);
    }

    public function puedeVer(Policia $user, int $solicitanteId): bool
    {
        return parent::puedeVer($user, $solicitanteId) || self::puedeRegistrarDeOtros($user);
    }

    /** Quien puede registrar bajas de otros también resuelve las que piden los demás (nunca la suya). */
    public function puedeAprobar(object $s, Policia $user): bool
    {
        return parent::puedeAprobar($s, $user)
            || ($s->estado === 'pendiente_aprobacion' && (int) $s->solicitante_id !== (int) $user->id && self::puedeRegistrarDeOtros($user));
    }

    /**
     * El admin o un responsable del cuadrante registra la baja de otro agente: queda aprobada y aplicada
     * al momento (cuadrante, Art. 10, 23 y 25) y se avisa al agente. No hay aviso de «pendiente de aprobar».
     * Si no se puede aplicar, no se guarda nada.
     */
    public function registrarDeOtro(Policia $autor, int $agenteId, string $ini, string $fin, string $motivo): object
    {
        if (! self::puedeRegistrarDeOtros($autor)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede registrar bajas de otros agentes.');
        }
        if ($agenteId === (int) $autor->id) {
            return $this->crear($autor, $ini, $fin, $motivo);
        }
        $agente = Policia::query()->whereKey($agenteId)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->first()
            ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
        $num = $agente->numero_interno ?: $agente->username;

        $this->validarDatos($ini, $fin, $motivo);
        if ($ini < Fechas::hoy()) {
            throw new ErrorNegocio('No se pueden registrar bajas para fechas pasadas.');
        }
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $agente->id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio("Nº {$num} ya tiene una baja que solapa con esas fechas.");
        }
        if (! $this->diasTrabajoEnRango((int) $agente->id, $ini, $fin)) {
            throw new ErrorNegocio("Nº {$num} no tiene turnos de trabajo asignados en ese periodo.");
        }
        $this->ausencias->assertSinConflictos('baja', (int) $agente->id, $ini, $fin);

        return DB::transaction(function () use ($autor, $agente, $ini, $fin, $motivo) {
            $id = $this->insertar($agente, ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo)]);

            return $this->aprobarYAplicar($autor, $id, 'registrada');
        });
    }

    /**
     * El admin edita cualquier baja (también la suya y las aprobadas). Un responsable del cuadrante, las
     * activas de los demás, aprobadas incluidas. El agente, la suya mientras está pendiente.
     */
    public function puedeEditar(object $s, Policia $user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        if (self::puedeRegistrarDeOtros($user) && (int) $s->solicitante_id !== (int) $user->id) {
            return in_array($s->estado, Ausencias::ACTIVOS, true);
        }

        return (int) $s->solicitante_id === (int) $user->id && $s->estado === 'pendiente_aprobacion';
    }

    public function editar(Policia $user, int $id, string $ini, string $fin, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $user)) {
            throw new ErrorNegocio('No puedes editar esta solicitud.');
        }
        $this->validarDatos($ini, $fin, $motivo);
        if ($s->estado === 'aprobada') {
            return $this->editarAprobada($user, $s, $ini, $fin, $motivo);
        }
        ComoUsuario::run($user, fn () => DB::table(self::TABLA)->where('id', $id)->update([
            'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo),
        ]));

        return $this->find($id);
    }

    /**
     * Baja ya aplicada: se deshace en el cuadrante (como al cancelarla, sin avisos) y se vuelve a aplicar
     * con las fechas nuevas (Art. 10, 23 y 25). Si algo no cuadra, no cambia nada.
     */
    private function editarAprobada(Policia $user, object $s, string $ini, string $fin, string $motivo): object
    {
        $id = (int) $s->id;
        $pid = (int) $s->solicitante_id;
        $iniAnt = substr((string) $s->fecha_inicio, 0, 10);
        $finAnt = substr((string) $s->fecha_fin, 0, 10);
        if ($ini < Fechas::hoy() && $ini < $iniAnt) {
            throw new ErrorNegocio('No se pueden añadir a la baja días ya pasados.');
        }
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('id', '!=', $id)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->exists();
        if ($solapa) {
            throw new ErrorNegocio('Hay otra baja que solapa con esas fechas.');
        }
        $this->ausencias->assertSinConflictos('baja', $pid, $ini, $fin, ['bajaId' => $id]);

        return DB::transaction(function () use ($user, $id, $pid, $iniAnt, $finAnt, $ini, $fin, $motivo) {
            ComoUsuario::autorizado($user, function () use ($id, $pid, $iniAnt, $finAnt, $ini, $fin, $motivo) {
                DB::table('app_cuadrante_dias')
                    ->whereIn('cuadrante_id', DB::table('app_cuadrantes')->select('id')->where('policia_id', $pid))
                    ->whereBetween('fecha', [$iniAnt, $finAnt])->where('tipo', 'baja')
                    ->update(['tipo' => DB::raw("coalesce(tipo_anterior, 'trabajo')"), 'tipo_anterior' => null, 'actualizado_en' => now()]);
                // Las plazas sin cubrir se vuelven a calcular; las ya cubiertas fuera del nuevo periodo dejan de ser de esta baja.
                DB::table('app_vacantes')->where('solicitud_baja_id', $id)->whereNull('policia_asignado_id')->delete();
                DB::table('app_vacantes')->where('solicitud_baja_id', $id)->where(fn ($q) => $q->where('fecha', '<', $ini)->orWhere('fecha', '>', $fin))
                    ->update(['solicitud_baja_id' => null]);
                DB::table(self::TABLA)->where('id', $id)->update([
                    'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'motivo' => trim($motivo), 'estado' => 'pendiente_aprobacion',
                ]);
            });

            return $this->aprobarYAplicar($user, $id, 'modificada');
        });
    }

    public function aprobar(Policia $user, int $id): object
    {
        return $this->aprobarYAplicar($user, $id, 'aprobada');
    }

    /**
     * $modo: 'aprobada' (la aprueba un mando), 'registrada' (la registra un mando para el agente) o
     * 'modificada' (un mando cambia una ya aprobada; el permiso ya se ha comprobado en editar()).
     */
    private function aprobarYAplicar(Policia $user, int $id, string $modo): object
    {
        $s = $modo === 'modificada' ? $this->find($id) : $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha_inicio || ! $s->fecha_fin) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $ini = substr($s->fecha_inicio, 0, 10);
        $fin = substr($s->fecha_fin, 0, 10);

        $this->resolver($user, $id, 'aprobar');

        // Días que la función SQL ha marcado como baja.
        $diasBaja = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $sol->id)->whereBetween('d.fecha', [$ini, $fin])
            ->where('d.tipo', 'baja')->whereNotNull('d.turno')
            ->orderBy('d.fecha')->orderBy('d.id')->get(['d.fecha', 'd.turno']);

        $porCubrir = [];
        try {
            // Efectos de una aprobación ya autorizada (también si aprueba el responsable directo).
            $porCubrir = ComoUsuario::autorizado($user, fn () => $this->efectosAprobacion($user, $sol, $id, $diasBaja));
        } catch (ErrorNegocio $e) {
            // Igual que en la app original: la baja ya está aprobada aunque falle algún efecto.
            Log::warning('Baja aprobada, pero no se aplicaron sus efectos', ['baja' => $id, 'error' => $e->getMessage()]);
        }

        if ($diasBaja->isEmpty()) {
            throw new ErrorNegocio('No hay turnos de trabajo que marcar como baja en ese periodo.');
        }

        $s = $this->find($id);
        $autor = $user->numero_interno ? "Nº {$user->numero_interno}" : 'el administrador';
        $propia = (int) $user->id === (int) $s->solicitante_id;
        if (! ($modo === 'modificada' && $propia)) {
            $this->avisos->campana((int) $s->solicitante_id, $modo === 'aprobada' ? 'success' : 'info', match ($modo) {
                'registrada' => 'Se te ha registrado una baja del '.Fechas::corta($ini).' al '.Fechas::corta($fin)." (la ha registrado {$autor}).",
                'modificada' => 'Se ha modificado tu baja: ahora es del '.Fechas::corta($ini).' al '.Fechas::corta($fin)." (la ha modificado {$autor}).",
                default => 'Tu baja del '.Fechas::corta($ini).' al '.Fechas::corta($fin).' ha sido aprobada.',
            }, "/bajas/{$id}", 'bajas');
        }
        if ($porCubrir) {
            // Solo a quien crea turnos extra (admin y creadores): la plantilla no ve nada hasta que se publique.
            $num = $sol->numero_interno ?: $sol->username;
            $te = app(TurnoExtraService::class);
            $gestores = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()
                ->filter(fn ($p) => $te->puedeEnlaceDotacion($p) && (int) $p->id !== (int) $user->id && (int) $p->id !== (int) $sol->id);
            foreach ($gestores as $g) {
                $this->avisos->campana((int) $g->id, 'warning',
                    "Baja de Nº {$num}: quedan menos de 2 policías en ".implode(', ', $porCubrir).'. Si hace falta, publícalo como turno extra en «Ausencias aprobadas por cubrir».',
                    '/turnos-extra', 'turnos-extra');
            }
        }
        if (! $propia) {
            $texto = match ($modo) {
                'registrada' => $this->avisos->texto('baja.registrada', $this->datosTelegram($s)),
                'modificada' => $this->avisos->texto('baja.modificada', $this->datosTelegram($s)),
                default => $this->avisos->texto('baja.aprobada', $this->datosTelegram($s)),
            };
            $this->avisos->telegram($sol, $texto, 'bajas');
        }

        return $s;
    }

    /**
     * Art. 10, 23 y 25.
     *
     * @return list<string> turnos que quedan con menos de 2 agentes («12/03 Día»)
     */
    private function efectosAprobacion(Policia $user, Policia $sol, int $bajaId, $diasBaja): array
    {
        $ap = app(ApService::class);
        $porCubrir = [];
        $num = $sol->numero_interno ?: $sol->id;

        foreach ($diasBaja as $d) {
            $fecha = substr($d->fecha, 0, 10);
            $turno = (string) CuadranteMensual::normalizar($d->turno);

            // Art. 10: si el turno lo tenía por un cambio, avisar al agente original y reponerle el turno.
            if ($orig = $this->agenteOriginalTrasCambio((int) $sol->id, $fecha)) {
                $this->avisos->campana($orig, 'warning',
                    "Nº {$num} causa baja el ".Fechas::corta($fecha).' en un turno que asumió por cambio contigo. Si puedes, debes cubrirlo (Art. 10).',
                    "/bajas/{$bajaId}", 'bajas');
                // Con el turno tal cual (un extra lleva su horario: extra@HH:MM-HH:MM).
                $this->reponerTurnoOriginal($orig, $fecha, trim((string) $d->turno));
            }

            // Art. 23 y 25 miran la dotación del turno de día o de noche. Un turno extra no cuenta en ella:
            // no se convoca otro extra para cubrirlo (sin horario, rompería la lista de turnos extra).
            if (! in_array($turno, ['dia', 'noche'], true)) {
                // Si ese día tenía asignado un turno extra, la plaza vuelve a quedar libre para otro.
                if ($turno === 'extra') {
                    app(TurnoExtraService::class)->liberarPorBaja($user, $sol, $fecha, trim((string) $d->turno));
                }

                continue;
            }

            // Art. 23: anular AP aprobadas de compañeros del mismo grupo ese día y turno.
            if ($sol->grupo !== null) {
                $aps = DB::table('app_solicitudes_ap as a')->join('policias as p', 'p.id', '=', 'a.solicitante_id')
                    ->where('a.estado', 'aprobada')->where('a.fecha', $fecha)
                    ->where('a.solicitante_id', '!=', $sol->id)->where('p.grupo', $sol->grupo)
                    ->get(['a.id', 'a.turno']);
                foreach ($aps as $a) {
                    if (CuadranteMensual::normalizar($a->turno) === $turno) {
                        $ap->anularAprobada($user, (int) $a->id, 'Anulada automáticamente: baja de un compañero del mismo grupo (Art. 23)');
                    }
                }
            }

            // Art. 25: si quedan menos de 2 agentes, el turno queda por cubrir. No se abre ningún turno extra:
            // lo publica el admin o un responsable del cuadrante desde «Ausencias aprobadas por cubrir».
            $clave = "{$fecha}|{$turno}";
            if (! isset($porCubrir[$clave]) && count($this->ausencias->agentesEnTurno($fecha, $turno, [(int) $sol->id])) < 2) {
                $porCubrir[$clave] = Fechas::corta($fecha).' '.CuadranteMensual::labelTurno($turno);
            }
        }

        return array_values($porCubrir);
    }

    /** Agente con quien se hizo un cambio aprobado que dejó este turno al solicitante. */
    private function agenteOriginalTrasCambio(int $pid, string $fecha): ?int
    {
        $c = DB::table('app_solicitudes_cambio')->where('estado', 'aprobada')
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->where('solicitante_id', $pid)->where('fecha_destinatario', $fecha))
                ->orWhere(fn ($q) => $q->where('destinatario_id', $pid)->where('fecha_solicitante', $fecha)))
            ->orderBy('id')->first();
        if (! $c) {
            return null;
        }

        return (int) $c->solicitante_id === $pid ? (int) $c->destinatario_id : (int) $c->solicitante_id;
    }

    /** Si el agente original está libre ese día, se le vuelve a poner el turno de trabajo. */
    private function reponerTurnoOriginal(int $origId, string $fecha, string $turno): void
    {
        $orig = Policia::find($origId);
        if (! $orig || $orig->eliminado) {
            return;
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $origId)->where('d.fecha', $fecha)->get(['d.id', 'd.tipo']);
        if ($dias->contains('tipo', 'trabajo') || ! $dias->contains('tipo', 'libre')) {
            return;
        }
        $cuad = DB::table('app_cuadrantes')->where('policia_id', $origId)
            ->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->first();
        if (! $cuad) {
            return;
        }
        DB::table('app_cuadrante_dias')->whereIn('id', $dias->where('tipo', 'libre')->pluck('id'))->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad->id,
            'fecha' => $fecha,
            'tipo' => 'trabajo',
            'turno' => $turno,
            'actualizado_en' => now(),
        ]);
        $this->avisos->campana($origId, 'info',
            'Se te ha reasignado el turno de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).' por baja tras cambio (Art. 10).',
            '/cuadrantes', 'cuadrante');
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
            'Tu solicitud de baja del '.Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido rechazada. Motivo: '.trim((string) $s->motivo_rechazo), "/bajas/{$id}", 'bajas');
        $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto('baja.rechazada', $this->datosTelegram($s)), 'bajas');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarCancelable($id, $user, $motivo);
        $estabaAprobada = $s->estado === 'aprobada';
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;

        $this->resolver($user, $id, 'cancelar', $motivo);
        if ($estabaAprobada) {
            try {
                ComoUsuario::autorizado($user, function () use ($id) {
                    DB::table('app_vacantes')->where('solicitud_baja_id', $id)->whereNull('policia_asignado_id')->delete();
                    DB::table('app_vacantes')->where('solicitud_baja_id', $id)->update(['solicitud_baja_id' => null]);
                });
            } catch (ErrorNegocio $e) {
                Log::warning('Baja cancelada, pero no se pudieron quitar sus vacantes', ['baja' => $id, 'error' => $e->getMessage()]);
            }
        }

        $s = $this->find($id);
        $sol = Policia::find($s->solicitante_id);
        if ($porSolicitante) {
            $this->avisos->telegramVarios(DestinatariosAvisos::filtrar('bajas', 'telegram', $this->avisos->aprobadores((int) $s->solicitante_id)), $this->avisos->texto('baja.cancelada_agente', $this->datosTelegram($s)), 'bajas');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                'Tu solicitud de baja del '.Fechas::corta($s->fecha_inicio).' al '.Fechas::corta($s->fecha_fin).' ha sido cancelada: '.$s->motivo_cancelacion, "/bajas/{$id}", 'bajas');
            $this->avisos->telegram($sol, $this->avisos->texto('baja.cancelada', $this->datosTelegram($s)), 'bajas');
        }

        return $s;
    }

    private function rango(object $s): string
    {
        return Fechas::corta($s->fecha_inicio).' – '.Fechas::corta($s->fecha_fin);
    }
}
