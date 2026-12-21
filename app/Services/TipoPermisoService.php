<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Tipos de permiso (familiar, mudanza…) entre los que elige el agente al pedir un permiso. Los gestionan el
 * administrador y los responsables del cuadrante. Un tipo que ya tiene permisos se puede renombrar, no eliminar.
 */
class TipoPermisoService
{
    public const TABLA = 'app_tipos_permiso';

    public static function puedeGestionar(?Policia $u): bool
    {
        return $u !== null && $u->gestionaCuadrante();
    }

    /** Todos los tipos por nombre, con cuántos permisos tiene cada uno (usos). */
    public function todos(): Collection
    {
        $usos = DB::table(PermisoService::TABLA)->selectRaw('tipo_permiso_id, count(*) as n')->groupBy('tipo_permiso_id')->pluck('n', 'tipo_permiso_id');

        return DB::table(self::TABLA)->orderBy('nombre')->get()->map(function ($t) use ($usos) {
            $t->usos = (int) ($usos[$t->id] ?? 0);

            return $t;
        });
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    /** @return array<int, string> id => nombre */
    public static function nombres(): array
    {
        return DB::table(self::TABLA)->orderBy('nombre')->pluck('nombre', 'id')->all();
    }

    private function assertGestionar(Policia $u): void
    {
        if (! self::puedeGestionar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede gestionar los tipos de permiso.');
        }
    }

    /** Crea un tipo (sin $id) o le cambia el nombre. Devuelve su id. */
    public function guardar(Policia $u, ?int $id, string $nombre): int
    {
        $this->assertGestionar($u);
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));
        if ($nombre === '') {
            throw new ErrorNegocio('Indica el nombre del tipo de permiso.');
        }
        if (mb_strlen($nombre) > 120) {
            throw new ErrorNegocio('El nombre no puede pasar de 120 caracteres.');
        }

        return ComoUsuario::run($u, function () use ($u, $id, $nombre) {
            if (DB::table(self::TABLA)->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw new ErrorNegocio("Ya hay un tipo de permiso que se llama «{$nombre}».");
            }
            if ($id) {
                DB::table(self::TABLA)->where('id', $id)->update(['nombre' => $nombre, 'actualizado_en' => now()])
                    || $this->find($id) || throw new ErrorNegocio('Tipo de permiso no encontrado.');

                return $id;
            }

            return (int) DB::table(self::TABLA)->insertGetId(['nombre' => $nombre, 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now()]);
        });
    }

    /** Elimina un tipo que nunca se ha usado. Si ya tiene permisos (de cualquier estado), solo se puede renombrar. */
    public function eliminar(Policia $u, int $id): void
    {
        $this->assertGestionar($u);
        if (DB::table(PermisoService::TABLA)->where('tipo_permiso_id', $id)->exists()) {
            throw new ErrorNegocio('No se puede eliminar: ya hay permisos de este tipo. Puedes cambiarle el nombre.');
        }
        ComoUsuario::run($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete() || throw new ErrorNegocio('Tipo de permiso no encontrado.'));
    }
}
