<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Un solo número por agente para todos los turnos extra que tiene por repartir, sean del mes que sean: se queda el último que dijo. */
    public function up(): void
    {
        DB::table('app_turnos_extra_maximos')->where('mes', '<', now()->format('Y-m'))->delete();
        DB::table('app_turnos_extra_maximos')->orderByDesc('actualizado_en')->orderByDesc('id')->get()->groupBy('policia_id')
            ->each(fn ($filas) => DB::table('app_turnos_extra_maximos')->whereIn('id', $filas->skip(1)->pluck('id'))->delete());

        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->unique('policia_id'));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropUnique(['policia_id', 'mes']));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropColumn('mes'));
    }

    public function down(): void
    {
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->string('mes', 7)->default(now()->addMonth()->format('Y-m'))->after('policia_id'));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->unique(['policia_id', 'mes']));
        Schema::table('app_turnos_extra_maximos', fn (Blueprint $t) => $t->dropUnique(['policia_id']));
    }
};
