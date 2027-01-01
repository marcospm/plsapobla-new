{{-- La hoja del comunicado, como sale en el PDF. Parámetro: $doc (InformeFdsService::documento). --}}
<div class="fds-preview-wrap"><div class="fds-preview-page" id="fds-preview">
    <div class="fds-preview-logos"><img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla.png') }}" alt="Escudo Policía Local"></div>
    <p class="fds-preview-titulo" id="fds-titulo">{{ $doc['titulo'] }}</p>
    <p class="fds-preview-subtitulo" id="fds-sub">{{ $doc['subtitulo'] }}</p>
    <p id="fds-intro">{!! sprintf(e($doc['introTpl']), '<strong>'.e($doc['num']).'</strong>', '<strong>'.e($doc['f1']).'</strong>', '<strong>'.e($doc['f2']).'</strong>') !!}</p>
    <div id="fds-bloques">
        @forelse ($doc['bloques'] as $b)
            <div class="fds-preview-bloque"><p class="fds-cabecera-turno"><strong>{{ $b['cabecera'] }}</strong></p>{!! $b['servicios'] !!}</div>
        @empty
            <p class="fds-vacio">{{ $doc['vacio'] }}</p>
        @endforelse
    </div>
</div></div>
