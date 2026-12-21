<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Quién recibe los avisos «pendiente de tu aprobación» de cada apartado, en la app y por Telegram.
 * El administrador lo elige en la pantalla de cada apartado entre quienes pueden aprobar por su rol.
 * Se guarda en meta.rules.destinatariosAvisos[apartado][app|telegram] = [ids]; sin guardar = todos.
 * No cambia quién puede aprobar: solo a quién se avisa. Con nadie marcado en un canal, por ese canal no se avisa.
 * Si hay marcados pero ninguno puede aprobar esa solicitud concreta (p. ej. solo la puede aprobar el responsable
 * directo y no está marcado), se avisa a todos los que pueden aprobarla, para que nunca se quede sin aviso.
 */
class DestinatariosAvisos
{
    /** Apartados: clave => [nombre, ruta de su pantalla]. */
    public const APARTADOS = [
        'cambios' => ['Cambios de turno', 'cambios.index'],
        'ap' => ['Asuntos propios (AP)', 'ap.index'],
        'vacaciones' => ['Vacaciones', 'vacaciones.index'],
        'bajas' => ['Bajas', 'bajas.index'],
        'permisos' => ['Permisos', 'permisos.index'],
        'compensacion' => ['Días de compensación', 'compensacion.index'],
        'prolongacion' => ['Prolongaciones de jornada', 'prolongacion.index'],
        'turnos-especificos' => ['Turnos específicos', 'turnos-especificos.index'],
    ];

    public const CANALES = ['app' => 'En la app', 'telegram' => 'Por Telegram'];

    /** Ids marcados para ese apartado y canal, o null si no se ha elegido (= todos). */
    public static function elegidos(string $apartado, string $canal): ?array
    {
        $v = app(AppState::class)->rules()['destinatariosAvisos'][$apartado][$canal] ?? null;

        return is_array($v) ? array_values(array_map('intval', $v)) : null;
    }

    /**
     * De quienes pueden aprobar esta solicitud, los que reciben el aviso por ese canal.
     *
     * @param  iterable<Policia>  $aprobadores
     * @return Collection<int, Policia>
     */
    public static function filtrar(string $apartado, string $canal, iterable $aprobadores): Collection
    {
        $todos = collect($aprobadores)->values();
        $ids = self::elegidos($apartado, $canal);
        if ($ids === null) {
            return $todos;
        }
        if ($ids === []) {
            return collect(); // nadie marcado en este canal: no se avisa por él
        }
        $marcados = $todos->filter(fn (Policia $p) => in_array((int) $p->id, $ids, true))->values();

        return $marcados->isEmpty() ? $todos : $marcados;
    }

    /**
     * Quienes pueden aprobar por su rol o responsabilidad en ese apartado (activos):
     * administradores, responsables del cuadrante, quien tiene agentes a su cargo y, en cambios de turno, los supervisores
     * (el supervisor solo aprueba cambios de turno).
     *
     * @return Collection<int, array{policia: Policia, motivo: string}>
     */
    public static function candidatos(string $apartado): Collection
    {
        $conAgentes = DB::table('policias')->whereNotNull('depende_de_id')->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->pluck('depende_de_id')->map(fn ($v) => (int) $v)->unique()->all();
        $ajustadores = app(Reglas::class)->ajustadoresCuadrante();

        return Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
            ->map(function (Policia $p) use ($apartado, $conAgentes, $ajustadores) {
                $motivos = array_filter([
                    $p->isAdmin() ? 'Administrador' : null,
                    $apartado === 'cambios' && $p->isSupervisor() ? 'Supervisor' : null,
                    in_array((int) $p->id, $ajustadores, true) ? 'Responsable del cuadrante' : null,
                    in_array((int) $p->id, $conAgentes, true) ? 'Responsable del agente' : null,
                ]);

                return $motivos ? ['policia' => $p, 'motivo' => implode(' · ', $motivos)] : null;
            })->filter()->sortBy(fn ($c) => str_pad((string) $c['policia']->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    /** ¿Lo recibe este agente por ese canal, según lo elegido? (para marcar las casillas) */
    public static function marcado(string $apartado, string $canal, int $policiaId): bool
    {
        $ids = self::elegidos($apartado, $canal);

        return $ids === null || in_array($policiaId, $ids, true);
    }

    public static function puedeConfigurar(?Policia $u): bool
    {
        return (bool) $u?->isAdmin();
    }

    /**
     * Guarda la elección. Si están todos marcados se guarda «todos» (así entra también quien llegue después).
     *
     * @param  array<string, list<int>>  $porCanal
     */
    public static function guardar(Policia $u, string $apartado, array $porCanal): void
    {
        if (! self::puedeConfigurar($u)) {
            throw new ErrorNegocio('Solo un administrador puede elegir quién recibe los avisos.');
        }
        if (! isset(self::APARTADOS[$apartado])) {
            throw new ErrorNegocio('Apartado desconocido.');
        }
        $posibles = self::candidatos($apartado)->map(fn ($c) => (int) $c['policia']->id)->all();
        $valores = [];
        foreach (array_keys(self::CANALES) as $canal) {
            $ids = array_values(array_intersect($posibles, array_map('intval', (array) ($porCanal[$canal] ?? []))));
            $valores[$canal] = count($ids) === count($posibles) ? null : $ids;
        }
        app(AppState::class)->actualizar($u, function (array &$pl) use ($apartado, $valores) {
            foreach ($valores as $canal => $ids) {
                if ($ids === null) {
                    unset($pl['meta']['rules']['destinatariosAvisos'][$apartado][$canal]);
                } else {
                    $pl['meta']['rules']['destinatariosAvisos'][$apartado][$canal] = $ids;
                }
            }
        });
    }
}
