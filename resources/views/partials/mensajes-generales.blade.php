{{-- Mensajes generales del administrador sin leer: salen arriba de cualquier pantalla hasta marcarlos como leídos. --}}
@foreach (\App\Http\Controllers\MensajeGeneralController::pendientes(auth()->user()) as $mg)
    <div class="container"><div class="alert alert-info mensaje-general" role="alert" id="mensaje-general-{{ $mg->id }}" style="border-left:4px solid currentColor">
        <div class="texto-peq text-muted" style="margin-bottom:.25rem">Mensaje general · {{ (new DateTimeImmutable($mg->created_at))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y') }}@if ($mg->editado_en ?? null) · editado el {{ (new DateTimeImmutable($mg->editado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@endif</div>
        <strong>{{ $mg->titulo }}</strong>
        <p style="white-space:pre-line;margin:.4rem 0 .75rem">{{ $mg->texto }}</p>
        <form method="POST" action="{{ route('mensajes-generales.leer', $mg->id) }}">@csrf<button class="btn btn-sm btn-primary" type="submit">Marcar como leído</button></form>
    </div></div>
@endforeach
