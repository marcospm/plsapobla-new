@extends('guias._guia')

@section('guia-titulo', 'Cómo usar el buzón de sugerencias')
@section('guia-subtitulo', 'Enviar una sugerencia de servicio, con tu nombre o anónima, y seguirla')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Enviar una <strong>sugerencia de servicio</strong> (una idea, una mejora, un problema que has visto…).</li>
        <li>Elegir si sale <strong>con tu nombre</strong> o como <strong>anónima</strong>.</li>
        <li>Saber si ya la han leído, y corregirla o retirarla.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">El buzón es para el servicio</p>
    <p class="mb-0">No es un chat ni sirve para mensajes personales. Para cosas urgentes del turno, habla con tu responsable.</p>
</div>

<h2 class="guia-part">Primera parte: enviar una sugerencia</h2>

<x-guia-paso numero="1" titulo="Toca «Buzón de sugerencias»" img="s01-inicio.png" alt="Botón Buzón de sugerencias en Inicio">
    <p>En la pantalla de <strong>Inicio</strong>, en el apartado <strong>Material y buzón</strong>, toca <strong>Buzón de sugerencias</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Nueva sugerencia»" img="s02-nueva.png" alt="Botón Nueva sugerencia">
    <p>Arriba hay tres botones: <strong>Enviadas</strong> (las que ya has enviado), <strong>Nueva sugerencia</strong> y, si recibes el buzón, <strong>Recibidas</strong>.</p>
    <p>Toca <strong>Nueva sugerencia</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige quién sale como autor" img="s03-formulario.png" movil alt="Formulario con las opciones Anónimo y Con mi nombre">
    <p>Arriba en el formulario sale <strong>quién la recibirá</strong> (lo decide el administrador).</p>
    <ul>
        <li><strong>Anónimo</strong> (sale marcado): quien la lee ve «Anónimo». En la app no salen ni tu nombre ni tu número.</li>
        <li><strong>Con mi nombre</strong>: salen tu número y tu nombre.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Escribe el mensaje y toca «Enviar»">
    <p>Explica la sugerencia con claridad: qué pasa, dónde y, si la tienes, qué solución propones.</p>
    <p>Tiene que tener entre <strong>10 y 2.000 caracteres</strong>.</p>
    <p>Toca <strong>Enviar</strong>. Saldrá el mensaje <strong>«Sugerencia enviada. Gracias.»</strong>.</p>
    <p>Quien recibe el buzón tiene un aviso en la campana de la app (y, si lo tiene configurado, por Telegram y por correo).</p>
</x-guia-paso>

<h2 class="guia-part">Segunda parte: seguirla</h2>

<x-guia-paso numero="5" titulo="Mira si la han leído, en «Enviadas»" img="s05-enviadas.png" movil alt="Lista Mis sugerencias con el recuento de lecturas">
    <p>En <strong>Enviadas</strong> tienes todas tus sugerencias.</p>
    <p>En <strong>Estado</strong> (en el ordenador, la columna <strong>Lecturas</strong>) verás cuántas personas la han leído, por ejemplo <strong>1/2 leída(s)</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Corregirla o retirarla" img="s06-ver.png" movil alt="Sugerencia abierta con los botones Editar y Eliminar">
    <p>Toca <strong>Ver</strong> para abrirla. Encontrarás dos botones:</p>
    <ul>
        <li><strong>Editar</strong>: cambia el texto y toca <strong>Guardar</strong>. Quienes la reciben tienen un aviso y <strong>la vuelven a ver como no leída</strong>.</li>
        <li><strong>Eliminar</strong>: la retiras del buzón. La app te pide que lo confirmes.</li>
    </ul>
    <p>Una sugerencia anónima sigue siendo anónima aunque la edites.</p>
</x-guia-paso>

<h2 class="guia-part">Si recibes el buzón</h2>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Para quienes reciben las sugerencias</p>
    <ul class="mb-0">
        <li>Las encontrarás en <strong>Recibidas</strong>. El número entre paréntesis es cuántas tienes <strong>sin leer</strong>.</li>
        <li>Toca <strong>Leer</strong> para abrir una. Al abrirla, queda marcada como leída y el autor lo ve en su recuento.</li>
        <li>Las anónimas salen como <strong>«Anónimo»</strong>: la app no te dice quién las ha escrito.</li>
        <li>Quién recibe el buzón se elige en <strong>Configuraciones → Responsables</strong>. Si no hay nadie, las reciben los administradores.</li>
    </ul>
</div>

<h2 class="guia-part">Resumen rápido</h2>
<table class="guia-estados">
    <tr><td>Nueva sugerencia</td><td>Escribir y enviar una sugerencia.</td></tr>
    <tr><td>Anónimo</td><td>Nadie ve tu nombre en la app.</td></tr>
    <tr><td>Con mi nombre</td><td>Salen tu número y tu nombre.</td></tr>
    <tr><td>Enviadas</td><td>Tus sugerencias y cuántas personas las han leído.</td></tr>
    <tr><td>Editar / Eliminar</td><td>Corregirla (vuelve a salir como no leída) o retirarla.</td></tr>
    <tr><td>Recibidas</td><td>Solo para quienes reciben el buzón.</td></tr>
</table>
@endsection
