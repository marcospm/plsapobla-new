{{-- Motivos de rechazo ya escritos (Configuraciones → Motivos de rechazo): un clic los pone en el campo «motivo» de este formulario. --}}
@php $motivosRapidos = app(\App\Support\Reglas::class)->motivosRechazo(); @endphp
@if ($motivosRapidos)
    <div class="filtros-chips motivos-rapidos" role="group" aria-label="Motivos frecuentes">
        @foreach ($motivosRapidos as $m)
            <button type="button" class="chip motivo-rapido" data-texto="{{ $m }}">{{ $m }}</button>
        @endforeach
    </div>
@endif
