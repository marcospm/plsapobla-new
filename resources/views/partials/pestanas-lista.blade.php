{{-- Pestañas «Lo mío» / lo de los demás de un listado ($pestanas, App\Support\PestanasLista). Conservan los filtros puestos, salvo el agente. --}}
@if ($pestanas->etiqueta)
    <div data-autofiltro-zona="pestanas">
        <nav class="te-pestanas" id="pestanas-lista" aria-label="Qué solicitudes ver">
            @foreach (['mias' => 'Lo mío', 'otros' => $pestanas->etiqueta] as $ver => $nombre)
                <a class="te-pestana" href="{{ request()->fullUrlWithQuery(['ver' => $ver, 'agente' => null, 'page' => null]) }}" @if ($pestanas->otros === ($ver === 'otros')) aria-current="page" @endif>{{ $nombre }}</a>
            @endforeach
        </nav>
    </div>
@endif
