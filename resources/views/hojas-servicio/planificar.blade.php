@extends('layouts.app')

@section('title', 'Planificar hojas de servicio · Policía Local de Sa Pobla')

@section('content')
@php
    $F = \App\Support\Fechas::class;
    $porFecha = collect($turnos)->groupBy('fecha');
    $siguiente = fn (int $dias) => date('Y-m-d', strtotime(\App\Support\Fechas::hoy()." +{$dias} days"));
    $mesQueViene = date('Y-m-01', strtotime(date('Y-m-01', strtotime(\App\Support\Fechas::hoy())).' +1 month'));
    $ordenesOld = array_map('intval', (array) old('orden_ids', []));
    $instrOld = array_values(array_filter((array) old('instrucciones', []), fn ($t) => trim((string) $t) !== '')) ?: [''];
@endphp
<div class="container plan">
    <div class="plan-top">
        <div>
            <h1>Planificar órdenes e instrucciones</h1>
            <p class="text-muted plan-intro">Marca los turnos y asígnales órdenes de servicio e instrucciones. Salen en la hoja de servicio de cada turno.</p>
        </div>
        <a href="{{ route('hojas-servicio.index') }}" class="btn btn-volver">← Volver</a>
    </div>

    <div class="card mb-3"><div class="card-body plan-rango">
        <form method="GET" action="{{ route('hojas-servicio.planificar') }}" class="plan-rango-form">
            <div class="form-group"><label for="pl-desde">Desde</label><input id="pl-desde" type="date" name="desde" class="form-control" value="{{ $desde }}" required></div>
            <div class="form-group"><label for="pl-hasta">Hasta</label><input id="pl-hasta" type="date" name="hasta" class="form-control" value="{{ $hasta }}" required></div>
            <button class="btn btn-primary plan-rango-btn">Cargar turnos</button>
        </form>
        <div class="plan-pills" aria-label="Rangos rápidos">
            <a class="plan-pill" href="{{ route('hojas-servicio.planificar', ['desde' => $siguiente(0), 'hasta' => $siguiente(6)]) }}">Próximos 7 días</a>
            <a class="plan-pill" href="{{ route('hojas-servicio.planificar', ['desde' => $siguiente(0), 'hasta' => $siguiente(13)]) }}">Próximos 14 días</a>
            <a class="plan-pill" href="{{ route('hojas-servicio.planificar', ['desde' => $mesQueViene, 'hasta' => date('Y-m-t', strtotime($mesQueViene))]) }}">Mes que viene</a>
        </div>
        @if ($aviso)<p class="turno-hint-warning mt-2">{{ $aviso }}</p>@endif
    </div></div>

    <form method="POST" action="{{ route('hojas-servicio.prever') }}" id="form-prever">
        @csrf
        <input type="hidden" name="desde" value="{{ $desde }}">
        <input type="hidden" name="hasta" value="{{ $hasta }}">

        <div class="plan-marcar">
            <span class="plan-marcar-titulo">Turnos del {{ $F::corta($desde) }} al {{ $F::corta($hasta) }}</span>
            <div class="plan-atajos" role="group" aria-label="Marcar turnos">
                <button type="button" class="plan-atajo plan-atajo-todos" data-marcar="todos"><span aria-hidden="true">✓</span> Todos</button>
                <button type="button" class="plan-atajo plan-atajo-dia" data-marcar="dia"><span aria-hidden="true">☀</span> Solo día</button>
                <button type="button" class="plan-atajo plan-atajo-noche" data-marcar="noche"><span aria-hidden="true">☾</span> Solo noche</button>
                <button type="button" class="plan-atajo plan-atajo-finde" data-marcar="finde"><span aria-hidden="true">📅</span> Fines de semana</button>
                <button type="button" class="plan-atajo plan-atajo-ninguno" data-marcar="ninguno"><span aria-hidden="true">✕</span> Ninguno</button>
            </div>
        </div>

        <div class="plan-lista">
            @foreach ($porFecha as $fecha => $delDia)
                <section class="plan-dia{{ $delDia->first()['finde'] ? ' plan-dia-finde' : '' }}">
                    <label class="plan-fecha">
                        <input type="checkbox" class="plan-check-dia" data-fecha="{{ $fecha }}" aria-label="Marcar día y noche del {{ $F::corta($fecha) }}">
                        <span>{{ ucfirst($F::conDia($fecha)) }}</span>
                    </label>
                    <div class="plan-turnos">
                        @foreach ($delDia as $t)
                            <div class="plan-turno plan-turno-{{ $t['turno'] }}">
                                <label class="plan-turno-sel">
                                    <input type="checkbox" name="turnos[]" value="{{ $t['clave'] }}" class="plan-check" data-fecha="{{ $t['fecha'] }}" data-turno="{{ $t['turno'] }}" data-finde="{{ $t['finde'] ? 1 : 0 }}" @checked(in_array($t['clave'], $marcados, true))>
                                    <span class="plan-turno-info">
                                        <span class="plan-turno-nombre">{{ $t['turno'] === 'dia' ? '☀ Día' : '☾ Noche' }}@if ($t['hojaId'])<span class="badge badge-success">Hoja creada</span>@endif</span>
                                        <span class="plan-turno-agentes">{{ $t['agentes'] ? implode(' · ', $t['agentes']) : 'Nadie en el cuadrante' }}</span>
                                    </span>
                                    @if ($t['previstas'])<span class="plan-turno-cuenta" title="Ya asignado">{{ count($t['previstas']) }}</span>@endif
                                </label>
                                @if ($t['previstas'])
                                    <ul class="plan-previstas">
                                        @foreach ($t['previstas'] as $v)
                                            <li class="plan-chip {{ $v->orden_id ? 'plan-chip-orden' : 'plan-chip-instr' }}">
                                                <span class="plan-chip-tipo">{{ $v->orden_id ? 'Orden' : 'Instr.' }}</span>
                                                <span class="plan-chip-texto">{{ $v->orden_id ? ($v->orden_titulo ?? 'Orden eliminada') : \Illuminate\Support\Str::limit($v->instruccion, 120) }}</span>
                                                <button type="submit" form="form-quitar" formaction="{{ route('hojas-servicio.quitar-prevista', $v->id) }}" class="plan-chip-quitar" title="Quitar de este turno" aria-label="Quitar de este turno" onclick="return confirm('¿Quitar esto de este turno?')">×</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="plan-barra">
            <div class="plan-barra-cuenta"><strong id="plan-cuenta">0</strong> <span id="plan-cuenta-txt">turnos marcados</span></div>
            <button type="button" class="btn plan-barra-btn" id="plan-abrir" disabled>Asignar…</button>
        </div>

        <dialog class="plan-panel" id="plan-panel" aria-labelledby="plan-panel-titulo">
            <header class="plan-panel-cab">
                <div class="plan-panel-cab-txt">
                    <span class="plan-panel-eyebrow">Hojas de servicio</span>
                    <h2 id="plan-panel-titulo">Asignar a <span id="plan-panel-n">0</span> <span id="plan-panel-n-txt">turnos</span></h2>
                    <p class="plan-panel-resumen" id="plan-panel-resumen"></p>
                </div>
                <button type="button" class="plan-panel-cerrar" data-cerrar aria-label="Cerrar">×</button>
            </header>
            <div class="plan-panel-cuerpo">
                <fieldset class="plan-bloque plan-bloque-ordenes">
                    <legend class="plan-bloque-titulo">
                        <span class="plan-bloque-icono" aria-hidden="true">📋</span>
                        <span>Órdenes de servicio<small>Marca todas las que apliquen</small></span>
                        <span class="plan-sel-n" id="plan-ord-n" hidden></span>
                    </legend>
                    @if ($catalogo->isEmpty())
                        <p class="plan-vacio">No hay órdenes colgadas todavía. Puedes subirlas en <a href="{{ route('ordenes.index') }}">Órdenes de servicio</a>.</p>
                    @else
                        @if ($catalogo->count() > 6)
                            <div class="plan-buscar-wrap"><span aria-hidden="true">🔍</span><input type="search" class="plan-buscar" id="plan-buscar" placeholder="Buscar orden…" aria-label="Buscar orden"></div>
                        @endif
                        <div class="plan-ordenes">
                            @foreach ($catalogo as $c)
                                <label class="plan-orden" data-texto="{{ mb_strtolower($c->titulo) }}">
                                    <input type="checkbox" name="orden_ids[]" value="{{ $c->id }}" @checked(in_array((int) $c->id, $ordenesOld, true))>
                                    <span class="plan-orden-check" aria-hidden="true"></span>
                                    <span class="plan-orden-txt"><strong>{{ $c->titulo }}</strong><small>Orden del {{ $F::corta($c->fecha) }}</small></span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                </fieldset>

                <fieldset class="plan-bloque plan-bloque-instr">
                    <legend class="plan-bloque-titulo">
                        <span class="plan-bloque-icono" aria-hidden="true">✍️</span>
                        <span>Instrucciones<small>Texto libre que verán en la hoja</small></span>
                    </legend>
                    <div id="plan-instrucciones">
                        @foreach ($instrOld as $txt)
                            <div class="plan-instr">
                                <span class="plan-instr-num" aria-hidden="true"></span>
                                <textarea name="instrucciones[]" rows="2" maxlength="2000" placeholder="Ej.: Control de velocidad en la Ma-3440 de 08:00 a 10:00." aria-label="Instrucción">{{ $txt }}</textarea>
                                <button type="button" class="plan-instr-quitar" aria-label="Quitar esta instrucción" title="Quitar">×</button>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="plan-instr-mas" id="plan-instr-mas"><span aria-hidden="true">＋</span> Añadir otra instrucción</button>
                </fieldset>
            </div>
            <footer class="plan-panel-pie">
                <button type="button" class="plan-btn-cancelar" data-cerrar>Cancelar</button>
                <button type="submit" class="plan-btn-asignar" id="plan-asignar">Asignar</button>
            </footer>
        </dialog>
    </form>

    <form method="POST" id="form-quitar" hidden>@csrf<input type="hidden" name="desde" value="{{ $desde }}"><input type="hidden" name="hasta" value="{{ $hasta }}"></form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var checks = Array.prototype.slice.call(document.querySelectorAll('.plan-check'));
    var porDia = Array.prototype.slice.call(document.querySelectorAll('.plan-check-dia'));
    var panel = document.getElementById('plan-panel'), abrir = document.getElementById('plan-abrir'), asignar = document.getElementById('plan-asignar');
    var cajaInstr = document.getElementById('plan-instrucciones');
    function plural(n, uno, varios) { return n === 1 ? uno : varios; }
    function marcados() { return checks.filter(function (c) { return c.checked; }).length; }
    function elementos() {
        var ord = panel.querySelectorAll('input[name="orden_ids[]"]:checked').length;
        var ins = Array.prototype.filter.call(cajaInstr.querySelectorAll('textarea'), function (t) { return t.value.trim() !== ''; }).length;
        return { ord: ord, ins: ins };
    }
    function refrescarPanel() {
        var e = elementos(), n = marcados();
        var ordN = document.getElementById('plan-ord-n');
        if (ordN) { ordN.textContent = e.ord + plural(e.ord, ' marcada', ' marcadas'); ordN.hidden = !e.ord; }
        Array.prototype.forEach.call(cajaInstr.querySelectorAll('.plan-instr-num'), function (s, i) { s.textContent = i + 1; });
        var partes = [];
        if (e.ord) partes.push(e.ord + plural(e.ord, ' orden', ' órdenes'));
        if (e.ins) partes.push(e.ins + plural(e.ins, ' instrucción', ' instrucciones'));
        asignar.disabled = !partes.length || !n;
        asignar.textContent = partes.length ? 'Asignar ' + partes.join(' y ') : 'Asignar';
        cajaInstr.querySelectorAll('.plan-instr-quitar').forEach(function (b) { b.hidden = cajaInstr.children.length < 2; });
    }
    function refrescar() {
        var n = marcados();
        document.getElementById('plan-cuenta').textContent = n;
        document.getElementById('plan-cuenta-txt').textContent = plural(n, 'turno marcado', 'turnos marcados');
        document.getElementById('plan-panel-n').textContent = n;
        document.getElementById('plan-panel-n-txt').textContent = plural(n, 'turno', 'turnos');
        abrir.disabled = n === 0;
        var dias = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];
        var sel = checks.filter(function (c) { return c.checked; }).map(function (c) {
            var f = c.dataset.fecha, d = new Date(f + 'T12:00:00');
            return dias[d.getDay()] + ' ' + f.slice(8, 10) + '/' + f.slice(5, 7) + ' ' + (c.dataset.turno === 'dia' ? '☀' : '☾');
        });
        document.getElementById('plan-panel-resumen').textContent = sel.length > 6 ? sel.slice(0, 6).join(' · ') + ' y ' + (sel.length - 6) + ' más' : sel.join(' · ');
        checks.forEach(function (c) { c.closest('.plan-turno').classList.toggle('is-marcado', c.checked); });
        porDia.forEach(function (d) {
            var deEse = checks.filter(function (c) { return c.dataset.fecha === d.dataset.fecha; });
            var m = deEse.filter(function (c) { return c.checked; }).length;
            d.checked = m === deEse.length && m > 0;
            d.indeterminate = m > 0 && m < deEse.length;
        });
        refrescarPanel();
    }
    var atajos = document.querySelectorAll('[data-marcar]');
    function atajoActivo(b) { atajos.forEach(function (x) { x.classList.toggle('is-activo', x === b); x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); }); }
    checks.forEach(function (c) { c.addEventListener('change', function () { atajoActivo(null); refrescar(); }); });
    porDia.forEach(function (d) {
        d.addEventListener('change', function () {
            checks.forEach(function (c) { if (c.dataset.fecha === d.dataset.fecha) c.checked = d.checked; });
            atajoActivo(null);
            refrescar();
        });
    });
    atajos.forEach(function (b) {
        b.addEventListener('click', function () {
            var m = b.dataset.marcar;
            atajoActivo(m === 'ninguno' ? null : b);
            checks.forEach(function (c) {
                c.checked = m === 'todos' || (m === 'dia' && c.dataset.turno === 'dia') || (m === 'noche' && c.dataset.turno === 'noche') || (m === 'finde' && c.dataset.finde === '1');
            });
            refrescar();
        });
    });

    function abrirPanel() { if (panel.showModal) panel.showModal(); else panel.setAttribute('open', ''); document.body.classList.add('plan-panel-abierto'); }
    function cerrarPanel() { if (panel.close) panel.close(); else panel.removeAttribute('open'); }
    abrir.addEventListener('click', abrirPanel);
    panel.addEventListener('close', function () { document.body.classList.remove('plan-panel-abierto'); });
    panel.querySelectorAll('[data-cerrar]').forEach(function (b) { b.addEventListener('click', cerrarPanel); });
    panel.addEventListener('click', function (e) { if (e.target === panel) cerrarPanel(); });
    panel.addEventListener('change', refrescarPanel);
    panel.addEventListener('input', refrescarPanel);

    var buscar = document.getElementById('plan-buscar');
    if (buscar) buscar.addEventListener('input', function () {
        var q = buscar.value.trim().toLowerCase();
        panel.querySelectorAll('.plan-orden').forEach(function (o) { o.hidden = q !== '' && o.dataset.texto.indexOf(q) === -1 && !o.querySelector('input').checked; });
    });

    document.getElementById('plan-instr-mas').addEventListener('click', function () {
        var nueva = cajaInstr.firstElementChild.cloneNode(true);
        nueva.querySelector('textarea').value = '';
        cajaInstr.appendChild(nueva);
        nueva.querySelector('textarea').focus();
        refrescarPanel();
    });
    cajaInstr.addEventListener('click', function (e) {
        var b = e.target.closest('.plan-instr-quitar');
        if (b && cajaInstr.children.length > 1) { b.closest('.plan-instr').remove(); refrescarPanel(); }
    });

    refrescar();
    @if ($errors->any() && old('turnos'))
    abrirPanel();
    @endif
})();
</script>
@endpush
