<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Support\AppState;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\PlantillasTelegram;
use App\Support\Reglas;
use App\Support\TelegramWebhookRegistro;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Configuraciones (reglas.js): meta.rules en cuadrante_app_state. Solo admin (ruta con rol:admin y,
 * además, la base de datos solo deja cambiar meta.rules a un administrador).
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
        'vacaciones.maxBloquesAnualesDefecto' => ['Bloques anuales de vacaciones', 1, 50, 5],
        'vacaciones.diasPorBloque' => ['Días por bloque', 1, 30, 2],
        'vacaciones.maxPersonasPorGrupo' => ['Máx. del mismo grupo de vacaciones el mismo día', 1, 50, 2],
        'vacaciones.minDotacionPorTurno' => ['Dotación mínima del turno con vacaciones', 0, 50, 3],
        'cambiosTurno.minHorasAntelacion' => ['Antelación mínima de un cambio de turno (horas)', 0, 8760, 72],
        'prolongacion.maxHorasPlazoSolicitud' => ['Plazo para comunicar una prolongación (horas tras el turno)', 0, 720, 6],
        'turnoEspecifico.maxHorasPlazoSolicitud' => ['Plazo para reportar un turno específico (horas tras el turno)', 0, 720, 6],
        'prioridadExtra.desbalanceMinHoras' => ['Desbalance: umbral fijo (horas)', 0, 1000, 6],
        'prioridadExtra.desbalancePctMedia' => ['Desbalance: % sobre la media del grupo', 0, 1000, 35],
        'prioridadExtra.desbalanceMinPersonasGrupo' => ['Desbalance: mínimo de personas para evaluar un grupo', 0, 100, 3],
        'cuadrante.minPoliciasTurno' => ['Policías mínimos de servicio por turno', 1, 50, 3],
        'jornada.maxHoras' => ['Jornada máxima seguida (horas, Art. 1)', 1, 24, 16],
        'jornada.minHorasDescanso' => ['Descanso mínimo entre jornadas (horas)', 0, 24, 11],
        'turnosExtra.minMinutosRango' => ['Duración mínima de un turno extra por horas (minutos)', 0, 720, 30],
        'turnosExtra.diasAvisoSinAsignar' => ['Aviso de turnos extra sin asignar: días antes', 0, 60, 10],
        'avisosTurno.minutosAntesInicio' => ['Aviso de órdenes e instrucciones: minutos antes de empezar el turno', 0, 720, 10],
        'avisosTurno.minutosAntesFin' => ['Recordatorio del parte diario: minutos antes de acabar el turno', 0, 720, 60],
        'sesion.minutosInactividad' => ['Cierre de sesión por inactividad (minutos)', 1, 480, 5],
    ];

    /** Listas de agentes: ruta => etiqueta. */
    public const LISTAS = [
        'turnosExtra.creadoresIds' => 'Pueden crear turnos extra (además de admin y responsables del cuadrante)',
        'turnosExtra.asignadoresIds' => 'Pueden asignar y desasignar turnos extra (además de admin y responsables del cuadrante)',
        'turnoEspecifico.asignadoresIds' => 'Pueden asignar turnos específicos a cualquiera',
        'cuadrante.ajustadoresIds' => 'Responsables del cuadrante (además del admin)',
        'ordenesServicio.gestoresIds' => 'Gestionan órdenes de servicio',
        'sugerencias.destinatariosIds' => 'Reciben las sugerencias del buzón',
        'informeFinDeSemana.destinatariosTelegramIds' => 'Reciben el aviso del informe semanal (app y Telegram)',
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
            $a = $tipo === 'vestuario' ? self::VESTUARIO_DEFECTO : [];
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

    public function index(AppState $state, Reglas $reglas)
    {
        $r = $state->rules();
        $todos = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
        $agentes = $todos->reject(fn ($p) => strtolower((string) $p->username) === 'admin')->values();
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
            'r' => $r, 'leer' => fn ($ruta, $def = null) => self::leer($r, $ruta, $def), 'agentes' => $agentes, 'todos' => $todos, 'tg' => $reglas->telegram(),
            'dias' => array_values(array_filter((array) ($r['diasEspeciales'] ?? []), 'is_array')),
            'excepciones' => $reglas->excepcionesJornada(),
            'modGrupos' => $grupos, 'visible' => fn ($id) => $state->moduloVisible($id),
            'tokenConfigurado' => $reglas->telegram()['botToken'] !== '', 'grupoChat' => (string) $reglas->telegram()['chatGrupo'],
            'tgGuardado' => (array) ($r['telegram'] ?? []), 'webhookListo' => $reglas->telegram()['webhookSecret'] !== '',
            'plantillas' => collect(PlantillasTelegram::CATALOGO)->map(fn ($d, $k) => $d + ['actual' => app(PlantillasTelegram::class)->texto($k), 'activo' => app(PlantillasTelegram::class)->activo($k),
                'cambiado' => trim((string) ($r['telegram']['plantillas'][$k] ?? '')) !== ''])->groupBy('grupo', true),
            'apDistinto' => $agentes->filter(fn ($p) => $p->dias_ap_defecto !== null),
            'vacDistinto' => $agentes->filter(fn ($p) => $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null),
            'reglas' => $reglas, 'suma' => $suma, 'articulos' => ['vestuario' => self::articulos($r, 'vestuario'), 'armamento' => self::articulos($r, 'armamento')],
            'conTelegram' => $agentes->filter(fn ($p) => Reglas::chatId($p->telegram_chat_id)),
            'responsables' => collect(['vestuario' => 'ROLE_RESPONSABLE_VESTUARIO', 'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO'])->map(function ($rol, $tipo) use ($r, $todos) {
                // Como idsResponsableMaterial: la lista de Configuraciones o, si está vacía, quien tenga el rol.
                $ids = array_map('intval', (array) ($r[$tipo]['destinatariosIds'] ?? []));

                return $ids ?: $todos->filter(fn ($p) => in_array($rol, $p->roles(), true))->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
            })->all(),
        ]);
    }

    public function guardar(Request $request, AppState $state)
    {
        $this->aplicar($request->user(), $request->all(), $state);

        return redirect()->route('configuraciones')->with('status', 'Configuración guardada.');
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
            $arts = [];
            $vistos = [];
            foreach (array_values((array) ($in['art'][$tipo] ?? [])) as $i => $a) {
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
            $nuevos["{$tipo}.articulos"] = $arts;
        }
        // Telegram
        $redir = trim((string) ($in['tg_redirect_chat'] ?? ''));
        if ($redir !== '' && ! Reglas::chatId($redir)) {
            throw new ErrorNegocio('El chat de pruebas de Telegram no es válido.');
        }
        if (! empty($in['tg_redirect_all']) && $redir === '') {
            throw new ErrorNegocio('Para el modo prueba de Telegram indica el chat al que se redirigen los avisos.');
        }
        $nuevos['telegram.enabled'] = ! empty($in['tg_enabled']);
        $nuevos['telegram.redirectAll'] = ! empty($in['tg_redirect_all']);
        $nuevos['telegram.redirectChatId'] = $redir;
        $rp = (int) ($in['tg_redirect_policia'] ?? 0);
        $nuevos['telegram.redirectPoliciaId'] = $redir !== '' && $rp && in_array($rp, $validos, true) ? $rp : null;
        $nuevos['telegram.notifyGrupoProlongacion'] = ! empty($in['tg_grupo_prolongacion']);
        // Datos del bot. El token y la clave no se muestran: vacío = se deja el que hay.
        $token = trim((string) ($in['tg_bot_token'] ?? ''));
        if ($token !== '' && ! preg_match('/^\d{5,}:[A-Za-z0-9_-]{30,}$/', $token)) {
            throw new ErrorNegocio('El token del bot no tiene el formato de Telegram (número:letras, el que da @BotFather).');
        }
        if ($token !== '') {
            $nuevos['telegram.botToken'] = $token;
        } elseif (! empty($in['tg_bot_token_borrar'])) {
            $nuevos['telegram.botToken'] = '';
        }
        $usuarioBot = ltrim(trim((string) ($in['tg_bot_username'] ?? '')), '@');
        if ($usuarioBot !== '' && ! preg_match('/^[A-Za-z0-9_]{5,64}$/', $usuarioBot)) {
            throw new ErrorNegocio('El usuario del bot no es válido (p. ej. plsapobla_bot).');
        }
        $nuevos['telegram.botUsername'] = $usuarioBot;
        $grupo = trim((string) ($in['tg_chat_grupo'] ?? ''));
        if ($grupo !== '' && ! Reglas::chatId($grupo)) {
            throw new ErrorNegocio('El chat del grupo de Telegram no es válido.');
        }
        $nuevos['telegram.chatGrupo'] = $grupo;
        $secreto = trim((string) ($in['tg_webhook_secret'] ?? ''));
        if ($secreto !== '' && ! preg_match('/^[A-Za-z0-9_-]{16,256}$/', $secreto)) {
            throw new ErrorNegocio('La clave del webhook debe tener de 16 a 256 caracteres: letras, números, _ o -.');
        }
        if ($secreto !== '') {
            $nuevos['telegram.webhookSecret'] = $secreto;
        } elseif (trim((string) ($state->rules()['telegram']['webhookSecret'] ?? '')) === '' && trim((string) config('services.telegram.webhook_secret')) === '') {
            // Sin clave todavía: se crea una al guardar, para poder registrar el webhook con un clic.
            $nuevos['telegram.webhookSecret'] = Str::random(48);
        }
        // Textos de los mensajes de Telegram (vacío o igual al original = el original).
        if (isset($in['tpl']) && is_array($in['tpl'])) {
            $plantillas = [];
            foreach (PlantillasTelegram::CATALOGO as $clave => $def) {
                $texto = trim(str_replace("\r\n", "\n", (string) ($in['tpl'][$clave] ?? '')));
                if ($texto === '' || $texto === $def['texto']) {
                    continue;
                }
                if (mb_strlen($texto) > 3500) {
                    throw new ErrorNegocio("Texto de Telegram «{$def['titulo']}»: no puede pasar de 3500 caracteres.");
                }
                if ($malos = PlantillasTelegram::marcadoresDesconocidos($clave, $texto)) {
                    throw new ErrorNegocio("Texto de Telegram «{$def['titulo']}»: no existe ".implode(', ', array_map(fn ($m) => "{{$m}}", $malos))
                        .'. Puedes usar: '.implode(' ', array_map(fn ($m) => "{{$m}}", array_keys($def['marcadores']))).'.');
                }
                $plantillas[$clave] = $texto;
            }
            $nuevos['telegram.plantillas'] = $plantillas;
            // Interruptor de cada mensaje: se guardan los encendidos (todos nacen apagados).
            $encendidos = array_keys(array_filter((array) ($in['tpl_on'] ?? [])));
            $nuevos['telegram.activados'] = array_values(array_intersect(array_keys(PlantillasTelegram::CATALOGO), $encendidos));
        }
        $nuevos['cambiosTurno.requiereAprobacionResponsable'] = ! empty($in['ct_requiere_responsable']);
        $nuevos['login.segundoPaso'] = ! empty($in['login_segundo_paso']);
        $nuevos['complementos.calendarioGoogle'] = ! empty($in['complemento_calendarios']);
        // Sant Antoni
        foreach (['inicio', 'fin'] as $k) {
            $v = (string) ($in["sa_{$k}"] ?? '');
            if ($v !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                throw new ErrorNegocio('Fechas de Sant Antoni no válidas.');
            }
            $nuevos["santAntoni.{$k}"] = $v ?: null;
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
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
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
        // Quién recibe vestuario/armamento también lleva el rol (lo usa el bot y la app anterior).
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_VESTUARIO', $nuevos['vestuario.destinatariosIds']);
        $this->sincronizarRol($u, 'ROLE_RESPONSABLE_ARMAMENTO', $nuevos['armamento.destinatariosIds']);
        DB::table('app_auditoria')->insert(['accion' => 'configuraciones', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Configuraciones actualizadas', 'detalle' => 'Telegram '.($nuevos['telegram.enabled'] ? 'activado' : 'desactivado').($nuevos['telegram.redirectAll'] ? ' (modo prueba)' : '').'.', 'canal' => 'app']);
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

    /** Registra (o da de baja) el webhook para que funcionen los botones de Telegram. */
    public function webhookTelegram(Request $request, TelegramWebhookRegistro $registro)
    {
        [$ok, $mensaje] = $request->input('accion') === 'quitar' ? $registro->quitar() : ($request->input('accion') === 'ver' ? $registro->estado() : $registro->registrar());

        return $ok ? redirect()->route('configuraciones')->with('status', $mensaje) : redirect()->route('configuraciones')->withErrors(['tg' => $mensaje]);
    }

    public function probarTelegram(Request $request, Avisos $avisos)
    {
        if ($request->filled('chat')) {
            $chat = Reglas::chatId($request->input('chat'));
            if (! $chat) {
                throw new ErrorNegocio('Ese chat ID no es válido.');
            }
            $ok = app(Reglas::class)->telegram()['enabled'] && $avisos->enviar($chat, "🧪 Prueba del chat de pruebas de la app del cuadrante.\nEnviada por Nº ".$request->user()->etiqueta().'.');

            return $ok ? redirect()->route('configuraciones')->with('status', "Mensaje de prueba enviado al chat {$chat}.")
                : redirect()->route('configuraciones')->withErrors(['tg' => 'No se envió: Telegram está desactivado, falta el token o el chat no ha escrito antes al bot.']);
        }
        $ok = $avisos->grupo("🧪 Prueba de avisos de la app del cuadrante.\nEnviada por Nº ".$request->user()->etiqueta().'.');

        return $ok ? redirect()->route('configuraciones')->with('status', 'Mensaje de prueba enviado al grupo de Telegram.')
            : redirect()->route('configuraciones')->withErrors(['tg' => 'No se envió: revisa que Telegram esté activado (y sin modo prueba sin chat) y que el token del bot y el chat del grupo estén puestos en Telegram → Bot.']);
    }
}
