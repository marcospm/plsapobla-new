<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notificaciones al móvil: los móviles que ha activado cada agente y las claves con las que la app firma los envíos
     * (una sola fila; se crean solas la primera vez y la privada se guarda cifrada con APP_KEY).
     */
    public function up(): void
    {
        Schema::create('app_push_moviles', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->index();
            $t->char('huella', 64)->unique();
            $t->text('endpoint');
            $t->string('p256dh', 200);
            $t->string('auth', 100);
            $t->string('nombre', 100);
            $t->dateTime('creado_en');
        });
        Schema::create('app_push_claves', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->string('publica', 200);
            $t->text('privada');
            $t->dateTime('creado_en');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_push_moviles');
        Schema::dropIfExists('app_push_claves');
    }
};
