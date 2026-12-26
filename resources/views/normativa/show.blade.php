@extends('layouts.app')

@section('title', $meta['corto'].' · Normativa')

@section('content')
@php $conEstatal = count($complemento) > 0; @endphp
<div class="container normativa">
    <div class="d-flex justify-content-between mb-3 page-actions">
        <div>
            <h1>{{ $meta['corto'] }}</h1>
            <p class="texto-peq" style="margin:0">{{ $meta['boletin'] }}@if ($meta['url'] !== '') · <a href="{{ $meta['url'] }}" target="_blank" rel="noopener">Ver en el BOIB</a>@endif @if ($conEstatal) · con la normativa estatal y autonómica @endif</p>
        </div>
        <div class="d-flex gap-2"><a href="{{ route('normativa.index') }}" class="btn btn-volver" data-volver>← Volver</a></div>
    </div>

    <div class="card mb-3 normativa-buscador">
        <div class="card-body">
            <label class="visually-hidden" for="normativa-buscar">Buscar</label>
            <input type="search" class="form-control normativa-campo" id="normativa-buscar" value="{{ request()->string('q') }}" placeholder="Buscar: {{ implode(', ', array_slice($atajos, 0, 5)) }}…" autocomplete="off" autofocus>
            <div class="normativa-atajos" aria-label="Búsquedas rápidas">
                @foreach ($atajos as $atajo)
                    <button type="button" class="normativa-atajo" data-buscar="{{ $atajo }}">{{ $atajo }}</button>
                @endforeach
            </div>
            <div class="normativa-filtros" role="group" aria-label="Qué enseñar">
                <button type="button" class="normativa-filtro activo" data-filtro="">Todo</button>
                @if ($conEstatal)
                    <button type="button" class="normativa-filtro" data-filtro="local">Ordenanza local</button>
                    <button type="button" class="normativa-filtro" data-filtro="estatal">Estatal y autonómica</button>
                @endif
                @if ($contradicciones)
                    <button type="button" class="normativa-filtro normativa-filtro-aviso" data-filtro="aviso">⚠ {{ $filtroAvisos }} · {{ $contradicciones }}</button>
                @endif
                @if ($modificados)
                    <button type="button" class="normativa-filtro" data-filtro="mod">Modificados · {{ $modificados }}</button>
                @endif
            </div>
            <div class="normativa-veredicto" id="normativa-veredicto" aria-live="polite" hidden></div>
            <p class="form-help" id="normativa-cuenta" style="margin:0.5rem 0 0"></p>
        </div>
    </div>

    @if (count($publicaciones) > 1)
        <details class="card mb-3 normativa-publicaciones">
            <summary class="card-body">Texto unificado de {{ count($publicaciones) }} publicaciones del BOIB</summary>
            <ul>
                @foreach ($publicaciones as $p)
                    <li><strong>@if ($p['url'] !== '')<a href="{{ $p['url'] }}" target="_blank" rel="noopener">{{ $p['boletin'] }}</a>@else{{ $p['boletin'] }}@endif</strong>: <span lang="ca">{{ $p['que'] }}</span></li>
                @endforeach
            </ul>
            <p class="form-help" style="margin:0 1rem 1rem">Cada artículo modificado lleva la etiqueta «Modificat» con la publicación que lo cambió. Se mantienen las erratas de numeración del BOIB, cada una con su nota.</p>
        </details>
    @endif

    <div id="normativa-resultados">
        <h2 class="normativa-seccion" data-grupo="local">{{ $conEstatal ? 'Ordenanza de sa Pobla' : 'Texto de la ordenanza' }}</h2>
        @php $bloque = $subbloque = null; @endphp
        @foreach ($articulos as $art)
            @if ($art['bloque'] !== $bloque)
                @php $bloque = $art['bloque']; $subbloque = null; @endphp
                @if ($bloque !== '')<h3 class="normativa-bloque" data-bloque="{{ $bloque }}">{{ $bloque }}</h3>@endif
            @endif
            @if ($art['subbloque'] !== '' && $art['subbloque'] !== $subbloque)
                @php $subbloque = $art['subbloque']; @endphp
                <h4 class="normativa-subbloque" data-bloque="{{ $bloque }}">{{ $subbloque }}</h4>
            @endif
            <article class="card normativa-art {{ $art['aviso'] ? 'normativa-art-aviso' : '' }}" id="art-{{ $art['id'] }}" data-grupo="local" data-bloque="{{ $bloque }}"
                data-aviso="{{ $art['aviso'] ? 1 : 0 }}" data-aviso-texto="{{ $art['aviso'][0] ?? '' }}" data-mod="{{ $art['cambios'] ? 1 : 0 }}" data-etiqueta="{{ $art['etiqueta'] }}"
                data-titulo="{{ $art['titulo'] }}" data-claves="{{ implode(' ', $art['claves']) }}" data-buscar="{{ implode(' ', $art['claves']).' '.$art['nota'].' '.$art['referencia'] }}">
                <div class="card-body">
                    <div class="normativa-art-cab">
                        <h3 class="normativa-art-titulo">{{ $art['titulo'] }}</h3>
                        @if ($art['aviso'])<span class="normativa-aviso" title="{{ $art['aviso'][1] }}">⚠ {{ $art['aviso'][0] }}</span>@endif
                        @if ($art['cambios'])<span class="normativa-modificat" title="{{ implode(' · ', $art['cambios']) }}">Modificat</span>@endif
                    </div>
                    <div class="normativa-texto" lang="ca">{{ $art['texto'] }}</div>
                    @if ($art['cambios'])
                        <p class="normativa-cambios texto-peq" lang="ca">{{ implode(' · ', $art['cambios']) }}</p>
                    @endif
                    @if ($art['aviso'])
                        <div class="normativa-nota normativa-nota-aviso"><strong>Por qué:</strong> <span class="normativa-texto-nota">{{ $art['nota'] }}</span>@if ($art['referencia'] !== '') <span class="texto-peq">({{ $art['referencia'] }})</span>@endif</div>
                    @elseif ($art['nota'])
                        <div class="normativa-nota"><span class="normativa-texto-nota">{{ $art['nota'] }}</span>@if ($art['referencia'] !== '') <span class="texto-peq">({{ $art['referencia'] }})</span>@endif</div>
                    @endif
                    @if ($art['relacionadas'])
                        <p class="normativa-rel texto-peq">Normativa estatal:
                            @foreach ($art['relacionadas'] as $r)<a href="#{{ $r['id'] }}" data-ir="{{ $r['id'] }}">{{ $r['titulo'] }}</a>@if (! $loop->last) · @endif @endforeach
                        </p>
                    @endif
                </div>
            </article>
        @endforeach

        @if ($conEstatal)
            <h2 class="normativa-seccion" data-grupo="estatal">Normativa estatal y autonómica</h2>
            <p class="form-help" data-grupo="estatal" style="margin-top:-0.25rem">Resumen con palabras propias, no el texto literal. Lo marcado «a confirmar» conviene comprobarlo en el BOE.</p>
            @foreach ($complemento as $e)
                <article class="card normativa-art normativa-art-estatal" id="{{ $e['id'] }}" data-grupo="estatal" data-aviso="0" data-mod="0"
                    data-titulo="{{ $e['titulo'] }}" data-buscar="{{ implode(' ', $e['claves']).' '.$e['norma'] }}">
                    <div class="card-body">
                        <div class="normativa-art-cab">
                            <h3 class="normativa-art-titulo">{{ $e['titulo'] }}</h3>
                            <span class="normativa-origen">{{ $e['ambito'] === 'autonomica' ? 'Autonómica' : 'Estatal' }}</span>
                        </div>
                        <p class="normativa-norma texto-peq">{{ $e['norma'] }}</p>
                        <div class="normativa-texto">{{ $e['texto'] }}</div>
                        @if ($e['relacion'])
                            <p class="normativa-rel texto-peq">En la ordenanza:
                                @foreach ($e['relacion'] as $id)<a href="#art-{{ $id }}" data-ir="art-{{ $id }}">{{ $etiquetas[$id] ?? $id }}</a>@if (! $loop->last) · @endif @endforeach
                            </p>
                        @endif
                    </div>
                </article>
            @endforeach
        @endif
        <p class="text-muted" id="normativa-nada" hidden>No sale nada con esas palabras. Prueba con menos palabras o con otra parecida.</p>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Quita tildes y pasa a minúsculas: «Vehículo» y «vehicle» se buscan igual sin pensar en acentos.
    var normal = function (s) { return s.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/[·'’]/g, ' ').toLowerCase(); };
    var conEstatal = @json($conEstatal);
    // Palabras equivalentes de esta ordenanza (castellano, catalán y cómo se dice en la calle): buscar una encuentra las demás.
    var GRUPOS = @json($sinonimos).map(function (g) { return g.map(normal); });
    function variantes(palabra) {
        // Plural/singular sencillo («aceras» → «acera») y las equivalentes de su grupo.
        var raiz = palabra.length > 4 ? palabra.replace(/(es|s)$/, '') : palabra;
        var out = [palabra, raiz];
        // Una palabra entra en un grupo si coincide o es el principio de una palabra suelta del grupo (no de una frase:
        // «casco» no debe traer «cascos de música»).
        GRUPOS.forEach(function (g) { if (g.some(function (w) { return w === palabra || w === raiz || (raiz.length > 3 && w.indexOf(' ') === -1 && w.indexOf(raiz) === 0 && w.length - raiz.length <= 3); })) { out = out.concat(g); } });
        return out.filter(function (v, i, a) { return v && a.indexOf(v) === i; });
    }
    // Términos: «entre comillas» busca la frase exacta; el resto, palabra a palabra (todas tienen que salir).
    function terminos(q) {
        var out = [], m, re = /"([^"]+)"|(\S+)/g;
        q = normal(q);
        // Las expresiones de varias palabras («venta ambulante», «dar de comer») cuentan enteras: se buscan como
        // grupo y sus palabras sueltas ya no hace falta que salgan una a una.
        GRUPOS.forEach(function (g) {
            g.forEach(function (w) {
                if (w.indexOf(' ') !== -1 && (' ' + q + ' ').indexOf(' ' + w + ' ') !== -1) { out.push(g); q = (' ' + q + ' ').replace(' ' + w + ' ', ' ').trim(); }
            });
        });
        while ((m = re.exec(q))) {
            if (m[1]) { out.push([m[1].trim()]); continue; }
            var p = m[2];
            if (p.length < 2 || ['de', 'la', 'el', 'en', 'y', 'o', 'los', 'las', 'del', 'por', 'con', 'un', 'una', 'que', 'les', 'els', 'per', 'amb'].indexOf(p) !== -1) { continue; }
            out.push(variantes(p));
        }
        return out;
    }

    var cont = document.getElementById('normativa-resultados');
    var original = Array.prototype.slice.call(cont.children);
    var arts = Array.prototype.slice.call(cont.querySelectorAll('.normativa-art'));
    arts.forEach(function (a, i) {
        a._orden = i;
        a._titulo = normal(a.dataset.titulo);
        a._todo = normal(a.dataset.titulo + ' ' + a.textContent + ' ' + a.dataset.buscar);
        // Solo lo que dice la propia ordenanza (sin las notas de contraste): decide si «está en la ordenanza».
        a._ordenanza = a.dataset.grupo === 'local' ? normal(a.dataset.titulo + ' ' + a.querySelector('.normativa-texto').textContent + ' ' + a.dataset.claves) : '';
        a._textos = Array.prototype.slice.call(a.querySelectorAll('.normativa-texto, .normativa-texto-nota, .normativa-art-titulo'));
        a._textos.forEach(function (t) { t._original = t.textContent; });
    });
    var campo = document.getElementById('normativa-buscar'), cuenta = document.getElementById('normativa-cuenta'), filtro = '';

    var escapar = function (s) { return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    // Posiciones donde empieza una palabra con ese término («edad» no se encuentra dentro de «novedades»).
    var letra = /[a-z0-9ñç]/;
    function posiciones(texto, v) {
        var out = [], i = texto.indexOf(v);
        // Las palabras cortas («ca», «gos») tienen que coincidir enteras: si no, «ca» encontraría «carrer».
        var entera = v.length <= 3;
        while (i !== -1) {
            if ((i === 0 || !letra.test(texto[i - 1])) && (!entera || i + v.length >= texto.length || !letra.test(texto[i + v.length]))) { out.push(i); }
            i = texto.indexOf(v, i + 1);
        }
        return out;
    }
    function contar(texto, vs) { return vs.reduce(function (n, v) { return n + posiciones(texto, v).length; }, 0); }
    function resaltar(texto, palabras) {
        var n = normal(texto), marcas = new Array(texto.length).fill(false), alguna = false;
        palabras.forEach(function (p) { if (p.length < 3) { return; } posiciones(n, p).forEach(function (i) { alguna = true; for (var k = i; k < i + p.length; k++) { marcas[k] = true; } }); });
        if (!alguna) { return null; }
        var out = '', dentro = false;
        for (var i = 0; i < texto.length; i++) {
            if (marcas[i] && !dentro) { out += '<mark>'; dentro = true; }
            if (!marcas[i] && dentro) { out += '</mark>'; dentro = false; }
            out += escapar(texto[i]);
        }
        return out + (dentro ? '</mark>' : '');
    }
    function pintar(a, palabras) {
        a._textos.forEach(function (t) {
            var h = palabras.length ? resaltar(t._original, palabras) : null;
            if (h !== null) { t.innerHTML = h; t._marcado = true; } else if (t._marcado) { t.textContent = t._original; t._marcado = false; }
        });
    }
    function pasaFiltro(a) {
        return !filtro || (filtro === 'aviso' ? a.dataset.aviso === '1' : filtro === 'mod' ? a.dataset.mod === '1' : a.dataset.grupo === filtro);
    }

    function buscar() {
        var ts = terminos(campo.value), todas = [].concat.apply([], ts), vistos = { local: 0, estatal: 0 };
        arts.forEach(function (a) {
            var ok = pasaFiltro(a) && ts.every(function (vs) { return vs.some(function (v) { return posiciones(a._todo, v).length > 0; }); });
            // Relevancia: lo que sale en el título pesa más; con un aviso de contradicción, un poco más.
            a._puntos = ok && ts.length ? ts.reduce(function (s, vs) { return s + contar(a._todo, vs) + 5 * contar(a._titulo, vs); }, 0) + (a.dataset.aviso === '1' ? 1 : 0) : 0;
            a.hidden = !ok;
            pintar(a, ok ? todas : []);
            if (ok) { vistos[a.dataset.grupo]++; }
        });
        if (ts.length) {
            // Con búsqueda: lo más relevante primero en cada bloque, sin capítulos en medio.
            ['local', 'estatal'].forEach(function (g) {
                var ancla = g === 'local' ? (cont.querySelector('h2[data-grupo="estatal"]') || document.getElementById('normativa-nada')) : document.getElementById('normativa-nada');
                arts.filter(function (a) { return a.dataset.grupo === g; })
                    .sort(function (x, y) { return (y._puntos - x._puntos) || (x._orden - y._orden); })
                    .forEach(function (a) { cont.insertBefore(a, ancla); });
            });
            cont.querySelectorAll('.normativa-bloque, .normativa-subbloque').forEach(function (h) { h.hidden = true; });
        } else {
            // Sin búsqueda: el orden de la ordenanza, con sus capítulos (los que tengan algo que enseñar).
            original.forEach(function (n) { cont.appendChild(n); });
            var conAlgo = {};
            arts.forEach(function (a) { if (!a.hidden && a.dataset.bloque) { conAlgo[a.dataset.bloque] = true; } });
            cont.querySelectorAll('.normativa-bloque, .normativa-subbloque').forEach(function (h) { h.hidden = !conAlgo[h.dataset.bloque] || (filtro !== '' && h.classList.contains('normativa-subbloque')); });
        }
        cont.querySelectorAll('[data-grupo]:not(.normativa-art)').forEach(function (h) { h.hidden = !vistos[h.dataset.grupo]; });
        var total = vistos.local + vistos.estatal;
        document.getElementById('normativa-nada').hidden = total > 0;

        // La respuesta que busca el agente: ¿lo recoge la ordenanza? Y si no, ¿qué dice la estatal?
        var veredicto = document.getElementById('normativa-veredicto');
        veredicto.hidden = !ts.length || filtro === 'estatal';
        if (!veredicto.hidden) {
            var locales = arts.filter(function (a) { return a.dataset.grupo === 'local' && !a.hidden; })
                .sort(function (x, y) { return (y._puntos - x._puntos) || (x._orden - y._orden); })
                .filter(function (a) { return ts.every(function (vs) { return vs.some(function (v) { return posiciones(a._ordenanza, v).length > 0; }); }); });
            if (locales.length) {
                var enlaces = locales.slice(0, 5).map(function (a) { return '<a href="#' + a.id + '" title="' + escapar(a.dataset.titulo) + '">' + escapar(a.dataset.etiqueta) + '</a>'; }).join(', ')
                    + (locales.length > 5 ? ' y ' + (locales.length - 5) + ' más' : '');
                var contradicen = locales.slice(0, 5).filter(function (a) { return a.dataset.aviso === '1'; }).map(function (a) { return escapar(a.dataset.etiqueta) + ' (' + escapar(a.dataset.avisoTexto.toLowerCase()) + ')'; });
                veredicto.className = 'normativa-veredicto normativa-veredicto-si';
                veredicto.innerHTML = '<strong>✓ Sí, está en la ordenanza:</strong> ' + enlaces + '.'
                    + (contradicen.length ? '<br><span class="normativa-veredicto-ojo">⚠ Ojo: ' + contradicen.join(', ') + '. Va en rojo, con el porqué.</span>' : '');
            } else {
                veredicto.className = 'normativa-veredicto normativa-veredicto-no';
                veredicto.innerHTML = '<strong>✗ No sale en la ordenanza.</strong> '
                    + (vistos.estatal ? 'Abajo tienes lo que dice la normativa estatal o autonómica.'
                        : vistos.local ? 'Solo sale en las notas de abajo.'
                        : conEstatal ? 'Tampoco en la normativa estatal recogida aquí: prueba con otra palabra.' : 'Prueba con otra palabra o en catalán.');
            }
        }
        cuenta.textContent = ts.length || filtro
            ? total + (total === 1 ? ' resultado' : ' resultados') + (conEstatal ? ' · ' + vistos.local + ' de la ordenanza y ' + vistos.estatal + ' estatales o autonómicos.' : '.')
            : 'Busca en castellano o en catalán, sin preocuparte de las tildes. Entre comillas, la frase exacta.';
    }
    var espera;
    campo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(buscar, 150); });
    document.querySelectorAll('.normativa-atajo').forEach(function (b) {
        b.addEventListener('click', function () { campo.value = b.dataset.buscar; buscar(); campo.focus(); });
    });
    document.querySelectorAll('.normativa-filtro').forEach(function (b) {
        b.addEventListener('click', function () {
            filtro = b.dataset.filtro;
            document.querySelectorAll('.normativa-filtro').forEach(function (o) { o.classList.toggle('activo', o === b); });
            buscar();
        });
    });
    // Los enlaces entre ordenanza y normativa estatal abren el apartado aunque la búsqueda lo esté ocultando.
    cont.addEventListener('click', function (ev) {
        var l = ev.target.closest('a[data-ir]');
        if (!l) { return; }
        var destino = document.getElementById(l.dataset.ir);
        if (destino && destino.hidden) {
            campo.value = ''; filtro = '';
            document.querySelectorAll('.normativa-filtro').forEach(function (o) { o.classList.toggle('activo', o.dataset.filtro === ''); });
            buscar();
        }
    });
    buscar();
})();
</script>
@endpush
