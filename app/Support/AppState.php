<?php

namespace App\Support;

use App\Models\Policia;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Acceso a cuadrante_app_state.payload (fila id=1): meta, reglas y configuración.
 * Se lee una sola vez por petición.
 */
class AppState
{
    /** Módulos del inicio (id => [etiqueta, grupo, solo]). Igual que DASHBOARD_MODULOS. */
    public const MODULOS = [
        'cuadrante' => ['Ver cuadrante', 'Cuadrante', null],
        'miCuadrante' => ['Mi cuadrante', 'Cuadrante', null],
        'perfil' => ['Mi perfil', 'Mi cuenta', null],
        'notificaciones' => ['Mis notificaciones', 'Mi cuenta', null],
        'cambios' => ['Cambios de turno', 'Permisos y cambios', null],
        'ap' => ['AP', 'Permisos y cambios', null],
        'bajas' => ['Bajas', 'Permisos y cambios', null],
        'compensacion' => ['Días de compensación', 'Permisos y cambios', null],
        'vacaciones' => ['Vacaciones', 'Permisos y cambios', null],
        'permisos' => ['Permisos', 'Permisos y cambios', null],
        'prolongacion' => ['Prolongación', 'Refuerzos y horas', null],
        'turnosEspecificos' => ['Horas de servicios especiales', 'Refuerzos y horas', null],
        'turnosExtra' => ['Turnos extra', 'Refuerzos y horas', null],
        'prioridadExtra' => ['Cómputo actual horas extra', 'Refuerzos y horas', null],
        'hojasServicio' => ['Hojas de servicio', 'Documentación e informes', null],
        'ordenesServicio' => ['Órdenes de servicio', 'Documentación e informes', null],
        'informeFinDeSemana' => ['Informe de fin de semana', 'Documentación e informes', null],
        'reportes' => ['Reportes', 'Documentación e informes', null],
        'mapa' => ['Mapa policial', 'Documentación e informes', null],
        'normativa' => ['Normativa', 'Documentación e informes', null],
        'vestuario' => ['Vestuario', 'Material y buzón', null],
        'armamento' => ['Armamento', 'Material y buzón', null],
        'sugerencias' => ['Buzón de sugerencias', 'Material y buzón', null],
        'guias' => ['Guías de uso', 'Ayuda', null],
        'otros' => ['Otros', 'Ayuda', null],
        'historialCambios' => ['Historial de cambios de turno', 'Consultas e informes', 'mando'],
        'auditoria' => ['Auditoría', 'Consultas e informes', 'admin'],
        'policias' => ['Policías', 'Personal y cuadrante', 'admin'],
        'especialidades' => ['Especialidades', 'Personal y cuadrante', 'admin'],
        'cuadrantes' => ['Cuadrantes', 'Personal y cuadrante', 'admin'],
        'configuraciones' => ['Configuraciones', 'Configuración y sistema', 'admin'],
        'configuracionWeb' => ['Configuración web', 'Configuración y sistema', 'admin'],
    ];

    /** Módulos que por ahora no salen nunca en el inicio ni en Configuraciones (aunque estén encendidos). */
    public const OCULTOS = ['mapa', 'configuracionWeb'];

    private const VISIBLES_DEFECTO = ['guias', 'sugerencias', 'informeFinDeSemana', 'ordenesServicio', 'auditoria'];

    private ?array $payload = null;

    public function payload(): array
    {
        if ($this->payload === null) {
            try {
                $raw = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
                $this->payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            } catch (Throwable $e) {
                report($e);
                $this->payload = [];
            }
        }

        return $this->payload;
    }

    public function meta(): array
    {
        return (array) ($this->payload()['meta'] ?? []);
    }

    public function rules(): array
    {
        return (array) ($this->meta()['rules'] ?? []);
    }

    /** ¿El inicio muestra este acceso? (dashboardModuloVisible) */
    public function moduloVisible(string $id): bool
    {
        if ($id === 'configuraciones') {
            return true;
        }
        $mods = $this->rules()['dashboard']['modulos'] ?? null;
        if (is_array($mods) && is_bool($mods[$id] ?? null)) {
            return $mods[$id];
        }

        return in_array($id, self::VISIBLES_DEFECTO, true);
    }

    /** ¿Un agente ve este botón en Inicio? Activado en Configuraciones y no oculto siempre (OCULTOS). */
    public function botonVisibleEnInicio(string $id): bool
    {
        return ! in_array($id, self::OCULTOS, true) && $this->moduloVisible($id);
    }

    /**
     * Modifica el payload con la fila bloqueada (evita pisar cambios simultáneos). $fn recibe el payload
     * por referencia.
     */
    public function actualizar(Policia $u, callable $fn): array
    {
        $nuevo = ComoUsuario::run($u, function () use ($fn) {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            $fn($payload);
            DB::table('cuadrante_app_state')->updateOrInsert(['id' => 1], ['payload' => json_encode($payload, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return $payload;
        });
        $this->payload = $nuevo;

        return $nuevo;
    }
}
