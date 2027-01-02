<?php

use App\Support\TextoCifrado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lo escrito en los informes de fin de semana y en las hojas de servicio pasa a guardarse cifrado, también lo que ya había.
 * Un texto cifrado no es JSON: esas columnas pasan a ser de texto. Se puede repetir: lo ya cifrado no se toca.
 */
return new class extends Migration
{
    /** @var array<string, array{json: list<string>, texto: list<string>}> */
    private const COLUMNAS = [
        'app_informes_fin_de_semana' => ['json' => ['turnos'], 'texto' => []],
        'app_hojas_servicio' => ['json' => ['agentes', 'servicios', 'ordenes_ejecutadas'], 'texto' => ['notas']],
        'app_hojas_servicio_previstas' => ['json' => [], 'texto' => ['instruccion']],
    ];

    public function up(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            if ($columnas['json']) {
                Schema::table($tabla, function (Blueprint $t) use ($columnas) {
                    foreach ($columnas['json'] as $columna) {
                        $t->longText($columna)->nullable()->change();
                    }
                });
            }
            $this->convertir($tabla, [...$columnas['json'], ...$columnas['texto']], fn (?string $v) => TextoCifrado::estaCifrado($v) ? $v : TextoCifrado::cifrar($v));
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            $this->convertir($tabla, [...$columnas['json'], ...$columnas['texto']], fn (?string $v) => TextoCifrado::leer($v));
            if ($columnas['json']) {
                Schema::table($tabla, function (Blueprint $t) use ($columnas) {
                    foreach ($columnas['json'] as $columna) {
                        $t->json($columna)->nullable()->change();
                    }
                });
            }
        }
    }

    /** @param  list<string>  $columnas */
    private function convertir(string $tabla, array $columnas, Closure $como): void
    {
        DB::table($tabla)->select(['id', ...$columnas])->chunkById(200, function ($filas) use ($tabla, $columnas, $como) {
            foreach ($filas as $fila) {
                DB::table($tabla)->where('id', $fila->id)->update(array_map($como, array_intersect_key((array) $fila, array_flip($columnas))));
            }
        });
    }
};
