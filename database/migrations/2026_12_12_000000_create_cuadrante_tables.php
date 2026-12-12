<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tablas de la aplicación en MySQL (antes en el Postgres de Supabase).
 * Los ids de casi todas las tablas los calcula la app (Ausencias::siguienteId), por eso no dependen del autoincremento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('policias', function (Blueprint $t) {
            $t->id();
            $t->string('username', 60);
            $t->string('password')->nullable();
            $t->string('nombre')->nullable();
            $t->string('numero_interno', 20)->nullable();
            $t->string('numero_autonomica', 20)->nullable();
            $t->string('categoria', 40)->nullable();
            // JSON (["ROLE_POLICIA",…]) o el literal de Postgres ({ROLE_POLICIA,…}) si se copia tal cual de Supabase.
            $t->text('roles')->nullable();
            $t->unsignedBigInteger('depende_de_id')->nullable()->index();
            $t->integer('grupo')->nullable()->index();
            $t->date('fecha_antiguedad')->nullable();
            $t->boolean('en_practicas')->default(false);
            $t->integer('dias_compensacion')->nullable();
            $t->integer('dias_ap_defecto')->nullable();
            $t->integer('dias_por_bloque')->nullable();
            $t->integer('bloques_anuales_defecto')->nullable();
            $t->boolean('activo')->default(true);
            $t->boolean('eliminado')->default(false);
            $t->string('email')->nullable();
            $t->string('telegram_chat_id', 64)->nullable();
            $t->dateTime('ultimo_login')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('cuadrante_app_state', function (Blueprint $t) {
            $t->unsignedInteger('id')->primary();
            $t->json('payload')->default(new Expression('(JSON_OBJECT())'));
            $t->dateTime('updated_at')->nullable();
        });
        DB::table('cuadrante_app_state')->insert(['id' => 1, 'payload' => '{}', 'updated_at' => now()]);

        Schema::create('app_cuadrantes', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->index();
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
            $t->json('orden_turnos')->default(new Expression('(JSON_ARRAY())'));
            $t->string('orden_turnos_label')->nullable();
            $t->integer('fase_offset')->default(0);
            $t->unsignedBigInteger('grupo_id')->nullable();
            $t->string('turno_fijo', 40)->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_cuadrante_dias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cuadrante_id')->constrained('app_cuadrantes')->cascadeOnDelete();
            $t->date('fecha')->index();
            $t->string('tipo', 40);
            $t->string('tipo_anterior', 40)->nullable();
            $t->string('turno', 40)->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->index(['cuadrante_id', 'fecha']);
            // En MySQL un UNIQUE admite varios NULL: equivale al índice parcial «where turno is not null».
            $t->unique(['cuadrante_id', 'fecha', 'turno']);
        });

        // Solicitudes con fecha y turno (AP y compensación).
        foreach (['app_solicitudes_ap', 'app_solicitudes_compensacion'] as $tabla) {
            Schema::create($tabla, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('solicitante_id')->index();
                $t->date('fecha');
                $t->string('turno', 40);
                $t->text('motivo')->nullable();
                $t->string('estado', 40);
                $this->resolucion($t);
                $t->dateTime('aplicada_en')->nullable();
            });
        }

        Schema::create('app_solicitudes_baja', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('solicitante_id')->index();
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
            $t->text('motivo')->nullable();
            $t->string('estado', 40);
            $this->resolucion($t);
            $t->dateTime('aplicada_en')->nullable();
        });

        Schema::create('app_solicitudes_vacaciones', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('solicitante_id')->index();
            $t->integer('anio');
            $t->integer('mes');
            $t->integer('decena')->nullable();
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
            $t->integer('dias_bloque')->nullable();
            $t->string('estado', 40);
            $this->resolucion($t);
            $t->dateTime('aplicada_en')->nullable();
        });

        foreach (['app_solicitudes_vestuario', 'app_solicitudes_armamento'] as $tabla) {
            Schema::create($tabla, function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('solicitante_id')->index();
                $t->date('fecha');
                $t->json('lineas')->default(new Expression('(JSON_ARRAY())'));
                $t->text('observaciones')->nullable();
                $t->boolean('firmado_agente')->default(false);
                $t->dateTime('firmado_en')->nullable();
                $t->string('estado', 40);
                $this->resolucion($t, cancelacion: false);
            });
        }

        Schema::create('app_solicitudes_cambio', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('solicitante_id')->index();
            $t->unsignedBigInteger('destinatario_id')->index();
            $t->date('fecha_solicitante');
            $t->string('turno_solicitante', 40);
            $t->date('fecha_destinatario');
            $t->string('turno_destinatario', 40);
            $t->string('tipo', 40)->default('intercambio');
            $t->text('motivo')->nullable();
            $t->string('estado', 40);
            $t->dateTime('creado_en')->nullable();
            $t->dateTime('aceptada_destinatario_en')->nullable();
            $t->dateTime('aprobacion_supervisor_solicitante_en')->nullable();
            $t->unsignedBigInteger('aprobacion_supervisor_solicitante_por_id')->nullable();
            $t->dateTime('aprobacion_supervisor_destinatario_en')->nullable();
            $t->unsignedBigInteger('aprobacion_supervisor_destinatario_por_id')->nullable();
            $t->dateTime('rechazada_en')->nullable();
            $t->unsignedBigInteger('rechazada_por_id')->nullable();
            $t->text('motivo_rechazo')->nullable();
            $t->dateTime('aplicada_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_solicitudes_prolongacion', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('solicitante_id')->index();
            $t->unsignedBigInteger('creado_por_id');
            $t->date('fecha')->index();
            $t->string('turno', 40)->nullable();
            $t->integer('minutos');
            $t->text('motivo')->nullable();
            $t->boolean('cuenta_para_prioridad')->default(true);
            $t->string('origen', 40)->default('solicitud');
            $t->string('estado', 40)->index();
            $this->resolucion($t);
            $t->dateTime('cancelada_en')->nullable();
            $t->dateTime('aplicada_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
        });

        Schema::create('app_especialidades', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 60)->unique();
            $t->string('nombre');
            $t->text('descripcion')->nullable();
            $t->boolean('activo')->default(true);
            $t->dateTime('creado_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_especialidades_asignacion', function (Blueprint $t) {
            $t->id();
            $t->foreignId('especialidad_id')->constrained('app_especialidades')->cascadeOnDelete();
            $t->unsignedBigInteger('policia_id')->index();
            $t->dateTime('asignado_en')->nullable();
            $t->unsignedBigInteger('asignado_por_id')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->unique(['especialidad_id', 'policia_id']);
        });

        Schema::create('app_solicitudes_turno_especifico', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('especialidad_id')->index();
            $t->unsignedBigInteger('solicitante_id')->index();
            $t->unsignedBigInteger('creado_por_id');
            $t->date('fecha')->index();
            $t->integer('minutos');
            $t->text('motivo')->nullable();
            $t->boolean('cuenta_para_prioridad')->default(true);
            $t->text('motivo_no_prioridad')->nullable();
            $t->string('origen', 40)->default('solicitud');
            $t->string('estado', 40)->index();
            $this->resolucion($t);
            $t->dateTime('cancelada_en')->nullable();
            $t->dateTime('aplicada_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
        });

        Schema::create('app_vacantes', function (Blueprint $t) {
            $t->id();
            $t->date('fecha');
            $t->string('turno', 40);
            $t->unsignedBigInteger('solicitud_ap_id')->nullable();
            $t->unsignedBigInteger('solicitud_baja_id')->nullable();
            $t->unsignedBigInteger('solicitud_vacaciones_id')->nullable();
            $t->text('motivo')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->unsignedBigInteger('policia_asignado_id')->nullable();
            $t->unsignedBigInteger('asignado_por_id')->nullable();
            $t->dateTime('asignado_en')->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->dateTime('inscripcion_hasta')->nullable();
            $t->json('inscripciones')->default(new Expression('(JSON_ARRAY())'));
            $t->json('prioridad_snapshot')->nullable();
            $t->boolean('sin_limite_plazas')->default(false);
            $t->boolean('cubierto_manual')->default(false);
            $t->boolean('urgente')->default(false);
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->index(['fecha', 'turno']);
        });

        Schema::create('app_puntos', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('categoria', 60)->nullable();
            $t->string('color', 20)->nullable();
            $t->string('latitud', 40)->nullable();
            $t->string('longitud', 40)->nullable();
            $t->text('direccion')->nullable();
            $t->text('descripcion')->nullable();
            $t->json('recorrido')->nullable();
            $t->boolean('activo')->default(true);
            $t->dateTime('creado_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_cuotas', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id');
            $t->integer('anio');
            $t->integer('dias_ap')->default(0);
            $t->integer('dias_vacaciones')->default(0);
            $t->unsignedBigInteger('rev')->default(1);
            $t->unique(['policia_id', 'anio']);
        });

        Schema::create('app_hojas_servicio', function (Blueprint $t) {
            $t->id();
            $t->date('fecha');
            $t->string('turno', 40);
            $t->json('agentes')->default(new Expression('(JSON_ARRAY())'));
            $t->json('servicios')->default(new Expression('(JSON_ARRAY())'));
            $t->json('ordenes_ejecutadas')->default(new Expression('(JSON_ARRAY())'));
            $t->text('notas')->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('actualizado_por_id')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->index(['fecha', 'turno']);
        });

        Schema::create('app_hojas_horas_extra', function (Blueprint $t) {
            $t->id();
            $t->string('origen', 40);
            $t->unsignedBigInteger('referencia_id');
            $t->unsignedBigInteger('policia_id');
            $t->date('fecha')->nullable();
            $t->date('fecha_fin')->nullable();
            $t->string('turno', 40)->nullable();
            $t->string('municipio')->nullable();
            $t->string('hora_inicio', 10)->nullable();
            $t->string('hora_fin', 10)->nullable();
            $t->text('motivo_turno')->nullable();
            $t->json('datos')->default(new Expression('(JSON_OBJECT())'));
            $t->string('estado', 40);
            $t->dateTime('enviada_en')->nullable();
            $t->dateTime('procesada_en')->nullable();
            $t->unsignedBigInteger('procesada_por_id')->nullable();
            $t->dateTime('creado_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->unique(['origen', 'referencia_id', 'policia_id']);
        });

        Schema::create('app_informes_fin_de_semana', function (Blueprint $t) {
            $t->id();
            $t->string('nombre')->nullable();
            $t->string('idioma', 5)->default('ca');
            $t->date('fecha_ref');
            $t->date('fecha_viernes')->unique();
            $t->date('fecha_domingo');
            $t->date('fecha_elaboracion')->nullable();
            $t->string('hora_elaboracion', 10)->nullable();
            $t->unsignedBigInteger('redactor_id')->nullable();
            $t->json('turnos')->default(new Expression('(JSON_OBJECT())'));
            $t->dateTime('creado_en')->nullable();
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('actualizado_por_id')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_policia_tutor', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('policia_id')->index();
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
            $t->string('hora_inicio', 10);
            $t->string('hora_fin', 10);
            $t->dateTime('creado_en')->nullable();
            $t->dateTime('actualizado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_notificaciones', function (Blueprint $t) {
            $t->string('id', 100)->primary();
            $t->unsignedBigInteger('user_id');
            $t->string('type', 40)->nullable();
            $t->string('priority', 40)->nullable();
            $t->text('message');
            $t->string('hash')->nullable();
            $t->dateTime('created_at')->useCurrent();
            $t->boolean('read')->default(false);
            $t->dateTime('read_at')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
            $t->index(['user_id', 'read']);
        });

        Schema::create('app_sugerencias', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('autor_id')->index();
            $t->text('mensaje');
            $t->json('destinatario_ids')->default(new Expression('(JSON_ARRAY())'));
            $t->json('lecturas')->default(new Expression('(JSON_OBJECT())'));
            $t->dateTime('creado_en')->nullable()->index();
            $t->dateTime('actualizado_en')->nullable();
            $t->dateTime('editado_en')->nullable();
            $t->unsignedBigInteger('rev')->default(1);
        });

        Schema::create('app_auditoria', function (Blueprint $t) {
            $t->id();
            $t->dateTime('creado_en')->useCurrent()->index();
            $t->string('accion', 80);
            $t->unsignedBigInteger('actor_id')->nullable();
            $t->string('actor_label')->nullable();
            $t->unsignedBigInteger('objetivo_id')->nullable();
            $t->string('objetivo_label')->nullable();
            $t->text('resumen')->nullable();
            $t->text('detalle')->nullable();
            $t->string('canal', 40)->default('app');
        });

        Schema::create('turnos_municipales', function (Blueprint $t) {
            $t->id();
            $t->string('municipio');
            $t->integer('plazas')->nullable();
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
            $t->string('hora_inicio', 10);
            $t->string('hora_fin', 10);
            $t->text('detalle')->nullable();
            $t->boolean('activo')->default(true);
            $t->dateTime('inscripcion_hasta')->nullable();
            $t->dateTime('cubierto_en')->nullable();
            $t->json('prioridad_snapshot')->nullable();
            $t->boolean('urgente')->default(false);
            $t->unsignedBigInteger('creado_por_id')->nullable();
            $t->dateTime('creado_en')->useCurrent();
            $t->index(['activo', 'fecha_inicio']);
        });

        Schema::create('turnos_municipales_inscripciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('turno_municipal_id')->constrained('turnos_municipales')->cascadeOnDelete();
            $t->unsignedBigInteger('policia_id')->index();
            $t->string('estado', 40)->default('inscrito');
            $t->dateTime('inscrito_en')->useCurrent();
            $t->unsignedBigInteger('asignado_por_id')->nullable();
            $t->dateTime('asignado_en')->nullable();
            $t->unique(['turno_municipal_id', 'policia_id'], 'tm_insc_turno_policia_unique');
        });

        Schema::create('ordenes_servicio', function (Blueprint $t) {
            $t->id();
            $t->string('titulo');
            $t->date('fecha')->index();
            $t->text('descripcion')->nullable();
            $t->string('archivo_nombre');
            $t->string('storage_path');
            $t->unsignedBigInteger('subido_por_id')->nullable();
            $t->dateTime('creado_en')->useCurrent();
        });

        // Bloqueos de una transacción (sustituye a pg_advisory_xact_lock): ver App\Support\Bloqueo.
        Schema::create('app_bloqueos', function (Blueprint $t) {
            $t->char('clave', 40)->primary();
        });

        Schema::create('cache', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->mediumText('value');
            $t->bigInteger('expiration')->index();
        });

        Schema::create('cache_locks', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->string('owner');
            $t->bigInteger('expiration')->index();
        });
    }

    /** Columnas comunes de aprobación, rechazo y cancelación. */
    private function resolucion(Blueprint $t, bool $cancelacion = true): void
    {
        $t->dateTime('creado_en')->nullable();
        $t->dateTime('aprobada_en')->nullable();
        $t->unsignedBigInteger('aprobada_por_id')->nullable();
        $t->dateTime('rechazada_en')->nullable();
        $t->unsignedBigInteger('rechazada_por_id')->nullable();
        $t->text('motivo_rechazo')->nullable();
        if ($cancelacion) {
            $t->text('motivo_cancelacion')->nullable();
        }
        $t->unsignedBigInteger('rev')->default(1);
    }

    public function down(): void
    {
        foreach ([
            'cache_locks', 'cache', 'app_bloqueos', 'ordenes_servicio', 'turnos_municipales_inscripciones', 'turnos_municipales',
            'app_auditoria', 'app_sugerencias', 'app_notificaciones', 'app_policia_tutor', 'app_informes_fin_de_semana',
            'app_hojas_horas_extra', 'app_hojas_servicio', 'app_cuotas', 'app_puntos', 'app_vacantes',
            'app_solicitudes_turno_especifico', 'app_especialidades_asignacion', 'app_especialidades',
            'app_solicitudes_prolongacion', 'app_solicitudes_cambio', 'app_solicitudes_armamento', 'app_solicitudes_vestuario',
            'app_solicitudes_vacaciones', 'app_solicitudes_baja', 'app_solicitudes_compensacion', 'app_solicitudes_ap',
            'app_cuadrante_dias', 'app_cuadrantes', 'cuadrante_app_state', 'policias',
        ] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
