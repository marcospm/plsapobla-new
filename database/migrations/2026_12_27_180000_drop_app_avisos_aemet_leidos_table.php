<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Los avisos de AEMET son ya notificaciones normales: lo leído se guarda en app_notificaciones. */
    public function up(): void
    {
        Schema::dropIfExists('app_avisos_aemet_leidos');
    }

    public function down(): void
    {
        Schema::create('app_avisos_aemet_leidos', function (Blueprint $t) {
            $t->unsignedBigInteger('aviso_id');
            $t->unsignedBigInteger('policia_id');
            $t->primary(['aviso_id', 'policia_id']);
        });
    }
};
