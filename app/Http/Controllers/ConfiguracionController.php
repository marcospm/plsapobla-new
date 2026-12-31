<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\ContrasenaOlvidadaController;
use App\Http\Controllers\Auth\LoginController;
use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Services\DiasCompensacionService;
use App\Services\FarmaciasGuardiaService;
use App\Support\AppState;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Configuraciones (reglas.js): meta.rules en cuadrante_app_state. La abren el administrador y los
 * responsables del cuadrante; restablecer el cuadrante, solo el administrador.
 */
class ConfiguracionController extends Controller
{
    /** Campos numéricos: ruta en rules => [etiqueta, min, max, defecto]. */
    public const NUMEROS = [
        'ap.diasApDefecto' => ['Días de AP / año', 0, 366, 5],
        'ap.minHorasAntelacion' => ['Antelación mínima AP (horas, Art. 22)', 0, 8760, 24],
        'ap.maxHorasAntelacion' => ['Antelación máxima AP (horas, Art. 22)', 1, 8760, 720],
        'ap.minAgentesEnTurno' => ['Mín. agentes en turno tras conceder AP (Art. 20)', 0, 50, 3],
        'compensacion.minAgentesEnTurno' => ['Mín. agentes en turno tras conceder compensación', 0, 50, 1],
        'compensacion.horasPorDia' => ['Horas de compensación que son un día libre', 1, 24, 12],
        'vacaciones.maxBloquesAnualesDefecto' => ['Bloques anuales de vacaciones', 1, 50, 5],
        'vacaciones.diasPorBloque' => ['Días por bloque', 1, 30, 2],
        'vacaciones.maxPersonasPorGrupo' => ['Máx. del mismo grupo de vacaciones el mismo día', 1, 50, 2],
        'vacaciones.minDotacionPorTurno' => ['Dotación mínima del turno con vacaciones', 0, 50, 3],
        'cambiosTurno.minHorasAntelacion' => ['Antelación mínima de un cambio de turno (horas)', 0, 8760, 72],
        'prolongacion.maxHorasPlazoSolicitud' => ['Plazo para comunicar una prolongación (horas tras el turno)', 0, 720, 6],
        'cuadrante.minPoliciasTurno' => ['Policías mínimos de servicio por turno', 1, 50, 3],
        'jornada.maxHoras' => ['Jornada máxima seguida (horas, Art. 1)', 1, 24, 16],
        'jornada.minHorasDescanso' => ['Descanso mínimo entre jornadas (horas)', 0, 24, 11],
        'turnosExtra.minMinutosRango' => ['Duración mínima de un turno extra por horas (minutos)', 0, 720, 30],
        'turnosExtra.diasAvisoSinAsignar' => ['Aviso de turnos extra sin asignar: días antes', 0, 60, 10],
        'avisosTurno.minutosAntesInicio' => ['Aviso de órdenes e instrucciones: minutos antes de empezar el turno', 0, 60, 10],
        'avisosTurno.minutosAntesFin' => ['Recordatorio del parte diario: minutos antes de acabar el turno', 0, 60, 60],
        'login.diasCodigo' => ['Código por correo al entrar: días sin volver a pedirlo', 1, LoginController::MAX_DIAS, 30],
        'sesion.horasInactividad' => ['Cierre de sesión por inactividad (horas)', 1, 24, 23],
    ];

    /** Listas de agentes: ruta => etiqueta. */
    public const LISTAS = [
        'turnosExtra.creadoresIds' => 'Pueden crear turnos extra (además de admin y responsables del cuadrante)',
        'turnosExtra.asignadoresIds' => 'Pueden asignar y desasignar turnos extra (además de admin y responsables del cuadrante)',
        'turnoEspecifico.asignadoresIds' => 'Pueden asignar servicios especiales a cualquiera',
        'cuadrante.ajustadoresIds' => 'Responsables del cuadrante (además del admin)',
        'ordenesServicio.gestoresIds' => 'Gestionan órdenes de servicio',
        'sugerencias.destinatariosIds' => 'Reciben las sugerencias del buzón',
        'informeFinDeSemana.destinatariosIds' => 'Reciben el aviso del informe de fin de semana',
        'vestuario.destinatariosIds' => 'Reciben las peticiones de vestuario',
        'armamento.destinatariosIds' => 'Reciben las peticiones de armamento',
    ];

    private static function leer(array $r, string $ruta, mixed $def = null): mixed
    {
        foreach (explode('.', $ruta) as $k) {
            if (! is_array($r) || ! array_key_exists($k, $r)) {
                return $def;
            }
            $r = $r[$k];
        }

        return $r;
    }

    private static function poner(array &$r, string $ruta, mixed $v): void
    {
        $ref = &$r;
        foreach (explode('.', $ruta) as $k) {
            if (! isset($ref[$k]) || ! is_array($ref[$k])) {
                $ref[$k] = [];
            }
            $ref = &$ref[$k];
        }
        $ref = $v;
    }

    public const VESTUARIO_DEFECTO = [
        ['value' => 'calcons_estiu', 'label' => "Calçons d'estiu"], ['value' => 'calcons_hivern', 'label' => "Calçons d'hivern"], ['value' => 'anorak', 'label' => 'Anorak'],
        ['value' => 'xabusquero', 'label' => 'Xabusquero'], ['value' => 'polo_mc', 'label' => 'Polo M/C'], ['value' => 'polo_entretemps', 'label' => 'Polo entretemps'],
        ['value' => 'polo_hivern', 'label' => "Polo d'hivern"], ['value' => 'botes', 'label' => 'Botes'], ['value' => 'gorra', 'label' => 'Gorra'],
        ['value' => 'altre', 'label' => 'Altre uniformitat', 'requiereDetalle' => true],
    ];

    public const ARMAMENTO_DEFECTO = [
        ['value' => 'chaleco', 'label' => 'Chaleco'], ['value' => 'funda_de_arma', 'label' => 'Funda de arma'], ['value' => 'defensa', 'label' => 'Defensa'],
        ['value' => 'grilletes', 'label' => 'Grilletes'], ['value' => 'cinturon', 'label' => 'Cinturón'],
    ];

    /** Clave estable del artículo, sin iconv: en producción TRANSLIT no está disponible y rompía el guardado. */
    private static function slugArticulo(string $label): string
    {
        $s = mb_strtolower($label);
        $s = strtr($s, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n', 'ç' => 'c', '·' => ' ',
        ]);
        $base = trim((string) preg_replace('/[^a-z0-9]+/', '_', $s), '_');

        return substr($base !== '' ? $base : 'item', 0, 48);
    }

    public static function articulos(array $r, string $tipo): array
    {
        $a = $r[$tipo]['articulos'] ?? null;
        if (! is_array($a)) {
            $a = $tipo === 'vestuario' ? self::VESTUARIO_DEFECTO : self::ARMAMENTO_DEFECTO;
        }
        $o = [];
        foreach (array_values($a) as $i => $x) {
            if (is_array($x) && ! empty($x['value'])) {
                $o[] = ['value' => (string) $x['value'], 'label' => (string) ($x['label'] ?? $x['value']), 'requiereDetalle' => ($x['requiereDetalle'] ?? false) === true,
                    'activo' => ($x['activo'] ?? true) !== false, 'orden' => (int) ($x['orden'] ?? $i + 1)];
            }
        }
        usort($o, fn ($a, $b) => $a['orden'] <=> $b['orden']);

        return $o;
    }

    /**
     * Lista de artículos tal como llega del formulario (aquí y en la pantalla del responsable de cada material).
     *
     * @param  array<int|string, mixed>  $filas
     * @return list<array{value: string, label: string, requiereDetalle: bool, activo: bool, orden: int}>
     */
    public static function articulosValidos(string $tipo, array $filas): array
    {
        $arts = [];
        $vistos = [];
        foreach (array_values($filas) as $a) {
            $label = mb_substr(trim((string) ($a['label'] ?? '')), 0, 80);
            $value = preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($a['value'] ?? '')));
            if ($label === '' && $value === '') {
                continue;
            }
            if ($label === '') {
                throw new ErrorNegocio('Hay un artículo de '.$tipo.' sin nombre. Escribe el nombre o elimínalo.');
            }
            if ($value === '') {
                $base = self::slugArticulo($label);
                $value = $base;
                for ($n = 2; in_array($value, $vistos, true); $n++) {
                    $value = "{$base}_{$n}";
                }
            }
            if (in_array($value, $vistos, true)) {
                continue;
            }
            $vistos[] = $value;
            $arts[] = ['value' => $value, 'label' => $label, 'requiereDetalle' => ! empty($a['requiereDetalle']), 'activo' => ! empty($a['activo']), 'orden' => count($arts) + 1];
        }

        return $arts;
    }

    public function index(AppState $state, Reglas $reglas)
    {
        $r = $state->rules();
        $todos = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
        $agentes = $todos->reject(fn ($p) => $p->esCuentaAdmin())->values();
        $grupos = [];
        foreach (AppState::MODULOS as $id => [$label, $grupo, $solo]) {
            if ($id !== 'configuraciones' && ! in_array($id, AppState::OCULTOS, true)) {
                $grupos[$grupo][$id] = [$label, $solo];
            }
        }
        // Suma sencilla para confirmar «Restablecer para pruebas»: el servidor guarda el resultado y lo comprueba.
        $suma = [random_int(2, 9), random_int(2, 9)];
        session(['restablecer_suma' => $suma[0] + $suma[1]]);

        return view('configuraciones.index', [
            'r' => $r, 'leer' => fn ($ruta, $def = null) => self::leer($r, $ruta, $def), 'agentes' => $agentes, 'todos' => $todos,
            'dias' => array_values(array_filter((array) ($r['diasEspeciales'] ?? []), 'is_array')),
            'excepciones' => $reglas->excepcionesJornada(),
            'modGrupos' => $grupos, 'visible' => fn ($id) => $state->moduloVisible($id),
            'apDistinto' => $agentes->filter(fn ($p) => $p->dias_ap_defecto !== null),
            'vacDistinto' => $agentes->filter(fn ($p) => $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null),
            'loginFinMargen' => LoginController::finDelMargen(), 'loginForzado' => LoginController::forzadoEn(),
            'sinEmail' => $todos->reject(fn ($p) => ContrasenaOlvidadaController::emailReal($p->email))->values(),
            'reglas' => $reglas, 'suma' => $suma, 'articulos' => ['vestuario' => self::articulos($r, 'vestuario'), 'armamento' => self::articulos($r, 'armamento')],
            'responsables' => collect(['vestuario' => 'ROLE_RESPONSABLE_VESTUARIO', 'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO'])->map(function ($rol, $tipo) use ($r, $todos) {
                // Como idsResponsableMaterial: la lista de Configuraciones o, si está vacía, quien tenga el rol.
                $ids = array_map('intval', (array) ($r[$tipo]['destinatariosIds'] ?? []));

                return $ids ?: $todos->filter(fn ($p) => in_array($rol, $p->roles(), true))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
            })->all(),
        ]);
    }

    /** AAAA-MM-DD que existe en el calendario (31 de febrero, no). */
    private static function esFecha(string $v): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public function guardar(Request $request, AppState $state)
    {
        $this->aplicar($request->user(), $request->all(), $state);

        return redirect()->route('configuraciones')->with('status', 'Configuración guardada.');
    }

    /** «Pedir el código a todos»: se acaba el margen y se olvidan los dispositivos. No cierra las sesiones abiertas. */
    public function forzarCodigo(Request $request, AppState $state)
    {
        $u = $request->user();
        if (! LoginController::segundoPasoActivo()) {
            throw new ErrorNegocio('Enciende antes el código por correo al entrar y guarda.');
        }
        $state->actualizar($u, function (array &$pl) {
            $pl['meta']['rules']['login']['codigoForzado'] = time();
        });
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Código por correo pedido a todos en su próximo inicio de sesión', 'detalle' => null, 'canal' => 'app']);

        return redirect()->route('configuraciones')->with('status', 'Hecho: a todos los que tienen email se les pedirá el código la próxima vez que inicien sesión.');
    }

    /** «Pedir el código a este agente»: lo mismo que a todos, pero solo a uno. */
    public function forzarCodigoAgente(Request $request, AppState $state)
    {
        $u = $request->user();
        if (! LoginController::segundoPasoActivo()) {
            throw new ErrorNegocio('Enciende antes el código por correo al entrar y guarda.');
        }
        $agente = Policia::find((int) $request->input('agente'));
        if (! $agente || $agente->eliminado || ! $agente->activo) {
            throw new ErrorNegocio('Elige el agente al que se le pedirá el código.');
        }
        if (! ContrasenaOlvidadaController::emailReal($agente->email)) {
            throw new ErrorNegocio("Nº {$agente->etiqueta()} no tiene email en su ficha: no se le puede enviar el código.");
        }
        $state->actualizar($u, function (array &$pl) use ($agente) {
            $pl['meta']['rules']['login']['codigoForzadoAgentes'][$agente->id] = time();
        });
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => "Código por correo pedido a Nº {$agente->etiqueta()} en su próximo inicio de sesión", 'detalle' => null, 'canal' => 'app']);

        return redirect()->route('configuraciones')->with('status', "Hecho: a Nº {$agente->etiqueta()} se le pedirá el código la próxima vez que inicie sesión.");
    }

    /** Valida y guarda el formulario completo (separado de la petición para poder probarlo). */
    public function aplicar(Policia $u, array $in, AppState $state): void
    {
        $nuevos = [];
        foreach (self::NUMEROS as $ruta => [$label, $min, $max]) {
            $v = trim((string) ($in['n'][str_replace('.', '_', $ruta)] ?? ''));
            if ($v === '') {
                continue; // vacío = valor por defecto
            }
            if (! preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
                throw new ErrorNegocio("{$label}: debe ser un número entre {$min} y {$max}.");
            }
            $nuevos[$ruta] = (int) $v;
        }
        if (isset($nuevos['ap.minHorasAntelacion'], $nuevos['ap.maxHorasAntelacion']) && $nuevos['ap.maxHorasAntelacion'] < $nuevos['ap.minHorasAntelacion']) {
            throw new ErrorNegocio('La antelación máxima de AP no puede ser menor que la mínima.');
        }
        $validos = Policia::query()->pluck('id')->map(fn ($i) => (int) $i)->all();
        foreach (array_keys(self::LISTAS) as $ruta) {
            $ids = array_map('intval', (array) ($in['l'][str_replace('.', '_', $ruta)] ?? []));
            $nuevos[$ruta] = array_values(array_unique(array_intersect($ids, $validos)));
        }
        // Artículos de vestuario y armamento
        foreach (['vestuario', 'armamento'] as $tipo) {
            $nuevos["{$tipo}.articulos"] = self::articulosValidos($tipo, (array) ($in['art'][$tipo] ?? []));
        }
        if (is_array($in['recordatorio'] ?? null)) {
            $nuevos['informeFinDeSemana.recordatorio'] = Reglas::validarRecordatorioInforme($in['recordatorio']);
        }
        $nuevos['cambiosTurno.requiereAprobacionResponsable'] = ! empty($in['ct_requiere_responsable']);
        $nuevos['login.segundoPaso'] = ! empty($in['login_segundo_paso']);
        $nuevos['complementos.calendarioGoogle'] = ! empty($in['complemento_calendarios']);
        $nuevos['complementos.hojaHorasExtra'] = ! empty($in['complemento_hoja_extra']);
        // Sant Antoni
        foreach (['inicio', 'fin'] as $k) {
            $v = (string) ($in["sa_{$k}"] ?? '');
            if ($v !== '' && ! self::esFecha($v)) {
                throw new ErrorNegocio('Fechas de Sant Antoni no válidas.');
            }
            $nuevos["santAntoni.{$k}"] = $v ?: null;
        }
        if (! $nuevos['santAntoni.inicio'] !== ! $nuevos['santAntoni.fin']) {
            throw new ErrorNegocio('Sant Antoni: pon las dos fechas, la de inicio y la de fin (o deja las dos vacías).');
        }
        if ($nuevos['santAntoni.inicio'] && $nuevos['santAntoni.fin'] && $nuevos['santAntoni.fin'] < $nuevos['santAntoni.inicio']) {
            throw new ErrorNegocio('Sant Antoni: la fecha de fin es anterior a la de inicio.');
        }
        // Festivos y eventos
        $dias = [];
        foreach ((array) ($in['dias'] ?? []) as $d) {
            $f = (string) ($d['fecha'] ?? '');
            if ($f === '' && trim((string) ($d['etiqueta'] ?? '')) === '') {
                continue;
            }
            if (! self::esFecha($f)) {
                throw new ErrorNegocio('Festivos y eventos: hay un día sin fecha válida. Pon la fecha o quítalo.');
            }
            $tipo = ($d['tipo'] ?? '') === 'evento' ? 'evento' : 'festivo';
            // Se guarda uno de cada tipo por día: con dos eventos el mismo día, basta que uno sea de alta asistencia.
            $alta = $tipo === 'evento' ? ['altaAsistencia' => ! empty($d['alta']) || ! empty($dias["{$f}|evento"]['altaAsistencia'])] : [];
            $dias["{$f}|{$tipo}"] = ['fecha' => $f, 'tipo' => $tipo, 'etiqueta' => mb_substr(trim((string) ($d['etiqueta'] ?? '')), 0, 80)] + $alta;
        }
        ksort($dias);
        $nuevos['diasEspeciales'] = array_values($dias);
        $nuevos['excepcionesJornada'] = self::excepcionesJornada((array) ($in['exc'] ?? []));
        if (isset($in['aemet_niveles'])) {
            if (! is_string($in['aemet_niveles']) || ! isset(Reglas::NIVELES_AEMET[$in['aemet_niveles']])) {
                throw new ErrorNegocio('Avisos de AEMET: elige una opción de la lista.');
            }
            $nuevos['aemet.niveles'] = $in['aemet_niveles'];
        }
        if (array_key_exists('farmacias_municipio', $in)) {
            if (! is_string($in['farmacias_municipio']) || ! FarmaciasGuardiaService::municipioValido($in['farmacias_municipio'])) {
                throw new ErrorNegocio('Farmacias de guardia: elige un municipio de la lista.');
            }
            $nuevos['farmacias.municipio'] = $in['farmacias_municipio'];
        }
        // Motivos de rechazo ya escritos: uno por línea (si no viene el campo, se conserva lo guardado).
        if (array_key_exists('motivos_rechazo', $in)) {
            $motivos = array_map(fn ($m) => mb_substr(trim($m), 0, 200), preg_split('/\R/u', (string) $in['motivos_rechazo']) ?: []);
            $nuevos['motivosRechazo'] = array_slice(array_values(array_unique(array_filter($motivos, fn ($m) => $m !== ''))), 0, 20);
        }
        // Inicio: módulos visibles
        $mods = [];
        foreach (array_keys(AppState::MODULOS) as $id) {
            if (in_array($id, AppState::OCULTOS, true)) {
                // No están en el formulario: se conserva lo guardado.
                $previo = $state->rules()['dashboard']['modulos'][$id] ?? null;
                if (is_bool($previo)) {
                    $mods[$id] = $previo;
                }
            } elseif ($id !== 'configuraciones') {
                $mods[$id] = ! empty($in['mod'][$id]);
            }
        }
        $nuevos['dashboard.modulos'] = $mods;

        $state->actualizar($u, function (array &$pl) use ($nuevos) {
            $rules = (array) ($pl['meta']['rules'] ?? []);
            // Los días de margen de quienes ya habían entrado cuentan desde que se enciende.
            if ($nuevos['login.segundoPaso'] && ($rules['login']['segundoPaso'] ?? false) !== true) {
                $rules['login']['codigoDesde'] = time();
            }
            foreach ($nuevos as $ruta => $v) {
                self::poner($rules, $ruta, $v);
            }
            foreach (array_keys(self::NUMEROS) as $ruta) {
                if (! array_key_exists($ruta, $nuevos)) {
                    [$a, $b] = explode('.', $ruta);
                    unset($rules[$a][$b]);
                }
            }
            $rules['vacaciones']['diasVacacionesDefecto'] = ($rules['vacaciones']['maxBloquesAnualesDefecto'] ?? 5) * ($rules['vacaciones']['diasPorBloque'] ?? 2);
            $pl['meta']['rules'] = $rules;
        });
        // Con menos horas por día, a alguien le pueden llegar ya las que tenía sueltas para un día.
        app(DiasCompensacionService::class)->juntarHorasSueltas($u);
        // Quién recibe vestuario/armamento también lleva el rol (lo usaba la app anterior).
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_VESTUARIO', $nuevos['vestuario.destinatariosIds']);
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_ARMAMENTO', $nuevos['armamento.destinatariosIds']);
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Configuraciones actualizadas', 'detalle' => null, 'canal' => 'app']);
    }

    /**
     * Excepciones por fechas de jornada máxima, descanso mínimo y dotación mínima (filas exc[i][...] del formulario).
     * Una fila vacía se ignora; cada fila válida necesita inicio, fin no anterior y al menos una cifra.
     *
     * @param  array<int|string, mixed>  $filas
     * @return list<array{desde: string, hasta: string, maxHoras: ?int, minHorasDescanso: ?int, minPoliciasTurno: ?int, motivo: string}>
     */
    public static function excepcionesJornada(array $filas): array
    {
        $cifras = ['maxHoras' => 'jornada.maxHoras', 'minHorasDescanso' => 'jornada.minHorasDescanso', 'minPoliciasTurno' => 'cuadrante.minPoliciasTurno'];
        $out = [];
        foreach (array_values($filas) as $n => $e) {
            if (! is_array($e)) {
                continue;
            }
            $valorCampo = fn (string $k) => trim((string) ($e[$k] ?? ''));
            if (implode('', array_map($valorCampo, ['desde', 'hasta', 'motivo', ...array_keys($cifras)])) === '') {
                continue;
            }
            $fila = 'Excepciones por fechas, fila '.($n + 1);
            $desde = Reglas::fechaHora($valorCampo('desde'));
            $hasta = Reglas::fechaHora($valorCampo('hasta'));
            if ($desde === null || $hasta === null) {
                throw new ErrorNegocio("{$fila}: indica el día y la hora de inicio y de fin.");
            }
            if ($hasta < $desde) {
                throw new ErrorNegocio("{$fila}: el fin no puede ser anterior al inicio.");
            }
            $valores = [];
            foreach ($cifras as $k => $ruta) {
                [$label, $min, $max] = self::NUMEROS[$ruta];
                $v = $valorCampo($k);
                if ($v === '') {
                    $valores[$k] = null;

                    continue;
                }
                if (! preg_match('/^\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
                    throw new ErrorNegocio("{$fila} · {$label}: debe ser un número entre {$min} y {$max}.");
                }
                $valores[$k] = (int) $v;
            }
            if (array_filter($valores, fn ($v) => $v !== null) === []) {
                throw new ErrorNegocio("{$fila}: pon al menos una cifra (jornada máxima, descanso o policías mínimos), o quita la fila.");
            }
            $out[] = ['desde' => $desde, 'hasta' => $hasta, ...$valores, 'motivo' => mb_substr($valorCampo('motivo'), 0, 120)];
        }
        usort($out, fn ($a, $b) => [$a['desde'], $a['hasta']] <=> [$b['desde'], $b['hasta']]);

        return $out;
    }

    private function sincronizarRol(Policia $u, string $rol, array $ids): void
    {
        ComoUsuario::run($u, function () use ($rol, $ids) {
            foreach (Policia::query()->get() as $p) {
                $tiene = in_array($rol, $p->roles(), true);
                $debe = in_array((int) $p->id, $ids, true);
                if ($tiene !== $debe) {
                    $roles = $debe ? [...$p->roles(), $rol] : array_values(array_diff($p->roles(), [$rol]));
                    DB::table('policias')->where('id', $p->id)->update(['roles' => Policia::rolesParaBd($roles), 'actualizado_en' => now()]);
                }
            }
        });
    }

    /**
     * Restablecer para pruebas: el cuadrante vuelve a como se generó, sin cambios de turno, bajas, vacaciones, AP,
     * compensaciones, turnos extra ni ajustes a mano, salvo lo marcado en «No borrar». Hay que responder la suma que se
     * enseñó al abrir Configuraciones.
     */
    public function restablecer(Request $request, CuadranteAdminService $cuadrantes)
    {
        $volver = redirect()->to(route('configuraciones').'#cfg-pruebas');
        $esperada = $request->session()->pull('restablecer_suma');
        $respuesta = trim((string) $request->input('suma'));
        if ($esperada === null || $respuesta === '' || ! ctype_digit($respuesta) || (int) $respuesta !== (int) $esperada) {
            return $volver->withInput(['conservar' => (array) $request->input('conservar', [])])
                ->withErrors(['restablecer' => 'La suma no es correcta: no se ha restablecido nada. Prueba otra vez con la nueva suma.']);
        }
        $conservar = array_values(array_intersect(array_keys(CuadranteAdminService::CONSERVABLES_RESTABLECER), array_map('strval', (array) $request->input('conservar', []))));
        $n = $cuadrantes->restablecerParaPruebas($request->user(), $conservar);
        $borrado = collect($n)->except(['cuadrantes', 'dias'])->filter()->map(fn ($v, $k) => "{$v} {$k}")->implode(', ');
        $conservado = collect($conservar)->map(fn ($k) => CuadranteAdminService::CONSERVABLES_RESTABLECER[$k][0])->implode(', ');

        return $volver->with('status', "Cuadrante restablecido: {$n['cuadrantes']} cuadrantes rehechos desde el ciclo."
            .($borrado !== '' ? " Borrado: {$borrado}." : ' No había cambios que borrar.')
            .($conservado !== '' ? " Sin tocar: {$conservado}." : ''));
    }
}
