<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cuándo se editó por última vez el texto de un mensaje general (null = nunca). Se enseña junto al mensaje.
     */
    public function up(): void
    {
        Schema::table('app_mensajes_generales', function (Blueprint $table) {
            $table->timestamp('editado_en')->nullable()->after('autor_id');
        });
    }

    public function down(): void
    {
        Schema::table('app_mensajes_generales', function (Blueprint $table) {
            $table->dropColumn('editado_en');
        });
    }
};
