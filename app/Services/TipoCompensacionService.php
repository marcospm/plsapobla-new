<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tipos de compensación (formación, horas extra…): de qué son los días que se le dan a un agente. Los gestionan el
 * administrador y los responsables del cuadrante. Uno que ya tiene apuntes se puede renombrar, no eliminar; el de horas
 * extra es fijo, porque es el que ponen las hojas de horas extra y con el que se cuenta lo acumulado por ellas.
 */
class TipoCompensacionService
{
    public const TABLA = 'app_tipos_compensacion';

    public const HORAS_EXTRA = 'horas_extra';

    /** Lo que cada agente tenía en su ficha antes de llevar la cuenta: no se elige, solo se enseña. */
    public const SALDO_INICIAL = ['inicial' => 'Saldo inicial'];

    public static function puedeGestionar(?Policia $u): bool
    {
        return $u !== null && $u->gestionaCuadrante();
    }

    /** Todos los tipos por nombre, con cuántos apuntes tiene cada uno, también los anulados (usos). */
    public function todos(): Collection
    {
        $usos = DB::table(DiasCompensacionService::TABLA)->groupBy('origen')->selectRaw('origen, count(*) as n')->pluck('n', 'origen');

        return DB::table(self::TABLA)->orderBy('nombre')->get()->map(function (object $t) use ($usos): object {
            $t->usos = (int) ($usos[$t->codigo] ?? 0);
            $t->fijo = $t->codigo === self::HORAS_EXTRA;

            return $t;
        });
    }

    /** @return array<string, string> codigo => nombre */
    public static function nombres(): array
    {
        return DB::table(self::TABLA)->orderBy('nombre')->pluck('nombre', 'codigo')->all();
    }

    /** Crea un tipo (sin $id) o le cambia el nombre. */
    public function guardar(Policia $u, ?int $id, string $nombre): void
    {
        $this->assertGestionar($u);
        $nombre = trim((string) preg_replace('/\s+/u', ' ', $nombre));
        if ($nombre === '') {
            throw new ErrorNegocio('Indica el nombre del tipo de compensación.');
        }
        if (mb_strlen($nombre) > 120) {
            throw new ErrorNegocio('El nombre no puede pasar de 120 caracteres.');
        }
        ComoUsuario::run($u, function () use ($u, $id, $nombre): void {
            if ($id) {
                $this->editable($id);
            }
            if (in_array(mb_strtolower($nombre), array_map('mb_strtolower', self::SALDO_INICIAL), true)
                || DB::table(self::TABLA)->whereRaw('lower(nombre) = ?', [mb_strtolower($nombre)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists()) {
                throw new ErrorNegocio("Ya hay un tipo de compensación que se llama «{$nombre}».");
            }
            if ($id) {
                DB::table(self::TABLA)->where('id', $id)->update(['nombre' => $nombre, 'actualizado_en' => now()]);
            } else {
                DB::table(self::TABLA)->insert(['codigo' => 'tipo_'.Str::lower(Str::random(12)), 'nombre' => $nombre, 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now()]);
            }
        });
    }

    /** Elimina un tipo que nunca se ha usado. */
    public function eliminar(Policia $u, int $id): void
    {
        $this->assertGestionar($u);
        ComoUsuario::run($u, function () use ($id): void {
            $t = $this->editable($id);
            if (DB::table(DiasCompensacionService::TABLA)->where('origen', $t->codigo)->exists()) {
                throw new ErrorNegocio('No se puede eliminar: ya hay compensación de este tipo. Puedes cambiarle el nombre.');
            }
            DB::table(self::TABLA)->where('id', $id)->delete();
        });
    }

    private function editable(int $id): object
    {
        $t = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Tipo de compensación no encontrado.');
        if ($t->codigo === self::HORAS_EXTRA) {
            throw new ErrorNegocio('«Horas extra» no se puede cambiar ni eliminar: es el que usan las hojas de horas extra.');
        }

        return $t;
    }

    private function assertGestionar(Policia $u): void
    {
        if (! self::puedeGestionar($u)) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede gestionar los tipos de compensación.');
        }
    }
}
