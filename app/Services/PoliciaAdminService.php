<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AnioCupo;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\Bloqueo;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Alta, edición y baja lógica de policías (policia.js), cuotas del año y contraseña de acceso.
 * Solo el administrador, salvo los AP pendientes del año arrastrado, que también los cambian los responsables del cuadrante.
 */
class PoliciaAdminService
{
    public const CATEGORIAS = ['Policía', 'Oficial', 'Subinspector'];

    public const ROLES = ['ROLE_POLICIA' => 'Usuario', 'ROLE_SUPERVISOR' => 'Supervisor', 'ROLE_ADMIN' => 'Administrador', 'ROLE_JEFE_POLICIA' => 'Jefe de policía', 'ROLE_POLICIA_TUTOR' => 'Policía tutor'];

    /** Roles que se gestionan desde Configuraciones y se conservan al editar la ficha. */
    private const ROLES_CONFIG = ['ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO'];

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private ApService $ap) {}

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

    /**
     * AP que le quedan del año anterior al primero con cupo (2026) y hasta cuándo los puede pedir. null cuando ese año ya
     * no se puede gastar.
     *
     * @return array{anio: int, quedan: int, usados: int, hasta: string}|null
     */
    public function apArrastrados(Policia $p): ?array
    {
        $anio = AnioCupo::anioSinCupo();

        return $anio === null ? null : ['anio' => $anio, 'quedan' => $this->ap->diasRestantes($p, $anio), 'usados' => $this->ap->diasUsados((int) $p->id, $anio), 'hasta' => (string) $this->ap->limiteDe($p, $anio)];
    }

    /** El administrador o un responsable del cuadrante cambia los AP pendientes del año arrastrado y su fecha límite. */
    public function guardarApArrastrados(Policia $u, int $id, array $d): void
    {
        if (! $u->gestionaCuadrante()) {
            throw new ErrorNegocio('Solo el administrador o un responsable del cuadrante puede cambiar los AP pendientes.');
        }
        $p = Policia::find($id);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Policía no encontrado.');
        }
        $fila = $this->filaApArrastrados($p, $d);
        ComoUsuario::run($u, fn () => $this->ponerApArrastrados($u, $p, $fila));
    }

    /**
     * Lo que cambia de los AP pendientes. Se escriben los que quedan y se guarda el total (con los ya gastados); si no se ha
     * tocado el número, no se cambia, aunque entretanto haya pedido alguno.
     *
     * @return array{ap_arrastrados?: int, ap_arrastrados_hasta?: string}
     */
    private function filaApArrastrados(Policia $p, array $d): array
    {
        $ahora = $this->apArrastrados($p);
        if ($ahora === null || ! array_key_exists('ap_arrastrados', $d)) {
            return [];
        }
        $fila = [];
        $quedan = self::entero($d['ap_arrastrados'], 0, 366, "AP pendientes de {$ahora['anio']}") ?? 0;
        if ($quedan !== (int) ($d['ap_arrastrados_antes'] ?? $ahora['quedan'])) {
            $fila['ap_arrastrados'] = $quedan + $ahora['usados'];
        }
        $hasta = trim((string) ($d['ap_arrastrados_hasta'] ?? ''));
        $partes = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $hasta, $m) ? $m : null;
        if (! $partes || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new ErrorNegocio("Indica hasta qué día se pueden pedir los AP de {$ahora['anio']}.");
        }
        if ($hasta !== $ahora['hasta']) {
            $fila['ap_arrastrados_hasta'] = $hasta;
        }

        return $fila;
    }

    /** @param  array{ap_arrastrados?: int, ap_arrastrados_hasta?: string}  $fila */
    private function ponerApArrastrados(Policia $u, Policia $p, array $fila): void
    {
        if ($fila === []) {
            return;
        }
        $antes = $this->apArrastrados($p);
        DB::table('policias')->where('id', $p->id)->update($fila + ['actualizado_en' => now()]);
        $despues = $this->apArrastrados(Policia::find($p->id));
        $num = $p->numero_interno ?: $p->username;
        $texto = fn (array $a) => $a['quedan'].' hasta el '.Fechas::corta($a['hasta']);
        DB::table('app_auditoria')->insert(['accion' => 'ap_pendientes', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'objetivo_id' => $p->id, 'objetivo_label' => "Nº {$num}", 'resumen' => "AP pendientes de {$antes['anio']} de Nº {$num}: {$texto($antes)} → {$texto($despues)}",
            'detalle' => json_encode(['antes' => $antes, 'despues' => $despues]), 'canal' => 'app']);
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
            'en_practicas' => (bool) ($d['en_practicas'] ?? false),
            'activo' => $activo, 'email' => $email ?: null,
            'dias_ap_defecto' => self::entero($d['dias_ap_defecto'] ?? '', 0, 366, 'Días de AP / año'),
            'dias_por_bloque' => self::entero($d['dias_por_bloque'] ?? '', 1, 30, 'Días por bloque'),
            'bloques_anuales_defecto' => self::entero($d['bloques_anuales_defecto'] ?? '', 1, 50, 'Bloques anuales'),
            'actualizado_en' => now(),
        ];
        $apArrastrados = $previo ? $this->filaApArrastrados($previo, $d) : [];
        $anio = AnioCupo::primero();
        $cuotaAp = self::entero($d['cuota_dias_ap'] ?? '', 0, 366, "Días AP {$anio}");
        $cuotaVac = self::entero($d['cuota_dias_vacaciones'] ?? '', 0, 366, "Días vacaciones {$anio}");
        $quitarTutor = $previo && ! in_array('ROLE_POLICIA_TUTOR', $roles, true);

        return ComoUsuario::run($u, function () use ($u, $previo, $id, $fila, $username, $numero, $anio, $cuotaAp, $cuotaVac, $quitarTutor, $apArrastrados) {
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
                $this->ponerApArrastrados($u, $previo, $apArrastrados);
            } else {
                $id = $this->ausencias->siguienteId('policias', 'policias');
                DB::table('policias')->insert($fila + ['id' => $id, 'eliminado' => false, 'dias_compensacion' => 0, 'minutos_compensacion' => 0]);
            }
            if ($quitarTutor) {
                $this->tutorQuitados = $this->quitarPeriodosTutorPorHacer($id);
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

    /** Periodos de policía tutor por hacer que se han quitado con el último guardado, porque el agente ya no tiene ese rol. */
    public int $tutorQuitados = 0;

    /** Periodos de policía tutor con días posteriores a hoy: los que se van al quitarle el rol. */
    public static function periodosTutorPorHacer(int $id): Builder
    {
        return DB::table('app_policia_tutor')->where('policia_id', $id)->where('fecha_fin', '>', Fechas::hoy());
    }

    /** Lo que ya ha hecho de policía tutor se conserva (sale en los reportes): el periodo en curso acaba hoy y los siguientes se borran. */
    private function quitarPeriodosTutorPorHacer(int $id): int
    {
        $n = self::periodosTutorPorHacer($id)->count();
        self::periodosTutorPorHacer($id)->where('fecha_inicio', '>', Fechas::hoy())->delete();
        self::periodosTutorPorHacer($id)->update(['fecha_fin' => Fechas::hoy(), 'actualizado_en' => now()]);

        return $n;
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

    /** Solicitudes que puede tener pendientes un agente y el servicio que las cancela. */
    private const SOLICITUDES = [ApService::class, VacacionesService::class, CompensacionService::class, BajaService::class, PermisoService::class, ProlongacionService::class, TurnoEspecificoService::class];

    /**
     * Lo que se cancela al eliminar a un agente: turnos extra por empezar, cambios sin aprobar y solicitudes pendientes.
     *
     * @return array{extras: int, cambios: int, solicitudes: int}
     */
    public function loQueSeCancela(int $id): array
    {
        return [
            'extras' => TurnoExtraService::plazasPorHacer($id)->count() + TurnoMunicipalService::asignadosPorHacer($id)->count(),
            'cambios' => self::cambiosPendientes($id)->count(),
            'solicitudes' => collect(self::SOLICITUDES)->sum(fn (string $s) => self::pendientesDe($s, $id)->count()),
        ];
    }

    /**
     * «2 turnos extra, 1 cambio de turno y 1 solicitud», o vacío si no hay nada.
     *
     * @param  array{extras: int, cambios: int, solicitudes: int}  $n
     */
    public static function textoDeLoCancelado(array $n): string
    {
        return collect([
            $n['extras'] ? $n['extras'].($n['extras'] === 1 ? ' turno extra por hacer' : ' turnos extra por hacer') : null,
            $n['cambios'] ? $n['cambios'].($n['cambios'] === 1 ? ' cambio de turno sin aprobar' : ' cambios de turno sin aprobar') : null,
            $n['solicitudes'] ? $n['solicitudes'].($n['solicitudes'] === 1 ? ' solicitud pendiente' : ' solicitudes pendientes') : null,
        ])->filter()->join(', ', ' y ');
    }

    /** @return Collection<int, int> */
    private static function cambiosPendientes(int $id): Collection
    {
        return DB::table(CambioTurnoService::TABLA)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->where(fn ($q) => $q->where('solicitante_id', $id)->orWhere('destinatario_id', $id))->pluck('id');
    }

    /**
     * @param  class-string  $servicio
     * @return Collection<int, int>
     */
    private static function pendientesDe(string $servicio, int $id): Collection
    {
        return DB::table($servicio::TABLA)->where('solicitante_id', $id)->where('estado', 'pendiente_aprobacion')->pluck('id');
    }

    /** Deja libres sus turnos extra y cancela lo que tenía a medias. A él no se le avisa; a su compañero de cambio, sí. */
    private function cancelarLoSuyo(Policia $u, int $id): void
    {
        Avisos::sinAvisarA($id, function () use ($u, $id) {
            foreach (self::cambiosPendientes($id) as $cambio) {
                app(CambioTurnoService::class)->cancelar($u, (int) $cambio);
            }
            foreach (self::SOLICITUDES as $servicio) {
                foreach (self::pendientesDe($servicio, $id) as $solicitud) {
                    app($servicio)->cancelar($u, (int) $solicitud, 'Se ha eliminado al agente.');
                }
            }
            app(TurnoExtraService::class)->soltarTodo($u, $id);
            app(TurnoMunicipalService::class)->soltarTodo($u, $id);
        });
    }

    /** @return array{extras: int, cambios: int, solicitudes: int} lo que se ha cancelado */
    public function eliminar(Policia $u, int $id): array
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
        $cancelado = ComoUsuario::run($u, function () use ($u, $id) {
            $cancelado = $this->loQueSeCancela($id);
            $this->cancelarLoSuyo($u, $id);
            DB::table('policias')->where('id', $id)->update(['eliminado' => true, 'activo' => false, 'actualizado_en' => now()]);
            // Quien dependía de él pasa a no depender de nadie.
            DB::table('policias')->where('depende_de_id', $id)->update(['depende_de_id' => null, 'actualizado_en' => now()]);

            return $cancelado;
        });
        if ($dependen) {
            Log::info('Policía eliminado con equipo a cargo: su equipo deja de depender de nadie', ['policia' => $id, 'equipo' => $dependen]);
        }

        return $cancelado;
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
