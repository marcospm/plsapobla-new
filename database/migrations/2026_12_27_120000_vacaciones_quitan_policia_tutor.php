<?php

use App\Services\PoliciaTutorService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * No se puede estar de vacaciones y de policía tutor el mismo día: al aprobar unas vacaciones se quitan esos días de
 * tutor y se apuntan en la solicitud (tutor_quitado), para devolverlos si se cancelan. Se aplica también a las
 * vacaciones ya aprobadas que aún no han terminado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('app_solicitudes_vacaciones', 'tutor_quitado')) {
            Schema::table('app_solicitudes_vacaciones', function (Blueprint $table) {
                $table->json('tutor_quitado')->nullable();
            });
        }
        DB::transaction(function () {
            foreach (DB::table('app_solicitudes_vacaciones')->where('estado', 'aprobada')->where('fecha_fin', '>=', now()->toDateString())->orderBy('id')->pluck('id') as $id) {
                app(PoliciaTutorService::class)->quitarPorVacaciones((int) $id);
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_solicitudes_vacaciones', function (Blueprint $table) {
            $table->dropColumn('tutor_quitado');
        });
    }
};
