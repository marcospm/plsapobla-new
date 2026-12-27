{{-- Avisos de AEMET que afectan a sa Pobla: hasta que caducan o se marcan como leídos. $avisosAemet = AvisosAemetService::paraInicio(). --}}
@php $colores = ['amarillo' => ['#fef9c3', '#ca8a04'], 'naranja' => ['#ffedd5', '#ea580c'], 'rojo' => ['#fee2e2', '#dc2626']]; @endphp
@foreach ($avisosAemet as $a)
    <section class="card mb-4 aviso-aemet" aria-label="Aviso AEMET" style="background:{{ $colores[$a['nivel']][0] }};border:2px solid {{ $colores[$a['nivel']][1] }};color:#1f2937"><div class="card-body">
        <h2 class="tarjeta-titulo" style="color:inherit">⚠ Aviso AEMET {{ $a['nivel'] }}: {{ mb_strtolower($a['fenomeno']) }}</h2>
        <p class="mb-2"><strong>{{ ucfirst($a['cuando']) }}</strong><br>{{ $a['descripcion'] }}</p>
        <div class="d-flex gap-2 flex-wrap">
            <a class="btn btn-sm btn-primary" href="{{ \App\Services\AvisosAemetService::WEB }}" target="_blank" rel="noopener noreferrer">Ver más detalles</a>
            <form method="POST" action="{{ route('avisos-aemet.leido', $a['id']) }}">@csrf<button type="submit" class="btn btn-sm btn-volver">Marcar como leído</button></form>
        </div>
    </div></section>
@endforeach
