{{--
    Un paso de una guía de uso: número, título, texto y (opcional) captura con lo que hay que tocar en rojo.
    «movil»: captura alta de teléfono, se pinta más estrecha.
--}}
@props(['numero', 'titulo', 'img' => null, 'alt' => '', 'movil' => false, 'etiqueta' => 'PAS'])
<section class="guia-paso" id="pas-{{ \Illuminate\Support\Str::slug((string) $numero) }}">
    <div class="guia-paso-cabecera">
        <span class="guia-paso-num" aria-hidden="true">{{ $numero }}</span>
        <div>
            <p class="guia-paso-etiqueta">{{ $etiqueta }} {{ is_numeric($numero) ? $numero : '' }}</p>
            <h2 class="guia-paso-titulo">{{ $titulo }}</h2>
        </div>
    </div>
    <div @class(['guia-paso-cuerpo', 'guia-paso-con-img' => $img])>
        <div class="guia-paso-texto">{{ $slot }}</div>
        @if ($img)
            <figure @class(['guia-captura', 'guia-captura-movil' => $movil])>
                <img src="{{ \App\Support\Recurso::url('images/guias/'.$img) }}" alt="{{ $alt }}" loading="lazy">
            </figure>
        @endif
    </div>
</section>
