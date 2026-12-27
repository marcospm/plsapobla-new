<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Avisos de AEMET que afectan a sa Pobla (fechas en UTC) y quién los ha marcado como leídos. */
    public function up(): void
    {
        Schema::create('app_avisos_aemet', function (Blueprint $t) {
            $t->id();
            $t->string('clave', 100)->unique();
            $t->string('nivel', 10);
            $t->string('fenomeno', 80);
            $t->text('descripcion');
            $t->dateTime('desde');
            $t->dateTime('hasta')->index();
            $t->boolean('vigente')->default(true);
        });
        Schema::create('app_avisos_aemet_leidos', function (Blueprint $t) {
            $t->unsignedBigInteger('aviso_id');
            $t->unsignedBigInteger('policia_id');
            $t->primary(['aviso_id', 'policia_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_avisos_aemet_leidos');
        Schema::dropIfExists('app_avisos_aemet');
    }
};
