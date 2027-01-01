@extends('guias._guia')

@section('guia-titulo', 'Cómo rellenar la hoja de servicio')
@section('guia-subtitulo', 'La hoja de cada día y turno: agentes, órdenes, actuaciones y firma')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Crear o abrir la <strong>hoja de servicio</strong> de tu turno.</li>
        <li>Anotar las órdenes de servicio y las actuaciones.</li>
        <li><strong>Firmarla</strong> e imprimirla en PDF.</li>
    </ul>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Hay <strong>una sola hoja por día y turno</strong> (anverso y reverso, 14 actuaciones). Si ya existe, se abre la misma.</li>
        <li><strong>Cualquier agente</strong> la puede continuar rellenando: no hace falta que la acabe quien la ha creado.</li>
        <li>Los agentes del turno se rellenan solos a partir del cuadrante.</li>
        <li>Algunos rótulos de la hoja salen en catalán, como en la de papel.</li>
    </ul>
</div>

<h2 class="guia-part">Abrir la hoja</h2>

<x-guia-paso numero="1" titulo="Toca «Hojas de servicio»" img="h01-inicio.png" alt="Inicio con el botón Hojas de servicio">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Documentación e informes</strong>, toca <strong>Hojas de servicio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Elige día y turno y toca «Crear / abrir hoja»" img="h02-nueva.png" movil alt="Cuadro Nueva hoja con la fecha y el turno">
    <p>En el cuadro <strong>Nueva hoja</strong>, la <strong>Fecha</strong> es hoy. Elige el <strong>Turno</strong> (Día o Tarde).</p>
    <p>Toca <strong>Crear / abrir hoja</strong>. Más abajo está la lista de las hojas del mes.</p>
</x-guia-paso>

<h2 class="guia-part">Rellenarla</h2>

<x-guia-paso numero="3" titulo="Agentes, órdenes y actuaciones" img="h03-editar.png" movil alt="Hoja de servicio en modo edición">
    <p>En <strong>Personal de servei</strong> salen los agentes del turno según el cuadrante. Si falta alguno, elígelo en <strong>Añadir agente</strong> y toca <strong>Añadir</strong>. Añadir un agente guarda al momento: guarda antes lo que hayas escrito. Para quitar a alguien, pídeselo a un responsable del cuadrante.</p>
    <p>En <strong>Ordres de servei</strong>, elige la orden del catálogo (o escribe una referencia libre) con la hora de inicio, la de final y el lugar.</p>
    <p>En cada actuación (1 a 14) pon la <strong>Hora</strong>, el lugar en <strong>Lloc</strong> y lo que se ha hecho en <strong>Actuació</strong>. Debajo están las <strong>Observacions</strong>.</p>
    <p>Toca <strong>Guardar</strong> a menudo. Si intentas salir sin guardar, la app te avisa.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Firma tu casilla">
    <p>En la lista de agentes, marca la casilla <strong>Signar</strong> de tu número y toca <strong>Guardar</strong>. Pasará a <strong>Signat</strong>.</p>
    <p>Solo puedes firmar tu casilla, y solo si ese día estás de turno según el cuadrante.</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Consultar e imprimir">
    <p><strong>Consultar</strong> muestra la hoja sin poder modificarla. <strong>Editar</strong> vuelve al modo de edición.</p>
    <p><strong>Imprimir / PDF</strong> la saca en papel o en PDF, en 2 páginas, con el formato de la hoja de siempre. Guarda antes: solo sale lo guardado.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Instrucciones previstas</p>
    <p class="mb-0">Si los responsables han previsto órdenes o instrucciones para tu turno, ya salen en la hoja, y unos minutos antes de empezar te llega un aviso con ellas. Antes de acabar el turno te llega otro para que te acuerdes de rellenar el parte.</p>
</div>
@endsection
