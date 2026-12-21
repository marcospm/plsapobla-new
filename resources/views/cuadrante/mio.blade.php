@extends('layouts.app')

@section('title', 'Mi cuadrante · Policía Local de Sa Pobla')

@php
    $hoy = now(config('cuadrante.timezone'))->toDateString();
    $abrirCompartir = $errors->has('pin_enlace') || session('enlaceAbierto') || request()->boolean('compartir');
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
            <button type="button" class="btn btn-secondary" id="cuad-pdf" data-orientacion="portrait" data-archivo="Cuadrante {{ $user->etiqueta() }} {{ $vista['mes'] }}.pdf" title="Descargar este mes en PDF">PDF</button>
            <button type="button" class="btn btn-secondary" id="mi-nota-btn" title="Apuntar una nota en un día de tu cuadrante">+ Nota</button>
            <button type="button" class="btn btn-secondary" id="mi-compartir-btn" aria-controls="mi-compartir" aria-expanded="{{ $abrirCompartir ? 'true' : 'false' }}" title="{{ $enlace ? 'Ver, cambiar el PIN o borrar el link para compartir' : 'Generar un link con PIN para compartir tu cuadrante' }}">Compartir</button>
        </div>
    </div>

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

    @include('partials.selector-mes')

    @include('cuadrante._calendario', ['interactivo' => true])

    <div class="card mb-4 no-print" id="mi-dia" hidden>
        <div class="card-body">
            <div class="d-flex justify-content-between" style="align-items:flex-start;gap:0.5rem">
                <div><h2 id="mi-dia-titulo" style="font-size:1.1rem;margin:0"></h2><p class="text-muted" id="mi-dia-desc" style="margin:0.25rem 0 0"></p></div>
                <button type="button" class="btn btn-sm btn-secondary" id="mi-dia-cerrar" aria-label="Cerrar">×</button>
            </div>
            <div id="mi-dia-acciones">
                <div class="mi-dia-acciones-principales">
                    @foreach (array_filter($accionesDia, fn ($a) => $a['destacado']) as $a)
                        <a class="btn btn-primary mi-dia-accion-principal" data-url="{{ $a['url'] }}" data-futuro="{{ $a['futuro'] ? 1 : 0 }}" href="#">{{ $a['label'] }}</a>
                    @endforeach
                </div>
                <div class="mi-dia-acciones-otras">
                    @foreach (array_filter($accionesDia, fn ($a) => ! $a['destacado']) as $a)
                        <a class="btn btn-sm btn-secondary mi-dia-accion-otra" data-url="{{ $a['url'] }}" data-futuro="{{ $a['futuro'] ? 1 : 0 }}" href="#">{{ $a['label'] }}</a>
                    @endforeach
                </div>
            </div>
            <p class="text-muted" id="mi-dia-pasado" style="margin:0.5rem 0 0" hidden>Es un día pasado: solo puedes consultarlo.</p>
            <p class="text-muted" id="mi-dia-sin-turno" style="margin:0.5rem 0 0" hidden>Ese día no tienes turno: no hay nada que pedir.</p>
            <div class="mi-dia-trabajan" aria-live="polite">
                <h3 class="mi-dia-trabajan-titulo">Quién trabaja ese día</h3>
                <div id="mi-dia-trabajan-lista"></div>
            </div>
            {{-- Las notas van al final y plegadas: se abren para añadir, editar o borrar. --}}
            <details class="mi-dia-notas" id="mi-dia-notas">
                <summary><span class="mi-dia-trabajan-titulo">Mis notas de este día</span> <span class="mi-dia-notas-cuenta" id="mi-dia-notas-cuenta"></span></summary>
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

    @if (!$fila)
        <p class="text-muted text-center">No tienes días asignados en este mes.</p>
    @endif

    {{-- En el móvil ocupa mucho: plegada, se abre con «Ver leyenda». --}}
    @include('partials.leyenda', ['plegable' => true])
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

// Al tocar un día se ve qué hay ese día y accesos directos con la fecha ya puesta.
(function () {
    var panel = document.getElementById('mi-dia');
    if (!panel) return;
    var hoy = @json($hoy);
    var trabajan = @json((object) $trabajanPorDia);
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
                chip.className = 'mi-dia-agente';
                chip.textContent = n;
                chip.title = 'Nº ' + n;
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
    function abrir(td) {
        var f = td.getAttribute('data-fecha'), pasado = f < hoy, conTurno = td.getAttribute('data-turno') === '1';
        document.querySelectorAll('.mi-cal-elegido').forEach(function (x) { x.classList.remove('mi-cal-elegido'); });
        td.classList.add('mi-cal-elegido');
        document.getElementById('mi-dia-titulo').textContent = td.getAttribute('data-dia');
        document.getElementById('mi-dia-desc').textContent = td.getAttribute('data-desc');
        panel.querySelectorAll('[data-url]').forEach(function (a) {
            a.href = a.getAttribute('data-url').replace(/FECHA/g, f).replace('MES', f.slice(0, 7)).replace('DIA', String(Number(f.slice(8, 10))));
            // Las peticiones (cambio, AP, vacaciones, compensación) solo en días futuros con turno.
            a.hidden = (pasado || !conTurno) && a.getAttribute('data-futuro') === '1';
        });
        pintarTrabajan(Number(f.slice(8, 10)));
        pintarNotas(f);
        document.getElementById('mi-dia-pasado').hidden = !pasado;
        document.getElementById('mi-dia-sin-turno').hidden = pasado || conTurno;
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
