{{--
    Un paso de una guía de uso: número, título, texto y (opcional) captura con lo que hay que tocar en rojo.
    «movil»: captura alta de teléfono, se pinta más estrecha. «ancha»: captura de ordenador, debajo del texto y a todo lo
    ancho; al tocarla se abre a tamaño completo.
--}}
@props(['numero', 'titulo', 'img' => null, 'alt' => '', 'movil' => false, 'ancha' => false, 'etiqueta' => 'PASO'])
<section class="guia-paso" id="paso-{{ \Illuminate\Support\Str::slug((string) $numero) }}">
    <div class="guia-paso-cabecera">
        <span class="guia-paso-num" aria-hidden="true">{{ $numero }}</span>
        <div>
            <p class="guia-paso-etiqueta">{{ $etiqueta }} {{ is_numeric($numero) ? $numero : '' }}</p>
            <h2 class="guia-paso-titulo">{{ $titulo }}</h2>
        </div>
    </div>
    <div @class(['guia-paso-cuerpo', 'guia-paso-con-img' => $img && ! $ancha])>
        <div class="guia-paso-texto">{{ $slot }}</div>
        @if ($img)
            <figure @class(['guia-captura', 'guia-captura-movil' => $movil])>
                @if ($ancha)<a href="{{ \App\Support\Recurso::url('images/guias/'.$img) }}" target="_blank" rel="noopener" title="Ver la foto más grande">@endif
                <img src="{{ \App\Support\Recurso::url('images/guias/'.$img) }}" alt="{{ $alt }}" loading="lazy">
                @if ($ancha)</a>@endif
            </figure>
        @endif
    </div>
</section>
