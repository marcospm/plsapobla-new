{{--
    Mensajes generales sin leer: tapan la pantalla en una ventana que no se puede cerrar hasta pulsar «Marcar como leído».
    Si hay varios, salen de uno en uno (el más antiguo primero) con «1 de 3»; al marcar uno, sale el siguiente.
--}}
@php
    $mgPendientes = \App\Http\Controllers\MensajeGeneralController::pendientes(auth()->user());
    $mg = $mgPendientes->first();
@endphp
@if ($mg)
    <div class="app-modal-root mensaje-general-modal" id="mensaje-general-{{ $mg->id }}" role="alertdialog" aria-modal="true"
         aria-labelledby="mensaje-general-titulo" aria-describedby="mensaje-general-texto" data-mensajes-pendientes="{{ $mgPendientes->count() }}">
        <div class="app-modal-backdrop"></div>
        <div class="app-modal-panel mensaje-general" style="width:min(36rem,100%);max-height:calc(100vh - 2.5rem);display:flex;flex-direction:column">
            <div class="texto-peq text-muted" style="margin-bottom:.35rem">
                Mensaje general
                @if ($mgPendientes->count() > 1) · <strong class="mensaje-general-contador">1 de {{ $mgPendientes->count() }}</strong>@endif
                · {{ (new DateTimeImmutable($mg->created_at))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y') }}@if ($mg->editado_en ?? null) · editado el {{ (new DateTimeImmutable($mg->editado_en))->setTimezone(\App\Support\Fechas::tz())->format('d/m/Y H:i') }}@endif
            </div>
            <h2 class="app-modal-title" id="mensaje-general-titulo">{{ $mg->titulo }}</h2>
            <div class="app-modal-body" id="mensaje-general-texto" style="white-space:pre-line;overflow:auto">{{ $mg->texto }}</div>
            @if ($mgPendientes->count() > 1)
                <p class="app-modal-note" style="margin-bottom:.75rem">Tienes {{ $mgPendientes->count() }} mensajes sin leer. Al pulsar «Marcar como leído» sale el siguiente.</p>
            @endif
            <form method="POST" action="{{ route('mensajes-generales.leer', $mg->id) }}" class="app-modal-footer">
                @csrf
                <button class="btn btn-primary" type="submit" autofocus>Marcar como leído</button>
            </form>
        </div>
    </div>
    <script>document.body.classList.add('app-modal-open');</script>
@endif
