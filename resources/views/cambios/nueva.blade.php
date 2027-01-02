@extends('layouts.app')

@section('title', 'Nuevo cambio de turno · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Nuevo cambio de turno" ayuda="Elige tu día, mira las combinaciones posibles o rellénalo a mano, y envíalo.">
        <x-slot:mas>
            Se cambia un turno de trabajo por otro: un día libre no se intercambia. Un turno extra solo se cambia por otro turno extra. {{ $requiereResponsable ? 'Primero lo acepta el compañero y después lo aprueba el administrador o un responsable del cuadrante.' : 'En cuanto lo acepta el compañero, se aplica en el cuadrante.' }} Antelación mínima: {{ $horas }} h. Solo salen las combinaciones que cumplen la antelación, el descanso y el resto de reglas.
        </x-slot:mas>
    </x-cabecera>
    <div class="card"><div class="card-body">
        <form method="POST" action="{{ route('cambios.store') }}" id="form-cambio">
            @csrf
            <section class="cm-paso" aria-labelledby="cm-paso-1">
                <h2 class="cm-paso-titulo" id="cm-paso-1"><span class="te-paso-num">1</span> Tu día</h2>
                <div class="form-group">
                    <label class="form-label" for="c-fsol">El día que quieres cambiar</label>
                    <input class="form-control" type="date" id="c-fsol" name="fecha_solicitante" min="{{ $minFecha }}" required value="{{ old('fecha_solicitante', $fechaInicial) }}">
                    @include('partials.dias-con-turno', ['dias' => $diasConTurno, 'para' => 'c-fsol'])
                </div>
                <div class="form-group">
                    <label class="form-label" for="c-tsol">Tu turno ese día</label>
                    <select class="form-control" id="c-tsol" name="turno_solicitante" required data-old="{{ old('turno_solicitante') }}"><option value="">— Elige el día —</option></select>
                    <p class="form-help" id="c-tsol-msg"></p>
                </div>
            </section>

            <section class="cm-paso" aria-labelledby="cm-paso-2">
                <h2 class="cm-paso-titulo" id="cm-paso-2"><span class="te-paso-num">2</span> Elige el cambio</h2>
                <div class="cm-cuantas">
                    <p id="cm-cuantas" aria-live="polite">Elige primero tu día.</p>
                    <button class="btn btn-primary" type="button" id="cm-ver" aria-expanded="false" aria-controls="cm-combinaciones" hidden>Ver combinaciones</button>
                    <button class="btn btn-secondary" type="button" id="cm-sugerir" hidden>Volver a buscar</button>
                </div>
                <div id="cm-combinaciones" class="cm-combinaciones" hidden>
                    <div class="form-group">
                        <label class="form-label" for="c-solo">Solo con el agente nº (opcional)</label>
                        <input class="form-control cm-solo" type="text" id="c-solo" autocomplete="off" placeholder="Por ejemplo, 104" aria-describedby="c-solo-ayuda">
                        <p class="form-help" id="c-solo-ayuda">Déjalo vacío para ver las de todos. Para varios, sepáralos con comas.</p>
                    </div>
                    <div id="cm-sugerencias" class="cm-sugerencias" aria-live="polite"></div>
                </div>
                <div class="cm-a-mano" id="c-a-mano" role="group" aria-labelledby="c-a-mano-titulo">
                    <h3 id="c-a-mano-titulo">O rellénalo a mano</h3>
                    <div class="form-group">
                        <label class="form-label" for="c-dest">Compañero</label>
                        <select class="form-control" id="c-dest" name="destinatario_id" required>
                            <option value="">— Elige compañero —</option>
                            @foreach ($agentes as $a)
                                <option value="{{ $a->id }}" data-num="{{ $a->numero_interno }}" @selected(old('destinatario_id') == $a->id)>Nº {{ $a->numero_interno }}{{ $a->grupo !== null ? ' · Grupo '.$a->grupo : '' }}{{ $a->nombre ? ' · '.$a->nombre : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="c-fdest">Día del compañero</label>
                        <input class="form-control" type="date" id="c-fdest" name="fecha_destinatario" min="{{ $minFecha }}" required value="{{ old('fecha_destinatario') }}">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="c-tdest">Turno del compañero ese día</label>
                        <select class="form-control" id="c-tdest" name="turno_destinatario" required data-old="{{ old('turno_destinatario') }}"><option value="">— Elige compañero y fecha —</option></select>
                        <p class="form-help" id="c-tdest-msg"></p>
                    </div>
                </div>
            </section>

            <section class="cm-paso" id="c-paso-3" aria-labelledby="cm-paso-3" hidden>
                <h2 class="cm-paso-titulo" id="cm-paso-3"><span class="te-paso-num">3</span> Revisa y envía</h2>
                <dl class="cm-resumen" aria-live="polite">
                    <div><dt>Dejas de hacer</dt><dd id="c-resumen-cedes"></dd></div>
                    <div><dt>Haces a cambio</dt><dd id="c-resumen-recibes"></dd></div>
                    <div><dt>Con</dt><dd id="c-resumen-con"></dd></div>
                </dl>
                <p class="form-help" id="c-resumen-horas" hidden></p>
                <div class="form-group">
                    <label class="form-label" for="c-motivo">Motivo (opcional)</label>
                    <textarea class="form-control" id="c-motivo" name="motivo" rows="2" maxlength="1000">{{ old('motivo') }}</textarea>
                </div>
                <button class="btn btn-primary" type="submit" id="c-enviar">Enviar propuesta</button>
            </section>
            <div class="form-actions"><a href="{{ route('cambios.index') }}" class="btn btn-secondary">Cancelar</a></div>
        </form>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var url = @json(route('cambios.asignaciones')), urlSugerencias = @json(route('cambios.sugerencias'));
    var meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    var el = function (id) { return document.getElementById(id); };
    var fs = el('c-fsol'), ts = el('c-tsol'), ms = el('c-tsol-msg'), fd = el('c-fdest'), td = el('c-tdest'), md = el('c-tdest-msg'), dest = el('c-dest');
    var solo = el('c-solo'), box = el('cm-sugerencias'), boton = el('cm-sugerir'), paso3 = el('c-paso-3');
    var cuantas = el('cm-cuantas'), ver = el('cm-ver'), panel = el('cm-combinaciones');
    var resultado = null;   // última respuesta con las combinaciones de todos
    var deSugerencia = false; // lo elegido salió de tocar una combinación (si cambia tu día, ya no vale)
    var opciones = { mio: [], suyo: [] }; // turnos de cada uno ese día, con si son extra y las horas que suman
    var dias = { mio: '', suyo: '' }, turnoPeticion = { mio: 0, suyo: 0, busca: 0 };

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }
    function tituloMes(n) { return meses[n].charAt(0).toUpperCase() + meses[n].slice(1); }
    function texto(sel) { return sel.selectedIndex >= 0 && sel.value ? sel.options[sel.selectedIndex].text : ''; }
    function elegida(quien, sel) { return opciones[quien].filter(function (o) { return o.value === sel.value; })[0] || null; }
    /** Frase de arriba: cuántas combinaciones hay o por qué no hay. Con combinaciones sale el botón para verlas. */
    function decir(t, hay) {
        cuantas.innerHTML = t;
        ver.hidden = !hay;
        if (!hay) abrir(false);
    }
    function aviso(t) { decir('<span class="turno-hint-warning">' + esc(t) + '</span>', false); }
    function abrir(si) {
        panel.hidden = !si;
        ver.setAttribute('aria-expanded', si ? 'true' : 'false');
        ver.textContent = si ? 'Ocultar combinaciones' : 'Ver combinaciones';
    }

    /** Turnos de un agente (yo, sin policiaEl) en una fecha. Devuelve null si falta algo o si ya se ha pedido otra cosa. */
    function cargar(quien, fechaEl, selEl, msgEl, policiaEl, elegido) {
        var f = fechaEl.value, pid = policiaEl ? policiaEl.value : '', mia = ++turnoPeticion[quien];
        if (!f || (policiaEl && !pid)) { selEl.innerHTML = '<option value="">—</option>'; msgEl.textContent = ''; dias[quien] = ''; opciones[quien] = []; return Promise.resolve(null); }
        // Del compañero solo salen los turnos que se pueden cambiar por el tuyo: un extra por otro extra y uno normal por otro normal.
        var mia2 = policiaEl ? elegida('mio', ts) : null;
        return fetch(url + '?fecha=' + encodeURIComponent(f) + (pid ? '&policia=' + encodeURIComponent(pid) : '') + (mia2 ? '&por=' + (mia2.esExtra ? 'extra' : 'normal') : ''), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (info) {
                if (mia !== turnoPeticion[quien]) return null;
                var previo = elegido || selEl.getAttribute('data-old');
                selEl.innerHTML = info.opciones.length
                    ? info.opciones.map(function (o) { return '<option value="' + esc(o.value) + '"' + (o.value === previo ? ' selected' : '') + '>' + esc(o.label) + '</option>'; }).join('')
                    : '<option value="">—</option>';
                opciones[quien] = info.opciones;
                dias[quien] = info.dia || '';
                msgEl.textContent = info.mensaje || (info.dia || '');
                msgEl.className = info.opciones.length ? 'form-help' : 'form-help turno-hint-warning';
                // Festivo o evento de Configuraciones: lo ven el que pide y, al recibirlo, el compañero y los responsables.
                if (info.festivo) {
                    var marca = document.createElement('span');
                    marca.className = 'badge-dia-especial';
                    marca.textContent = '★ ' + info.festivo;
                    msgEl.appendChild(document.createTextNode(' '));
                    msgEl.appendChild(marca);
                }
                selEl.removeAttribute('data-old');
                return info;
            });
    }

    // Paso 3: solo sale cuando está todo elegido.
    function revisar() {
        var listo = !!(fs.value && ts.value && dest.value && fd.value && td.value);
        paso3.hidden = !listo;
        if (!listo) return;
        el('c-resumen-cedes').textContent = texto(ts) + ', ' + dias.mio;
        el('c-resumen-recibes').textContent = texto(td) + ', ' + dias.suyo;
        el('c-resumen-con').textContent = texto(dest);
        var cedes = elegida('mio', ts), recibes = elegida('suyo', td), horas = el('c-resumen-horas');
        horas.hidden = !(cedes && recibes && cedes.esExtra && recibes.esExtra);
        horas.textContent = horas.hidden ? '' : 'Cedes ' + cedes.horas + ' y recibes ' + recibes.horas + '. Contarán las del turno que hagas.';
    }
    function suyo(elegido) { paso3.hidden = true; return cargar('suyo', fd, td, md, dest, elegido).then(function (info) { revisar(); return info; }); }
    function mio() {
        olvidar();
        return cargar('mio', fs, ts, ms, null).then(function (info) {
            if (info && dest.value && fd.value) suyo(); else revisar();
            if (!info) return;
            // El cambio es turno por turno: si ese día libra, no hay nada que ceder.
            if (info.opciones.length) buscar(); else aviso('Ese día no tienes ningún turno que cambiar. Elige otro.');
        });
    }
    /** Al cambiar tu día o tu turno, lo encontrado para el anterior deja de valer. */
    function olvidar() {
        turnoPeticion.busca++;
        resultado = null;
        boton.hidden = true;
        box.innerHTML = '';
        decir('Elige primero tu día.', false);
        if (deSugerencia) { deSugerencia = false; dest.value = ''; fd.value = ''; suyo(); }
    }

    function buscar() {
        var mia = ++turnoPeticion.busca;
        resultado = null;
        boton.hidden = true;
        box.innerHTML = '';
        decir('Buscando combinaciones…', false);
        fetch(urlSugerencias + '?fecha=' + encodeURIComponent(fs.value) + '&turno=' + encodeURIComponent(ts.value), { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(function (r) { if (mia === turnoPeticion.busca) { resultado = r; contar(); pintar(); } })
            .catch(function () { if (mia === turnoPeticion.busca) { aviso('No se han podido buscar las combinaciones.'); boton.hidden = false; } });
    }

    /** Números escritos en «Solo con el agente»: ids de los que existen y los que no se conocen. */
    function agentesPedidos() {
        var nums = solo.value.split(/[^0-9A-Za-z]+/).filter(Boolean), out = { nums: nums, ids: [], raros: [] };
        nums.forEach(function (n) {
            var o = [].filter.call(dest.options, function (x) { return x.value && x.getAttribute('data-num') === n; })[0];
            if (o) out.ids.push(Number(o.value)); else out.raros.push(n);
        });
        return out;
    }

    function tuTurno() { return 'tu ' + resultado.turnoLabel + ' del ' + resultado.fechaLabel; }
    function contar() {
        if (!resultado.ok) { aviso(resultado.motivo || 'No se han podido buscar las combinaciones.'); return; }
        var n = resultado.items.length;
        if (!n) decir('No hay ninguna combinación posible en ' + esc(resultado.anio) + ' para ' + esc(tuTurno()) + '. Prueba con otro día.', false);
        else decir((n === 1 ? 'Hay <strong>1</strong> combinación posible' : 'Hay <strong>' + n + '</strong> combinaciones posibles') + ' para ' + esc(tuTurno()) + '.', true);
    }

    function pintar() {
        if (!resultado || !resultado.ok || !resultado.items.length) return;
        var pedidos = agentesPedidos(), filtrado = pedidos.nums.length > 0;
        var tu = tuTurno();
        var raros = pedidos.raros.length ? '<p class="form-help turno-hint-warning">No hay ningún compañero con el número ' + esc(pedidos.raros.join(', ')) + '.</p>' : '';
        var items = resultado.items.map(function (item, i) { return { item: item, i: i }; })
            .filter(function (x) { return !filtrado || pedidos.ids.indexOf(Number(x.item.destinatarioId)) >= 0; });
        var verTodos = filtrado ? '<p><button type="button" class="btn btn-sm btn-secondary" data-ver-todos>Ver las de todos</button></p>' : '';
        if (!items.length) {
            box.innerHTML = raros + (pedidos.ids.length ? '<p class="form-help">No hay ninguna combinación posible con ' + esc(pedidos.nums.filter(function (n) { return pedidos.raros.indexOf(n) < 0; }).map(function (n) { return 'el Nº ' + n; }).join(' ni ')) + ' para ' + esc(tu) + '.</p>' : '') + verTodos;
            return;
        }
        var porMes = {};
        items.forEach(function (x) { var mes = Number(String(x.item.fecha).slice(5, 7)); (porMes[mes] || (porMes[mes] = [])).push(x); });
        var bloques = Object.keys(porMes).map(Number).sort(function (a, b) { return a - b; }).map(function (mes, n) {
            var grupos = [], indice = {};
            porMes[mes].forEach(function (x) {
                var key = x.item.fecha + '|' + x.item.turno;
                if (!indice[key]) { indice[key] = { de: x.item, personas: [] }; grupos.push(indice[key]); }
                indice[key].personas.push(x);
            });
            return '<details class="cm-sug-mes"' + (n === 0 || filtrado ? ' open' : '') + '><summary>' + esc(tituloMes(mes)) + ' <span class="cm-sug-count">' + porMes[mes].length + '</span></summary><div class="cm-sug-list">'
                + grupos.map(function (g) {
                    return '<div class="cm-sug-grupo"><p class="cm-sug-grupo-titulo">' + esc(g.de.fechaLabel) + ' · ' + esc(g.de.turnoLabel) + (g.de.festivo ? ' <span class="badge-dia-especial">★ ' + esc(g.de.festivo) + '</span>' : '') + '</p><div class="cm-sug-chips">'
                        + g.personas.map(function (x) { return '<button type="button" class="cm-sug-chip" data-sug="' + x.i + '" aria-pressed="false">' + esc(x.item.persona) + '</button>'; }).join('') + '</div></div>';
                }).join('') + '</div></details>';
        });
        box.innerHTML = raros + '<p class="form-help">' + (filtrado ? '<strong>' + items.length + '</strong> de ' + resultado.items.length + ' combinaciones. ' : '') + 'Toca el compañero del día que te vaya bien.</p>'
            + bloques.join('') + verTodos + '<p class="form-help turno-hint-warning" id="cm-sug-estado"></p>';
        marcar();
    }
    /** Resalta la combinación elegida, si sigue a la vista. */
    function marcar() {
        box.querySelectorAll('[data-sug]').forEach(function (chip) {
            var it = resultado.items[Number(chip.getAttribute('data-sug'))];
            var es = deSugerencia && String(it.destinatarioId) === dest.value && it.fecha === fd.value && it.turno === td.value;
            chip.classList.toggle('is-selected', es);
            chip.setAttribute('aria-pressed', es ? 'true' : 'false');
        });
    }
    function aplicar(item) {
        dest.value = String(item.destinatarioId);
        fd.value = item.fecha;
        deSugerencia = true;
        suyo(item.turno).then(function (info) {
            if (!info) return;
            var estado = el('cm-sug-estado');
            if (td.value !== item.turno) {
                paso3.hidden = true;
                if (estado) estado.textContent = 'Ese turno ya no está en el cuadrante del compañero. Elige otro.';
                return;
            }
            if (estado) estado.textContent = '';
            marcar();
            abrir(false);
            paso3.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    fs.addEventListener('change', mio);
    ts.addEventListener('change', function () { olvidar(); if (dest.value && fd.value) suyo(td.value); else revisar(); if (ts.value) buscar(); });
    [fd, dest].forEach(function (c) { c.addEventListener('change', function () { deSugerencia = false; if (resultado && resultado.ok) marcar(); suyo(); }); });
    td.addEventListener('change', function () { deSugerencia = false; if (resultado && resultado.ok) marcar(); revisar(); });
    var espera;
    solo.addEventListener('input', function () { clearTimeout(espera); espera = setTimeout(pintar, 250); });
    // «Intro» en este campo no envía la solicitud.
    solo.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); clearTimeout(espera); pintar(); } });
    box.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-ver-todos]')) { solo.value = ''; pintar(); return; }
        var chip = ev.target.closest('[data-sug]');
        if (chip && resultado && resultado.items) aplicar(resultado.items[Number(chip.getAttribute('data-sug'))]);
    });
    boton.addEventListener('click', buscar);
    ver.addEventListener('click', function () { abrir(panel.hidden); });
    // Primero lo tuyo: de qué tipo es tu turno decide qué turnos salen del compañero.
    mio().then(function () { if (!fs.value) suyo(); });
})();
</script>
@endpush
