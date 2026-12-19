<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Notas personales sobre un día de «Mi cuadrante»: cada agente escribe, ve y borra solo las suyas.
 * Varias por día; en el calendario el día lleva una marca y al tocarlo salen todas.
 */
class NotaDiaController extends Controller
{
    public const TABLA = 'app_notas_dia';

    /** Máximo de notas en un mismo día (para que no se convierta en un cajón sin fondo). */
    public const MAX_POR_DIA = 20;

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'texto' => ['required', 'string', 'max:500'],
        ], ['texto.required' => 'Escribe la nota.', 'texto.max' => 'La nota no puede pasar de 500 caracteres.']);
        $uid = (int) $request->user()->id;
        $texto = trim($d['texto']);
        if ($texto === '') {
            return $this->volver($d['fecha'])->withErrors(['texto' => 'Escribe la nota.']);
        }
        if (DB::table(self::TABLA)->where('policia_id', $uid)->where('fecha', $d['fecha'])->count() >= self::MAX_POR_DIA) {
            return $this->volver($d['fecha'])->withErrors(['texto' => 'Ese día ya tiene '.self::MAX_POR_DIA.' notas: borra alguna antes de añadir otra.']);
        }
        DB::table(self::TABLA)->insert(['policia_id' => $uid, 'fecha' => $d['fecha'], 'texto' => $texto, 'created_at' => now(), 'updated_at' => now()]);

        return $this->volver($d['fecha'])->with('status', 'Nota guardada.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $nota = $this->propia($request, $id);
        $d = $request->validate(['texto' => ['required', 'string', 'max:500']],
            ['texto.required' => 'Escribe la nota.', 'texto.max' => 'La nota no puede pasar de 500 caracteres.']);
        DB::table(self::TABLA)->where('id', $id)->update(['texto' => trim($d['texto']), 'updated_at' => now()]);

        return $this->volver((string) $nota->fecha)->with('status', 'Nota actualizada.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $nota = $this->propia($request, $id);
        DB::table(self::TABLA)->where('id', $id)->delete();

        return $this->volver((string) $nota->fecha)->with('status', 'Nota borrada.');
    }

    /**
     * Notas del agente en un mes, por número de día.
     *
     * @return array<int, list<array{id: int, texto: string}>>
     */
    public static function delMes(int $policiaId, string $mes): array
    {
        $out = [];
        DB::table(self::TABLA)->where('policia_id', $policiaId)->where('fecha', 'like', $mes.'-%')
            ->orderBy('fecha')->orderBy('id')->get(['id', 'fecha', 'texto'])
            ->each(function (object $n) use (&$out) {
                $out[(int) substr((string) $n->fecha, 8, 2)][] = ['id' => (int) $n->id, 'texto' => (string) $n->texto];
            });

        return $out;
    }

    /** La nota, si es de quien la pide; si no, 404 (no se dice si existe). */
    private function propia(Request $request, int $id): object
    {
        $nota = DB::table(self::TABLA)->where('id', $id)->where('policia_id', (int) $request->user()->id)->first();
        abort_unless($nota, 404);

        return $nota;
    }

    /** De vuelta a «Mi cuadrante» con ese día abierto. */
    private function volver(string $fecha): RedirectResponse
    {
        $fecha = substr($fecha, 0, 10);

        return redirect()->route('cuadrante', ['mine' => 1, 'mes' => substr($fecha, 0, 7), 'dia' => $fecha]);
    }
}
