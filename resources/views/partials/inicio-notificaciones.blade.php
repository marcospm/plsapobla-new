{{-- Las notificaciones sin leer de la campana, plegadas en Inicio para quien no mira la campana. Sin ninguna, no sale. --}}
@if (count($notificaciones))
    @php $F = \App\Support\Fechas::class; @endphp
    <details class="inicio-avisos" id="inicio-notificaciones" @if (session('notificacionesAbiertas')) open @endif>
        <summary><x-icono nombre="campana" /> Ver mis notificaciones ({{ $notificacionesSinLeer }})</summary>
        @foreach ($notificaciones as $n)
            <a href="{{ route('notificaciones.abrir', $n->id) }}" class="inicio-aviso"><span class="pre-line">{{ $n->message }} →</span>
                <small class="text-muted">{{ (new DateTimeImmutable($n->created_at))->setTimezone($F::tz())->format('d/m/Y H:i') }}</small></a>
            <form method="POST" action="{{ route('notificaciones.leer', $n->id) }}" class="marcar-leida">@csrf<button type="submit" class="btn btn-sm btn-volver">Marcar como leída</button></form>
        @endforeach
        <div class="inicio-avisos-pie">
            <a href="{{ route('notificaciones') }}" class="btn btn-sm btn-volver">{{ $notificacionesSinLeer > count($notificaciones) ? 'Ver las '.$notificacionesSinLeer : 'Ver todas' }}</a>
            @if ($notificacionesSinLeer > 1)
                <form method="POST" action="{{ route('notificaciones.leerTodas') }}">@csrf<input type="hidden" name="volver" value="inicio"><button type="submit" class="btn btn-sm btn-volver">Marcar todas como leídas</button></form>
            @endif
        </div>
    </details>
@endif
