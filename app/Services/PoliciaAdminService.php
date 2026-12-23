<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Alta, edición y baja lógica de policías (policia.js), cuotas del año y contraseña de acceso.
 * Solo el administrador.
 */
class PoliciaAdminService
{
    public const CATEGORIAS = ['Policía', 'Oficial', 'Subinspector'];

    public const ROLES = ['ROLE_POLICIA' => 'Usuario', 'ROLE_SUPERVISOR' => 'Supervisor', 'ROLE_ADMIN' => 'Administrador', 'ROLE_JEFE_POLICIA' => 'Jefe de policía', 'ROLE_POLICIA_TUTOR' => 'Policía tutor'];

    /** Roles que se gestionan desde Configuraciones y se conservan al editar la ficha. */
    private const ROLES_CONFIG = ['ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO'];

    public function __construct(private Reglas $reglas, private Ausencias $ausencias) {}

    private function assertAdmin(Policia $u): void
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar policías.');
        }
    }

    /** Roles en el orden estable Usuario → Supervisor → Admin (+ extras). Todo policía es Usuario. */
    public static function roles(array $marcados, array $anteriores = []): array
    {
        $sel = array_intersect(array_keys(self::ROLES), $marcados);
        $out = ['ROLE_POLICIA'];
        foreach (['ROLE_SUPERVISOR', 'ROLE_ADMIN', 'ROLE_JEFE_POLICIA', 'ROLE_POLICIA_TUTOR'] as $r) {
            if (in_array($r, $sel, true)) {
                $out[] = $r;
            }
        }
        foreach (self::ROLES_CONFIG as $r) {
            if (in_array($r, $anteriores, true)) {
                $out[] = $r;
            }
        }

        return $out;
    }

    private static function entero(mixed $v, int $min, int $max, ?string $etiqueta): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^-?\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            throw new ErrorNegocio(($etiqueta ?? 'Valor').": debe estar entre {$min} y {$max}.");
        }

        return (int) $v;
    }

    /** @return int id del policía */
    public function guardar(Policia $u, ?int $id, array $d): int
    {
        $this->assertAdmin($u);
        $previo = $id ? (Policia::find($id) ?? throw new ErrorNegocio('Policía no encontrado.')) : null;
        if ($previo?->eliminado) {
            throw new ErrorNegocio('Este policía está eliminado.');
        }
        $username = trim((string) ($d['username'] ?? ''));
        $numero = trim((string) ($d['numero_interno'] ?? ''));
        if ($username === '' || ! preg_match('/^[\pL\pN._-]{1,60}$/u', $username)) {
            throw new ErrorNegocio('Indica un usuario válido (letras, números, punto, guion).');
        }
        if ($numero === '') {
            throw new ErrorNegocio('Indica el número interno.');
        }
        $categoria = in_array($d['categoria'] ?? '', self::CATEGORIAS, true) ? $d['categoria'] : throw new ErrorNegocio('Elige una categoría válida.');
        $roles = self::roles((array) ($d['roles'] ?? []), $previo ? $previo->roles() : []);
        $activo = (bool) ($d['activo'] ?? false);
        $depende = ($d['depende_de_id'] ?? '') !== '' ? (int) $d['depende_de_id'] : null;

        // Evitar quedarse sin administradores o dejarse fuera a uno mismo.
        if ($previo && (int) $previo->id === (int) $u->id) {
            if (! in_array('ROLE_ADMIN', $roles, true)) {
                throw new ErrorNegocio('No puedes quitarte a ti mismo el rol de administrador.');
            }
            if (! $activo) {
                throw new ErrorNegocio('No puedes desactivar tu propia cuenta.');
            }
        }
        if ($previo && $previo->isAdmin() && (! in_array('ROLE_ADMIN', $roles, true) || ! $activo) && $this->otrosAdmins((int) $previo->id) === 0) {
            throw new ErrorNegocio('Tiene que quedar al menos un administrador activo.');
        }
        if ($depende !== null) {
            if ($id && $depende === $id) {
                throw new ErrorNegocio('Un policía no puede depender de sí mismo.');
            }
            $jefe = Policia::find($depende);
            if (! $jefe || $jefe->eliminado) {
                throw new ErrorNegocio('El responsable elegido no existe.');
            }
            // Sin ciclos: el responsable no puede depender (directa o indirectamente) de este policía.
            for ($p = $jefe, $i = 0; $id && $p && $p->depende_de_id && $i < 50; $i++) {
                if ((int) $p->depende_de_id === $id) {
                    throw new ErrorNegocio('Esa dependencia crearía un ciclo (el responsable depende de este policía).');
                }
                $p = Policia::find($p->depende_de_id);
            }
        }
        $chat = trim((string) ($d['telegram_chat_id'] ?? ''));
        if ($chat !== '' && ! Reglas::chatId($chat)) {
            throw new ErrorNegocio('El chat de Telegram no es válido (número, -número o @canal).');
        }
        $email = mb_strtolower(trim((string) ($d['email'] ?? '')));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new ErrorNegocio('El email no es válido.');
        }
        // Único: el enlace de «¿Has olvidado tu contraseña?» se busca por email.
        if ($email !== '' && DB::table('policias')->whereRaw('lower(email) = ?', [$email])->when($previo, fn ($q) => $q->where('id', '!=', $previo->id))->exists()) {
            throw new ErrorNegocio('Ese email ya lo tiene otro policía.');
        }
        $fila = [
            'username' => $username, 'nombre' => trim((string) ($d['nombre'] ?? '')) ?: null, 'numero_interno' => $numero,
            'numero_autonomica' => trim((string) ($d['numero_autonomica'] ?? '')) ?: null, 'categoria' => $categoria,
            'roles' => Policia::rolesParaBd($roles), 'depende_de_id' => $depende,
            'grupo' => $categoria === 'Subinspector' ? null : self::entero($d['grupo'] ?? '', 1, 99, 'Grupo'),
            'fecha_antiguedad' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($d['fecha_antiguedad'] ?? '')) ? $d['fecha_antiguedad'] : null,
            'en_practicas' => (bool) ($d['en_practicas'] ?? false), 'dias_compensacion' => self::entero($d['dias_compensacion'] ?? '', 0, 366, 'Días de compensación') ?? 0,
            'activo' => $activo, 'email' => $email ?: null, 'telegram_chat_id' => $chat ?: null,
            'dias_ap_defecto' => self::entero($d['dias_ap_defecto'] ?? '', 0, 366, 'Días de AP / año'),
            'dias_por_bloque' => self::entero($d['dias_por_bloque'] ?? '', 1, 30, 'Días por bloque'),
            'bloques_anuales_defecto' => self::entero($d['bloques_anuales_defecto'] ?? '', 1, 50, 'Bloques anuales'),
            'actualizado_en' => now(),
        ];
        $anio = (int) date('Y');
        $cuotaAp = self::entero($d['cuota_dias_ap'] ?? '', 0, 366, "Días AP {$anio}");
        $cuotaVac = self::entero($d['cuota_dias_vacaciones'] ?? '', 0, 366, "Días vacaciones {$anio}");
        $quitarTutor = $previo && ! in_array('ROLE_POLICIA_TUTOR', $roles, true);

        return ComoUsuario::run($u, function () use ($id, $fila, $username, $numero, $anio, $cuotaAp, $cuotaVac, $quitarTutor) {
            Bloqueo::tomar('policias-alta');
            $activos = fn ($q) => $q->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->when($id, fn ($w) => $w->where('id', '!=', $id));
            if ($activos(DB::table('policias'))->whereRaw('lower(username) = ?', [mb_strtolower($username)])->exists()) {
                throw new ErrorNegocio('Este nombre de usuario ya está en uso.');
            }
            if ($activos(DB::table('policias'))->where('numero_interno', $numero)->exists()) {
                throw new ErrorNegocio('Este número interno ya está en uso.');
            }
            if ($id) {
                DB::table('policias')->where('id', $id)->update($fila);
            } else {
                $id = $this->ausencias->siguienteId('policias', 'policias');
                DB::table('policias')->insert($fila + ['id' => $id, 'eliminado' => false]);
            }
            if ($quitarTutor) {
                DB::table('app_policia_tutor')->where('policia_id', $id)->delete();
            }
            $p = Policia::find($id);
            $cuota = DB::table('app_cuotas')->where('policia_id', $id)->where('anio', $anio)->first();
            $ap = $cuotaAp ?? $cuota?->dias_ap ?? $p->dias_ap_defecto ?? $this->reglas->ap()['diasApDefecto'];
            $vac = $cuotaVac ?? $cuota?->dias_vacaciones ?? $this->reglas->vacaciones($p)['diasVacacionesDefecto'];
            if ($cuota) {
                DB::table('app_cuotas')->where('id', $cuota->id)->update(['dias_ap' => $ap, 'dias_vacaciones' => $vac]);
            } else {
                DB::table('app_cuotas')->insert(['id' => $this->ausencias->siguienteId('app_cuotas', 'cuotas'), 'policia_id' => $id, 'anio' => $anio, 'dias_ap' => $ap, 'dias_vacaciones' => $vac]);
            }

            return $id;
        });
    }

    private function otrosAdmins(int $excepto): int
    {
        return Policia::query()->where('id', '!=', $excepto)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()->filter(fn ($p) => $p->isAdmin())->count();
    }

    /** Baja lógica: deja de poder entrar, pero su historial se conserva. */
    /** ¿Tiene AP o vacaciones con cuota propia en vez de la de la plantilla? */
    public static function tieneCuotaPropia(object $p): bool
    {
        return $p->dias_ap_defecto !== null || $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null;
    }

    /**
     * Retira la cuota propia de AP y vacaciones: vuelve a la de la plantilla como los demás, y las asignaciones
     * de este año y los siguientes pasan a los días de la plantilla.
     */
    public function quitarCuotaPropia(Policia $u, int $id): void
    {
        $this->assertAdmin($u);
        $p = Policia::find($id);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Policía no encontrado.');
        }
        ComoUsuario::run($u, function () use ($id) {
            DB::table('policias')->where('id', $id)->update(['dias_ap_defecto' => null, 'dias_por_bloque' => null, 'bloques_anuales_defecto' => null, 'actualizado_en' => now()]);
            DB::table('app_cuotas')->where('policia_id', $id)->where('anio', '>=', (int) date('Y'))->update([
                'dias_ap' => $this->reglas->ap()['diasApDefecto'],
                'dias_vacaciones' => $this->reglas->vacaciones()['diasVacacionesDefecto'],
            ]);
        });
    }

    public function eliminar(Policia $u, int $id): void
    {
        $this->assertAdmin($u);
        $p = Policia::find($id) ?? throw new ErrorNegocio('Policía no encontrado.');
        if ((int) $id === (int) $u->id) {
            throw new ErrorNegocio('No puedes eliminar tu propia cuenta.');
        }
        if ($p->isAdmin() && $this->otrosAdmins($id) === 0) {
            throw new ErrorNegocio('Tiene que quedar al menos un administrador activo.');
        }
        $dependen = Policia::query()->where('depende_de_id', $id)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->count();
        ComoUsuario::run($u, function () use ($id) {
            DB::table('policias')->where('id', $id)->update(['eliminado' => true, 'activo' => false, 'actualizado_en' => now()]);
            // Quien dependía de él pasa a no depender de nadie.
            DB::table('policias')->where('depende_de_id', $id)->update(['depende_de_id' => null, 'actualizado_en' => now()]);
        });
        if ($dependen) {
            Log::info('Policía eliminado con equipo a cargo: su equipo deja de depender de nadie', ['policia' => $id, 'equipo' => $dependen]);
        }
    }

    /** Pone una contraseña nueva para entrar en la aplicación. */
    public function establecerAcceso(Policia $u, int $id, string $password): void
    {
        $this->assertAdmin($u);
        $p = Policia::find($id) ?? throw new ErrorNegocio('Policía no encontrado.');
        if (mb_strlen($password) < 8) {
            throw new ErrorNegocio('La contraseña debe tener al menos 8 caracteres.');
        }
        DB::table('policias')->where('id', $p->id)->update(['password' => password_hash($password, PASSWORD_BCRYPT), 'actualizado_en' => now()]);
    }
}
