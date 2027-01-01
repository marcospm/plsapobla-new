@extends('layouts.app')

@section('title', 'Cuadrantes · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between mb-4 page-actions">
        <div><h1>Cuadrantes</h1><p class="text-muted">Ciclo 2+4: Día (06–18) → Tarde (18–06) → 4 libres. Los agentes del mismo grupo comparten fase.</p></div>
        <div class="d-flex gap-2" style="flex-wrap:wrap"><a href="{{ route('cuadrantes.ajuste') }}" class="btn btn-volver">Ajustar un día a mano</a><a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a></div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Generar</h2>
        <form method="POST" action="{{ route('cuadrantes.generar') }}" id="gen-form">
            @csrf
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
                <div class="form-group"><label class="form-label" for="gen-grupo">Grupo</label>
                    <select class="form-control" name="grupo" id="gen-grupo">
                        <option value="">Todos (siguen la fase que ya tiene cada grupo)</option>
                        @foreach ($grupos as $g)<option value="{{ $g['id'] }}" @selected((string) old('grupo') === (string) $g['id'])>Grupo {{ $g['id'] }} · Nº {{ $g['miembros']->pluck('numero_interno')->implode(', ') }}</option>@endforeach
                    </select></div>
                <div class="form-group"><label class="form-label" for="gen-desde">Desde</label><input class="form-control" type="date" name="desde" id="gen-desde" required value="{{ old('desde', $desde) }}"></div>
                <div class="form-group"><label class="form-label" for="gen-hasta">Hasta</label><input class="form-control" type="date" name="hasta" id="gen-hasta" required value="{{ old('hasta', $hasta) }}"></div>
            </div>
            <div class="form-group" id="gen-fases" style="display:none">
                <label class="form-label" for="gen-fase">¿Qué hace el grupo el <span id="gen-fecha-txt">primer día</span>?</label>
                <select class="form-control" name="fase" id="gen-fase" style="max-width:28rem">
                    @foreach ($fases as $off => $fz)
                        <option value="{{ $off }}" @selected((int) old('fase', 0) === $off)>{{ $fz['titulo'] }} · {{ implode(' ', $fz['muestra']) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <span class="form-label">Así empezará</span>
                <div id="gen-preview" style="overflow-x:auto"></div>
                <p class="form-help" style="margin-top:0.25rem">D = Día 06–18 · T = Tarde 18–06 · L = Libre. Comprueba que el primer día es el que quieres antes de generar.</p>
            </div>
            <label class="d-flex gap-2" style="align-items:center;margin:0.5rem 0"><input type="checkbox" name="forzar" value="1" @checked(old('forzar'))> Regenerar igualmente aunque haya solicitudes o turnos extra en el periodo</label>
            <p class="form-help">Sustituye los días de esos agentes en el periodo (incluidas AP, vacaciones y ajustes marcados). Sin la casilla, se avisa antes si hay algo que se perdería.</p>
            <button class="btn btn-primary" type="submit" data-confirmar="¿Generar el cuadrante? Se sustituirán los días del periodo.">Generar</button>
        </form>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem">Generado</h2>
        <table class="table table-stack-mobile">
            <thead><tr><th>Agente</th><th>Grupo</th><th>Desde</th><th>Hasta</th><th>Tramos</th></tr></thead>
            <tbody>
            @forelse ($resumen as $r)
                <tr><td data-label="Agente">Nº {{ $r->numero_interno }} {{ $r->nombre }}</td><td data-label="Grupo">{{ $r->grupo ?? '—' }}</td><td data-label="Desde">{{ \App\Support\Fechas::corta($r->desde) }}</td><td data-label="Hasta">{{ \App\Support\Fechas::corta($r->hasta) }}</td><td data-label="Tramos">{{ $r->tramos }}</td></tr>
            @empty
                <tr><td colspan="5">No hay cuadrante generado.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div></div>

    <div class="card" style="border-color:#fca5a5"><div class="card-body">
        <h2 style="font-size:1.1rem;margin:0 0 0.5rem;color:#991b1b">Borrar cuadrante</h2>
        <form method="POST" action="{{ route('cuadrantes.eliminar') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            @csrf
            <div class="form-group"><label class="form-label" for="del-alcance">Qué</label>
                <select class="form-control" name="alcance" id="del-alcance"><option value="agente">Un agente</option><option value="grupo">Un grupo</option><option value="todo">Todo el plantel</option></select></div>
            <div class="form-group" data-del="agente"><label class="form-label" for="del-agente">Agente</label><select class="form-control" name="policia_id" id="del-agente">@foreach ($agentes as $a)<option value="{{ $a->id }}">Nº {{ $a->numero_interno }} {{ $a->nombre }}</option>@endforeach</select></div>
            <div class="form-group" data-del="grupo"><label class="form-label" for="del-grupo">Grupo</label><select class="form-control" name="grupo" id="del-grupo">@foreach ($grupos as $g)<option value="{{ $g['id'] }}">Grupo {{ $g['id'] }}</option>@endforeach</select></div>
            <div class="form-group"><label class="form-label" for="del-confirmacion">Escribe BORRAR</label><input class="form-control" name="confirmacion" id="del-confirmacion" required autocomplete="off"></div>
            <button class="btn btn-danger" type="submit">Borrar</button>
        </form>
        <p class="form-help">Las solicitudes no se modifican; los grupos de la ficha de cada policía se mantienen.</p>
    </div></div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var g = document.getElementById('gen-grupo'), fs = document.getElementById('gen-fases'), fase = document.getElementById('gen-fase'),
        desde = document.getElementById('gen-desde'), txt = document.getElementById('gen-fecha-txt'), prev = document.getElementById('gen-preview');
    @php
        $gruposJs = $grupos->map(fn ($x) => ['id' => $x['id'], 'faseRef' => $x['faseOffset']])->values();
        $cicloJs = $fases[0]['muestra'];
    @endphp
    var grupos = @json($gruposJs);
    var ciclo = @json($cicloJs);
    var ref = Date.UTC({{ (int) substr($referencia, 0, 4) }}, {{ (int) substr($referencia, 5, 2) - 1 }}, {{ (int) substr($referencia, 8, 2) }});
    var dias = ['D', 'L', 'M', 'X', 'J', 'V', 'S'], colores = { D: 'manana', T: 'noche', L: 'libre' };
    function inicio() { var p = (desde.value || '').split('-'); return p.length === 3 ? Date.UTC(+p[0], +p[1] - 1, +p[2]) : null; }
    // Igual que CuadranteAdminService::faseAlineada: la fase que el grupo tiene el día de inicio.
    function alineada(faseRef, ini) { var diff = Math.round((ref - ini) / 86400000); return (((faseRef - diff) % 6) + 6) % 6; }
    function pintar() {
        var ini = inicio();
        fs.style.display = g.value ? '' : 'none'; fase.disabled = !g.value;
        if (ini === null) { prev.innerHTML = ''; txt.textContent = 'primer día'; return; }
        var d0 = new Date(ini);
        txt.textContent = dias[d0.getUTCDay()] + ' ' + String(d0.getUTCDate()).padStart(2, '0') + '/' + String(d0.getUTCMonth() + 1).padStart(2, '0') + '/' + d0.getUTCFullYear();
        var cab = '<tr><th style="text-align:left;padding:2px 6px">Grupo</th>', filas = '';
        for (var i = 0; i < 14; i++) { var d = new Date(ini + i * 86400000); cab += '<th style="padding:2px 4px;font-size:0.75rem;font-weight:600">' + dias[d.getUTCDay()] + '<br>' + d.getUTCDate() + '/' + (d.getUTCMonth() + 1) + '</th>'; }
        grupos.filter(function (x) { return !g.value || String(x.id) === g.value; }).forEach(function (x) {
            var f0 = g.value ? +fase.value : alineada(x.faseRef, ini);
            filas += '<tr><td style="padding:2px 6px;white-space:nowrap">Grupo ' + x.id + '</td>';
            for (var i = 0; i < 14; i++) { var c = ciclo[(f0 + i) % 6]; filas += '<td style="text-align:center;font-weight:700;padding:2px 4px;background:var(--cuad-' + colores[c] + '-bg);color:var(--cuad-' + colores[c] + '-text)">' + c + '</td>'; }
            filas += '</tr>';
        });
        prev.innerHTML = '<table style="border-collapse:separate;border-spacing:2px">' + cab + '</tr>' + filas + '</table>';
    }
    [g, fase, desde].forEach(function (el) { el.addEventListener('change', pintar); el.addEventListener('input', pintar); }); pintar();
    var a = document.getElementById('del-alcance');
    function d() { document.querySelectorAll('[data-del]').forEach(function (el) { var on = el.getAttribute('data-del') === a.value; el.style.display = on ? '' : 'none'; el.querySelector('select').disabled = !on; }); }
    a.addEventListener('change', d); d();
})();
</script>
@endpush
