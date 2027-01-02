<?php

namespace App\Support;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Policia;
use App\Services\SugerenciaService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Una acción de un agente para Auditoría: quién, a quién, qué ha enviado, qué ha cambiado, si salió bien y desde dónde.
 * Nunca guarda contraseñas, códigos, PIN, firmas ni enlaces secretos, ni el texto de lo privado (motivo de una baja,
 * notas propias, sugerencias). De los informes de fin de semana y las hojas de servicio solo dice quién hizo qué. Si falla al guardar, la acción del agente sigue adelante.
 */
class RegistroAcciones
{
    /** Tabla de lo que se toca, por el principio de la clave; gana el más largo. */
    private const TABLAS = [
        'ap.' => 'app_solicitudes_ap', 'vacaciones.' => 'app_solicitudes_vacaciones', 'compensacion.' => 'app_solicitudes_compensacion', 'compensacion.tipos.' => 'app_tipos_compensacion',
        'bajas.' => 'app_solicitudes_baja', 'permisos.' => 'app_solicitudes_permiso', 'permisos.tipos.' => 'app_tipos_permiso', 'cambios.' => 'app_solicitudes_cambio',
        'prolongacion.' => 'app_solicitudes_prolongacion', 'turnos-especificos.' => 'app_solicitudes_turno_especifico', 'vestuario.' => 'app_solicitudes_vestuario', 'armamento.' => 'app_solicitudes_armamento',
        'sugerencias.' => 'app_sugerencias', 'hojas.' => 'app_hojas_horas_extra', 'hojas-servicio.' => 'app_hojas_servicio', 'informes-fds.' => 'app_informes_fin_de_semana', 'ordenes.' => 'ordenes_servicio',
        'mapa.' => 'app_puntos', 'mensajes-generales.' => 'app_mensajes_generales', 'especialidades.' => 'app_especialidades', 'policias.' => 'policias', 'prioridad.' => 'policias',
        'notas-dia.' => 'app_notas_dia', 'calendarios.' => 'app_calendarios_externos', 'notificaciones.' => 'app_notificaciones', 'notificaciones.movil.' => 'app_push_moviles',
    ];

    /** Rutas cuyo registro no viene en {id}: parámetro y tabla. */
    private const OTRO_ID = [
        'compensacion.dias.anular' => ['movimiento', 'app_compensacion_movimientos'], 'compensacion.dias.hoja' => ['hoja', 'app_hojas_horas_extra'],
        'policias.tutorquitar' => ['periodo', 'app_policia_tutor'], 'cuadrantes.quitartutor' => ['periodo', 'app_policia_tutor'],
        'hojas-servicio.quitar-prevista' => ['prevista', 'app_hojas_servicio_previstas'], 'cuadrantes.quitarhoras' => ['vacante', 'app_vacantes'], 'cuadrantes.abrirplaza' => ['vacante', 'app_vacantes'],
    ];

    /** De quién es un registro: la primera columna que tenga. */
    private const DUENO = ['solicitante_id', 'policia_id', 'policia_asignado_id', 'autor_id', 'user_id'];

    /** A quién afecta según lo enviado: el primer campo que venga. */
    private const A_QUIEN = ['policia_id', 'solicitante_id', 'policia', 'agente', 'destinatario_id'];

    private const SECRETO = '/pass|pin($|_)|token|clave|secret|contras|codigo|firma|(^|_)auth|endpoint|p256dh|huella|url_cifrada|calendario_url|storage_path|documento_ruta/i';

    private const PASSWORDS = ['actual', 'nueva', 'nueva2'];

    /** Texto privado: se dice que lo había, no lo que pone. */
    private const PRIVADO = ['bajas.' => ['motivo'], 'sugerencias.' => ['mensaje', 'texto'], 'notas-dia.' => ['texto'], 'notificaciones.' => ['message'], 'cuadrantes.' => []];

    /** Su contenido va cifrado en la base: aquí solo queda la acción, sin lo enviado ni lo que ha cambiado. */
    private const SOLO_LA_ACCION = ['informes-fds.', 'hojas-servicio.'];

    /** Columnas que cambian solas o que no dicen nada a quien lo lee. */
    private const SIN_INTERES = ['id', 'rev', 'actualizado_en', 'updated_at', 'editado_en', 'creado_en', 'created_at', 'ultimo_login', 'prioridad_snapshot', 'inscripciones', 'lecturas', 'eventos', 'hash', 'recorrido'];

    private const AJUSTES_SIN_INTERES = ['auditLog', 'ajustesManuales', 'nextIds', 'updatedAt', 'tombstones', 'version', 'cuadranteUpdatedAt'];

    private const NOMBRES = ['policia_id' => 'Agente', 'policia' => 'Agente', 'policias' => 'Agentes', 'solicitante_id' => 'Solicitante', 'destinatario_id' => 'Con quién', 'vacante_id' => 'Turno', 'otra_id' => 'Otro turno',
        'plazo_turnos' => 'Turnos', 'inscripcion_hasta' => 'Plazo para apuntarse', 'nuevo_plazo' => 'Nuevo plazo', 'quiere' => 'Con cuántos se conforma', 'tal_cual' => 'Guardar este orden', 'orden' => 'Orden', 'anio' => 'Año', 'dias' => 'Días',
        'periodo' => 'Plazo', 'periodo_id' => 'Plazo', 'hacer' => 'Botón', 'forzar' => 'Asignar igualmente', 'manual' => 'A mano', 'fecha_antiguedad' => 'Antigüedad', 'en_practicas' => 'En prácticas'];

    private const SI_O_NO = ['activo', 'eliminado', 'en_practicas', 'urgente', 'cuenta_para_prioridad', 'deshecha', 'firmado_agente', 'cubierto_manual', 'sin_limite_plazas', 'forzar', 'manual', 'deshacer', 'tal_cual', 'read'];

    private const LARGO_VALOR = 200;

    private const LARGO_DETALLE = 4000;

    private ?Policia $quien = null;

    private int $impersonador = 0;

    private int $pendiente = 0;

    private int $ultima = 0;

    private ?string $tabla = null;

    private ?int $id = null;

    /** @var array<string, mixed>|null */
    private ?array $antes = null;

    /** @var array<string, string> */
    private array $ajustes = [];

    /** @var array<string, mixed> */
    private array $datos = [];

    /** @var array<int, string> turno extra (en negativo, de otro municipio) => día y turno */
    private array $turnos = [];

    private ?int $deLaInscripcion = null;

    private function __construct(private string $clave) {}

    /** Antes de hacerla: quién es y cómo está lo que va a tocar. */
    public static function empezar(Request $request, string $clave): ?self
    {
        return self::sinRomper(function () use ($request, $clave) {
            $r = new self($clave);
            $r->quien = $request->user();
            if (! $r->quien && ! in_array($clave, AccionesAuditoria::SIN_SESION, true)) {
                return null;
            }
            $r->impersonador = $r->quien && $request->hasSession() ? (int) $request->session()->get('impersonador_id', 0) : 0;
            $pendiente = $request->hasSession() ? $request->session()->get(LoginController::PENDIENTE) : null;
            $r->pendiente = is_array($pendiente) ? (int) ($pendiente['id'] ?? 0) : 0;
            $r->ultima = (int) DB::table('app_auditoria')->max('id');
            $r->localizar($request);
            $r->antes = $r->fila();
            if ($r->esSugerenciaAnonima($request)) {
                if (! $r->antes || (int) $r->antes['autor_id'] === (int) $r->quien?->id) {
                    return null;
                }
                unset($r->antes['autor_id']);
            }
            if (in_array($clave, AccionesAuditoria::DE_AJUSTES, true)) {
                $r->ajustes = self::ajustesDeLaApp();
            }
            $r->datos = $r->enviado($request);
            $r->leerTurnos();
            if ($inscripcion = (int) self::numero($request->input('inscripcion_id'))) {
                $r->deLaInscripcion = (int) DB::table('turnos_municipales_inscripciones')->where('id', $inscripcion)->value('policia_id') ?: null;
            }

            return $r;
        });
    }

    /** Después de hacerla: el resultado y lo que ha cambiado. */
    public function terminar(Request $request, Response $respuesta): void
    {
        self::sinRomper(function () use ($request, $respuesta) {
            // Demasiados intentos seguidos de alguien sin entrar: ya están guardados los primeros.
            if (! $this->quien && $respuesta->getStatusCode() === 429) {
                return;
            }
            $quien = $this->quien ?? Auth::user();
            $origen = self::origen($request) + ['impersonador_id' => $this->impersonador ?: null];
            [$resultado, $mensaje] = $this->resultado($request, $respuesta);

            // Las líneas que ya ha dejado la propia acción se completan con el resultado y desde dónde.
            $propias = $quien ? DB::table('app_auditoria')->where('id', '>', $this->ultima)->where('actor_id', $quien->id)->where('accion', '<>', 'error_app')
                ->whereNull('resultado')->update($origen + ['resultado' => 'hecho']) : 0;
            if ($propias && $resultado === 'hecho' && in_array($this->clave, AccionesAuditoria::YA_LO_CUENTAN, true)) {
                return;
            }

            $despues = $this->fila();
            $sinDetalle = Str::startsWith($this->clave, self::SOLO_LA_ACCION) && ! in_array($this->clave, AccionesAuditoria::DE_AJUSTES, true);
            $cambios = $resultado === 'hecho' && ! $sinDetalle ? $this->cambios($despues) : [];
            $datos = $sinDetalle || $this->ajustes && $resultado === 'hecho' ? [] : $this->datos;
            $aQuien = $this->aQuien($request, $quien, $despues);
            $nombres = $this->nombres([...array_values($datos), ...array_merge([], ...array_map(fn ($c) => [$c[0], $c[1]], array_values($cambios)))], array_filter([$aQuien]));

            $lineas = [];
            if ($cambios) {
                $lineas[] = 'Qué ha cambiado: '.implode(' · ', array_map(fn ($k, $c) => $this->nombreCampo($k).': '.$this->valor($k, $c[0], $nombres).' → '.$this->valor($k, $c[1], $nombres), array_keys($cambios), $cambios));
            } elseif ($this->antes && ! $despues && $resultado === 'hecho' && ! $sinDetalle) {
                $lineas[] = 'Se ha borrado. Tenía: '.$this->lista($this->visibles($this->antes), $nombres);
            }
            if ($datos) {
                $lineas[] = 'Datos enviados: '.$this->lista($datos, $nombres);
            }
            $registro = $this->antes ?? $despues;

            DB::table('app_auditoria')->insert($origen + [
                'accion' => mb_substr($this->clave, 0, 80), 'resultado' => $resultado,
                'actor_id' => $quien?->id, 'actor_label' => $quien ? ($quien->nombre ?: $quien->username) : 'Sin entrar',
                'objetivo_id' => $aQuien, 'objetivo_label' => $aQuien ? mb_substr($nombres[$aQuien] ?? '#'.$aQuien, 0, 255) : null,
                'resumen' => mb_substr(implode(' · ', array_filter([$this->que($registro), $mensaje])), 0, 1500) ?: null,
                'detalle' => $lineas ? mb_substr(implode("\n", $lineas), 0, self::LARGO_DETALLE) : null, 'canal' => 'accion',
            ]);
        });
    }

    /** La aplicación cierra la sesión sola: por horas sin uso o porque la ficha está desactivada. */
    public static function sesionCerrada(Request $request, Policia $quien, string $motivo): void
    {
        self::sinRomper(fn () => DB::table('app_auditoria')->insert(self::origen($request) + [
            'accion' => 'sesion.cerrada', 'resultado' => 'hecho', 'actor_id' => $quien->id, 'actor_label' => $quien->nombre ?: $quien->username, 'resumen' => $motivo, 'canal' => 'accion',
            'impersonador_id' => (int) $request->session()->get('impersonador_id', 0) ?: null,
        ]));
    }

    /** «Android · Chrome», para saber desde qué se hizo sin enseñar el texto entero del navegador. */
    public static function dispositivo(string $agente): string
    {
        $busca = function (array $patrones) use ($agente): ?string {
            foreach ($patrones as $patron => $nombre) {
                if (preg_match('/'.$patron.'/i', $agente)) {
                    return $nombre;
                }
            }

            return null;
        };

        return implode(' · ', array_filter([
            $busca(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'Linux' => 'Linux']),
            $busca(['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox|FxiOS' => 'Firefox', 'Chrome|CriOS' => 'Chrome', 'Safari' => 'Safari']),
        ])) ?: 'Otro';
    }

    /** @return array{creado_en: \DateTimeInterface, ip: ?string, dispositivo: string} */
    private static function origen(Request $request): array
    {
        return ['creado_en' => now(), 'ip' => mb_substr((string) $request->ip(), 0, 45) ?: null, 'dispositivo' => self::dispositivo((string) $request->userAgent())];
    }

    /** @return array{0: 'hecho'|'rechazado'|'error', 1: string} */
    private function resultado(Request $request, Response $respuesta): array
    {
        $sesion = $request->hasSession() ? $request->session() : null;
        // Solo lo que ha dejado esta petición, no lo que quedaba de la anterior.
        $nuevo = fn (string $k) => $sesion && in_array($k, (array) $sesion->get('_flash.new', []), true) ? $sesion->get($k) : null;
        $texto = fn ($v) => is_string($v) ? trim((string) preg_replace('/\s+/', ' ', $v)) : '';
        $errores = $nuevo('errors');
        $errores = $errores instanceof ViewErrorBag ? $texto(implode(' ', array_merge([], ...array_map(fn ($b) => $b->all(), array_values($errores->getBags()))))) : '';
        $aviso = $texto($nuevo('status')) ?: $texto($nuevo('guardado'));
        $excepcion = $respuesta->exception ?? null;
        $codigo = $respuesta->getStatusCode();

        if ($codigo >= 500) {
            return ['error', 'Error de la aplicación. Referencia '.RegistroErrores::ref().'.'];
        }
        if ($excepcion instanceof Throwable || $codigo >= 400 || ($errores !== '' && $aviso === '')) {
            $json = $codigo >= 400 && $request->expectsJson() ? $texto(json_decode((string) $respuesta->getContent(), true)['message'] ?? null) : '';

            return ['rechazado', $errores ?: $json ?: ($excepcion instanceof ErrorNegocio ? $texto($excepcion->getMessage()) : '') ?: ($codigo === 429 ? 'Demasiados intentos seguidos.' : 'No se ha hecho.')];
        }
        if ($this->clave === 'login') {
            return ['hecho', Auth::check() ? 'Ha entrado.' : 'Contraseña correcta. Se le ha enviado un código por correo.'];
        }
        if ($this->clave === 'login.verificar') {
            return ['hecho', 'Código correcto. Ha entrado.'];
        }

        return ['hecho', trim($aviso.($errores !== '' ? ' Avisos: '.$errores : ''))];
    }

    /** A quien escribe una sugerencia anónima se le promete que su nombre no sale en la aplicación: tampoco aquí. */
    private function esSugerenciaAnonima(Request $request): bool
    {
        return str_starts_with($this->clave, 'sugerencias.')
            && ($this->antes ? SugerenciaService::anonima((object) $this->antes) : $request->input('firma') !== 'nombre');
    }

    /** Tabla y número del registro de la dirección. */
    private function localizar(Request $request): void
    {
        $ruta = $request->route();
        if (preg_match('/^(local|mun)-(\d+)$/', (string) $ruta->parameter('ref'), $m)) {
            $this->tabla = $m[1] === 'local' ? 'app_vacantes' : 'turnos_municipales';
            $this->id = (int) $m[2];

            return;
        }
        if ($otro = self::OTRO_ID[$this->clave] ?? null) {
            [$parametro, $this->tabla] = $otro;
            $this->id = self::numero($ruta->parameter($parametro));

            return;
        }
        $largo = 0;
        foreach (self::TABLAS as $prefijo => $tabla) {
            if (str_starts_with($this->clave, $prefijo) && strlen($prefijo) > $largo) {
                [$this->tabla, $largo] = [$tabla, strlen($prefijo)];
            }
        }
        // Los tipos del mapa van en los ajustes, no en una tabla.
        $this->id = str_starts_with($this->clave, 'mapa.tipos.') ? null : self::numero($ruta->parameter('id'));
    }

    /** @return array<string, mixed>|null */
    private function fila(): ?array
    {
        $fila = $this->tabla && $this->id ? DB::table($this->tabla)->where('id', $this->id)->first() : null;

        $fila = $fila ? (array) $fila : null;
        if ($fila && $this->tabla === 'app_sugerencias' && SugerenciaService::anonima((object) $fila)) {
            // Solo se quita al leerla después: antes hace falta para saber si es suya.
            $fila = $this->antes ? array_diff_key($fila, ['autor_id' => 1]) : $fila;
        }

        return $fila;
    }

    /** @return array<string, mixed> el registro sin lo secreto, lo vacío y lo que no interesa */
    private function visibles(array $fila): array
    {
        $out = [];
        foreach ($fila as $k => $v) {
            if ($v !== null && $v !== '' && ! in_array($k, self::SIN_INTERES, true)) {
                $out[$k] = $this->tapar($k, $v);
            }
        }

        return $out;
    }

    /** @return array<string, array{0: mixed, 1: mixed}> campo => [antes, después] */
    private function cambios(?array $despues): array
    {
        $out = [];
        if ($this->ajustes) {
            $ahora = self::ajustesDeLaApp();
            foreach ($this->ajustes + $ahora as $k => $_) {
                if (($this->ajustes[$k] ?? null) !== ($ahora[$k] ?? null)) {
                    $out[$k] = [$this->ajustes[$k] ?? null, $ahora[$k] ?? null];
                }
            }

            return array_slice($out, 0, 60, true);
        }
        if (! $this->antes || ! $despues) {
            return [];
        }
        foreach ($despues as $k => $v) {
            $viejo = $this->antes[$k] ?? null;
            if (in_array($k, self::SIN_INTERES, true) || (string) $viejo === (string) $v) {
                continue;
            }
            $out[$k] = $this->tapar($k, $v) === $v && $this->tapar($k, $viejo) === $viejo ? [$viejo, $v] : ['(no se guarda)', 'cambiado'];
        }

        return $out;
    }

    /** Lo secreto y lo privado no se guarda: solo que venía. */
    private function tapar(string $campo, mixed $v): mixed
    {
        if ($v === null || $v === '' || $v === []) {
            return $v;
        }
        $partes = explode('.', $campo);
        foreach ($partes as $parte) {
            if (preg_match(self::SECRETO, $parte) || in_array($parte, self::PASSWORDS, true)) {
                return '(no se guarda)';
            }
        }
        foreach (self::PRIVADO as $prefijo => $campos) {
            if (str_starts_with($this->clave, $prefijo) && in_array($partes[0], $campos, true)) {
                return '(texto privado, no se guarda)';
            }
        }

        // La nota de una baja puesta desde el cuadrante es tan privada como la de la solicitud.
        return $partes[0] === 'motivo' && str_starts_with($this->clave, 'cuadrantes.') && request()->input('modo') === 'baja' ? '(texto privado, no se guarda)' : $v;
    }

    /** @return array<string, mixed> campo (con puntos si va dentro de otro) => valor */
    private function enviado(Request $request): array
    {
        // Lo escrito para entrar puede ser la contraseña puesta en la casilla equivocada: el agente ya sale aparte.
        if (! $this->quien) {
            return [];
        }
        $out = [];
        $recorrer = function (array $datos, string $delante) use (&$recorrer, &$out) {
            foreach ($datos as $k => $v) {
                $campo = $delante === '' ? (string) $k : $delante.'.'.$k;
                if (count($out) >= 80 || ($delante === '' && preg_match('/^(_|volver)/', $campo))) {
                    continue;
                }
                if ($v instanceof UploadedFile) {
                    $out[$campo] = 'archivo '.$v->getClientOriginalName().' ('.(int) ceil(((int) $v->getSize()) / 1024).' KB)';
                } elseif (is_array($v) && ! array_is_list($v) || is_array($v) && array_filter($v, 'is_array')) {
                    $recorrer($v, $campo);
                } elseif (is_array($v)) {
                    $v = array_values(array_filter($v, fn ($x) => is_scalar($x) && $x !== ''));
                    if ($v) {
                        $out[$campo] = $this->tapar($campo, $v);
                    }
                } elseif ($v !== null && $v !== '') {
                    $out[$campo] = $this->tapar($campo, $v);
                }
            }
        };
        $recorrer($request->isMethodSafe() ? $request->query() : $request->all(), '');

        return $out;
    }

    /** Día y turno de los turnos extra que se nombran por su número, antes de que se puedan borrar. */
    private function leerTurnos(): void
    {
        if (! str_starts_with($this->clave, 'turnos-extra.') && ! str_starts_with($this->clave, 'cuadrantes.')) {
            return;
        }
        $ids = [];
        foreach ($this->datos as $campo => $v) {
            $partes = explode('.', $campo);
            if (in_array($partes[0], ['turnos', 'orden', 'vacante_id', 'otra_id', 'movido', 'plazo_turnos'], true)) {
                foreach ((array) $v as $x) {
                    $ids[] = self::numeroDeTurno($x);
                }
            }
            if (count($partes) === 2) {
                $ids[] = self::numeroDeTurno($partes[1]);
            }
        }
        $ids = array_unique(array_filter($ids));
        if (! $ids) {
            return;
        }
        foreach (DB::table('app_vacantes')->whereIn('id', array_filter($ids, fn ($i) => $i > 0))->get(['id', 'fecha', 'turno']) as $t) {
            $this->turnos[(int) $t->id] = Fechas::corta($t->fecha).' '.CuadranteMensual::labelTurno($t->turno);
        }
        foreach (DB::table('turnos_municipales')->whereIn('id', array_map('abs', array_filter($ids, fn ($i) => $i < 0)))->get(['id', 'fecha_inicio', 'municipio', 'hora_inicio', 'hora_fin']) as $t) {
            $this->turnos[-(int) $t->id] = Fechas::corta($t->fecha_inicio)." {$t->municipio} ({$t->hora_inicio}–{$t->hora_fin})";
        }
    }

    /** Agente al que afecta, si no es quien la hace. */
    private function aQuien(Request $request, ?Policia $quien, ?array $despues): ?int
    {
        if (! $quien || in_array($this->clave, AccionesAuditoria::SIN_SESION, true)) {
            $id = $quien ? 0 : ($this->pendiente ?: $this->deLoEscrito($request));

            return $id ?: null;
        }
        $candidatos = [];
        if ($this->tabla === 'policias') {
            $candidatos[] = $this->id;
        }
        $candidatos[] = self::numero($request->route()->parameter('pid') ?? $request->route()->parameter('policia'));
        foreach (self::A_QUIEN as $campo) {
            $candidatos[] = self::numero($request->input($campo));
        }
        $candidatos[] = $this->deLaInscripcion;
        foreach ([$this->antes, $despues] as $fila) {
            foreach ([...self::DUENO, 'destinatario_id'] as $columna) {
                $candidatos[] = self::numero($fila[$columna] ?? null);
            }
        }
        foreach ($candidatos as $id) {
            if ($id && $id !== (int) $quien->id) {
                return $id;
            }
        }

        return null;
    }

    /** Agente del número o email escrito al entrar o al pedir la contraseña. */
    private function deLoEscrito(Request $request): int
    {
        $escrito = $request->input('username') ?? $request->input('usuario') ?? $request->input('email');
        $escrito = is_string($escrito) ? mb_strtolower(trim($escrito)) : '';
        if ($escrito === '') {
            return 0;
        }

        return (int) Policia::query()->whereRaw('lower(username) = ?', [explode('@', $escrito)[0]])->when(str_contains($escrito, '@'), fn ($q) => $q->orWhereRaw('lower(email) = ?', [$escrito]))
            ->orderBy('id')->value('id');
    }

    /** «Nº 12 · 14/01/2027 · Tarde»: qué registro es. */
    private function que(?array $fila): string
    {
        if (! $fila) {
            return $this->turnos && count($this->turnos) === 1 ? reset($this->turnos) : '';
        }
        $trozos = [$this->tabla === 'policias' ? null : "#{$this->id}"];
        $inicio = $fila['fecha'] ?? $fila['fecha_inicio'] ?? $fila['fecha_solicitante'] ?? null;
        if ($inicio) {
            $fin = $fila['fecha_fin'] ?? null;
            $trozos[] = Fechas::corta($inicio).($fin && substr($fin, 0, 10) !== substr($inicio, 0, 10) ? ' – '.Fechas::corta($fin) : '');
        }
        $turno = $fila['turno'] ?? $fila['turno_solicitante'] ?? null;
        $trozos[] = is_string($turno) && $turno !== '' ? CuadranteMensual::labelTurno($turno) : null;
        $trozos[] = $this->tabla === 'policias' || $this->tabla === 'app_push_moviles' ? null : ($fila['municipio'] ?? $fila['titulo'] ?? $fila['nombre'] ?? null);

        return mb_substr(implode(' · ', array_filter($trozos)), 0, 300);
    }

    /**
     * @param  list<mixed>  $valores
     * @param  list<int>  $mas
     * @return array<int, string> id de agente => «Nº 82 · Nombre»
     */
    private function nombres(array $valores, array $mas): array
    {
        $ids = $mas;
        array_walk_recursive($valores, function ($v) use (&$ids) {
            if ($id = self::numero($v)) {
                $ids[] = $id;
            }
        });

        return $ids ? Policia::query()->whereIn('id', array_slice(array_unique($ids), 0, 200))->get(['id', 'numero_interno', 'username', 'nombre'])
            ->mapWithKeys(fn (Policia $p) => [(int) $p->id => trim('Nº '.($p->numero_interno ?: $p->username).' · '.$p->nombre, ' ·')])->all() : [];
    }

    private function lista(array $datos, array $nombres): string
    {
        return implode(' · ', array_map(fn ($k, $v) => $this->nombreCampo((string) $k).': '.$this->valor((string) $k, $v, $nombres), array_keys($datos), $datos));
    }

    private function nombreCampo(string $campo): string
    {
        return ucfirst(implode(' › ', array_map(fn ($p) => $this->turnos[self::numeroDeTurno($p) ?? 0] ?? self::NOMBRES[$p] ?? mb_strtolower((string) preg_replace(['/_?ids?$/i', '/_/', '/(?<=[a-z])(?=[A-Z])/'], ['', ' ', ' '], $p)), explode('.', $campo))));
    }

    /** @param  array<int, string>  $nombres */
    private function valor(string $campo, mixed $v, array $nombres): string
    {
        if (is_array($v)) {
            return mb_substr(implode(', ', array_map(fn ($x) => $this->valor($campo, $x, $nombres), $v)), 0, 1000);
        }
        if ($v === null || $v === '') {
            return 'nada';
        }
        if (is_bool($v)) {
            return $v ? 'sí' : 'no';
        }
        $v = (string) $v;
        $raiz = explode('.', $campo)[0];
        $ultimo = str_contains($campo, '.') ? substr($campo, strrpos($campo, '.') + 1) : $campo;
        if (($t = self::numeroDeTurno($v)) && isset($this->turnos[$t]) && in_array($raiz, ['turnos', 'orden', 'vacante_id', 'otra_id', 'movido', 'plazo_turnos'], true)) {
            return $this->turnos[$t];
        }
        $esAgente = fn (string $c) => preg_match('/^(agentes?|policias?|sustitutos?|propuesto|destinatarios?|redactor)$|(policia|solicitante|destinatario|redactor|autor|_por|depende_de|asignado|tocaba|user|tutor)_id$|ids$/i', $c) === 1;
        if (($id = self::numero($v)) && isset($nombres[$id]) && ($esAgente($raiz) || $esAgente($ultimo) || preg_match('/Ids(\.|$)/', $campo))) {
            return $nombres[$id];
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}:\d{2}))?/', $v, $m)) {
            return "{$m[3]}/{$m[2]}/{$m[1]}".(isset($m[4]) && $m[4] !== '00:00' ? ' '.$this->horaLocal($v, $m[4]) : '');
        }
        if ($campo === 'estado') {
            return Estados::etiqueta($v, $this->tabla === 'app_solicitudes_cambio' ? 'cambio' : 'solicitud');
        }
        if (in_array($campo, self::SI_O_NO, true) && in_array($v, ['0', '1'], true)) {
            return $v === '1' ? 'sí' : 'no';
        }
        if (preg_match('/turno|modo/', $campo) && preg_match('/^(dia|noche|libre|extra)(@|$)/', $v)) {
            return CuadranteMensual::labelTurno($v);
        }

        return mb_strlen($v) > self::LARGO_VALOR ? mb_substr($v, 0, self::LARGO_VALOR).'…' : $v;
    }

    /** Lo guardado en la base va en UTC («2027-01-04 09:00:00»); lo que envía un formulario («2027-01-04T10:00»), en hora local. */
    private function horaLocal(string $v, string $hora): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $v) ? (new \DateTimeImmutable($v, new \DateTimeZone('UTC')))->setTimezone(Fechas::tz())->format('H:i') : $hora;
    }

    /** @return array<string, string> ajuste («rules.ap.diasApDefecto») => valor */
    private static function ajustesDeLaApp(): array
    {
        $meta = json_decode((string) DB::table('cuadrante_app_state')->where('id', 1)->value('payload'), true)['meta'] ?? [];
        $out = [];
        $recorrer = function (array $datos, string $delante) use (&$recorrer, &$out) {
            foreach ($datos as $k => $v) {
                $campo = $delante === '' ? (string) $k : $delante.'.'.$k;
                if (preg_match(self::SECRETO, (string) $k)) {
                    $out[$campo] = is_scalar($v) && ! str_starts_with((string) $k, 'codigo') ? '(no se guarda)' : (string) json_encode($v);
                } elseif (is_array($v) && $v) {
                    $recorrer($v, $campo);
                } else {
                    $out[$campo] = is_scalar($v) ? (is_bool($v) ? ($v ? 'sí' : 'no') : (string) $v) : '';
                }
            }
        };
        $recorrer(array_diff_key($meta, array_flip([...self::AJUSTES_SIN_INTERES, 'rules'])) + ($meta['rules'] ?? []), '');

        return $out;
    }

    private static function numero(mixed $v): ?int
    {
        return is_int($v) && $v > 0 || is_string($v) && $v !== '' && strlen($v) < 10 && ctype_digit($v) && (int) $v > 0 ? (int) $v : null;
    }

    private static function numeroDeTurno(mixed $v): ?int
    {
        if (! is_scalar($v) || ! preg_match('/^(?:(local|mun)-|(-))?(\d{1,9})$/', (string) $v, $m)) {
            return null;
        }

        return ($m[1] === 'mun' || $m[2] === '-' ? -1 : 1) * (int) $m[3];
    }

    /** Registrar nunca puede impedir lo que hace el agente. */
    private static function sinRomper(\Closure $fn): mixed
    {
        try {
            return $fn();
        } catch (Throwable $e) {
            Log::warning('No se ha podido guardar en Auditoría', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
