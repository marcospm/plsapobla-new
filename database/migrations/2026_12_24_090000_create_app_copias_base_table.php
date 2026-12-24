<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Historial de las copias de la base en Google Drive, para avisar al administrador si dejan de hacerse. */
    public function up(): void
    {
        Schema::create('app_copias_base', function (Blueprint $t) {
            $t->id();
            $t->dateTime('hecha_en')->index();
            $t->boolean('ok');
            $t->string('archivo', 100)->nullable();
            $t->unsignedBigInteger('bytes')->nullable();
            $t->unsignedInteger('tablas')->nullable();
            $t->unsignedBigInteger('filas')->nullable();
            $t->string('detalle', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_copias_base');
    }
};
