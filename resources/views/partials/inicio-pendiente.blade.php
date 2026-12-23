{{-- Una línea de «Pendiente de tu respuesta» de Inicio; un cambio de turno enseña qué cede y recibe cada agente. --}}
<a href="{{ $p['url'] }}" class="inicio-pendiente"><strong>{{ $p['titulo'] }}</strong>
    @if (empty($p['resumen']))
        <span class="text-muted">{{ $p['detalle'] }} →</span>
    @else
        <span class="inicio-pendiente-resumen">@include('cambios._lados', ['lados' => $p['lados']])
            @if (! empty($p['diaEspecial']))<span class="badge-dia-especial">★ {{ $p['diaEspecial'] }}</span>@endif</span>
    @endif
</a>
