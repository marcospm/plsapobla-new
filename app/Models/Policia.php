<?php

namespace App\Models;

use App\Services\CuadranteAdminService;
use App\Support\Reglas;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Agente de la plantilla (tabla `policias`). La contraseña de acceso es el hash bcrypt de `password`.
 */
class Policia extends Authenticatable
{
    protected $table = 'policias';

    public $timestamps = false;

    /** La tabla no tiene columna remember_token. */
    protected $rememberTokenName = '';

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'eliminado' => 'boolean',
            'en_practicas' => 'boolean',
            'grupo' => 'integer',
        ];
    }

    /** Roles normalizados (ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_POLICIA…), como en la app original. */
    public function roles(): array
    {
        $raw = $this->getAttributes()['roles'] ?? null;
        if (is_string($raw) && preg_match('/^\s*\{(.*)\}\s*$/s', $raw, $m)) {
            // Literal de Postgres «{ROLE_POLICIA,ROLE_ADMIN}», tal como queda si se copia la columna desde Supabase.
            $list = $m[1] === '' ? [] : array_map(fn ($x) => stripcslashes(trim($x, " \t\"")), str_getcsv($m[1], ',', '"', '\\'));
        } elseif (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : (str_contains($raw, ',') ? explode(',', $raw) : [$raw]);
        } else {
            $list = is_array($raw) ? $raw : [];
        }

        $alias = [
            'admin' => 'ROLE_ADMIN',
            'role_admin' => 'ROLE_ADMIN',
            'supervisor' => 'ROLE_SUPERVISOR',
            'role_supervisor' => 'ROLE_SUPERVISOR',
            'policia' => 'ROLE_POLICIA',
            'usuario' => 'ROLE_POLICIA',
            'role_policia' => 'ROLE_POLICIA',
            'vestuario' => 'ROLE_RESPONSABLE_VESTUARIO',
            'role_responsable_vestuario' => 'ROLE_RESPONSABLE_VESTUARIO',
            'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO',
            'role_responsable_armamento' => 'ROLE_RESPONSABLE_ARMAMENTO',
            'jefe_policia' => 'ROLE_JEFE_POLICIA',
            'role_jefe_policia' => 'ROLE_JEFE_POLICIA',
            'tutor' => 'ROLE_POLICIA_TUTOR',
            'policia_tutor' => 'ROLE_POLICIA_TUTOR',
            'role_policia_tutor' => 'ROLE_POLICIA_TUTOR',
        ];

        $out = [];
        foreach ($list as $r) {
            $key = trim((string) $r);
            if ($key === '') {
                continue;
            }
            $out[$alias[strtolower($key)] ?? $key] = true;
        }

        return array_keys($out);
    }

    /** Valor para guardar en policias.roles: lista JSON. */
    public static function rolesParaBd(array $roles): string
    {
        return json_encode(array_values(array_unique(array_map('strval', $roles))));
    }

    /** Condición SQL para dejar fuera la cuenta técnica «admin» (como esCuentaAdmin()); $alias, el de la tabla policias en un join («p.»). */
    public static function sqlSinCuentaAdmin(string $alias = ''): string
    {
        return implode(' and ', array_map(fn (string $col) => "lower(trim(coalesce({$alias}{$col},''))) <> 'admin'", ['username', 'numero_interno', 'nombre']));
    }

    /** Solo agentes de verdad: sin la cuenta técnica «admin». */
    public function scopeSinCuentaAdmin(Builder $q): void
    {
        $q->whereRaw('('.self::sqlSinCuentaAdmin().')');
    }

    /** La cuenta técnica «admin», que no es un agente: lo dice su usuario, su número o su nombre. */
    public function esCuentaAdmin(): bool
    {
        return in_array('admin', array_map(fn ($v) => strtolower(trim((string) $v)), [$this->username, $this->numero_interno, $this->nombre]), true);
    }

    public function isAdmin(): bool
    {
        return in_array('ROLE_ADMIN', $this->roles(), true);
    }

    public function isSupervisor(): bool
    {
        return in_array('ROLE_SUPERVISOR', $this->roles(), true);
    }

    /**
     * Rol «Jefe de policía». De momento solo adapta «Mi cuadrante» a quien no tiene cuadrante propio: toca un día y ve
     * quién trabaja. No da permiso para aprobar ni gestionar nada.
     */
    public function esJefePolicia(): bool
    {
        return in_array('ROLE_JEFE_POLICIA', $this->roles(), true);
    }

    /**
     * Administrador o «Responsable del cuadrante» (Configuraciones): lleva la gestión general (pedir y aprobar
     * en nombre de otros, también lo suyo). El supervisor no aprueba nada: solo ve los cambios de turno de todos.
     */
    public function gestionaCuadrante(): bool
    {
        return CuadranteAdminService::puedeAjustar($this);
    }

    /** Está en la lista «Responsables del cuadrante» de Configuraciones (el admin gestiona el cuadrante sin estar). */
    public function esResponsableCuadrante(): bool
    {
        return in_array((int) $this->id, app(Reglas::class)->ajustadoresCuadrante(), true);
    }

    /**
     * Agentes de los que es responsable («Depende de» en su ficha). De ellos ve, solo para leer, los AP, bajas, compensación,
     * vacaciones, permisos, prolongaciones y horas de servicios especiales. No da permiso para aprobar nada.
     *
     * @return list<int>
     */
    public function idsACargo(): array
    {
        return once(fn () => self::query()->where('depende_de_id', $this->id)->where('id', '!=', $this->id)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->pluck('id')->map(fn ($id) => (int) $id)->all());
    }

    /** Ve las solicitudes de ese agente solo para leer: es su responsable y no gestiona el cuadrante (quien lo gestiona ya las lleva). */
    public function soloLeeLasDe(int $agenteId): bool
    {
        return ! $this->gestionaCuadrante() && in_array($agenteId, $this->idsACargo(), true);
    }

    public function etiqueta(): string
    {
        return (string) ($this->numero_interno ?: $this->username);
    }

    /** Datos de Mi perfil que el agente aún tiene que rellenar: clave => nombre que se le enseña. */
    public const DATOS_PERFIL_PENDIENTES = ['email' => 'Email', 'fecha_antiguedad' => 'Antigüedad'];

    /**
     * Datos de Mi perfil que faltan: el email (sin él no puede recuperar la contraseña) y la fecha de antigüedad
     * (sin ella pierde el desempate de horas extra y de vacaciones).
     *
     * @return array<string, string>
     */
    public function datosPerfilPendientes(): array
    {
        return array_filter(self::DATOS_PERFIL_PENDIENTES, fn (string $nombre, string $campo) => trim((string) $this->getAttribute($campo)) === '', ARRAY_FILTER_USE_BOTH);
    }
}
