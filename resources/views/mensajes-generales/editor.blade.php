{{--
    Cuadro de texto con barra de formato: negrita, cursiva, subrayado, listas, enlace, color (unos pocos fijos) y
    quitar formato. Lo escrito va al campo oculto al enviar; el servidor lo limpia (TextoConFormato).
    Necesita partials.editor-formato-js. Parámetros: $id (id del campo) y $valor (texto guardado o el que se acaba de enviar).
    Opcionales: $campo (nombre con que se envía), $etiqueta, $marcador (ayuda con el cuadro vacío) y $sencillo
    (sin enlaces ni colores, puede quedar vacío y lo pegado entra sin su formato).
--}}
@php
    $colores = \App\Support\TextoConFormato::COLORES;
    $sencillo ??= false;
    $etiqueta ??= 'Mensaje';
@endphp
<div @class(['mg-editor', 'mg-editor-sencillo' => $sencillo]) data-mg-editor @if ($sencillo) data-mg-sencillo @endif>
    <div class="mg-editor-barra" role="toolbar" aria-label="Formato: {{ $etiqueta }}">
        <button type="button" class="mg-editor-boton" data-mg-cmd="bold" title="Negrita" aria-label="Negrita"><strong>B</strong></button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="italic" title="Cursiva" aria-label="Cursiva"><em>I</em></button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="underline" title="Subrayado" aria-label="Subrayado"><u>S</u></button>
        <span class="mg-editor-sep" aria-hidden="true"></span>
        <button type="button" class="mg-editor-boton" data-mg-cmd="insertUnorderedList" title="Lista con puntos" aria-label="Lista con puntos">• Lista</button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="insertOrderedList" title="Lista numerada" aria-label="Lista numerada">1. Lista</button>
        @unless ($sencillo)
        <button type="button" class="mg-editor-boton" data-mg-cmd="createLink" title="Enlace" aria-label="Enlace">Enlace</button>
        <span class="mg-editor-sep" aria-hidden="true"></span>
        <span class="mg-editor-colores" role="group" aria-label="Color del texto">
            @foreach ($colores as $nombre => $hex)
                <button type="button" class="mg-editor-color" data-mg-color="{{ $hex }}" style="background:{{ $hex }}" title="Color {{ $nombre }}" aria-label="Color {{ $nombre }}"></button>
            @endforeach
        </span>
        @endunless
        <button type="button" class="mg-editor-boton" data-mg-cmd="removeFormat" title="Quitar el formato del texto seleccionado" aria-label="Quitar formato">Quitar formato</button>
    </div>
    <div class="form-control mg-editor-area mg-texto" id="{{ $id }}" contenteditable="true" role="textbox" aria-multiline="true" aria-label="{{ $etiqueta }}" data-marcador="{{ $marcador ?? '' }}">{!! \App\Support\TextoConFormato::html($valor) !!}</div>
    <textarea name="{{ $campo ?? 'texto' }}" hidden>{{ $valor }}</textarea>
</div>
