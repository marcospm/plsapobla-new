{{-- Lo que al agente le falta después de hacer un turno extra o de que le aprueben uno especial o una prolongación: su hoja, con el botón al lado. --}}
@php $hojasFaltan = app(\App\Services\HojaHorasExtraService::class)->porRellenar(auth()->user()); @endphp
@if ($hojasFaltan->isNotEmpty())
    <x-aviso tipo="accion" class="mb-4" id="hojas-por-rellenar"
             :titulo="$hojasFaltan->count() === 1 ? 'Hoja de horas extra por rellenar y enviar' : 'Tienes '.$hojasFaltan->count().' hojas de horas extra por rellenar y enviar'">
        @foreach ($hojasFaltan->take(3) as $a)
            <div class="d-flex gap-2" style="flex-wrap:wrap;align-items:center;justify-content:space-between;margin-top:0.5rem">
                <span>{{ \App\Support\Fechas::conDia($a['fecha']) }} · {{ \App\Services\HojaHorasExtraService::textoTurno($a) }}{{ $a['origen'] === 'municipal' ? ' · '.$a['municipio'] : '' }}</span>
                <a class="btn btn-primary" href="{{ route('hojas.form', [$a['origen'], $a['referencia_id']]) }}">Rellenar hoja</a>
            </div>
        @endforeach
        @if ($hojasFaltan->count() > 3)<p style="margin:0.5rem 0 0"><a href="{{ route('hojas.index') }}">Ver todas</a></p>@endif
    </x-aviso>
@endif
