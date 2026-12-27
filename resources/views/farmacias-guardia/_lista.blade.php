{{-- Farmacias de una guardia, con el teléfono para llamar y el mapa. $farmacias = lista de FarmaciasGuardiaService. --}}
@foreach ($farmacias as $f)
    <div class="farmacia-guardia" @if (! $loop->last) style="border-bottom:1px solid var(--border-color, #e2e8f0);padding-bottom:0.9rem;margin-bottom:0.9rem" @endif>
        <p class="mb-2"><strong>{{ $f['nombre'] }}</strong>@if ($f['direccion'] !== '')<br>{{ $f['direccion'] }}@endif</p>
        <div class="d-flex gap-2 flex-wrap">
            @if ($f['telefono'] !== '')<a class="btn btn-primary" href="tel:{{ $f['telefono'] }}">Llamar al {{ trim(chunk_split($f['telefono'], 3, ' ')) }}</a>@endif
            @if ($f['direccion'] !== '')<a class="btn btn-secondary" href="https://www.google.com/maps/search/?api=1&amp;query={{ rawurlencode('Farmacia '.$f['direccion']) }}" target="_blank" rel="noopener noreferrer">Ver en el mapa</a>@endif
        </div>
    </div>
@endforeach
