@extends('layouts.app')

@section('title', 'Mi cuadrante · Policía Local de Sa Pobla')

@php
    $hoy = now(config('cuadrante.timezone'))->toDateString();
    $abrirCompartir = $errors->has('pin_enlace') || session('enlaceAbierto') || request()->boolean('compartir');
    $abrirGoogle = $complementoGoogle && ($errors->has('calendario_url') || request()->boolean('google'));
@endphp

@section('content')
<div class="container">
<div class="cuadrante-mensual-page is-mine-only is-mine-calendar">
    <div class="cuadrante-mensual-header d-flex justify-content-between mb-4">
        <div class="cuadrante-mensual-header-text">
            <h1>Mi cuadrante · {{ $user->etiqueta() }}</h1>
        </div>
        <div class="cuadrante-mensual-actions d-flex gap-2 no-print">
            <a href="{{ route('cuadrante', ['mes' => $vista['mes']]) }}" class="btn btn-primary" title="Ver el cuadrante de toda la plantilla">Plantilla</a>
            <button type="button" class="btn btn-secondary" id="mi-nota-btn" title="Apuntar una nota en un día de tu cuadrante">+ Nota</button>
            {{-- Lo que se usa menos va en «Más», para que en el móvil quepa todo en una línea. --}}
            <details class="mi-mas" id="mi-mas">
                <summary class="btn btn-secondary" aria-label="Más opciones">Más ▾</summary>
                <div class="mi-mas-menu" role="menu">
                    <button type="button" class="mi-mas-opcion" role="menuitem" id="cuad-pdf" data-orientacion="portrait" data-archivo="Cuadrante {{ $user->etiqueta() }} {{ $vista['mes'] }}.pdf" title="Descargar este mes en PDF">Descargar PDF</button>
                    <button type="button" class="mi-mas-opcion" role="menuitem" id="mi-compartir-btn" aria-controls="mi-compartir" aria-expanded="{{ $abrirCompartir ? 'true' : 'false' }}" title="{{ $enlace ? 'Ver, cambiar el PIN o borrar el link para compartir' : 'Generar un link con PIN para compartir tu cuadrante' }}">Compartir</button>
                    @if ($complementoGoogle)
                        <button type="button" class="mi-mas-opcion" role="menuitem" id="mi-google-btn" aria-controls="mi-google" aria-expanded="{{ $abrirGoogle ? 'true' : 'false' }}" title="Ver tus eventos de Google o de Apple en tu cuadrante, o tu cuadrante en Google Calendar o en el iPhone">Mis calendarios</button>
                    @endif
                </div>
            </details>
        </div>
    </div>

    {{-- Lo que espera su respuesta: al entrar se llega aquí, no a Inicio. --}}
    @if ($pendientes)
        <div class="alert alert-warning nota-aviso no-print" role="status" id="mi-pendientes">
            <div class="nota-aviso-texto"><strong>{{ $pendientes }}</strong></div>
            <div class="nota-aviso-acciones"><a class="btn btn-sm btn-primary" href="{{ route('pendientes.index') }}">Ver pendientes</a></div>
        </div>
    @endif

    {{-- Recordatorios de notas que ya tocan: salen hasta que el agente los da por vistos. --}}
    @foreach ($recordatorios as $r)
        @php($fr = \Illuminate\Support\Carbon::parse($r['fecha'])->locale('es'))
        <div class="alert alert-warning nota-aviso no-print" role="status">
            <div class="nota-aviso-texto">
                <strong>🔔 Recordatorio · {{ $fr->isoFormat('dddd D [de] MMMM') }}</strong>
                <span>{{ $r['texto'] }}</span>
            </div>
            <div class="nota-aviso-acciones">
                <a class="btn btn-sm btn-secondary" href="{{ route('cuadrante', ['mine' => 1, 'mes' => substr($r['fecha'], 0, 7), 'dia' => $r['fecha']]) }}">Ver el día</a>
                <form method="POST" action="{{ route('notas-dia.visto', $r['id']) }}">
                    @csrf
                    <button class="btn btn-sm btn-primary" type="submit">Entendido</button>
                </form>
            </div>
        </div>
    @endforeach

    {{-- Link para compartir el cuadrante (familia…): quien lo abre tiene que poner el PIN. --}}
    <div class="card mb-4 no-print mi-compartir" id="mi-compartir" @unless ($abrirCompartir) hidden @endunless>
        <div class="card-body">
            <h2 class="mi-dia-trabajan-titulo" style="margin-top:0">Compartir mi cuadrante</h2>
            <p class="form-help" style="margin-top:0">Quien tenga el link y el PIN verá tu calendario de cada mes, solo para consultar: sin tus notas ni datos de los compañeros.</p>
            @error('pin_enlace')<div class="alert alert-danger">{{ $message }}</div>@enderror
            @if ($enlace)
                <label class="form-label" for="mi-compartir-url">Link</label>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <input class="form-control" type="text" id="mi-compartir-url" value="{{ route('compartido', $enlace->token) }}" readonly style="flex:1 1 16rem">
                    <button type="button" class="btn btn-primary" id="mi-compartir-copiar">Copiar link</button>
                    <button type="button" class="btn btn-secondary" id="mi-compartir-enviar" hidden>Enviar…</button>
                </div>
                <p class="form-help">Envía también el PIN. Si lo olvidas, pon uno nuevo: no se puede consultar.</p>
                <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end;margin-top:0.75rem">
                    <form method="POST" action="{{ route('cuadrante.enlace.guardar') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                        @csrf
                        <div><label class="form-label" for="mi-compartir-pin">Nuevo PIN</label>
                            <input class="form-control" type="password" id="mi-compartir-pin" name="pin_enlace" inputmode="numeric" pattern="\d{4,8}" minlength="4" maxlength="8" autocomplete="new-password" required placeholder="4 a 8 cifras"></div>
                        <button class="btn btn-secondary" type="submit">Cambiar PIN</button>
                    </form>
                    <form method="POST" action="{{ route('cuadrante.enlace.borrar') }}" data-confirmar="¿Borrar el link? Quien lo tenga ya no podrá ver tu cuadrante." data-confirmar-boton="Borrar link" data-confirmar-peligro>
                        @csrf
                        <button class="btn btn-outline-danger" type="submit">Borrar link</button>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('cuadrante.enlace.guardar') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                    @csrf
                    <div><label class="form-label" for="mi-compartir-pin">PIN para abrir el link</label>
                        <input class="form-control" type="password" id="mi-compartir-pin" name="pin_enlace" inputmode="numeric" pattern="\d{4,8}" minlength="4" maxlength="8" autocomplete="new-password" required placeholder="4 a 8 cifras"></div>
                    <button class="btn btn-primary" type="submit">Generar link</button>
                </form>
            @endif
        </div>
    </div>

    @if (collect($calendariosGoogle)->contains('caducado', true))
        <div class="alert alert-info no-print" id="mi-google-nuevos" role="status" hidden>Hay cambios en los eventos de tus calendarios. <a href="{{ request()->fullUrl() }}">Verlos</a></div>
    @endif

    {{-- Complemento «Mis calendarios» (Google y Apple): sus eventos salen en el calendario, solo para ver. --}}
    @if ($complementoGoogle)
        <div class="card mb-4 no-print mi-compartir" id="mi-google" @unless ($abrirGoogle) hidden @endunless>
            <div class="card-body">
                <h2 class="mi-dia-trabajan-titulo" style="margin-top:0">Mis calendarios de Google y Apple</h2>
                <p class="form-help" style="margin-top:0">Los eventos de tu Google Calendar o de tu calendario de Apple salen en tu cuadrante con la marca <span class="mi-cal-google mi-cal-google-ejemplo" aria-hidden="true">C</span>. Solo los ves tú, y se cambian en Google o en el iPhone. Se actualizan solos cada media hora.</p>
                @error('calendario_url')<div class="alert alert-danger">{{ $message }}</div>@enderror
                @if ($calendariosGoogle)
                    <ul class="mi-google-lista">
                        @foreach ($calendariosGoogle as $c)
                            <li class="mi-google-calendario">
                                <div>
                                    <strong>{{ $c['nombre'] }}</strong>
                                    <span class="form-help" style="margin:0">{{ $c['eventos'] }} {{ $c['eventos'] === 1 ? 'evento' : 'eventos' }}@if ($c['leido_en']) · leído el {{ $c['leido_en'] }}@endif</span>
                                    @if ($c['error'])<span class="mi-google-error">⚠ {{ $c['error'] }}</span>@endif
                                </div>
                                <form method="POST" action="{{ route('calendarios.destroy', $c['id']) }}" data-confirmar="¿Desconectar «{{ $c['nombre'] }}»? Sus eventos dejarán de salir en tu cuadrante." data-confirmar-boton="Desconectar" data-confirmar-peligro>
                                    @csrf
                                    <button class="btn btn-sm btn-outline-danger" type="submit">Desconectar</button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                    <form method="POST" action="{{ route('calendarios.actualizar') }}" style="margin-bottom:1rem">
                        @csrf
                        <button class="btn btn-secondary" type="submit">Actualizar ahora</button>
                    </form>
                @endif
                @if (count($calendariosGoogle) < \App\Services\CalendarioExternoService::MAX_CALENDARIOS)
                    <details class="mi-google-como" @unless ($calendariosGoogle) open @endunless>
                        <summary>{{ $calendariosGoogle ? 'Añadir otro calendario' : 'Conectar un calendario' }}</summary>
                        <p class="form-help mi-google-sistema"><strong>Google Calendar</strong></p>
                        <ol class="form-help mi-google-pasos">
                            <li>En el ordenador, abre <strong>calendar.google.com</strong> (en la app del móvil no sale).</li>
                            <li>Rueda ⚙️ → <strong>Configuración</strong> → a la izquierda, tu calendario → <strong>Integrar el calendario</strong>.</li>
                            <li>Copia la <strong>Dirección secreta en formato iCal</strong> (acaba en <code>basic.ics</code>).</li>
                        </ol>
                        <p class="form-help mi-google-sistema"><strong>Calendario de Apple (iCloud)</strong></p>
                        <ol class="form-help mi-google-pasos">
                            <li>En el iPhone, abre <strong>Calendario</strong> → <strong>Calendarios</strong> (abajo) → la <strong>ⓘ</strong> del calendario.</li>
                            <li>Activa <strong>Calendario público</strong> y toca <strong>Compartir enlace…</strong> → <strong>Copiar</strong> (empieza por <code>webcal://</code>).</li>
                        </ol>
                        <p class="form-help">Pega el enlace aquí. No se lo des a nadie: quien lo tenga ve tu calendario.</p>
                        <form method="POST" action="{{ route('calendarios.store') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                            @csrf
                            <div style="flex:2 1 18rem"><label class="form-label" for="mi-google-url">Enlace del calendario</label>
                                <input class="form-control" type="text" inputmode="url" id="mi-google-url" name="calendario_url" required maxlength="500" autocomplete="off" spellcheck="false" placeholder="https://calendar.google.com/… o webcal://…icloud.com/…"></div>
                            <div style="flex:1 1 9rem"><label class="form-label" for="mi-google-nombre">Nombre (opcional)</label>
                                <input class="form-control" type="text" id="mi-google-nombre" name="calendario_nombre" maxlength="60" value="{{ old('calendario_nombre') }}" placeholder="Personal"></div>
                            <button class="btn btn-primary" type="submit">Conectar</button>
                        </form>
                    </details>
                @endif

                {{-- Al revés: el cuadrante en el calendario del agente, con un enlace privado que leen Google y Apple. --}}
                @unless ($soloConsulta)
                    <div class="mi-propio" id="mi-propio">
                        <h2 class="mi-dia-trabajan-titulo">Ver mi cuadrante en Google Calendar o en el iPhone</h2>
                        <p class="form-help" style="margin-top:0">Tus turnos, con sus horas, y tus ausencias salen en el calendario de tu móvil. Se pone una sola vez y después se actualiza solo, pero <strong>no al momento</strong>: puede tardar varias horas. Para un cambio de última hora, mira siempre Mi cuadrante.</p>
                        @if ($enlaceCalendario)
                            <label class="form-label" for="mi-propio-url">Tu enlace privado</label>
                            <div class="d-flex gap-2" style="flex-wrap:wrap">
                                <input class="form-control" type="text" id="mi-propio-url" value="{{ $enlaceCalendario }}" readonly style="flex:1 1 16rem">
                                <button type="button" class="btn btn-primary" id="mi-propio-copiar">Copiar enlace</button>
                            </div>
                            <p class="form-help">No se lo des a nadie: quien lo tenga ve tus turnos y ausencias, sin PIN.</p>
                            <details class="mi-google-como">
                                <summary>Ponerlo en Google Calendar</summary>
                                <ol class="form-help mi-google-pasos">
                                    <li>Copia el enlace y, en el ordenador, abre <strong>calendar.google.com</strong> (en la app del móvil no se puede añadir).</li>
                                    <li>A la izquierda, en <strong>Otros calendarios</strong>, toca <strong>+</strong> → <strong>Desde URL</strong>.</li>
                                    <li>Pega el enlace y toca <strong>Añadir calendario</strong>.</li>
                                    <li>Después sale también en la app de Google Calendar del móvil. Si no lo ves, ábrela, toca <strong>☰</strong> y marca <strong>Mi cuadrante</strong>.</li>
                                </ol>
                            </details>
                            <details class="mi-google-como">
                                <summary>Ponerlo en el iPhone</summary>
                                <ol class="form-help mi-google-pasos">
                                    <li>Desde el iPhone, toca <strong>Añadir al iPhone</strong> y acepta la suscripción.</li>
                                    <li>Si no se abre, copia el enlace y ve a <strong>Calendario</strong> → <strong>Calendarios</strong> (abajo) → <strong>Añadir calendario</strong> → <strong>Añadir calendario de suscripción</strong>, y pégalo.</li>
                                </ol>
                                <a class="btn btn-secondary" href="{{ preg_replace('#^https?://#', 'webcal://', $enlaceCalendario) }}">Añadir al iPhone</a>
                            </details>
                            <form method="POST" action="{{ route('calendarios.propio.borrar') }}" style="margin-top:0.75rem" data-confirmar="¿Borrar el enlace? Tu cuadrante dejará de actualizarse en los calendarios donde lo hayas puesto." data-confirmar-boton="Borrar enlace" data-confirmar-peligro>
                                @csrf
                                <button class="btn btn-sm btn-outline-danger" type="submit">Borrar enlace</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('calendarios.propio.crear') }}">
                                @csrf
                                <button class="btn btn-primary" type="submit">Crear mi enlace</button>
                            </form>
                        @endif
                    </div>
                @endunless
            </div>
        </div>
    @endif

    @include('partials.selector-mes')

    @if ($soloConsulta)
        <p class="alert alert-info no-print" id="mi-solo-consulta">No tienes cuadrante propio. <strong>Toca un día</strong> para ver quién trabaja.</p>
    @endif

    @include('cuadrante._calendario', ['interactivo' => true])

    <div class="card mb-4 no-print" id="mi-dia" hidden>
        <div class="card-body">
            <div class="d-flex justify-content-between" style="align-items:flex-start;gap:0.5rem">
                <div><h2 id="mi-dia-titulo" style="font-size:1.1rem;margin:0"></h2><p class="text-muted" id="mi-dia-desc" style="margin:0.25rem 0 0"></p></div>
                <button type="button" class="btn btn-sm btn-secondary" id="mi-dia-cerrar" aria-label="Cerrar">×</button>
            </div>
            <div id="mi-dia-acciones">
                <div class="mi-dia-acciones-principales">
                    @foreach ($accionesDia as $a)
                        <a class="btn btn-primary mi-dia-accion-principal" data-url="{{ $a['url'] }}" data-futuro="{{ $a['futuro'] ? 1 : 0 }}" @if ($a['hasta']) data-hasta="{{ $a['hasta'] }}" data-dias-antes="{{ $a['diasAntes'] }}" @endif href="#">{{ $a['label'] }}</a>
                    @endforeach
                </div>
            </div>
            <p class="text-muted" id="mi-dia-ap-luego" style="margin:0.5rem 0 0" hidden></p>
            <p class="text-muted" id="mi-dia-pasado" style="margin:0.5rem 0 0" hidden>Es un día pasado: solo puedes consultarlo.</p>
            <p class="text-muted" id="mi-dia-sin-turno" style="margin:0.5rem 0 0" hidden>Ese día no tienes turno: no hay nada que pedir.</p>
            <div class="mi-dia-trabajan" aria-live="polite">
                <h3 class="mi-dia-trabajan-titulo">Quién trabaja ese día</h3>
                <div id="mi-dia-trabajan-lista"></div>
            </div>
            @if ($complementoGoogle)
                <div class="mi-dia-google" id="mi-dia-google" hidden>
                    <h3 class="mi-dia-trabajan-titulo">De tus calendarios</h3>
                    <ul class="mi-dia-google-lista" id="mi-dia-google-lista"></ul>
                </div>
            @endif
            {{-- Las notas van al final y plegadas: se abren para añadir, editar o borrar. --}}
            <details class="mi-dia-notas" id="mi-dia-notas">
                <summary><span class="mi-dia-notas-icono" aria-hidden="true">✎</span> <span class="mi-dia-trabajan-titulo">Mis notas de este día</span> <span class="mi-dia-notas-cuenta" id="mi-dia-notas-cuenta"></span></summary>
                <p class="form-help" style="margin-top:0">Solo las ves tú. Los días con notas llevan la marca ✎ en el calendario.</p>
                <ul class="mi-dia-notas-lista" id="mi-dia-notas-lista"></ul>
                <form method="POST" action="{{ route('notas-dia.store') }}" id="mi-dia-nota-form">
                    @csrf
                    <input type="hidden" name="fecha" id="mi-dia-nota-fecha" value="{{ old('fecha') }}">
                    <label class="form-label" for="mi-dia-nota-texto">Añadir nota</label>
                    <textarea class="form-control" name="texto" id="mi-dia-nota-texto" rows="3" maxlength="500" required enterkeyhint="done" placeholder="Ej.: cambiar el turno con el 105, llevar el uniforme de gala…">{{ old('texto') }}</textarea>
                    @include('cuadrante._nota-recordar', ['id' => 'mi-dia-nota'])
                    <button class="btn btn-primary mi-dia-nota-guardar" type="submit">Guardar nota</button>
                </form>
            </details>
        </div>
    </div>

    {{-- Una nota de la lista del día (la rellena el JS): editar y borrar. --}}
    <template id="mi-dia-nota-plantilla">
        <li class="mi-dia-nota">
            <p class="mi-dia-nota-texto"></p>
            <p class="mi-dia-nota-recordar" hidden>🔔 <span></span></p>
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-start">
                <details class="mi-dia-nota-editar">
                    <summary class="btn btn-sm btn-secondary">Editar</summary>
                    <form method="POST" data-accion="{{ route('notas-dia.update', 987654321) }}">
                        @csrf
                        <textarea class="form-control" name="texto" rows="3" maxlength="500" required aria-label="Texto de la nota"></textarea>
                        @include('cuadrante._nota-recordar')
                        <button class="btn btn-sm btn-primary" type="submit" style="margin-top:0.4rem">Guardar</button>
                    </form>
                </details>
                <form method="POST" data-accion="{{ route('notas-dia.destroy', 987654321) }}" data-confirmar="¿Borrar esta nota?" data-confirmar-boton="Borrar" data-confirmar-peligro>
                    @csrf
                    <button class="btn btn-sm btn-outline-danger" type="submit">Borrar</button>
                </form>
            </div>
        </li>
    </template>

    @if (! $fila && ! $soloConsulta)
        <p class="text-muted text-center">No tienes días asignados en este mes.</p>
    @endif

    {{-- En el móvil ocupa mucho: plegada, se abre con «Ver leyenda». --}}
    @include('partials.leyenda', ['plegable' => true, 'notas' => ! $soloConsulta])
</div>
</div>
@endsection

@include('cuadrante._pdf')

@push('scripts')
<script>
// Link para compartir: abrir el panel, copiar el link y enviarlo con el menú de compartir del móvil.
(function () {
    var btn = document.getElementById('mi-compartir-btn'), panel = document.getElementById('mi-compartir');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        btn.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        if (!panel.hidden) { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
    });
    var url = document.getElementById('mi-compartir-url');
    if (!url) return;
    var copiar = document.getElementById('mi-compartir-copiar');
    copiar.addEventListener('click', function () {
        var hecho = function () { copiar.textContent = 'Copiado ✓'; setTimeout(function () { copiar.textContent = 'Copiar link'; }, 2000); };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url.value).then(hecho, function () { url.select(); document.execCommand('copy'); hecho(); });
        } else { url.select(); document.execCommand('copy'); hecho(); }
    });
    var enviar = document.getElementById('mi-compartir-enviar');
    if (navigator.share) {
        enviar.hidden = false;
        enviar.addEventListener('click', function () {
            navigator.share({ title: 'Mi cuadrante', text: 'Mi cuadrante de turnos (te pedirá el PIN):', url: url.value }).catch(function () {});
        });
    }
})();

// Enlace privado para Google Calendar y el iPhone: copiarlo.
(function () {
    var btn = document.getElementById('mi-propio-copiar'), url = document.getElementById('mi-propio-url');
    if (!btn) return;
    btn.addEventListener('click', function () {
        var hecho = function () { btn.textContent = 'Copiado ✓'; setTimeout(function () { btn.textContent = 'Copiar enlace'; }, 2000); };
        var aMano = function () { url.select(); document.execCommand('copy'); hecho(); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(url.value).then(hecho, aMano); } else { aMano(); }
    });
})();

// «Más»: se cierra al elegir una opción, al tocar fuera o con Esc.
(function () {
    var mas = document.getElementById('mi-mas');
    if (!mas) return;
    mas.querySelectorAll('.mi-mas-opcion').forEach(function (b) { b.addEventListener('click', function () { mas.open = false; }); });
    document.addEventListener('click', function (e) { if (mas.open && !mas.contains(e.target)) { mas.open = false; } });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && mas.open) { mas.open = false; mas.querySelector('summary').focus(); } });
})();

// Google Calendar: abrir y cerrar el panel.
(function () {
    var btn = document.getElementById('mi-google-btn'), panel = document.getElementById('mi-google');
    if (!btn || !panel) return;
    btn.addEventListener('click', function () {
        panel.hidden = !panel.hidden;
        btn.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
        if (!panel.hidden) { panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }
    });
})();

// Copia de los calendarios con más de media hora: se renueva con la página ya abierta y se avisa si hay cambios.
(function () {
    var aviso = document.getElementById('mi-google-nuevos');
    if (!aviso || !window.fetch || !window.AbortController) return;
    var corte = new AbortController(), cortar = function () { corte.abort(); };
    // Al salir de la página se corta, para que una respuesta tardía no pise la sesión (p. ej. al cerrarla).
    window.addEventListener('pagehide', cortar);
    document.addEventListener('submit', cortar);
    fetch(@json(route('calendarios.renovar')), { method: 'POST', credentials: 'same-origin', signal: corte.signal, headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) } })
        .then(function (r) { return r.ok ? r.json() : {}; })
        .then(function (d) { aviso.hidden = !d.cambios; })
        .catch(function () {});
})();

// Al tocar un día se ve qué hay ese día y accesos directos con la fecha ya puesta.
(function () {
    var panel = document.getElementById('mi-dia');
    if (!panel) return;
    var hoy = @json($hoy), soloConsulta = @json($soloConsulta);
    var trabajan = @json((object) $trabajanPorDia), miNumero = @json($miNumero);
    var turnos = [['dia', 'Día'], ['noche', 'Tarde'], ['extra', 'Extra (horas)']];
    function pintarTrabajan(dia) {
        var lista = document.getElementById('mi-dia-trabajan-lista'), datos = trabajan[dia] || {}, hay = false;
        lista.textContent = '';
        turnos.forEach(function (t) {
            var nums = datos[t[0]] || [];
            if (!nums.length) return;
            hay = true;
            var fila = document.createElement('div');
            fila.className = 'mi-dia-turno mi-dia-turno-' + t[0];
            var label = document.createElement('span');
            label.className = 'mi-dia-turno-label';
            label.textContent = t[1] + ' · ' + nums.length;
            var agentes = document.createElement('div');
            agentes.className = 'mi-dia-agentes';
            nums.forEach(function (n) {
                var chip = document.createElement('span');
                chip.className = 'mi-dia-agente' + (n === miNumero ? ' es-propio' : '');
                chip.textContent = n;
                chip.title = 'Nº ' + n + (n === miNumero ? ' (tú)' : '');
                agentes.appendChild(chip);
            });
            fila.appendChild(label);
            fila.appendChild(agentes);
            lista.appendChild(fila);
        });
        if (!hay) {
            var p = document.createElement('p');
            p.className = 'mi-dia-nadie';
            p.textContent = 'Ningún compañero tiene turno ese día en el cuadrante.';
            lista.appendChild(p);
        }
    }
    var notas = @json((object) $notasPorDia);
    var plantillaNota = document.getElementById('mi-dia-nota-plantilla');
    function pintarNotas(fecha) {
        var lista = document.getElementById('mi-dia-notas-lista'), delDia = notas[Number(fecha.slice(8, 10))] || [];
        lista.textContent = '';
        delDia.forEach(function (n) {
            var li = plantillaNota.content.firstElementChild.cloneNode(true);
            li.querySelector('.mi-dia-nota-texto').textContent = n.texto;
            li.querySelector('textarea').value = n.texto;
            if (n.recordar_en) {
                var aviso = li.querySelector('.mi-dia-nota-recordar');
                aviso.hidden = false;
                aviso.querySelector('span').textContent = 'Te la recordaremos el ' + n.recordar_en + '.';
                li.querySelector('[data-recordar-casilla]').checked = true;
                li.querySelector('[data-recordar-cuando]').hidden = false;
                li.querySelector('[name="recordar_dias"]').value = n.recordar_dias;
                li.querySelector('[name="recordar_hora"]').value = n.recordar_hora;
            }
            li.querySelectorAll('form[data-accion]').forEach(function (f) { f.action = f.getAttribute('data-accion').replace('987654321', String(n.id)); });
            lista.appendChild(li);
        });
        lista.hidden = !delDia.length;
        document.getElementById('mi-dia-notas-cuenta').textContent = delDia.length ? '(' + delDia.length + ')' : '';
        // Al cambiar de día se vacía lo que estuviera a medio escribir para otro y las notas vuelven a plegarse.
        var campoFecha = document.getElementById('mi-dia-nota-fecha');
        if (campoFecha.value !== fecha) {
            document.getElementById('mi-dia-nota-texto').value = '';
            document.getElementById('mi-dia-notas').open = false;
        }
        campoFecha.value = fecha;
    }
    // Eventos de Google Calendar del día (solo para ver).
    var eventos = @json((object) $eventosPorDia), varios = @json(count($calendariosGoogle) > 1);
    function pintarGoogle(dia) {
        var caja = document.getElementById('mi-dia-google');
        if (!caja) return;
        var lista = document.getElementById('mi-dia-google-lista'), delDia = eventos[dia] || [];
        lista.textContent = '';
        delDia.forEach(function (e) {
            var li = document.createElement('li');
            li.className = 'mi-dia-google-evento';
            var hora = document.createElement('span');
            hora.className = 'mi-dia-google-hora';
            hora.textContent = e.hora ? e.hora + (e.fin ? '–' + e.fin : '') : 'Todo el día';
            var titulo = document.createElement('span');
            titulo.textContent = e.titulo + (varios ? ' · ' + e.calendario : '');
            li.appendChild(hora);
            li.appendChild(titulo);
            lista.appendChild(li);
        });
        caja.hidden = !delDia.length;
    }
    function abrir(td) {
        var f = td.getAttribute('data-fecha'), pasado = f < hoy, conTurno = td.getAttribute('data-turno') === '1';
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
        td.classList.add('mi-cal-elegido');
        document.getElementById('mi-dia-titulo').textContent = td.getAttribute('data-dia');
        document.getElementById('mi-dia-desc').textContent = soloConsulta ? '' : td.getAttribute('data-desc');
        var luego = document.getElementById('mi-dia-ap-luego');
        luego.hidden = true;
        panel.querySelectorAll('[data-url]').forEach(function (a) {
            a.href = a.getAttribute('data-url').replace(/FECHA/g, f).replace('MES', f.slice(0, 7)).replace('DIA', String(Number(f.slice(8, 10))));
            // Las peticiones (cambio, AP, vacaciones, compensación) solo en días futuros con turno.
            a.hidden = (pasado || !conTurno) && a.getAttribute('data-futuro') === '1';
            // El AP de un día demasiado lejano todavía no se puede pedir: en lugar del botón, desde cuándo.
            var hasta = a.getAttribute('data-hasta');
            if (!a.hidden && hasta && f > hasta) {
                var p = f.split('-'), abre = new Date(Number(p[0]), Number(p[1]) - 1, Number(p[2]) - Number(a.getAttribute('data-dias-antes')));
                a.hidden = true;
                luego.textContent = 'El AP de este día lo podrás pedir a partir del ' + String(abre.getDate()).padStart(2, '0') + '/' + String(abre.getMonth() + 1).padStart(2, '0') + '/' + abre.getFullYear() + '.';
                luego.hidden = false;
            }
        });
        pintarTrabajan(Number(f.slice(8, 10)));
        pintarNotas(f);
        pintarGoogle(Number(f.slice(8, 10)));
        document.getElementById('mi-dia-pasado').hidden = !pasado || soloConsulta;
        document.getElementById('mi-dia-sin-turno').hidden = pasado || conTurno || soloConsulta;
        panel.hidden = false;
        panel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    document.querySelectorAll('.mi-cal-tocable').forEach(function (td) {
        td.addEventListener('click', function () { abrir(td); });
        td.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(td); } });
    });
    // Tras guardar o borrar una nota se vuelve con ese día abierto (?dia=…), o el que tenía errores.
    var diaAbierto = @json($diaAbierto ?? old('fecha'));
    if (diaAbierto) {
        var tdAbierto = document.querySelector('.mi-cal-tocable[data-fecha="' + diaAbierto + '"]');
        if (tdAbierto) {
            abrir(tdAbierto);
            document.getElementById('mi-dia-notas').open = true;
        }
    }
    // «+ Nota»: abre el día elegido (o hoy, o el primero del mes) y deja el cursor en la nota, sin tener que bajar.
    document.getElementById('mi-nota-btn').addEventListener('click', function () {
        var td = document.querySelector('.mi-cal-tocable.mi-cal-elegido') || document.querySelector('.mi-cal-tocable[data-fecha="' + hoy + '"]') || document.querySelector('.mi-cal-tocable');
        if (!td) return;
        abrir(td);
        var campo = document.getElementById('mi-dia-nota-texto');
        document.getElementById('mi-dia-notas').open = true;
        document.getElementById('mi-dia-notas').scrollIntoView({ behavior: 'smooth', block: 'start' });
        campo.focus({ preventScroll: true });
    });
    // «Recordármelo»: al marcarlo salen los días antes y la hora.
    document.addEventListener('change', function (e) {
        if (!e.target.matches('[data-recordar-casilla]')) return;
        var cuando = e.target.closest('.nota-recordar').querySelector('[data-recordar-cuando]');
        cuando.hidden = !e.target.checked;
    });
    document.getElementById('mi-dia-cerrar').addEventListener('click', function () {
        panel.hidden = true;
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
    });
})();
</script>
@endpush
