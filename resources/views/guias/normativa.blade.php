@extends('guias._guia')

@section('guia-titulo', 'Cómo buscar en las ordenanzas')
@section('guia-subtitulo', 'Saber en un momento si algo sale en la ordenanza y en qué artículo')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Saber si una conducta está <strong>recogida en la ordenanza</strong> y en qué <strong>artículo</strong>.</li>
        <li>Leer el <strong>texto vigente</strong>, con las modificaciones del BOIB ya incorporadas.</li>
    </ul>
</div>

<x-guia-paso numero="1" titulo="Toca «Normativa»" img="u01-inicio.png" alt="Inicio con el botón Normativa">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Documentación e informes</strong>, toca <strong>Normativa</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Elige la ordenanza" img="u02-lista.png" movil alt="Lista de ordenanzas">
    <p>Están la <strong>Ordenanza General de Circulación</strong>, la de <strong>Bon Govern</strong>, la de <strong>VMP (patinetes)</strong> y la de <strong>publicidad dinámica</strong>. Toca la que quieras.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Escribe lo que buscas" img="u03-buscar.png" movil alt="Buscador con la respuesta Sí, está en la ordenanza">
    <p>Escríbelo como lo dirías: «perro», «doble fila», «dar de comer palomas»… Puedes escribir en castellano o en catalán, y sin tildes. Entre comillas, busca la frase exacta. También puedes tocar una de las palabras de debajo del buscador.</p>
    <p>Arriba sale la respuesta: <strong>✓ Sí, está en la ordenanza</strong>, con los artículos (tócalos para ir a ellos), o <strong>✗ No sale en la ordenanza</strong>. Debajo tienes los artículos con las palabras marcadas.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Lo que sale <strong>en rojo</strong> tiene un aviso con el porqué. En la de VMP, lo que puede <strong>contradecir la normativa estatal</strong>. En la de Bon Govern, el capítulo IV, que está <strong>derogado</strong> por la Ordenanza de Circulación.</li>
        <li>La etiqueta <strong>Modificat</strong> indica que el artículo ha cambiado y qué publicación del BOIB lo cambió. El botón <strong>Modificados</strong> los muestra todos.</li>
        <li>La de VMP también lleva un resumen de la <strong>normativa estatal y autonómica</strong>. Es orientativo: ante la duda, consulta el texto oficial.</li>
    </ul>
</div>
@endsection
