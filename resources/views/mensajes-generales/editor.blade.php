{{--
    Cuadro del mensaje con barra de formato: negrita, cursiva, subrayado, listas, enlace, color (unos pocos fijos) y
    quitar formato. Lo escrito va al campo oculto «texto» al enviar; el servidor lo limpia (TextoConFormato).
    Parámetros: $id (id del campo) y $valor (texto guardado o el que se acaba de enviar).
--}}
@php $colores = \App\Support\TextoConFormato::COLORES; @endphp
<div class="mg-editor" data-mg-editor>
    <div class="mg-editor-barra" role="toolbar" aria-label="Formato del mensaje">
        <button type="button" class="mg-editor-boton" data-mg-cmd="bold" title="Negrita" aria-label="Negrita"><strong>B</strong></button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="italic" title="Cursiva" aria-label="Cursiva"><em>I</em></button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="underline" title="Subrayado" aria-label="Subrayado"><u>S</u></button>
        <span class="mg-editor-sep" aria-hidden="true"></span>
        <button type="button" class="mg-editor-boton" data-mg-cmd="insertUnorderedList" title="Lista con puntos" aria-label="Lista con puntos">• Lista</button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="insertOrderedList" title="Lista numerada" aria-label="Lista numerada">1. Lista</button>
        <button type="button" class="mg-editor-boton" data-mg-cmd="createLink" title="Enlace" aria-label="Enlace">Enlace</button>
        <span class="mg-editor-sep" aria-hidden="true"></span>
        <span class="mg-editor-colores" role="group" aria-label="Color del texto">
            @foreach ($colores as $nombre => $hex)
                <button type="button" class="mg-editor-color" data-mg-color="{{ $hex }}" style="background:{{ $hex }}" title="Color {{ $nombre }}" aria-label="Color {{ $nombre }}"></button>
            @endforeach
        </span>
        <button type="button" class="mg-editor-boton" data-mg-cmd="removeFormat" title="Quitar el formato del texto seleccionado" aria-label="Quitar formato">Quitar formato</button>
    </div>
    <div class="form-control mg-editor-area mg-texto" id="{{ $id }}" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Mensaje">{!! \App\Support\TextoConFormato::html($valor) !!}</div>
    <textarea name="texto" hidden>{{ $valor }}</textarea>
</div>
