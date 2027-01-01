<?php

namespace App\Support;

use App\Http\Controllers\NotificacionController;
use App\Models\Policia;
use App\Services\PushMovilService;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Avisos de la campana (app_notificaciones) y del móvil, con las preferencias de cada agente («Mis notificaciones»).
 * Un fallo al avisar nunca deshace la acción: solo se registra en el log.
 */
class Avisos
{
    /** En pausa no se guarda ni se envía ningún aviso (p. ej. mientras se comprueban varias solicitudes juntas). */
    public bool $enPausa = false;

    /** Agente al que no se avisa de nada (sinAvisarA()). */
    private static ?int $callado = null;

    public function __construct(private Reglas $reglas) {}

    /** Hace $fn sin avisar de nada a ese agente (p. ej. mientras se le elimina); a los demás, sí. */
    public static function sinAvisarA(int $policiaId, Closure $fn): void
    {
        self::$callado = $policiaId;
        try {
            $fn();
        } finally {
            self::$callado = null;
        }
    }

    /**
     * Borra los avisos de la campana que ya no sirven: los leídos de hace más de seis meses y los no leídos de hace más de un año.
     *
     * @return int cuántos ha borrado
     */
    public static function borrarAntiguos(): int
    {
        return DB::table('app_notificaciones')->where('created_at', '<', now()->subYear())
            ->orWhere(fn ($q) => $q->where('read', true)->where('created_at', '<', now()->subMonths(6)))->delete();
    }

    /** Aviso en la campana y, si lo ha activado, en el móvil del agente. $clave: ap, bajas, vacaciones, cambios… (NOTIF_MENU_KEYS). */
    public function campana(int $policiaId, string $tipo, string $mensaje, ?string $hash, ?string $clave): void
    {
        if ($this->enPausa || $policiaId === self::$callado) {
            return;
        }
        $prefs = $this->reglas->prefsAvisos($policiaId);
        $id = null;
        if ($prefs['appEnabled'] && ($clave === null || ($prefs['appByKey'][$clave] ?? true) !== false)) {
            $id = $this->guardarEnCampana($policiaId, $tipo, $mensaje, $hash);
        }
        $this->movil($policiaId, $mensaje, $hash, $clave ?? NotificacionController::tipo($hash), $prefs['movilByKey'], $id);
    }

    /**
     * El mismo aviso, al móvil, si el agente no ha desmarcado ese tipo. Al tocarlo se abre (y queda leído el de la campana).
     *
     * @param  array<string, bool>  $marcados
     */
    private function movil(int $policiaId, string $mensaje, ?string $hash, string $clave, array $marcados, ?string $id): void
    {
        // Los que no son de ningún tipo de la lista llegan mientras quede alguno marcado.
        if (($marcados[$clave] ?? in_array(true, $marcados, true)) !== true) {
            return;
        }
        try {
            $url = $id !== null ? route('notificaciones.abrir', ['id' => $id, 'movil' => 1], false)
                : '/'.ltrim(Str::after(NotificacionController::url($hash), url('/')), '/');
            app(PushMovilService::class)->encolar($policiaId, NotificacionController::CLAVES[$clave] ?? 'Aviso', $mensaje, $url);
        } catch (Throwable $e) {
            Log::warning('No se pudo preparar el aviso al móvil', ['error' => $e->getMessage()]);
        }
    }

    /** Devuelve el id del aviso guardado, o null si no se pudo. */
    private function guardarEnCampana(int $policiaId, string $tipo, string $mensaje, ?string $hash): ?string
    {
        $id = 'n_'.base_convert((string) (int) (microtime(true) * 1000), 10, 36).'_'.substr(bin2hex(random_bytes(4)), 0, 6);
        try {
            // Dentro de otra transacción va en un savepoint: si falla, no aborta lo demás.
            DB::transaction(fn () => DB::table('app_notificaciones')->insert([
                'id' => $id,
                'user_id' => $policiaId,
                'type' => $tipo,
                'message' => $mensaje,
                'hash' => $hash,
                'created_at' => now(),
                'read' => false,
            ]));

            return $id;
        } catch (Throwable $e) {
            Log::warning('No se pudo guardar el aviso', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Plantel activo, sin la cuenta «admin» y sin $excluir.
     *
     * @return Collection<int, Policia>
     */
    public function plantel(?int $excluir = null): Collection
    {
        return Policia::query()
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->sinCuentaAdmin()
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir))
            ->get();
    }

    /** Aviso en la campana a todo el plantel activo (notifyPlantel). */
    public function campanaPlantel(string $tipo, string $mensaje, ?string $hash, ?string $clave, ?int $excluir = null): void
    {
        foreach ($this->plantel($excluir) as $p) {
            $this->campana((int) $p->id, $tipo, $mensaje, $hash, $clave);
        }
    }

    /**
     * Avisa al responsable del agente («Depende de») de lo que ha pedido, solo para leer. Si gestiona el cuadrante no: ya
     * recibe el aviso para aprobar. $que es lo que ha hecho el agente, con su punto: «solicita un AP el 05/01/2027 (Día).».
     */
    public function responsable(Policia $solicitante, string $que, string $hash, string $clave): ?Policia
    {
        $p = $solicitante->depende_de_id ? Policia::find($solicitante->depende_de_id) : null;
        if (! $p || $p->eliminado || ! $p->activo || ! $p->soloLeeLasDe((int) $solicitante->id)) {
            return null;
        }
        $this->campana((int) $p->id, 'info', "Un agente del que eres responsable, Nº {$solicitante->etiqueta()}, {$que} Pendiente de aprobación.", $hash, $clave);

        return $p;
    }

    /**
     * A quién avisar de algo "pendiente de aprobación": administradores y responsables del cuadrante.
     *
     * @return Policia[]
     */
    public function aprobadores(int $solicitanteId): array
    {
        return Policia::query()->get()
            ->filter(fn (Policia $p) => ! $p->eliminado && (bool) $p->activo && (int) $p->id !== $solicitanteId && $p->gestionaCuadrante())
            ->values()
            ->all();
    }
}
