<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\DestinatariosAvisos;
use App\Support\ErrorCupo;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use App\Support\ResolverAusencia;
use App\Support\Responsable;
use Illuminate\Support\Facades\DB;

/**
 * Base común de AP, compensación, bajas y vacaciones: permisos, lectura
 * y la transacción SQL app_resolver_ausencia de la app original.
 */
abstract class AusenciaService
{
    /** Tabla de Supabase (app_solicitudes_…). */
    public const TABLA = '';

    /** p_kind de app_resolver_ausencia: ap | compensacion | baja | vacaciones. */
    public const KIND = '';

    /** Colección de nextIds en el payload (solicitudesAp…). */
    public const COLECCION = '';

    public function __construct(
        protected Reglas $reglas,
        protected Ausencias $ausencias,
        protected Avisos $avisos,
    ) {}

    public function find(int $id): ?object
    {
        return DB::table(static::TABLA)->where('id', $id)->first();
    }

    /** El propio agente, quien gestiona el cuadrante y, solo para leer, el responsable del agente («Depende de»). */
    public function puedeVer(Policia $user, int $solicitanteId): bool
    {
        return $user->gestionaCuadrante() || (int) $user->id === $solicitanteId || $user->soloLeeLasDe($solicitanteId);
    }

    /** Aprueban el administrador y los responsables del cuadrante, también lo suyo. Nadie más. */
    public function puedeAprobar(object $s, Policia $user): bool
    {
        return $s->estado === 'pendiente_aprobacion' && $user->gestionaCuadrante();
    }

    /**
     * Editar mientras está pendiente: el propio agente, el administrador y los responsables del cuadrante.
     * Lo ya resuelto no se edita (se cancela y se pide de nuevo). Las bajas tienen sus propias reglas.
     */
    public function puedeEditar(object $s, Policia $user): bool
    {
        return $s->estado === 'pendiente_aprobacion' && ((int) $s->solicitante_id === (int) $user->id || $user->gestionaCuadrante());
    }

    /**
     * Cambia una solicitud pendiente con las mismas reglas que al pedirla. Mientras se comprueban, la propia
     * solicitud deja de contar (no choca consigo misma); si alguna regla falla, no cambia nada.
     *
     * @param  \Closure(Policia): array<string, mixed>  $preparar  valida para el agente y devuelve las columnas nuevas
     */
    protected function editarPendiente(Policia $user, int $id, \Closure $preparar): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $user)) {
            throw new ErrorNegocio('No puedes editar esta solicitud: el agente edita la suya mientras está pendiente; el administrador y los responsables del cuadrante, las de todos.');
        }
        $agente = Policia::find($s->solicitante_id) ?? throw new ErrorNegocio('Agente no encontrado.');
        $propia = (int) $agente->id === (int) $user->id;
        $estado = (string) $s->estado;

        return ComoUsuario::run($user, function () use ($id, $agente, $propia, $preparar, $estado) {
            DB::table(static::TABLA)->where('id', $id)->where('estado', $estado)->update(['estado' => 'editando'])
                || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
            try {
                $fila = $preparar($agente);
            } catch (ErrorNegocio $e) {
                throw new ErrorNegocio($propia ? $e->getMessage() : 'Nº '.$agente->etiqueta().': '.self::paraQuienRegistra($e));
            }
            DB::table(static::TABLA)->where('id', $id)->update($fila + ['estado' => $estado]);

            return $this->find($id);
        });
    }

    public function puedeCancelar(object $s, Policia $user): bool
    {
        if (! in_array($s->estado, Ausencias::ACTIVOS, true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return $user->gestionaCuadrante();
        }

        return (int) $s->solicitante_id === (int) $user->id || $user->gestionaCuadrante();
    }

    protected function cargarPendiente(int $id, Policia $user, string $verbo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $user)) {
            throw new ErrorNegocio("No tienes permiso para {$verbo} esta solicitud.");
        }

        return $s;
    }

    protected function cargarCancelable(int $id, Policia $user, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $user)) {
            throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
        }
        if (trim($motivo) === '' && Ausencias::pideMotivoCancelacion($s, $user)) {
            throw new ErrorNegocio('Indica el motivo de la cancelación.');
        }

        return $s;
    }

    /** Inserta la solicitud como el agente (RLS) con el siguiente id libre. */
    protected function insertar(Policia $user, array $fila): int
    {
        return ComoUsuario::run($user, function () use ($user, $fila) {
            $id = $this->ausencias->siguienteId(static::TABLA, static::COLECCION);
            DB::table(static::TABLA)->insert($fila + [
                'id' => $id,
                'solicitante_id' => $user->id,
                'estado' => 'pendiente_aprobacion',
                'creado_en' => now(),
            ]);

            return $id;
        });
    }

    /** Reservado. Las solicitudes propias no se autoaprueban al enviarlas: quien gestiona el cuadrante las aprueba después. */
    protected function autoaprobar(Policia $user, int $id): ?object
    {
        if (! $user->gestionaCuadrante()) {
            return null;
        }
        try {
            return $this->aprobar($user, $id);
        } catch (ErrorNegocio $e) {
            $e->solicitudId = $id;
            throw $e;
        }
    }

    abstract public function aprobar(Policia $user, int $id): object;

    /** Pedir en nombre de otro agente (queda aprobado al guardarlo): el administrador y los responsables del cuadrante. */
    public static function puedePedirPorOtros(?Policia $user): bool
    {
        return $user !== null && $user->gestionaCuadrante();
    }

    /** Agente activo en cuyo nombre se pide (no la cuenta técnica «admin»), si quien lo pide puede hacerlo. */
    protected function agenteEnNombreDe(Policia $autor, int $agenteId): Policia
    {
        if (! static::puedePedirPorOtros($autor)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede pedirlo en nombre de otro agente.');
        }

        return Policia::query()->whereKey($agenteId)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->first()
            ?? throw new ErrorNegocio('Agente no encontrado o inactivo.');
    }

    /**
     * Guarda la solicitud a nombre del agente y la aprueba quien la registra, en una sola transacción: se comprueban
     * las mismas reglas que si la pidiera él y, si alguna falla, no se guarda nada. Al agente le llega el aviso de aprobada.
     *
     * @param  \Closure(): array<string, mixed>  $preparar  valida y devuelve la fila a insertar
     */
    protected function registrarEnNombreDe(Policia $autor, Policia $agente, \Closure $preparar): object
    {
        $num = $agente->numero_interno ?: $agente->username;
        try {
            $fila = $preparar();
        } catch (ErrorNegocio $e) {
            throw new ErrorNegocio("Nº {$num}: ".self::paraQuienRegistra($e));
        }

        return DB::transaction(function () use ($autor, $agente, $fila, $num) {
            $id = $this->insertar($agente, $fila + ['registrado_por_id' => $autor->id]);
            try {
                return $this->aprobarRegistrada($autor, $id);
            } catch (ErrorNegocio $e) {
                throw new ErrorNegocio("Nº {$num}: ".self::paraQuienRegistra($e));
            }
        });
    }

    /** Quien registra en nombre del agente mientras se aprueba: el aviso al agente dice quién lo hizo. */
    protected ?Policia $registradaPor = null;

    /** Aprueba una solicitud recién registrada en nombre del agente (el aviso dice quién la registró). */
    protected function aprobarRegistrada(Policia $autor, int $id): object
    {
        $this->registradaPor = $autor;
        try {
            return $this->aprobar($autor, $id);
        } finally {
            $this->registradaPor = null;
        }
    }

    /**
     * Texto del aviso de «aprobada» al agente. Si la registró otro en su nombre, como en las bajas:
     * «Se te ha registrado un AP el 12/03 (Día) (lo ha registrado y aprobado Nº 105).»
     *
     * @param  string  $normal  «Tu AP del 12/03 (Día) ha sido aprobada.»
     * @param  string  $registrada  «Se te ha registrado un AP el 12/03 (Día)»
     * @param  string  $lo  pronombre de «lo ha registrado»: lo | las
     */
    protected function textoAprobada(string $normal, string $registrada, string $lo = 'lo'): string
    {
        if (! $this->registradaPor) {
            return $normal;
        }

        return "{$registrada} ({$lo} ha registrado y aprobado Nº {$this->registradaPor->etiqueta()}). Ya está aplicado en el cuadrante.";
    }

    /** «No tienes turno…» → «no tiene turno…»: los mensajes de reglas, dichos del agente en cuyo nombre se pide. */
    /** Pasa un aviso dicho al agente («No tienes…», «Ya tienes…») a uno sobre él, para quien gestiona en su nombre. */
    /**
     * El error, dicho a quien lo pone en nombre del agente: en tercera persona y, si es de cupo, con dónde
     * aumentarlo antes de poner esos días.
     */
    public static function paraQuienRegistra(ErrorNegocio $e): string
    {
        $msg = self::enTercera($e->getMessage());

        return $e instanceof ErrorCupo ? $msg.' '.$e->pista() : $msg;
    }

    public static function enTercera(string $msg): string
    {
        return strtr($msg, ['No tienes ' => 'no tiene ', 'No te quedan ' => 'no le quedan ', 'Ya tienes ' => 'ya tiene ', 'No puedes ' => 'no se puede ']);
    }

    /** Cambia la solicitud y los días del cuadrante en la misma transacción. */
    protected function resolver(Policia $user, int $id, string $accion, ?string $motivo = null, ?\Closure $despues = null): void
    {
        ComoUsuario::run($user, function () use ($user, $id, $accion, $motivo, $despues) {
            app(ResolverAusencia::class)($user, static::KIND, $id, $accion, $motivo);
            if ($despues) {
                $despues();
            }
        });
    }

    /**
     * Datos de la solicitud para los textos de Telegram: agente, fecha(s), turno y motivos.
     *
     * @return array<string, string|null>
     */
    protected function datosTelegram(object $s): array
    {
        $sol = Policia::find($s->solicitante_id);
        $fechas = isset($s->fecha_inicio) && $s->fecha_inicio
            ? Fechas::corta($s->fecha_inicio).' – '.Fechas::corta($s->fecha_fin)
            : (isset($s->fecha) && $s->fecha ? Fechas::conDia(substr($s->fecha, 0, 10)) : '');

        return [
            'agente' => (string) ($sol?->numero_interno ?: $sol?->username), 'fecha' => $fechas, 'fechas' => $fechas,
            'turno' => isset($s->turno) && $s->turno ? CuadranteMensual::labelTurno($s->turno) : '',
            'motivo' => $s->motivo ?? null, 'motivo_rechazo' => $s->motivo_rechazo ?? null, 'motivo_cancelacion' => $s->motivo_cancelacion ?? null,
        ];
    }

    /**
     * Telegram de «cancelada», el mismo que al cancelarla desde su apartado, para una que se cancela al cambiar el día
     * desde el cuadrante: al agente o, si es suya, a quien la aprueba. La compensación no avisa por Telegram.
     */
    public function telegramCancelada(Policia $actor, int $id, string $clave): void
    {
        $s = $this->find($id);
        if (! $s || static::KIND === 'compensacion') {
            return;
        }
        if ((int) $s->solicitante_id === (int) $actor->id) {
            $this->avisos->telegramVarios(DestinatariosAvisos::filtrar($clave, 'telegram', $this->avisos->aprobadores((int) $s->solicitante_id)),
                $this->avisos->texto(static::KIND.'.cancelada_agente', $this->datosTelegram($s)), $clave);
        } else {
            $this->avisos->telegram(Policia::find($s->solicitante_id), $this->avisos->texto(static::KIND.'.cancelada', $this->datosTelegram($s)), $clave);
        }
    }

    protected function lineaMotivo(object $s): ?string
    {
        $m = trim((string) ($s->motivo ?? ''));

        return $m !== '' ? "📝 Motivo: {$m}" : null;
    }

    /**
     * Avisa a quien tiene que aprobar (administradores y responsables del cuadrante).
     * Campana siempre. Los botones de Telegram solo si el webhook ya los atiende ($prefijoBoton).
     */
    protected function avisarPendiente(Policia $sol, int $id, string $campana, string $telegram, string $clave, ?string $prefijoBoton = null): void
    {
        // Quien gestiona el cuadrante y no depende de nadie: queda aprobada al enviarla. Si alguna regla
        // lo impide en ese momento (dotación, cuota…), sigue pendiente y se avisa a los demás mandos.
        if (! Responsable::tiene($sol)) {
            try {
                $this->aprobar($sol, $id);

                return;
            } catch (ErrorNegocio) {
            }
        }
        $aprobadores = $this->avisos->aprobadores((int) $sol->id);
        foreach (DestinatariosAvisos::filtrar($clave, 'app', $aprobadores) as $p) {
            $this->avisos->campana((int) $p->id, 'info', $campana, "/{$clave}/{$id}", $clave);
        }
        foreach (DestinatariosAvisos::filtrar($clave, 'telegram', $aprobadores) as $p) {
            $teclado = $prefijoBoton ? ['inline_keyboard' => [[
                ['text' => '✅ Aprobar', 'callback_data' => "{$prefijoBoton}y|{$id}|{$p->id}"],
                ['text' => '❌ Rechazar', 'callback_data' => "{$prefijoBoton}n|{$id}|{$p->id}"],
            ]]] : null;
            $this->avisos->telegram($p, $telegram, $clave, $teclado);
        }
        $this->avisos->responsable($sol, $campana, "/{$clave}/{$id}", $clave);
    }
}
