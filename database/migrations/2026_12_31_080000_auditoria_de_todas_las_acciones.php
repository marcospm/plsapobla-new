<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Auditoría guarda todas las acciones: si salió bien, desde dónde, y el administrador que actuaba como el agente. */
    public function up(): void
    {
        Schema::table('app_auditoria', function (Blueprint $t) {
            $t->string('resultado', 20)->nullable();
            $t->unsignedBigInteger('impersonador_id')->nullable()->index();
            $t->string('ip', 45)->nullable();
            $t->string('dispositivo')->nullable();
            $t->index('actor_id');
            $t->index('objetivo_id');
            $t->index('accion');
        });
    }

    public function down(): void
    {
        Schema::table('app_auditoria', function (Blueprint $t) {
            $t->dropIndex(['actor_id']);
            $t->dropIndex(['objetivo_id']);
            $t->dropIndex(['accion']);
            $t->dropIndex(['impersonador_id']);
            $t->dropColumn(['resultado', 'impersonador_id', 'ip', 'dispositivo']);
        });
    }
};
