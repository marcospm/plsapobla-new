@extends('layouts.app')

@section('title', $i->nombre.' · Informe de fin de semana')

@section('content')
@php
    $S = \App\Services\InformeFdsService::class;
    $tv = fn ($k, $campo) => old("turnos.$k.$campo", $turnos[$k][$campo]);
    $numeros = $plantel->map(fn ($p) => (string) ($p->numero_interno ?: $p->id))->all();
    $redacta = $plantel->firstWhere('id', $i->redactor_id);
    $nombres = ['viernes' => 'Viernes', 'sabado' => 'Sábado', 'domingo' => 'Domingo'];
@endphp
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <h1>{{ $i->nombre }}</h1>
            <p class="text-muted"><span class="fds-rango-badge">{{ $nombres['viernes'] }} {{ $S::es($rango['viernes']) }} – {{ $nombres['domingo'] }} {{ $S::es($rango['domingo']) }}</span>
                · Última edición {{ $i->actualizado_en ? (new DateTimeImmutable($i->actualizado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') : '—' }}@if ($i->actualizado_por_id) por núm. {{ $nums[$i->actualizado_por_id] ?? '—' }}@endif</p>
        </div>
        <a href="{{ route('informes-fds.index') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>

    <div class="fds-layout">
        <div>
            <form method="POST" action="{{ route('informes-fds.update', $i->id) }}" id="form-fds" data-confirmar-salida>
                @csrf
                <input type="hidden" name="version" value="{{ $i->actualizado_en }}">
                <details class="card mb-3 fds-datos" open>
                    <summary class="card-body"><strong>Datos del comunicado</strong>
                        <span class="text-muted">{{ $i->idioma === 'es' ? 'Castellano' : 'Català' }} · {{ $redacta ? 'redacta el núm. '.($redacta->numero_interno ?: $redacta->username) : 'falta elegir quién redacta' }}</span></summary>
                    <div class="card-body" style="padding-top:0">
                        <div class="form-group"><label for="fds-nombre">Nombre</label><input id="fds-nombre" name="nombre" class="form-control" maxlength="200" value="{{ old('nombre', $i->nombre) }}"></div>
                        <div class="form-group"><label>Idioma del comunicado</label>
                            <div class="fds-idioma-toggle">
                                <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="ca" @checked(old('idioma', $i->idioma) !== 'es')> Català</label>
                                <label class="btn btn-secondary btn-sm"><input type="radio" name="idioma" value="es" @checked(old('idioma', $i->idioma) === 'es')> Castellano</label>
                            </div></div>
                        <div class="form-group"><label for="fds-red">Agente que redacta</label>
                            <select id="fds-red" name="redactor_id" class="form-control">
                                <option value="">— Seleccionar —</option>
                                @foreach ($plantel as $p)<option value="{{ $p->id }}" data-num="{{ $p->numero_interno ?: $p->username }}" @selected((int) old('redactor_id', $i->redactor_id) === (int) $p->id)>{{ $p->numero_interno ?: $p->username }}{{ $p->nombre ? ' · '.$p->nombre : '' }}</option>@endforeach
                            </select></div>
                        <div class="d-flex gap-2" style="flex-wrap:wrap">
                            <div class="form-group" style="flex:1;min-width:9rem"><label for="fds-fe">Fecha de elaboración</label><input id="fds-fe" type="date" name="fecha_elaboracion" class="form-control" value="{{ old('fecha_elaboracion', substr((string) $i->fecha_elaboracion, 0, 10)) }}"></div>
                            <div class="form-group" style="flex:1;min-width:7rem"><label for="fds-he">Hora</label><input id="fds-he" type="time" name="hora_elaboracion" class="form-control" value="{{ old('hora_elaboracion', $i->hora_elaboracion) }}"></div>
                        </div>
                    </div>
                </details>
                <div class="card mb-3"><div class="card-body">
                    <h2 class="fds-titulo">Turnos del fin de semana</h2>
                    <p class="text-muted fds-nota">Los agentes salen según el cuadrante. Escribe los servicios destacados, uno por línea. Un turno sin nada escrito no sale en el informe.</p>
                    <div class="fds-aviso-cuadrante" id="fds-poner-todos" hidden>
                        <span>Hay turnos sin agentes y el cuadrante dice quién está.</span>
                        <button type="button" class="btn btn-primary btn-sm">Marcar los del cuadrante</button>
                    </div>
                    @foreach ($S::DIAS as $dia)
                        {{-- Se empieza a escribir por el viernes: los otros dos días salen plegados. --}}
                        <details class="fds-dia-block" @if ($dia === 'viernes') open @endif>
                            <summary><span>{{ $nombres[$dia] }} · {{ $S::es($rango[$dia]) }}</span> <span class="fds-dia-estado" data-dia="{{ $dia }}"></span></summary>
                            <div class="fds-dia-body">
                            @foreach ($S::TURNOS as $tu)
                                @php
                                    $k = "{$dia}_{$tu}";
                                    $sel = array_map('strval', (array) $tv($k, 'agentes'));
                                    $titulo = $tu === 'dia' ? 'Turno de día' : 'Turno de tarde';
                                @endphp
                                <div class="fds-turno-block" data-fds-turno="{{ $k }}">
                                    <div class="fds-turno-title">{{ $titulo }}</div>
                                    <p class="fds-de-turno"><span class="text-muted">De turno:</span> <strong class="js-fds-marcados"></strong></p>
                                    <p class="fds-cuadrante js-fds-distinto" hidden><span></span> <button type="button" class="btn btn-secondary btn-sm">Poner los del cuadrante</button></p>
                                    <details class="fds-cambiar">
                                        <summary>Cambiar agentes</summary>
                                        <div class="fds-agentes-chips">
                                            @foreach ($plantel as $n => $p)
                                                @php $on = in_array($numeros[$n], $sel, true); @endphp
                                                <label class="fds-agente-chip{{ $on ? ' selected' : '' }}" title="{{ $numeros[$n] }}{{ $p->nombre ? ' · '.$p->nombre : '' }}">
                                                    <input type="checkbox" name="turnos[{{ $k }}][agentes][]" value="{{ $numeros[$n] }}" @checked($on)>
                                                    <span class="num">{{ $numeros[$n] }}</span> <span>{{ explode(' ', (string) $p->nombre)[0] }}</span>
                                                </label>
                                            @endforeach
                                            {{-- Quien ya no está en la plantilla sigue en los informes en que estaba. --}}
                                            @foreach (array_diff($sel, $numeros) as $num)
                                                <label class="fds-agente-chip selected"><input type="checkbox" name="turnos[{{ $k }}][agentes][]" value="{{ $num }}" checked> <span class="num">{{ $num }}</span></label>
                                            @endforeach
                                        </div>
                                    </details>
                                    <div class="form-label">Servicios destacados</div>
                                    @include('mensajes-generales.editor', ['id' => "t-{$k}", 'valor' => (string) $tv($k, 'texto'), 'campo' => "turnos[{$k}][texto]", 'sencillo' => true,
                                        'etiqueta' => 'Servicios destacados, '.mb_strtolower($nombres[$dia].', '.$titulo), 'marcador' => 'Un servicio por línea'])
                                </div>
                            @endforeach
                            </div>
                        </details>
                    @endforeach
                </div></div>

                <div class="fds-guardar">
                    <span id="fds-guardado" role="status">{{ $errors->any() ? 'Sin guardar' : 'Todo guardado' }}</span>
                    <button type="submit" class="btn btn-primary">Guardar</button>
                </div>
            </form>

            @if ($S::conHojas())
            <div class="card mb-3"><div class="card-body">
                <h2 class="fds-titulo">Copiar de las hojas de servicio</h2>
                <p class="text-muted fds-nota">Copia los servicios anotados en las hojas de servicio de este fin de semana (no modifica las hojas). Guarda antes lo que hayas escrito.</p>
                <form method="POST" action="{{ route('informes-fds.importar', $i->id) }}" class="d-flex gap-2" style="flex-wrap:wrap">
                    @csrf
                    <button class="btn btn-secondary" name="todos" value="0">Rellenar turnos vacíos</button>
                    <button class="btn btn-secondary" name="todos" value="1" data-confirmar="Se sustituirán los textos de los turnos que tengan hoja de servicio. ¿Continuar?">Reemplazar con las hojas</button>
                </form>
            </div></div>
            @endif
        </div>

        <div>
            <div class="card mb-3"><div class="card-body">
                <h2 class="fds-titulo">Cuando lo termines</h2>
                @if ($puedeNotificar)
                    <form method="POST" action="{{ route('informes-fds.notificar', $i->id) }}" id="fds-notificar" class="fds-terminar">@csrf
                        <p class="form-help">
                            @if ($destinatarios->isEmpty())
                                Nadie configurado para recibirlo (Configuraciones → Informe de fin de semana).
                            @else
                                Avisa en la app a {{ $destinatarios->map(fn ($p) => 'Nº '.($p->numero_interno ?: $p->username))->implode(', ') }}.
                            @endif
                            @if ($i->notificado_en)<br>Ya notificado el {{ (new DateTimeImmutable($i->notificado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}{{ $notificadoPor ? ' por Nº '.($notificadoPor->numero_interno ?: $notificadoPor->username) : '' }}.@endif
                        </p>
                        <button class="btn btn-primary" type="submit" @disabled($destinatarios->isEmpty())>{{ $i->notificado_en ? 'Notificar otra vez' : 'Notificar' }}</button>
                    </form>
                @endif
                <p class="form-help" style="margin:0 0 .5rem">{{ $puedeNotificar ? 'O descárgalo' : 'Descárgalo' }} para enviarlo por WhatsApp:</p>
                <div class="d-flex gap-2" style="flex-wrap:wrap">
                    <button type="button" class="btn btn-secondary" id="fds-pdf">Descargar PDF</button>
                    <a class="btn btn-secondary" id="fds-word" href="{{ route('informes-fds.word', $i->id) }}">Word</a>
                    <button type="button" class="btn btn-secondary" id="fds-copiar">Copiar texto</button>
                </div>
                <p id="fds-status" class="fds-status" aria-live="polite"></p>
            </div></div>
            <h2 class="fds-titulo">Vista previa</h2>
            @include('informes-fds._hoja')
        </div>
    </div>

    @if ($puedeEliminar)
        <form method="POST" action="{{ route('informes-fds.destroy', $i->id) }}" class="mt-4" data-confirmar="¿Eliminar este informe de fin de semana? Esta acción no se puede deshacer." data-confirmar-peligro>
            @csrf<button @class(['btn btn-danger btn-sm', 'con-escudo' => (int) $i->creado_por_id !== (int) auth()->id()])>Eliminar informe</button>
        </form>
    @endif
</div>
@endsection

@push('scripts')
@include('informes-fds._descargas-js')
@include('partials.editor-formato-js')
<script>
(function () {
    var IDIOMAS = @json($S::I18N), F = { viernes: @json($S::es($rango['viernes'])), sabado: @json($S::es($rango['sabado'])), domingo: @json($S::es($rango['domingo'])) };
    var CUADRANTE = @json($cuadrante), DIAS = ['viernes', 'sabado', 'domingo'], TURNOS = ['dia', 'noche'];
    var form = document.getElementById('form-fds'), todos = document.getElementById('fds-poner-todos');
    var sucio = @json($errors->any()), L;
    function el(id) { return document.getElementById(id); }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
    function fmt(t) { var a = [].slice.call(arguments, 1), i = 0; return t.replace(/%s/g, function () { return a[i++]; }); }
    function lista(n, y) { n = n.slice().sort(function (a, b) { return (+a - +b) || a.localeCompare(b); }); if (n.length < 2) { return n[0] || ''; } return n.slice(0, -1).join(', ') + ' ' + y + ' ' + n[n.length - 1]; }
    function bloque(k) { return form.querySelector('[data-fds-turno="' + k + '"]'); }
    function casillas(k) { return [].slice.call(bloque(k).querySelectorAll('.fds-agente-chip input')); }
    function marcados(k) { return casillas(k).filter(function (c) { return c.checked; }).map(function (c) { return c.value; }); }
    function iguales(a, b) { return a.slice().sort().join('|') === b.slice().sort().join('|'); }

    /** Lo escrito en un editor, línea a línea, con su negrita, cursiva y subrayado (como TextoConFormato::lineas). */
    function lineas(area) {
        var out = [{ html: '', numerada: false }], marcas = { B: 'strong', STRONG: 'strong', I: 'em', EM: 'em', U: 'u' };
        function nueva(numerada) { out.push({ html: '', numerada: numerada }); }
        (function recorrer(nodo, abiertas, numerada) {
            nodo.childNodes.forEach(function (h) {
                if (h.nodeType === 3) {
                    h.nodeValue.split(/\r?\n/).forEach(function (t, n) {
                        if (n) { nueva(false); }
                        out[out.length - 1].html += abiertas.reduceRight(function (html, tag) { return '<' + tag + '>' + html + '</' + tag + '>'; }, esc(t));
                    });
                } else if (h.nodeType === 1) {
                    var esBloque = /^(DIV|P|UL|OL|LI|BR)$/.test(h.tagName);
                    if (esBloque) { nueva(h.tagName === 'LI' && numerada); }
                    recorrer(h, marcas[h.tagName] ? abiertas.concat(marcas[h.tagName]) : abiertas, h.tagName === 'OL' || (h.tagName !== 'UL' && numerada));
                    if (esBloque && h.tagName !== 'BR') { nueva(false); }
                }
            });
        })(area, [], false);
        return out.map(function (l) {
            return { numerada: l.numerada, html: (l.numerada ? l.html : l.html.replace(/^((?:<[^>]+>|\s)*)(?:[-*•·]|\d+[.)](?!\d))\s*/, '$1')).trim() };
        }).filter(function (l) { return l.html.replace(/<[^>]+>|&nbsp;/g, '').trim(); });
    }
    function servicios(ls) {
        if (ls.length === 1 && !ls[0].numerada) { return '<p>' + ls[0].html + '</p>'; }
        var html = '', abierta = '';
        ls.forEach(function (l) {
            var tag = l.numerada ? 'ol' : 'ul';
            if (tag !== abierta) { html += (abierta ? '</' + abierta + '>' : '') + '<' + tag + ' class="fds-preview-servicios">'; abierta = tag; }
            html += '<li>' + l.html + '</li>';
        });
        return html + (abierta ? '</' + abierta + '>' : '');
    }
    function subtitulo() {
        var f = el('fds-fe').value.split('-'), h = el('fds-he').value, out = '';
        if (f.length === 3) {
            var s = L.semana[new Date(+f[0], +f[1] - 1, +f[2]).getDay()];
            out = s.charAt(0).toUpperCase() + s.slice(1) + ' ' + f[2] + '/' + f[1] + '/' + f[0];
        }
        return (out + (h ? ' ' + fmt(L.hora, h) : '')).trim();
    }
    function pintar() {
        L = IDIOMAS[form.querySelector('input[name="idioma"]:checked').value];
        var red = el('fds-red'), num = red.value ? red.selectedOptions[0].dataset.num : L.seleccionar, html = '', faltan = false;
        el('fds-titulo').textContent = L.titulo;
        el('fds-sub').textContent = subtitulo();
        el('fds-intro').innerHTML = fmt(esc(L.intro), '<strong>' + esc(num) + '</strong>', '<strong>' + esc(F.viernes) + '</strong>', '<strong>' + esc(F.domingo) + '</strong>');
        DIAS.forEach(function (d) {
            var escritos = 0;
            TURNOS.forEach(function (t) {
                var k = d + '_' + t, b = bloque(k), ag = marcados(k), sv = lineas(b.querySelector('.mg-editor-area')), cu = CUADRANTE[k];
                casillas(k).forEach(function (c) { c.parentNode.classList.toggle('selected', c.checked); });
                b.querySelector('.js-fds-marcados').textContent = lista(ag, 'y') || 'nadie marcado';
                var distinto = b.querySelector('.js-fds-distinto');
                distinto.hidden = !cu.length || iguales(ag, cu);
                distinto.querySelector('span').textContent = 'En el cuadrante: ' + lista(cu, 'y') + '.';
                if (!ag.length && cu.length) { faltan = true; }
                if (sv.length) { escritos++; }
                if (!sv.length) { return; }
                var n = lista(ag, L.y), cab = n ? fmt(L.conAgentes, L.turnos[t], L.dias[d], F[d], n) : fmt(L.sinAgentes, L.turnos[t], L.dias[d], F[d]);
                html += '<div class="fds-preview-bloque"><p class="fds-cabecera-turno"><strong>' + esc(cab) + '</strong></p>' + servicios(sv) + '</div>';
            });
            var estado = form.querySelector('.fds-dia-estado[data-dia="' + d + '"]');
            estado.textContent = escritos ? escritos + (escritos === 1 ? ' turno escrito' : ' turnos escritos') : 'Sin escribir';
            estado.classList.toggle('completo', escritos > 0);
        });
        todos.hidden = !faltan;
        el('fds-bloques').innerHTML = html || '<p class="fds-vacio">' + esc(L.vacio) + '</p>';
    }
    function cambiado() {
        sucio = true;
        el('fds-guardado').textContent = 'Cambios sin guardar';
        el('fds-guardado').classList.add('pendiente');
        pintar();
    }
    function poner(k) { casillas(k).forEach(function (c) { c.checked = CUADRANTE[k].indexOf(c.value) >= 0; }); }
    // «input» también avisa al salir de la página con cambios sin guardar.
    function avisarCambio() { form.dispatchEvent(new Event('input')); }

    form.addEventListener('input', cambiado);
    form.querySelectorAll('.js-fds-distinto button').forEach(function (b) {
        b.addEventListener('click', function () { poner(b.closest('[data-fds-turno]').dataset.fdsTurno); avisarCambio(); });
    });
    todos.querySelector('button').addEventListener('click', function () {
        Object.keys(CUADRANTE).forEach(function (k) { if (!marcados(k).length) { poner(k); } });
        avisarCambio();
    });
    pintar();
    if (sucio) { el('fds-guardado').classList.add('pendiente'); }

    var aviso = window.avisoInforme;
    function siGuardado(texto) { return function (e) { if (sucio) { e.preventDefault(); aviso(texto, false); } }; }
    var notificar = el('fds-notificar');
    if (notificar) {
        notificar.setAttribute('data-confirmar', '¿Avisar a los destinatarios de que el informe está listo?');
        notificar.setAttribute('data-confirmar-boton', 'Avisar');
        notificar.querySelector('button').addEventListener('click', siGuardado('Guarda antes de notificar: los destinatarios verán lo guardado.'));
    }
    el('fds-word').addEventListener('click', siGuardado('Guarda antes de descargar el Word: sale con lo guardado.'));
    window.descargasInforme(function () { return (L.archivo + '_' + F.viernes + '_' + F.domingo).replace(/\//g, '-') + '.pdf'; }, function () { return sucio; });
})();
</script>
@endpush
