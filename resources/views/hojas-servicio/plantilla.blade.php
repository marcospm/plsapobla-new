@extends('layouts.app')

@section('title', 'Plantilla de hojas de servicio · Policía Local de Sa Pobla')

@section('content')
@php
    $F = \App\Support\Fechas::class;
    $rango = fn (int $dias) => route('plantilla-hojas', ['desde' => $F::hoy(), 'hasta' => date('Y-m-d', strtotime($F::hoy()." +{$dias} days"))]);
@endphp
<div class="container plan">
    <div class="plan-top">
        <div>
            <h1>Plantilla de hojas de servicio</h1>
            <p class="text-muted plan-intro">Marca los turnos y toca «Imprimir». Cada parte son 2 páginas, con 14 actuaciones. Ya salen puestos la fecha, el turno y los agentes del cuadrante.</p>
        </div>
        <a href="{{ route('dashboard') }}" class="btn btn-volver" data-volver>← Volver</a>
    </div>

    <div class="card mb-3"><div class="card-body plan-rango">
        <form method="GET" action="{{ route('plantilla-hojas') }}" class="plan-rango-form">
            <div class="form-group"><label for="ph-desde">Desde</label><input id="ph-desde" type="date" name="desde" class="form-control" value="{{ $desde }}" required></div>
            <div class="form-group"><label for="ph-hasta">Hasta</label><input id="ph-hasta" type="date" name="hasta" class="form-control" value="{{ $hasta }}" required></div>
            <button class="btn btn-primary plan-rango-btn">Ver turnos</button>
        </form>
        <div class="plan-pills" aria-label="Rangos rápidos">
            <a class="plan-pill" href="{{ $rango(6) }}">Próximos 7 días</a>
            <a class="plan-pill" href="{{ $rango(13) }}">Próximos 14 días</a>
            <a class="plan-pill" href="{{ $rango(29) }}">Próximos 30 días</a>
        </div>
        @if ($aviso)<p class="turno-hint-warning mt-2">{{ $aviso }}</p>@endif
    </div></div>

    <form method="GET" action="{{ route('plantilla-hojas.imprimir') }}" target="_blank" id="form-plantilla">
        <div class="plan-marcar">
            <span class="plan-marcar-titulo">Turnos del {{ $F::corta($desde) }} al {{ $F::corta($hasta) }}</span>
            <div class="plan-atajos" role="group" aria-label="Marcar turnos">
                <button type="button" class="plan-atajo plan-atajo-todos" data-marcar="todos"><x-icono nombre="check" /> Todos</button>
                <button type="button" class="plan-atajo plan-atajo-dia" data-marcar="dia">Solo día</button>
                <button type="button" class="plan-atajo plan-atajo-noche" data-marcar="noche">Solo tarde</button>
                <button type="button" class="plan-atajo plan-atajo-ninguno" data-marcar="ninguno"><x-icono nombre="cruz" /> Ninguno</button>
            </div>
        </div>

        <div class="plan-lista">
            @foreach (collect($turnos)->groupBy('fecha') as $fecha => $delDia)
                <section class="plan-dia{{ $delDia->first()['finde'] ? ' plan-dia-finde' : '' }}">
                    <div class="plan-fecha"><span>{{ ucfirst($F::conDia($fecha)) }}</span></div>
                    <div class="plan-turnos">
                        @foreach ($delDia as $t)
                            <div class="plan-turno plan-turno-{{ $t['turno'] }}">
                                <label class="plan-turno-sel">
                                    <input type="checkbox" name="turnos[]" value="{{ $t['clave'] }}" class="plan-check" data-turno="{{ $t['turno'] }}">
                                    <span class="plan-turno-info">
                                        <span class="plan-turno-nombre">{{ $t['turno'] === 'dia' ? 'Día' : 'Tarde' }}</span>
                                        <span class="plan-turno-agentes">{{ $t['agentes'] ? implode(' · ', $t['agentes']) : 'Nadie en el cuadrante' }}</span>
                                    </span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="plan-barra">
            <div class="plan-barra-cuenta" role="status"><strong id="ph-cuenta">0</strong> <span id="ph-cuenta-txt">partes</span></div>
            <button type="submit" class="btn plan-barra-btn" id="ph-imprimir" disabled>Imprimir</button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var checks = Array.prototype.slice.call(document.querySelectorAll('.plan-check')), boton = document.getElementById('ph-imprimir');
    function refrescar() {
        var n = checks.filter(function (c) { return c.checked; }).length;
        document.getElementById('ph-cuenta').textContent = n;
        document.getElementById('ph-cuenta-txt').textContent = (n === 1 ? 'parte' : 'partes') + (n ? ' · ' + n * 2 + ' páginas' : '');
        boton.disabled = n === 0;
        checks.forEach(function (c) { c.closest('.plan-turno').classList.toggle('is-marcado', c.checked); });
    }
    checks.forEach(function (c) { c.addEventListener('change', refrescar); });
    document.querySelectorAll('[data-marcar]').forEach(function (b) {
        b.addEventListener('click', function () {
            var m = b.dataset.marcar;
            checks.forEach(function (c) { c.checked = m === 'todos' || m === c.dataset.turno; });
            refrescar();
        });
    });
    refrescar();
})();
</script>
@endpush
