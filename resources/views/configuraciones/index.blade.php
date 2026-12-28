@extends('layouts.app')

@section('title', 'Configuraciones · Policía Local de Sa Pobla')

@php
    $C = \App\Http\Controllers\ConfiguracionController::class;
    // Valor efectivo (guardado o por defecto) para un campo numérico.
    $num = function (string $ruta) use ($C, $leer) { $v = $leer($ruta); return $v === null || $v === '' ? $C::NUMEROS[$ruta][3] : $v; };
    $campo = function (string $ruta, string $id, ?string $label = null, ?string $ayuda = null) use ($C, $num) {
        [$l, $min, $max, $def] = $C::NUMEROS[$ruta];
        $name = 'n['.str_replace('.', '_', $ruta).']';

        return '<div class="form-group"><label class="form-label" for="'.$id.'">'.e($label ?? $l).'</label>'
            .'<input class="form-control" type="number" id="'.$id.'" name="'.$name.'" min="'.$min.'" max="'.$max.'" required value="'.e($num($ruta)).'" data-def="'.$def.'">'
            .'<p class="form-help">'.e($ayuda ?? 'Por defecto: '.$def.'.').'</p></div>';
    };
    $etq = fn ($p) => ($p->numero_interno ?: ($p->username ?: '#'.$p->id)).($p->nombre ? ' · '.$p->nombre : '');
    $pestanas = [
        'general' => ['General', 'Inicio, sesión y calendario'],
        'ausencias' => ['Permisos y ausencias', 'AP, vacaciones, compensación y cambios'],
        'turnos' => ['Jornada y turnos', 'Límites de jornada, turnos extra y prioridad'],
        'responsables' => ['Responsables', 'Quién gestiona y quién recibe'],
        'material' => ['Vestuario y armamento', 'Artículos y responsables'],
        'avisos' => ['Avisos', 'Avisos del turno y para aprobar'],
    ];
    // Restablecer el cuadrante borra datos de todos: solo el administrador.
    $esAdmin = auth()->user()->isAdmin();
    if ($esAdmin) {
        $pestanas['pruebas'] = ['Pruebas', 'Restablecer el cuadrante'];
    }
@endphp

@section('content')
<div class="container cfg-page" style="max-width:1100px">
    <div class="cfg-header">
        <div>
            <h1>Configuraciones</h1>
            <p class="text-muted">Todas las reglas de la app en un sitio. Cada cifra muestra su valor por defecto debajo. Los cambios no se aplican hasta pulsar <strong>Guardar</strong>.@if ($esAdmin) El contenido de la web pública está en <a href="{{ route('web.edit') }}">Configuración web</a>.@endif</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>

    <form method="POST" action="{{ route('configuraciones.guardar') }}" id="form-reglas" data-confirmar-salida>
        @csrf
        <div class="cfg-layout">
            <nav class="cfg-nav" aria-label="Apartados de configuración">
                <input type="search" class="form-control cfg-buscar" id="cfg-buscar" placeholder="Buscar ajuste…" autocomplete="off" aria-label="Buscar ajuste">
                <div class="cfg-tabs" role="tablist">
                    @foreach ($pestanas as $id => [$titulo, $sub])
                        <button type="button" class="cfg-tab" role="tab" data-cfg-tab="{{ $id }}" aria-controls="cfg-{{ $id }}">
                            <span class="cfg-tab-titulo">{{ $titulo }}</span>
                            <span class="cfg-tab-sub">{{ $sub }}</span>
                        </button>
                    @endforeach
                    <button type="button" class="cfg-tab cfg-tab-todo" role="tab" data-cfg-tab="todo"><span class="cfg-tab-titulo">Ver todo</span><span class="cfg-tab-sub">Todos los apartados seguidos</span></button>
                </div>
            </nav>

            <div class="cfg-panels">
                <p class="cfg-sin-resultados text-muted" id="cfg-sin-resultados" hidden>Ningún ajuste coincide con la búsqueda.</p>

                {{-- ============ GENERAL ============ --}}
                <section class="cfg-panel" id="cfg-general" data-cfg-panel="general" role="tabpanel">
                    <h2 class="cfg-panel-titulo">General</h2>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Menú del inicio</h3>
                            <p class="form-help">Encendido se ve en el inicio; apagado no. Por defecto están encendidos el buzón de sugerencias, el informe semanal, las órdenes de servicio y la auditoría. El administrador ve siempre sus accesos (Policías, Configuraciones…).</p>
                            @foreach ($modGrupos as $grupo => $items)
                                <div class="form-group">
                                    <p class="form-label">{{ $grupo }}</p>
                                    <div class="dashboard-toggles">
                                        @foreach ($items as $id => [$label, $solo])
                                            <label class="config-toggle">
                                                <input type="checkbox" name="mod[{{ $id }}]" value="1" @checked($visible($id))>
                                                <span class="config-toggle-ui" aria-hidden="true"></span>
                                                <span class="config-toggle-text"><strong>{{ $label }}</strong>
                                                    @if ($solo === 'admin')<span class="form-help" style="margin:0">Solo administrador</span>@elseif ($solo === 'mando')<span class="form-help" style="margin:0">Administrador, responsables del cuadrante o supervisor</span>@endif
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Sesión</h3>
                            <div class="cfg-grid-campos">
                                {!! $campo('sesion.minutosInactividad', 'ses-inactividad', 'Cerrar la sesión tras (minutos sin uso)', 'Por defecto: 5 min. Protege el móvil o el ordenador si se queda abierto.') !!}
                            </div>
                            <div class="form-group">
                                <label class="config-toggle">
                                    <input type="checkbox" name="login_segundo_paso" value="1" @checked($leer('login.segundoPaso') === true)>
                                    <span class="config-toggle-ui" aria-hidden="true"></span>
                                    <span class="config-toggle-text"><strong>Verificación al entrar con el nº de agente</strong>
                                        <span class="form-help" style="margin:0">Apagado (por defecto): se entra solo con el número de usuario y la contraseña. Encendido: después hay que escribir el número de agente de cualquier compañero en activo; en cada dispositivo no se vuelve a pedir en 30 días.</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Complementos</h3>
                            <div class="form-group">
                                <label class="config-toggle">
                                    <input type="checkbox" name="complemento_calendarios" value="1" @checked($leer('complementos.calendarioGoogle') === true)>
                                    <span class="config-toggle-ui" aria-hidden="true"></span>
                                    <span class="config-toggle-text"><strong>Mis calendarios de Google y Apple en «Mi cuadrante»</strong>
                                        <span class="form-help" style="margin:0">Apagado (por defecto). Encendido: en «Mi cuadrante» sale el botón «Mis calendarios» y quien quiera puede conectar su Google Calendar o su calendario de Apple; sus eventos salen en su calendario mensual, solo para él. También puede crear un enlace privado para ver su cuadrante en Google Calendar o en el iPhone.</span>
                                    </span>
                                </label>
                            </div>
                            <div class="form-group">
                                <label class="config-toggle">
                                    <input type="checkbox" name="complemento_hoja_extra" value="1" @checked($leer('complementos.hojaHorasExtra') === true)>
                                    <span class="config-toggle-ui" aria-hidden="true"></span>
                                    <span class="config-toggle-text"><strong>Hoja de horas extra en la app</strong>
                                        <span class="form-help" style="margin:0">Apagado (por defecto): la hoja se rellena en papel, como siempre. No salen sus botones ni sus listas y, al terminar el turno, el agente solo recibe un aviso para que la rellene. Encendido: el agente la rellena y la envía en la app, y el responsable la revisa y decide los días de compensación. Las hojas ya guardadas no se borran al apagarlo.</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Farmacias de guardia</h3>
                            <div class="form-group">
                                <label class="form-label" for="cfg-farmacias-municipio">Municipio que sale al entrar</label>
                                <select class="form-control" id="cfg-farmacias-municipio" name="farmacias_municipio">
                                    @foreach (\App\Services\FarmaciasGuardiaService::MUNICIPIOS as $m)<option value="{{ $m }}" @selected($m === $reglas->municipioFarmacias())>{{ $m }}</option>@endforeach
                                </select>
                                <p class="form-help">Por defecto: {{ \App\Services\FarmaciasGuardiaService::MUNICIPIO }}. En la pantalla cada uno puede mirar otro. Está en Inicio → Ayuda → Otros, si ese botón está encendido arriba, en «Menú del inicio».</p>
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Festivos y eventos</h3>
                            <p class="form-help">En un festivo o en un evento de alta asistencia no se puede disfrutar un día de compensación en el turno de tarde (18:00–06:00). El turno de día sí, si queda la dotación mínima. Un evento sin marcar como de alta asistencia no limita las compensaciones.</p>
                            <div id="dias-especiales">
                                @foreach ($dias as $i => $d)
                                    <div class="dia-especial-row">
                                        <input class="form-control de-fecha" type="date" name="dias[{{ $i }}][fecha]" value="{{ $d['fecha'] ?? '' }}" aria-label="Fecha">
                                        <select class="form-control de-tipo" name="dias[{{ $i }}][tipo]" aria-label="Tipo"><option value="festivo" @selected(($d['tipo'] ?? '') !== 'evento')>Festivo</option><option value="evento" @selected(($d['tipo'] ?? '') === 'evento')>Evento</option></select>
                                        <input class="form-control de-etiqueta" type="text" maxlength="80" placeholder="Nombre" name="dias[{{ $i }}][etiqueta]" value="{{ $d['etiqueta'] ?? '' }}" aria-label="Nombre">
                                        <label class="de-alta" @if (($d['tipo'] ?? '') !== 'evento') hidden @endif><input type="checkbox" name="dias[{{ $i }}][alta]" value="1" @checked(\App\Support\Reglas::altaAsistencia($d))> Alta asistencia: la tarde no se puede compensar</label>
                                        <button type="button" class="btn btn-outline-danger btn-sm de-quitar">Quitar</button>
                                    </div>
                                @endforeach
                            </div>
                            <p class="text-muted cfg-vacio" id="dias-vacio" @if (count($dias)) hidden @endif>No hay festivos ni eventos marcados.</p>
                            <button type="button" class="btn btn-volver btn-sm" id="de-anadir">+ Añadir día</button>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Sant Antoni (Art. 19 y 26)</h3>
                            <p class="form-help">Si pones las dos fechas, en ese periodo no se admiten vacaciones ni AP. Déjalas vacías para no aplicar la regla.</p>
                            <div class="cfg-grid-campos">
                                <div class="form-group"><label class="form-label" for="sa-inicio">Inicio</label><input class="form-control" type="date" id="sa-inicio" name="sa_inicio" value="{{ $leer('santAntoni.inicio') }}"></div>
                                <div class="form-group"><label class="form-label" for="sa-fin">Fin</label><input class="form-control" type="date" id="sa-fin" name="sa_fin" value="{{ $leer('santAntoni.fin') }}"></div>
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ PERMISOS Y AUSENCIAS ============ --}}
                <section class="cfg-panel" id="cfg-ausencias" data-cfg-panel="ausencias" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Permisos y ausencias</h2>
                    <p class="form-help cfg-panel-intro">Las cuotas de AP y vacaciones se pueden personalizar por agente en <a href="{{ route('policias.index') }}">Policías</a>.</p>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Motivos de rechazo</h3>
                            <p class="form-help">Al rechazar una solicitud (AP, vacaciones, compensación, cambios de turno…) se pueden elegir con un clic y retocar antes de enviar. Uno por línea.</p>
                            <textarea class="form-control" id="cfg-motivos-rechazo" name="motivos_rechazo" rows="5" maxlength="4000">{{ implode("\n", $reglas->motivosRechazo()) }}</textarea>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Asuntos propios (AP)</h3>
                            <div class="cuota-stat cuota-stat-ap">
                                <label class="form-label" for="ap-dias">Días de AP / año</label>
                                <input class="form-control" type="number" id="ap-dias" name="n[ap_diasApDefecto]" min="0" max="366" required value="{{ $num('ap.diasApDefecto') }}" data-def="{{ $C::NUMEROS['ap.diasApDefecto'][3] }}">
                                <span class="cuota-stat-hint">Norma base: {{ $C::NUMEROS['ap.diasApDefecto'][3] }}</span>
                            </div>
                            @if ($apDistinto->isEmpty())
                                <p class="cuota-overrides-empty">Nadie tiene un AP distinto: toda la plantilla usa este número.</p>
                            @else
                                <div class="cuota-overrides"><p class="cuota-overrides-title">{{ $apDistinto->count() }} policía{{ $apDistinto->count() === 1 ? '' : 's' }} con AP distinto</p>
                                    <ul class="cuota-overrides-list">@foreach ($apDistinto as $p)<li><a href="{{ route('policias.edit', $p->id) }}">{{ $etq($p) }} <em>{{ $p->dias_ap_defecto }} días AP</em></a></li>@endforeach</ul></div>
                            @endif
                            <p class="cfg-subtitulo">Condiciones para pedirlo</p>
                            <div class="cfg-grid-campos">
                                {!! $campo('ap.minHorasAntelacion', 'ap-min-h', 'Antelación mínima (horas, Art. 22)') !!}
                                {!! $campo('ap.maxHorasAntelacion', 'ap-max-h', 'Antelación máxima (horas, Art. 22)', 'Por defecto: 720 h (~1 mes).') !!}
                                {!! $campo('ap.minAgentesEnTurno', 'ap-min-ag', 'Mín. agentes en turno (Art. 20)', 'Por defecto: 3. 0 no exige un mínimo de agentes.') !!}
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Vacaciones</h3>
                            <p class="form-help">Cuota anual de servicios (bloques × días por bloque). Cuentan los servicios de trabajo; los libres del ciclo no consumen cuota.</p>
                            <div class="cuota-formula" aria-label="Cálculo de cuota de vacaciones">
                                <div class="cuota-stat cuota-stat-vac"><label class="form-label" for="vac-bloques">Bloques anuales</label>
                                    <input class="form-control" type="number" id="vac-bloques" name="n[vacaciones_maxBloquesAnualesDefecto]" min="1" max="50" required value="{{ $num('vacaciones.maxBloquesAnualesDefecto') }}" data-def="5">
                                    <span class="cuota-stat-hint">Norma base: 5</span></div>
                                <span class="cuota-formula-op" aria-hidden="true">×</span>
                                <div class="cuota-stat cuota-stat-vac"><label class="form-label" for="vac-dias">Días por bloque</label>
                                    <input class="form-control" type="number" id="vac-dias" name="n[vacaciones_diasPorBloque]" min="1" max="30" required value="{{ $num('vacaciones.diasPorBloque') }}" data-def="2">
                                    <span class="cuota-stat-hint">Norma base: 2</span></div>
                                <span class="cuota-formula-op" aria-hidden="true">=</span>
                                <div class="cuota-stat cuota-stat-total"><span class="cuota-stat-label">Vacaciones / año</span><strong id="vac-total">{{ $num('vacaciones.maxBloquesAnualesDefecto') * $num('vacaciones.diasPorBloque') }}</strong><span class="cuota-stat-unit">servicios</span></div>
                            </div>
                            @if ($vacDistinto->isEmpty())
                                <p class="cuota-overrides-empty">Nadie tiene vacaciones distintas: toda la plantilla usa esta cuota.</p>
                            @else
                                <div class="cuota-overrides"><p class="cuota-overrides-title">{{ $vacDistinto->count() }} policía{{ $vacDistinto->count() === 1 ? '' : 's' }} con vacaciones distintas</p>
                                    <ul class="cuota-overrides-list">@foreach ($vacDistinto as $p)@php $v = $reglas->vacaciones($p); @endphp<li><a href="{{ route('policias.edit', $p->id) }}">{{ $etq($p) }} <em>{{ $v['maxBloquesAnualesDefecto'] }} × {{ $v['diasPorBloque'] }} = {{ $v['diasVacacionesDefecto'] }} días</em></a></li>@endforeach</ul></div>
                            @endif
                            <p class="cfg-subtitulo">Límites al pedirlas</p>
                            <div class="cfg-grid-campos">
                                {!! $campo('vacaciones.maxPersonasPorGrupo', 'vac-grupo', 'Máx. del mismo grupo / día', 'Por defecto: 2. Al menos uno del grupo sigue de servicio. Es el único límite (Art. 23.10 del Reglamento).') !!}
                                {!! $campo('vacaciones.minDotacionPorTurno', 'vac-dotacion', 'Dotación mínima del turno') !!}
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Días de compensación</h3>
                            <p class="form-help">La tarde (18:00–06:00) no se puede compensar en viernes ni en sábado, ni en festivo o evento de alta asistencia.</p>
                            <div class="cfg-grid-campos">
                                {!! $campo('compensacion.minAgentesEnTurno', 'comp-min-ag', 'Dotación mínima en el turno', 'Por defecto: 1. Para pedir y para aprobar el día tienen que quedar al menos estos agentes en el turno. 0 no exige un mínimo.') !!}
                                {!! $campo('compensacion.horasPorDia', 'comp-horas-dia', 'Horas que son un día libre', 'Por defecto: 12, lo que dura un turno. Cuando un agente junta estas horas de compensación, se le convierten en un día. Si lo cambias, los días que ya tiene no varían.') !!}
                            </div>
                            <p class="form-help mb-0">De qué puede ser la compensación (formación, horas extra…) se cambia en <a href="{{ route('compensacion.tipos') }}">Tipos de compensación</a>.</p>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Cambios de turno</h3>
                            <p class="form-help">Un servicio por otro, dentro del mismo año, sin tope de número. Tiene que respetar la jornada y el descanso.</p>
                            <div class="form-group">
                                <label class="config-toggle">
                                    <input type="checkbox" name="ct_requiere_responsable" value="1" @checked($leer('cambiosTurno.requiereAprobacionResponsable') !== false)>
                                    <span class="config-toggle-ui" aria-hidden="true"></span>
                                    <span class="config-toggle-text"><strong>El administrador o un responsable del cuadrante tiene que aprobarlo</strong>
                                        <span class="form-help" style="margin:0">Encendido (por defecto): después de aceptar el compañero, falta una aprobación. Basta con la de un administrador o la de un responsable del cuadrante. Los supervisores ven todos los cambios y reciben un aviso, solo para leer. Ninguno de los dos agentes puede aprobar su propio cambio, salvo que sea responsable del cuadrante. Apagado: el cambio se aplica en el cuadrante en cuanto el compañero acepta.</span>
                                    </span>
                                </label>
                            </div>
                            <div class="cfg-grid-campos">
                                {!! $campo('cambiosTurno.minHorasAntelacion', 'ct-antelacion', 'Horas de antelación mínimas', 'Por defecto: 72 h. 0 no exige antelación.') !!}
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ JORNADA Y TURNOS ============ --}}
                <section class="cfg-panel" id="cfg-turnos" data-cfg-panel="turnos" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Jornada y turnos</h2>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Jornada, descanso y dotación</h3>
                            <p class="form-help">Se comprueban en cambios de turno, turnos extra y prolongaciones.</p>
                            <div class="cfg-grid-campos">
                                {!! $campo('jornada.maxHoras', 'jor-max', 'Jornada máxima seguida (horas, Art. 1)', 'Por defecto: 16 h. Ningún bloque de trabajo encadenado puede pasar de aquí.') !!}
                                {!! $campo('jornada.minHorasDescanso', 'jor-descanso', 'Descanso mínimo entre jornadas (horas)', 'Por defecto: 11 h.') !!}
                                {!! $campo('cuadrante.minPoliciasTurno', 'dot-min', 'Policías mínimos de servicio por turno', 'Por defecto: 3. Por debajo, el cuadrante marca el día con «!» y Turnos extra lo propone para convocar.') !!}
                            </div>

                            <p class="cfg-subtitulo" id="cfg-excepciones">Excepciones por fechas</p>
                            <p class="form-help">Para unos días y horas concretos (fiestas, un evento, un refuerzo…) se pueden usar otras cifras. Mientras dura el periodo mandan estas, y fuera de él, las fijas de arriba. Deja vacía la cifra que no cambie. La jornada máxima y el descanso se miran por la hora a la que empieza cada turno, y los policías mínimos por la hora a la que empieza el día o la tarde (06:00 o 18:00). Si dos periodos se solapan, manda el que empieza más tarde.</p>
                            @php $fijas = ['maxHoras' => $num('jornada.maxHoras'), 'minHorasDescanso' => $num('jornada.minHorasDescanso'), 'minPoliciasTurno' => $num('cuadrante.minPoliciasTurno')]; @endphp
                            <div id="exc-filas">
                                @foreach ($excepciones as $i => $e)
                                    @include('configuraciones._excepcion', ['i' => $i, 'e' => $e])
                                @endforeach
                            </div>
                            <template id="exc-plantilla">@include('configuraciones._excepcion', ['i' => '__I__', 'e' => null])</template>
                            <p class="text-muted cfg-vacio" id="exc-vacio" @if (count($excepciones)) hidden @endif>No hay excepciones: se usan siempre las cifras fijas.</p>
                            <button type="button" class="btn btn-volver btn-sm" id="exc-anadir">+ Añadir excepción</button>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Turnos extra</h3>
                            <div class="cfg-grid-campos">
                                {!! $campo('turnosExtra.minMinutosRango', 'te-min-rango', 'Duración mínima de un turno por horas (minutos)', 'Por defecto: 30 min.') !!}
                                {!! $campo('turnosExtra.diasAvisoSinAsignar', 'te-dias-aviso', 'Avisar de los turnos sin asignar (días antes)', 'Sale resaltado en Inicio y en «Turnos abiertos». Por defecto: 10. Con 0 no se avisa. El responsable del cuadrante también lo puede cambiar en Turnos extra → Turnos abiertos.') !!}
                            </div>
                            <p class="cfg-subtitulo">Quién puede crearlos</p>
                            <p class="form-help">Además de admin y responsables del cuadrante.</p>
                            @include('configuraciones._personas', ['ruta' => 'turnosExtra.creadoresIds', 'label' => 'Pueden crear turnos extra', 'lista' => $agentes, 'extra' => null])
                            <p class="cfg-subtitulo">Quién puede asignar y desasignar personas</p>
                            <p class="form-help">Además de admin y responsables del cuadrante.</p>
                            @include('configuraciones._personas', ['ruta' => 'turnosExtra.asignadoresIds', 'label' => 'Pueden asignar personas', 'lista' => $agentes, 'extra' => null])
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Turnos extra específicos</h3>
                            <div class="cfg-grid-campos">
                                {!! $campo('turnoEspecifico.maxHorasPlazoSolicitud', 'tesp-plazo', 'Plazo para reportar (horas tras fin de turno)', 'Por defecto: 6 h. Horas que tiene el agente tras terminar su turno para reportar horas de especialidad.') !!}
                            </div>
                            <p class="cfg-subtitulo">Quién puede asignarlos a cualquiera</p>
                            <p class="form-help">Además de admin y responsables del cuadrante.</p>
                            @include('configuraciones._personas', ['ruta' => 'turnoEspecifico.asignadoresIds', 'label' => 'Pueden asignar turnos específicos', 'lista' => $agentes, 'extra' => null])
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Prolongación de jornada</h3>
                            <div class="cfg-grid-campos">
                                {!! $campo('prolongacion.maxHorasPlazoSolicitud', 'prol-plazo', 'Plazo para solicitar (horas tras el turno)', 'Por defecto: 6 h. Horas que tiene el agente tras acabar el turno prolongado para registrarla.') !!}
                            </div>
                        </div>
                    </div>

                </section>

                {{-- ============ RESPONSABLES ============ --}}
                <section class="cfg-panel" id="cfg-responsables" data-cfg-panel="responsables" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Responsables</h2>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Responsables del cuadrante</h3>
                            <p class="form-help" id="ayuda-responsables-cuadrante">Gestionan el día a día casi como el administrador: cambian a mano un día del cuadrante (queda en auditoría), piden AP, compensación, vacaciones y bajas en nombre de cualquier agente (quedan aprobadas), aprueban, editan, cancelan y deshacen las solicitudes de todos (también las suyas), hacen cambios de turno manuales, planifican las vacaciones, publican turnos extra, ven el historial de cambios y cambian estas Configuraciones. No pueden generar, borrar ni restablecer cuadrantes, ni tocar la plantilla.</p>
                            @include('configuraciones._personas', ['ruta' => 'cuadrante.ajustadoresIds', 'label' => 'Responsables del cuadrante (además del administrador)', 'lista' => $agentes, 'extra' => null])
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Órdenes de servicio (PDF)</h3>
                            <p class="form-help">Además de admin y responsables del cuadrante, quién puede colgar y eliminar órdenes. Todo el plantel puede consultarlas.</p>
                            @include('configuraciones._personas', ['ruta' => 'ordenesServicio.gestoresIds', 'label' => 'Gestionan órdenes de servicio', 'lista' => $agentes, 'extra' => null])
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Buzón de sugerencias</h3>
                            <p class="form-help">Quién recibe las sugerencias de servicio. Si no marcas a nadie, solo las reciben los administradores. Cada destinatario solo puede marcarlas como leídas. Quien escribe elige si va con su nombre o anónima.</p>
                            @include('configuraciones._personas', ['ruta' => 'sugerencias.destinatariosIds', 'label' => 'Destinatarios', 'lista' => $todos, 'extra' => function ($p) {
                                $x = array_filter([$p->isAdmin() ? 'Admin' : null, $p->isSupervisor() ? 'Supervisor' : null, $p->categoria === 'Subinspector' ? 'Subinspector' : null]);
                                return $x ? ' ('.implode(', ', $x).')' : '';
                            }])
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Informe semanal</h3>
                            <p class="form-help">Quién recibe el informe semanal. Cuando quien lo hace pulsa «Notificar», les llega un aviso con el enlace para abrirlo.</p>
                            @include('configuraciones._personas', ['ruta' => 'informeFinDeSemana.destinatariosIds', 'label' => 'Destinatarios del informe semanal', 'lista' => $agentes, 'extra' => null])
                        </div>
                    </div>
                </section>

                {{-- ============ VESTUARIO Y ARMAMENTO ============ --}}
                <section class="cfg-panel" id="cfg-material" data-cfg-panel="material" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Vestuario y armamento</h2>
                    @foreach (['vestuario' => ['Vestuario', 'Quién recibe y resuelve las peticiones de vestuario. Podrán ver pendientes, aprobar y rechazar.', 'Aparecen en la petición de vestuario. «Pedir descripción» sirve para artículos tipo «Altre uniformitat».'],
                               'armamento' => ['Armamento', 'Quién recibe y resuelve las peticiones de armamento.', 'Pistolas, cargadores, sprays… Si no hay ninguno, el agente no podrá enviar peticiones.']] as $tipo => [$titulo, $ayuda, $ayudaArt])
                        <div class="card cfg-card" data-cfg-card>
                            <div class="card-body">
                                <h3 class="cfg-card-titulo">{{ $titulo }}</h3>
                                <p class="form-help">{{ $ayuda }}</p>
                                @include('configuraciones._personas', ['ruta' => "{$tipo}.destinatariosIds", 'label' => 'Quién recibe las peticiones', 'lista' => $agentes, 'extra' => null, 'seleccion' => $responsables[$tipo]])
                                <p class="cfg-subtitulo">Artículos del formulario</p>
                                <p class="form-help">{{ $ayudaArt }}</p>
                                <div class="table-responsive">
                                    <table class="table table-stack-mobile cfg-art-tabla">
                                        <thead><tr><th>Nombre</th><th>Descripción extra</th><th>Visible</th><th></th></tr></thead>
                                        <tbody id="art-{{ $tipo }}" data-tipo="{{ $tipo }}">
                                        @forelse ($articulos[$tipo] as $i => $a)
                                            <tr data-art>
                                                <td data-label="Nombre"><input type="hidden" name="art[{{ $tipo }}][{{ $i }}][value]" value="{{ $a['value'] }}"><input class="form-control" name="art[{{ $tipo }}][{{ $i }}][label]" value="{{ $a['label'] }}" maxlength="80" required aria-label="Nombre del artículo"></td>
                                                <td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][requiereDetalle]" value="1" @checked($a['requiereDetalle'])> Pedir descripción</label></td>
                                                <td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[{{ $tipo }}][{{ $i }}][activo]" value="1" @checked($a['activo'])> En el formulario</label></td>
                                                <td data-label=""><button type="button" class="btn btn-sm btn-outline-danger" data-art-del>Eliminar</button></td>
                                            </tr>
                                        @empty
                                            <tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>
                                        @endforelse
                                        </tbody>
                                    </table>
                                </div>
                                <div class="cfg-art-nuevo">
                                    <div class="form-group" style="margin:0;flex:1;min-width:180px"><label class="form-label" for="art-nuevo-{{ $tipo }}">Nuevo artículo</label>
                                        <input class="form-control" id="art-nuevo-{{ $tipo }}" maxlength="80" placeholder="{{ $tipo === 'vestuario' ? 'Nombre (ej. Polo hivern)' : 'Nombre (ej. Cargador)' }}"></div>
                                    <button type="button" class="btn btn-volver" data-art-add="{{ $tipo }}">+ Añadir</button>
                                </div>
                                <p class="form-help">Las peticiones antiguas conservan el nombre aunque elimines el artículo.</p>
                            </div>
                        </div>
                    @endforeach
                </section>

                {{-- ============ AVISOS ============ --}}
                <section class="cfg-panel" id="cfg-avisos" data-cfg-panel="avisos" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Avisos</h2>
                    <p class="form-help">Todos los avisos salen en la campana de la app y en los móviles que cada agente ha activado. Cada uno elige cuáles quiere en «Mis notificaciones».</p>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Avisos automáticos del turno</h3>
                            <p class="form-help">Llegan a los agentes que trabajan ese turno según el cuadrante. Solo se envían si «Hojas de servicio» está activado en General → Inicio{{ $visible('hojasServicio') ? '' : ' (ahora está desactivado: no se envía ninguno)' }}.</p>
                            <div class="cfg-grid-campos">
                                {!! $campo('avisosTurno.minutosAntesInicio', 'at-inicio', 'Órdenes e instrucciones: minutos antes de empezar', 'Por defecto: 10 min (máximo 60). Solo se envía si hay órdenes o instrucciones previstas para ese turno (Hojas de servicio → Planificar).') !!}
                                {!! $campo('avisosTurno.minutosAntesFin', 'at-fin', 'Parte diario: minutos antes de acabar', 'Por defecto: 60 min (máximo 60). Recuerda rellenar el parte diario de servicio.') !!}
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Avisos de AEMET</h3>
                            <p class="form-help">Dos veces al día, cada 12 horas, se mira si AEMET tiene avisos de mal tiempo para la zona de sa Pobla (Norte y nordeste de Mallorca). Los que son solo de la costa no salen. Solo funciona con el botón «Otros» encendido en General → Menú del inicio{{ $visible('otros') ? '' : ' (ahora está apagado: no se notifican)' }}.</p>
                            <div class="form-group">
                                <label class="form-label" for="cfg-aemet-niveles">Avisos que se notifican</label>
                                <select class="form-control" id="cfg-aemet-niveles" name="aemet_niveles">
                                    @foreach (\App\Support\Reglas::NIVELES_AEMET as $v => $texto)<option value="{{ $v }}" @selected($v === $reglas->nivelesAemet())>{{ $texto }}</option>@endforeach
                                </select>
                                <p class="form-help">Por defecto: todos. Llegan como cualquier notificación, en la app y en el móvil. Cada agente los puede quitar en «Mis notificaciones».</p>
                            </div>
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Recordatorio del informe semanal</h3>
                            <p class="form-help">Se envía solo si «Informe semanal» está activado en General → Inicio{{ $visible('informeFinDeSemana') ? '' : ' (ahora está desactivado: no se envía)' }}. Los responsables del cuadrante también lo pueden cambiar, en la pantalla «Informe semanal».</p>
                            @include('informes-fds._recordatorio')
                        </div>
                    </div>

                    <div class="card cfg-card" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Quién recibe los avisos para aprobar</h3>
                            <p class="form-help">Se elige en la pantalla de cada apartado, al final («Quién recibe el aviso para aprobar»). Por defecto los recibe todo el que puede aprobar.</p>
                            <div class="d-flex gap-2" style="flex-wrap:wrap">
                                @foreach (\App\Support\DestinatariosAvisos::APARTADOS as $apartadoAv => [$nombreAv, $rutaAv])
                                    <a class="btn btn-volver btn-sm" href="{{ route($rutaAv) }}#destinatarios-avisos">{{ $nombreAv }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </section>

                {{-- ============ PRUEBAS (solo administrador) ============ --}}
                @if ($esAdmin)
                <section class="cfg-panel" id="cfg-pruebas" data-cfg-panel="pruebas" role="tabpanel">
                    <h2 class="cfg-panel-titulo">Pruebas</h2>

                    <div class="card cfg-card cfg-restablecer" data-cfg-card>
                        <div class="card-body">
                            <h3 class="cfg-card-titulo">Restablecer el cuadrante</h3>
                            <p class="form-help">Deja el cuadrante como se generó, con el ciclo Día → Tarde → 4 libres de cada grupo, para poder hacer pruebas desde cero.</p>
                            <ul class="form-help" style="margin:0 0 0.75rem 1.1rem">
                                <li><strong>Se queda:</strong> esta configuración (con grupos, festivos y especialidades), los cuadrantes de los agentes (rehechos desde el ciclo), las fichas de policía (con cuota, especialidades y periodos de tutor), los puntos del mapa y la auditoría.</li>
                                <li><strong>Se borra todo lo demás:</strong> cambios de turno, bajas, vacaciones, AP, compensaciones, prolongaciones, turnos específicos, armamento y vestuario, turnos extra (Sa Pobla y otro municipio, con apuntados, preferencias y hojas de horas extra), hojas de servicio, órdenes de servicio (con sus PDF), informes de fin de semana, sugerencias, todas las notificaciones (avisos de la campana, avisos de turno enviados y mensajes generales con sus lecturas) y los ajustes a mano del cuadrante; menos lo que marques abajo.</li>
                            </ul>
                            @php($conservarMarcado = (array) old('conservar', []))
                            <fieldset id="restablecer-conservar" style="margin:0 0 0.9rem;border:1px solid var(--border, #d9dee5);border-radius:8px;padding:0.6rem 0.85rem 0.75rem">
                                <legend style="font-size:1rem;font-weight:600;padding:0 0.3rem;margin:0;width:auto;float:none">No borrar</legend>
                                <p class="form-help" style="margin:0 0 0.5rem">Lo que marques se queda tal cual, también sus días en el cuadrante (por ejemplo, las vacaciones siguen saliendo como V).</p>
                                <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(15rem,1fr));gap:0.45rem 1rem">
                                    @foreach (\App\Services\CuadranteAdminService::CONSERVABLES_RESTABLECER as $clave => [$etiqueta])
                                        <label class="config-toggle">
                                            <input type="checkbox" name="conservar[]" value="{{ $clave }}" form="form-restablecer" @checked(in_array($clave, $conservarMarcado, true))>
                                            <span class="config-toggle-ui" aria-hidden="true"></span>
                                            <span class="config-toggle-text">{{ $etiqueta }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </fieldset>
                            @error('restablecer')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
                            <button type="button" class="btn btn-outline-danger" id="btn-restablecer" aria-expanded="false" aria-controls="restablecer-confirmar">Restablecer el cuadrante…</button>
                            <div id="restablecer-confirmar" class="cfg-restablecer-confirmar" style="margin-top:0.85rem" @unless ($errors->has('restablecer')) hidden @endunless>
                                <p style="margin:0 0 0.5rem"><strong>No se puede deshacer.</strong> Para confirmarlo, resuelve esta suma:</p>
                                <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                                    <div class="form-group" style="margin:0">
                                        <label class="form-label" for="restablecer-suma">¿Cuánto es {{ $suma[0] }} + {{ $suma[1] }}?</label>
                                        <input class="form-control" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="3" id="restablecer-suma" name="suma" form="form-restablecer" autocomplete="off" required style="max-width:8rem">
                                    </div>
                                    <button type="submit" class="btn btn-danger" form="form-restablecer">Restablecer ahora</button>
                                    <button type="button" class="btn btn-volver" id="btn-restablecer-cancelar">Cancelar</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
                @endif
            </div>
        </div>

        <div class="cfg-savebar">
            <span class="cfg-estado" id="cfg-estado" aria-live="polite">Sin cambios</span>
            <div class="cfg-savebar-botones">
                <button type="button" class="btn btn-volver" id="btn-restaurar" title="Pone en el formulario los valores por defecto de las cifras">Valores por defecto</button>
                <button type="submit" class="btn btn-primary">Guardar</button>
            </div>
        </div>
    </form>
    @if ($esAdmin)<form method="POST" action="{{ route('configuraciones.restablecer') }}" id="form-restablecer">@csrf</form>@endif
</div>
@endsection

@push('scripts')
<script>
(function () {
    var form = document.getElementById('form-reglas');
    var CLAVE = 'cfg-pestana';
    var tabs = [].slice.call(document.querySelectorAll('[data-cfg-tab]'));
    var paneles = [].slice.call(document.querySelectorAll('[data-cfg-panel]'));
    var buscar = document.getElementById('cfg-buscar');
    var sinRes = document.getElementById('cfg-sin-resultados');
    document.body.classList.add('cfg-js');

    // Pestañas: una a la vez; «Ver todo» las enseña seguidas.
    function mostrar(id) {
        if (!id || !tabs.some(function (t) { return t.dataset.cfgTab === id; })) id = 'general';
        tabs.forEach(function (t) {
            var on = t.dataset.cfgTab === id;
            t.classList.toggle('is-activa', on); t.setAttribute('aria-selected', on ? 'true' : 'false');
            // En el móvil las pestañas se deslizan en horizontal: deja la activa a la vista.
            if (on && t.parentNode.scrollWidth > t.parentNode.clientWidth) { t.parentNode.scrollLeft = t.offsetLeft - (t.parentNode.clientWidth - t.offsetWidth) / 2; }
        });
        paneles.forEach(function (p) { p.hidden = id !== 'todo' && p.dataset.cfgPanel !== id; });
        try { sessionStorage.setItem(CLAVE, id); } catch (e) {}
    }
    tabs.forEach(function (t) {
        t.addEventListener('click', function () {
            if (buscar.value) { buscar.value = ''; filtrar(); }
            mostrar(t.dataset.cfgTab);
            if (window.matchMedia('(max-width: 768px)').matches) { document.querySelector('.cfg-panels').scrollIntoView({ block: 'start' }); }
        });
    });
    var inicial = (location.hash || '').replace('#cfg-', '');
    try { inicial = inicial || sessionStorage.getItem(CLAVE); } catch (e) {}
    mostrar(inicial);

    // Buscador: enseña solo las tarjetas que contienen el texto, de cualquier pestaña.
    function filtrar() {
        var q = buscar.value.trim().toLowerCase();
        var hay = false;
        document.querySelectorAll('[data-cfg-card]').forEach(function (c) {
            var ok = !q || c.textContent.toLowerCase().indexOf(q) >= 0;
            c.hidden = !ok; if (ok) hay = true;
        });
        if (q) {
            tabs.forEach(function (t) { t.classList.remove('is-activa'); });
            paneles.forEach(function (p) { p.hidden = !p.querySelector('[data-cfg-card]:not([hidden])'); });
        } else {
            var actual = 'general'; try { actual = sessionStorage.getItem(CLAVE) || 'general'; } catch (e) {}
            mostrar(actual);
        }
        sinRes.hidden = !q || hay;
    }
    buscar.addEventListener('input', function (e) { e.stopPropagation(); filtrar(); });
    buscar.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

    // Un campo no válido en una pestaña oculta: se abre esa pestaña para poder corregirlo.
    form.addEventListener('invalid', function (e) {
        var p = e.target.closest('[data-cfg-panel]');
        if (p && p.hidden) { buscar.value = ''; filtrar(); mostrar(p.dataset.cfgPanel); }
    }, true);

    // Cambios sin guardar
    var estado = document.getElementById('cfg-estado');
    form.addEventListener('input', function () { estado.textContent = 'Cambios sin guardar'; estado.classList.add('is-sucio'); });
    form.addEventListener('change', function (e) { if (e.target !== buscar && !e.target.classList.contains('cfg-list-filter')) { estado.textContent = 'Cambios sin guardar'; estado.classList.add('is-sucio'); } });

    // Restablecer para pruebas: el botón enseña la suma; escribirla no cuenta como «cambios sin guardar».
    var rConf = document.getElementById('restablecer-confirmar'), rBtn = document.getElementById('btn-restablecer');
    // Solo la tiene el administrador.
    if (rBtn) {
        rBtn.addEventListener('click', function () {
            rConf.hidden = false; rBtn.setAttribute('aria-expanded', 'true');
            document.getElementById('restablecer-suma').focus();
        });
        document.getElementById('btn-restablecer-cancelar').addEventListener('click', function () {
            rConf.hidden = true; rBtn.setAttribute('aria-expanded', 'false'); document.getElementById('restablecer-suma').value = '';
        });
        var rConservar = document.getElementById('restablecer-conservar');
        ['input', 'change'].forEach(function (ev) {
            rConf.addEventListener(ev, function (e) { e.stopPropagation(); });
            rConservar.addEventListener(ev, function (e) { e.stopPropagation(); });
        });
        document.getElementById('restablecer-suma').addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('form-restablecer').requestSubmit(); }
        });
    }

    // Total de vacaciones
    var b = document.getElementById('vac-bloques'), d = document.getElementById('vac-dias'), t = document.getElementById('vac-total');
    function total() { t.textContent = (parseInt(b.value, 10) || 0) * (parseInt(d.value, 10) || 0); }
    b.addEventListener('input', total); d.addEventListener('input', total);

    // Restaurar valores de norma (solo números y Sant Antoni; personas y artículos no se tocan)
    document.getElementById('btn-restaurar').onclick = function () {
        confirmarDialogo('¿Poner los valores por defecto en todas las cifras? Las personas autorizadas y los artículos no se cambian. Después hay que pulsar Guardar.', { boton: 'Poner por defecto' }).then(function (si) {
            if (!si) { return; }
            form.querySelectorAll('input[data-def]').forEach(function (i) { i.value = i.dataset.def; });
            form.querySelectorAll('input[name="sa_inicio"], input[name="sa_fin"]').forEach(function (i) { i.value = ''; });
            total(); form.dispatchEvent(new Event('input', { bubbles: true }));
        });
    };

    // Buscar en listas de personas
    document.querySelectorAll('.cfg-list-filter').forEach(function (inp) {
        inp.addEventListener('input', function (e) {
            e.stopPropagation();
            var q = inp.value.trim().toLowerCase();
            inp.nextElementSibling.querySelectorAll('label').forEach(function (l) { l.style.display = !q || l.textContent.toLowerCase().indexOf(q) >= 0 ? '' : 'none'; });
        });
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });

    // Festivos y eventos
    var cont = document.getElementById('dias-especiales'), vacio = document.getElementById('dias-vacio'), n = cont.children.length + 100;
    function revisarVacio() { vacio.hidden = cont.children.length > 0; }
    document.getElementById('de-anadir').onclick = function () {
        var i = n++, div = document.createElement('div'); div.className = 'dia-especial-row';
        div.innerHTML = '<input class="form-control de-fecha" type="date" name="dias[' + i + '][fecha]" aria-label="Fecha" required>' +
            '<select class="form-control de-tipo" name="dias[' + i + '][tipo]" aria-label="Tipo"><option value="festivo">Festivo</option><option value="evento">Evento</option></select>' +
            '<input class="form-control de-etiqueta" type="text" maxlength="80" placeholder="Nombre" name="dias[' + i + '][etiqueta]" aria-label="Nombre">' +
            '<label class="de-alta" hidden><input type="checkbox" name="dias[' + i + '][alta]" value="1"> Alta asistencia: la tarde no se puede compensar</label>' +
            '<button type="button" class="btn btn-outline-danger btn-sm de-quitar">Quitar</button>';
        cont.appendChild(div); revisarVacio(); div.querySelector('input').focus(); form.dispatchEvent(new Event('input', { bubbles: true }));
    };
    // «Alta asistencia» solo se puede marcar en un evento.
    cont.addEventListener('change', function (e) { if (e.target.classList.contains('de-tipo')) { e.target.closest('.dia-especial-row').querySelector('.de-alta').hidden = e.target.value !== 'evento'; } });
    cont.addEventListener('click', function (e) { if (e.target.classList.contains('de-quitar')) { e.target.closest('.dia-especial-row').remove(); revisarVacio(); form.dispatchEvent(new Event('input', { bubbles: true })); } });

    // Excepciones por fechas de jornada, descanso y dotación (cada fila sale de la plantilla #exc-plantilla)
    var excFilas = document.getElementById('exc-filas'), excVacio = document.getElementById('exc-vacio'), excPlantilla = document.getElementById('exc-plantilla'), excN = excFilas.children.length + 100;
    function revisarExc() { excVacio.hidden = excFilas.children.length > 0; }
    document.getElementById('exc-anadir').onclick = function () {
        var caja = document.createElement('div');
        caja.innerHTML = excPlantilla.innerHTML.replace(/__I__/g, String(excN++));
        var fila = caja.firstElementChild;
        excFilas.appendChild(fila); revisarExc(); fila.querySelector('input').focus(); form.dispatchEvent(new Event('input', { bubbles: true }));
    };
    excFilas.addEventListener('click', function (e) { if (e.target.hasAttribute('data-exc-quitar')) { e.target.closest('[data-exc]').remove(); revisarExc(); form.dispatchEvent(new Event('input', { bubbles: true })); } });
    // Artículos de vestuario / armamento
    var k = 1000;
    function filaArt(tipo, label) {
        var i = k++, tr = document.createElement('tr'); tr.setAttribute('data-art', '');
        tr.innerHTML = '<td data-label="Nombre"><input type="hidden" name="art[' + tipo + '][' + i + '][value]" value=""><input class="form-control" name="art[' + tipo + '][' + i + '][label]" maxlength="80" required aria-label="Nombre del artículo"></td>' +
            '<td data-label="Descripción"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][requiereDetalle]" value="1"> Pedir descripción</label></td>' +
            '<td data-label="Activo"><label class="d-flex gap-1" style="align-items:center;margin:0"><input type="checkbox" name="art[' + tipo + '][' + i + '][activo]" value="1" checked> En el formulario</label></td>' +
            '<td data-label=""><button type="button" class="btn btn-sm btn-outline-danger" data-art-del>Eliminar</button></td>';
        tr.querySelector('input[maxlength]').value = label;
        return tr;
    }
    document.querySelectorAll('[data-art-add]').forEach(function (btn) {
        var tipo = btn.dataset.artAdd, inp = document.getElementById('art-nuevo-' + tipo), body = document.getElementById('art-' + tipo);
        function add() {
            var l = inp.value.trim(); if (!l) { alert('Escribe el nombre del artículo.'); inp.focus(); return; }
            var v = body.querySelector('.art-vacio'); if (v) v.remove();
            body.appendChild(filaArt(tipo, l)); inp.value = ''; inp.focus(); form.dispatchEvent(new Event('input', { bubbles: true }));
        }
        btn.onclick = add;
        inp.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); add(); } });
    });
    document.addEventListener('click', function (e) {
        if (!e.target.hasAttribute('data-art-del')) return;
        var tr = e.target.closest('tr'), nombre = tr.querySelector('input[maxlength]').value || 'este artículo';
        confirmarDialogo('¿Eliminar «' + nombre + '» del catálogo? Las peticiones antiguas conservarán el nombre.', { boton: 'Eliminar', peligro: true }).then(function (si) {
            if (!si) { return; }
            var body = tr.parentNode; tr.remove();
            if (!body.querySelector('tr[data-art]')) body.innerHTML = '<tr class="art-vacio"><td colspan="4" class="text-muted">Sin artículos. Añade el primero.</td></tr>';
            form.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });
})();
</script>
@endpush
