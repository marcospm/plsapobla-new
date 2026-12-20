<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link para compartir «Mi cuadrante» (familia…): uno por agente, con un PIN que pone y cambia él.
     */
    public function up(): void
    {
        Schema::create('app_cuadrante_enlaces', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->unique();
            $t->string('token', 64)->unique();
            $t->string('pin_hash');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cuadrante_enlaces');
    }
};
