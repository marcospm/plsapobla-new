{{--
    Mensajes de la página: lo que acaba de pasar (con «Deshacer» si se puede) y todos los errores a la vez.
    Los errores de un campo concreto también salen junto a ese campo (partials/interfaz-js).
    session('avisoAbierto'): texto del aviso que se ha tocado, para saber qué era.
    session('deshacer'): ['url' => …, 'campos' => [nombre => valor], 'texto' => 'Deshacer', 'pregunta' => '¿…?']
--}}
@php
    $mensajesError = collect($errors->all())->map(fn ($m) => trim((string) $m))->filter()->unique()->values();
    $deshacer = session('deshacer');
@endphp
@if (session('status') || session('avisoAbierto') || $mensajesError->isNotEmpty())
    <div class="container mensajes-pagina">
        @if (session('avisoAbierto'))
            <div class="alert alert-info" id="aviso-abierto" role="status"><span><strong>Tu aviso:</strong> <span class="pre-line">{{ session('avisoAbierto') }}</span></span></div>
        @endif
        @if (session('status'))
            <div @class(['alert', 'alert-success', 'alert-deshacer' => $deshacer]) role="status">
                <span>{{ session('status') }}</span>
                @if ($deshacer)
                    <form method="POST" action="{{ $deshacer['url'] }}" data-confirmar="{{ $deshacer['pregunta'] ?? '¿Deshacer lo que acabas de hacer?' }}" data-confirmar-boton="{{ $deshacer['texto'] ?? 'Deshacer' }}">
                        @csrf
                        @foreach ($deshacer['campos'] ?? [] as $nombre => $valor)
                            <input type="hidden" name="{{ $nombre }}" value="{{ $valor }}">
                        @endforeach
                        <button type="submit" class="btn btn-sm btn-volver"><x-icono nombre="deshacer" /> {{ $deshacer['texto'] ?? 'Deshacer' }}</button>
                    </form>
                @endif
            </div>
        @endif
        @if ($mensajesError->count() === 1)
            <div class="alert alert-danger pre-line" role="alert">{{ $mensajesError->first() }}</div>
        @elseif ($mensajesError->count() > 1)
            <div class="alert alert-danger" role="alert">
                <strong>Revisa estos {{ $mensajesError->count() }} puntos:</strong>
                <ul>@foreach ($mensajesError as $m)<li class="pre-line">{{ $m }}</li>@endforeach</ul>
            </div>
        @endif
    </div>
@endif
