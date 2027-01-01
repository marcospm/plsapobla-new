@extends('layouts.app')

@php
    // /farmacias: la misma página sin iniciar sesión, con el PIN de /vista. Se recarga sola cada minuto.
    $publica ??= false;
    $ruta = $publica ? 'farmacias' : 'farmacias-guardia';
    $F = \App\Support\Fechas::class;
    $mover = fn (int $dias) => route($ruta, ['fecha' => date('Y-m-d', strtotime("{$fecha} {$dias} days")), 'municipio' => $municipio]);
@endphp

@section('title', 'Farmacias de guardia · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    @if ($publica && ! auth()->check())
        <x-cabecera titulo="Farmacias de guardia"><a href="{{ route('login') }}" class="btn btn-primary">Entrar en la app</a></x-cabecera>
    @else
        <x-cabecera titulo="Farmacias de guardia" :volver="route('otros')" />
    @endif

    <form method="GET" action="{{ route($ruta) }}" class="card mb-4" id="form-farmacias"><div class="card-body d-flex gap-2 flex-wrap items-end">
        <div class="form-group"><label class="form-label" for="fg-fecha">Día</label><input class="form-control" type="date" id="fg-fecha" name="fecha" value="{{ $fecha }}" required></div>
        <div class="form-group"><label class="form-label" for="fg-municipio">Municipio</label>
            <select class="form-control" id="fg-municipio" name="municipio">
                @foreach (\App\Services\FarmaciasGuardiaService::MUNICIPIOS as $m)<option value="{{ $m }}" @selected($m === $municipio)>{{ $m }}</option>@endforeach
            </select></div>
        <button class="btn btn-primary" type="submit">Ver</button>
        <a class="btn btn-secondary" href="{{ $mover(-1) }}">← Día anterior</a>
        @if ($fecha !== $hoy)<a class="btn btn-secondary" href="{{ route($ruta, ['municipio' => $municipio]) }}">Hoy</a>@endif
        <a class="btn btn-secondary" href="{{ $mover(1) }}">Día siguiente →</a>
    </div></form>

    @if ($ahora)
        <div class="card mb-4" id="de-guardia-ahora" style="border:2px solid #15803d"><div class="card-body">
            <h2 class="tarjeta-titulo">De guardia ahora</h2>
            @foreach ($ahora as $s)
                <p class="text-muted mb-2">Hasta las {{ $s['fin'] }}</p>
                @include('farmacias-guardia._lista', ['farmacias' => $s['farmacias']])
            @endforeach
        </div></div>
    @endif

    <h2 class="tarjeta-titulo">{{ $municipio }} · {{ $F::conDia($fecha) }}{{ $fecha === $hoy ? ' (hoy)' : '' }}</h2>
    @if ($servicios === null)
        <div class="alert alert-warning">
            <p><strong>Ahora no se han podido consultar.</strong> Prueba otra vez en unos minutos o míralas en la web del Colegio de Farmacéuticos.</p>
            <a class="btn btn-primary" href="{{ $enlace }}" target="_blank" rel="noopener noreferrer">Abrir la web del COFIB</a>
        </div>
    @elseif (! $servicios)
        <p class="alert alert-info">Las guardias de ese día todavía no están publicadas.</p>
    @else
        @foreach ($servicios as $s)
            <div class="card mb-4"><div class="card-body">
                <h3 class="tarjeta-titulo">{{ $s['titulo'] }} <span class="text-muted">{{ $s['horario'] }}</span></h3>
                @include('farmacias-guardia._lista', ['farmacias' => $s['farmacias']])
            </div></div>
        @endforeach
    @endif

    <p class="form-help">Datos del Colegio Oficial de Farmacéuticos de las Illes Balears (<a href="{{ $enlace }}" target="_blank" rel="noopener noreferrer">ver en su web</a>). Puede haber cambios de última hora: si es urgente, llama antes de ir.</p>
</div>
@endsection

@push('scripts')
<script>
(function () {
    // Cambiar el municipio ya lo busca; el día, con «Ver» (al escribirlo a mano pasa por fechas a medias).
    var form = document.getElementById('form-farmacias');
    document.getElementById('fg-municipio').addEventListener('change', function () { form.requestSubmit(); });
    @if ($publica)
    // Cada 5 minutos y solo si se está viendo; al volver a la pestaña, si ya lleva más de uno. Mientras se elige otro día o municipio, no.
    var abierta = Date.now();
    var recargar = function () { if (document.visibilityState === 'visible' && !form.contains(document.activeElement)) location.reload(); };
    setInterval(recargar, 300000);
    document.addEventListener('visibilitychange', function () { if (Date.now() - abierta > 60000) recargar(); });
    @endif
})();
</script>
@endpush
