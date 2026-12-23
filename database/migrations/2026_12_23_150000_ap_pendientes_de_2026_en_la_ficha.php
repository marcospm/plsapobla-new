<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Relación de AP que quedan de 2026 (número interno => días), entregada el 23/12/2026. Los demás, ninguno. */
    private const PENDIENTES = ['20' => 3, '21' => 4, '62' => 4, '68' => 2, '75' => 1, '77' => 2, '78' => 2, '80' => 1];

    /**
     * AP que arrastra cada policía de 2026, que la app no llevaba. ap_arrastrados es el total: los pendientes de la relación
     * más los que ya constan como gastados, para que lo que queda sea justo lo de la relación. Sin fecha límite propia,
     * vale la general (config app.ap_arrastrados_hasta).
     */
    public function up(): void
    {
        Schema::table('policias', function (Blueprint $t) {
            $t->unsignedSmallInteger('ap_arrastrados')->default(0);
            $t->date('ap_arrastrados_hasta')->nullable();
        });
        $gastados = DB::table('app_solicitudes_ap')->whereIn('estado', ['pendiente_aprobacion', 'aprobada'])
            ->where(fn ($q) => $q->where('anio', 2026)->orWhere(fn ($o) => $o->whereNull('anio')->whereBetween('fecha', ['2026-01-01', '2026-12-31'])))
            ->selectRaw('solicitante_id, count(*) as n')->groupBy('solicitante_id')->pluck('n', 'solicitante_id');
        foreach (DB::table('policias')->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get(['id', 'numero_interno']) as $p) {
            $total = (self::PENDIENTES[trim((string) $p->numero_interno)] ?? 0) + (int) ($gastados[$p->id] ?? 0);
            if ($total > 0) {
                DB::table('policias')->where('id', $p->id)->update(['ap_arrastrados' => $total]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('policias', fn (Blueprint $t) => $t->dropColumn(['ap_arrastrados', 'ap_arrastrados_hasta']));
    }
};
