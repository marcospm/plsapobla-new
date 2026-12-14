@extends('layouts.app')

@section('title', 'Planificar hojas de servicio · Policía Local de Sa Pobla')

@section('content')
@php
    $F = \App\Support\Fechas::class;
    $porFecha = collect($turnos)->groupBy('fecha');
    $siguiente = fn (int $dias) => date('Y-m-d', strtotime(\App\Support\Fechas::hoy()." +{$dias} days"));
    $mesQueViene = date('Y-m-01', strtotime(date('Y-m-01', strtotime(\App\Support\Fechas::hoy())).' +1 month'));
    $tipoOld = old('tipo', 'orden');
@endphp
<div class="container">
    <div class="d-flex justify-content-between mb-3 page-actions" style="flex-wrap:wrap;gap:.75rem">
        <div>
            <h1>Planificar órdenes e instrucciones</h1>
            <p class="text-muted">Deja preparado lo que tiene que hacer cada turno. Lo que asignes aparece en su hoja de servicio, tanto si ya está creada como cuando se cree.</p>
        </div>
        <div><a href="{{ route('hojas-servicio.index') }}" class="btn btn-volver">← Volver</a></div>
    </div>

    <ol class="plan-pasos">
        <li><strong>Elige las fechas</strong> y pulsa «Cargar turnos».</li>
        <li><strong>Marca los turnos</strong> (o usa los atajos: todos, solo día, fines de semana…).</li>
        <li><strong>Elige una orden o escribe una instrucción</strong> abajo y pulsa «Asignar».</li>
    </ol>

    <div class="card mb-3"><div class="card-body">
        <form method="GET" action="{{ route('hojas-servicio.planificar') }}" class="d-flex gap-2" style="flex-wrap:wrap;align-items:flex-end">
            <div class="form-group"><label for="pl-desde">Desde</label><input id="pl-desde" type="date" name="desde" class="form-control" value="{{ $desde }}" required></div>
            <div class="form-group"><label for="pl-hasta">Hasta</label><input id="pl-hasta" type="date" name="hasta" class="form-control" value="{{ $hasta }}" required></div>
            <div class="form-group"><button class="btn btn-primary">Cargar turnos</button></div>
        </form>
        <div class="plan-atajos-rango">
            <span class="text-muted">Rápido:</span>
            <a href="{{ route('hojas-servicio.planificar', ['desde' => $siguiente(0), 'hasta' => $siguiente(6)]) }}">Próximos 7 días</a>
            <a href="{{ route('hojas-servicio.planificar', ['desde' => $siguiente(0), 'hasta' => $siguiente(13)]) }}">Próximos 14 días</a>
            <a href="{{ route('hojas-servicio.planificar', ['desde' => $mesQueViene, 'hasta' => date('Y-m-t', strtotime($mesQueViene))]) }}">Mes que viene</a>
        </div>
        @if ($aviso)<p class="turno-hint-warning mt-2">{{ $aviso }}</p>@endif
    </div></div>

    <form method="POST" action="{{ route('hojas-servicio.prever') }}" id="form-prever">
        @csrf
        <input type="hidden" name="desde" value="{{ $desde }}">
        <input type="hidden" name="hasta" value="{{ $hasta }}">

        <div class="card mb-3"><div class="card-body">
            <div class="plan-cabecera">
                <h3 style="margin:0">Turnos del {{ $F::corta($desde) }} al {{ $F::corta($hasta) }}</h3>
                <div class="plan-atajos" role="group" aria-label="Marcar turnos">
                    <span class="text-muted">Marcar:</span>
                    <button type="button" class="btn btn-sm btn-secondary" data-marcar="todos">Todos</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-marcar="dia">Solo día</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-marcar="noche">Solo noche</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-marcar="finde">Fines de semana</button>
                    <button type="button" class="btn btn-sm btn-secondary" data-marcar="ninguno">Ninguno</button>
                </div>
            </div>

            <div class="plan-lista">
                @foreach ($porFecha as $fecha => $delDia)
                    <div class="plan-dia{{ $delDia->first()['finde'] ? ' plan-dia-finde' : '' }}">
                        <label class="plan-fecha">
                            <input type="checkbox" class="plan-check-dia" data-fecha="{{ $fecha }}" aria-label="Marcar día y noche del {{ $F::corta($fecha) }}">
                            <span>{{ $F::conDia($fecha) }}</span>
                        </label>
                        @foreach ($delDia as $t)
                            <div class="plan-turno plan-turno-{{ $t['turno'] }}">
                                <label class="plan-turno-sel">
                                    <input type="checkbox" name="turnos[]" value="{{ $t['clave'] }}" class="plan-check" data-fecha="{{ $t['fecha'] }}" data-turno="{{ $t['turno'] }}" data-finde="{{ $t['finde'] ? 1 : 0 }}" @checked(in_array($t['clave'], $marcados, true))>
                                    <span class="plan-turno-nombre">{{ $t['turno'] === 'dia' ? '☀ Día' : '☾ Noche' }}</span>
                                    <span class="plan-turno-agentes">{{ $t['agentes'] ? 'Agentes '.implode(' · ', $t['agentes']) : 'Nadie en el cuadrante' }}</span>
                                    @if ($t['hojaId'])<span class="badge badge-success">Hoja creada</span>@endif
                                </label>
                                @if ($t['previstas'])
                                    <ul class="plan-previstas">
                                        @foreach ($t['previstas'] as $v)
                                            <li class="plan-chip {{ $v->orden_id ? 'plan-chip-orden' : 'plan-chip-instr' }}">
                                                <span class="plan-chip-tipo">{{ $v->orden_id ? 'Orden' : 'Instrucción' }}</span>
                                                <span class="plan-chip-texto">{{ $v->orden_id ? ($v->orden_titulo ?? 'Orden eliminada') : \Illuminate\Support\Str::limit($v->instruccion, 90) }}</span>
                                                <button type="submit" form="form-quitar" formaction="{{ route('hojas-servicio.quitar-prevista', $v->id) }}" class="plan-chip-quitar" title="Quitar de este turno" aria-label="Quitar de este turno" onclick="return confirm('¿Quitar esto de este turno?')">×</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div></div>

        <div class="plan-barra" id="plan-barra">
            <div class="plan-barra-cuenta"><strong id="plan-cuenta">0</strong> <span id="plan-cuenta-txt">turnos marcados</span></div>
            <div class="plan-barra-tipo" role="radiogroup" aria-label="Qué quieres asignar">
                <label class="plan-tipo"><input type="radio" name="tipo" value="orden" @checked($tipoOld === 'orden')> Orden de servicio</label>
                <label class="plan-tipo"><input type="radio" name="tipo" value="instruccion" @checked($tipoOld === 'instruccion')> Instrucción</label>
            </div>
            <div class="plan-barra-campo" data-tipo="orden">
                <select name="orden_id" class="form-control" aria-label="Orden de servicio" @disabled($catalogo->isEmpty())>
                    <option value="">{{ $catalogo->isEmpty() ? 'No hay órdenes colgadas todavía' : 'Elige la orden…' }}</option>
                    @foreach ($catalogo as $c)<option value="{{ $c->id }}" @selected((int) old('orden_id') === (int) $c->id)>{{ $F::corta($c->fecha) }} · {{ $c->titulo }}</option>@endforeach
                </select>
            </div>
            <div class="plan-barra-campo" data-tipo="instruccion">
                <textarea name="instruccion" class="form-control" rows="2" maxlength="2000" placeholder="Ej.: Control de velocidad en la Ma-3440 entre 08:00 y 10:00." aria-label="Instrucción">{{ old('instruccion') }}</textarea>
            </div>
            <button class="btn btn-primary" id="plan-asignar" disabled>Asignar</button>
        </div>
    </form>

    <form method="POST" id="form-quitar" hidden>@csrf<input type="hidden" name="desde" value="{{ $desde }}"><input type="hidden" name="hasta" value="{{ $hasta }}"></form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var checks = Array.prototype.slice.call(document.querySelectorAll('.plan-check'));
    var porDia = Array.prototype.slice.call(document.querySelectorAll('.plan-check-dia'));
    var cuenta = document.getElementById('plan-cuenta'), cuentaTxt = document.getElementById('plan-cuenta-txt'), boton = document.getElementById('plan-asignar');
    function tipo() { var r = document.querySelector('input[name="tipo"]:checked'); return r ? r.value : 'orden'; }
    function refrescar() {
        var n = checks.filter(function (c) { return c.checked; }).length;
        cuenta.textContent = n;
        cuentaTxt.textContent = n === 1 ? 'turno marcado' : 'turnos marcados';
        boton.disabled = n === 0;
        boton.textContent = n ? 'Asignar a ' + n + (n === 1 ? ' turno' : ' turnos') : 'Asignar';
        checks.forEach(function (c) { c.closest('.plan-turno').classList.toggle('is-marcado', c.checked); });
        porDia.forEach(function (d) {
            var deEse = checks.filter(function (c) { return c.dataset.fecha === d.dataset.fecha; });
            var marcados = deEse.filter(function (c) { return c.checked; }).length;
            d.checked = marcados === deEse.length && marcados > 0;
            d.indeterminate = marcados > 0 && marcados < deEse.length;
        });
        document.querySelectorAll('.plan-barra-campo').forEach(function (el) { el.hidden = el.dataset.tipo !== tipo(); });
    }
    checks.forEach(function (c) { c.addEventListener('change', refrescar); });
    porDia.forEach(function (d) {
        d.addEventListener('change', function () {
            checks.forEach(function (c) { if (c.dataset.fecha === d.dataset.fecha) c.checked = d.checked; });
            refrescar();
        });
    });
    document.querySelectorAll('[data-marcar]').forEach(function (b) {
        b.addEventListener('click', function () {
            var m = b.dataset.marcar;
            checks.forEach(function (c) {
                c.checked = m === 'todos' || (m === 'dia' && c.dataset.turno === 'dia') || (m === 'noche' && c.dataset.turno === 'noche') || (m === 'finde' && c.dataset.finde === '1');
            });
            refrescar();
        });
    });
    document.querySelectorAll('input[name="tipo"]').forEach(function (r) { r.addEventListener('change', refrescar); });
    document.getElementById('form-prever').addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.getAttribute('form') === 'form-quitar') return;
        var campo = tipo() === 'orden' ? this.querySelector('[name="orden_id"]') : this.querySelector('[name="instruccion"]');
        if (!campo.value.trim()) { e.preventDefault(); alert(tipo() === 'orden' ? 'Elige la orden de servicio.' : 'Escribe la instrucción.'); campo.focus(); }
    });
    refrescar();
})();
</script>
@endpush
