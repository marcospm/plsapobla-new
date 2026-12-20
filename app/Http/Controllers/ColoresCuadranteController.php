<?php

namespace App\Http\Controllers;

use App\Support\ColoresCuadrante;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** El agente elige (o vuelve a dejar como estaban) los colores de su cuadrante desde la leyenda. Solo los ve él. */
class ColoresCuadranteController extends Controller
{
    public function guardar(Request $request): JsonResponse
    {
        $data = $request->validate([
            'clave' => ['nullable', Rule::in(array_keys(ColoresCuadrante::ELEMENTOS))],
            'color' => ['nullable', 'string', 'regex:/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/'],
            'todos' => ['nullable', 'boolean'],
        ]);
        $user = $request->user();
        if ($request->boolean('todos')) {
            $user->forceFill(['colores_cuadrante' => null])->save();
        } elseif (! empty($data['clave'])) {
            ColoresCuadrante::guardar($user, $data['clave'], $data['color'] ?? null);
        } else {
            abort(422);
        }
        $user->refresh();

        return response()->json([
            'css' => ColoresCuadrante::css($user),
            'colores' => collect(ColoresCuadrante::ELEMENTOS)->keys()->mapWithKeys(fn ($k) => [$k => ColoresCuadrante::color($user, $k)]),
        ]);
    }
}
