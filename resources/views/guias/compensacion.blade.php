@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir un día de compensación')
@section('guia-subtitulo', 'Gastar un día del saldo de compensación en uno de tus turnos')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Saber <strong>cuántos días de compensación te quedan</strong>.</li>
        <li>Pedir uno para uno de tus turnos.</li>
        <li>Seguir su aprobación.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
    </ol>
</div>

<h2 class="guia-part">Pedir el día</h2>

<x-guia-paso numero="1" titulo="Toca «Días de compensación»" img="d01-inicio.png" alt="Inicio con el botón Días de compensación">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Permisos y cambios</strong>, toca <strong>Días de compensación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mira el saldo y toca «Pedir compensación»" img="d02-lista.png" movil alt="Pantalla Días de compensación con el saldo">
    <p>Arriba sale el <strong>saldo</strong>: cuántos días te quedan. <strong>No caducan</strong>: los que no gastes este año los tienes el siguiente.</p>
    <p>También puedes tener <strong>horas sueltas</strong> (por ejemplo, «1 día y 3 h»). Se van guardando y, cuando juntas las de un día, se convierten solas en un <strong>día libre</strong>. En <strong>Ver de qué son mis días</strong> pone cuántas horas hacen falta. Solo se piden días enteros.</p>
    <p>En <strong>Ver de qué son mis días</strong> ves cuánto llevas por cada concepto (<strong>Acumulado por concepto</strong>), cada día que te han dado (formación, horas extra…) y los que ya has pedido. Cuando te añaden días, te llega un aviso.</p>
    <p>Toca <strong>Pedir compensación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el día y toca «Enviar»" img="d03-formulario.png" movil alt="Formulario Nuevo día de compensación con los días con turno">
    <p>En <strong>Tus próximos días con turno</strong>, toca el día que quieres (o escribe la fecha en <strong>Fecha</strong>). Solo salen los días que puedes pedir.</p>
    <p>Comprueba el <strong>Turno</strong>: se rellena solo. Si ese día tienes dos, elige cuál quieres compensar.</p>
    <p>La <strong>tarde</strong> (18:00–06:00) no se puede compensar en viernes, sábado, festivo ni en un evento de alta asistencia. En un evento normal, sí. El turno de día se puede compensar siempre que queden suficientes agentes.</p>
    <p>El <strong>Motivo</strong> es opcional. Toca <strong>Enviar</strong>.</p>
    <p>Si ya no te quedan días, la app te dice <strong>«No te quedan días de compensación»</strong>. Tampoco lo puedes pedir para un día en que tienes asignado un <strong>turno extra</strong>: antes te lo tienen que quitar. En los días de <strong>Sant Antoni</strong> tampoco se puede.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="d04-pendiente.png" movil alt="Compensación pendiente de aprobación">
    <p>El administrador y los responsables del cuadrante reciben un aviso. Mientras está pendiente, la puedes cambiar con <strong>Editar</strong> o retirar con <strong>Retirar solicitud</strong> (sin motivo).</p>
    <p>Cuando la aprueban, recibes un aviso y en <strong>Mi cuadrante</strong> ese día sale con <strong>DC</strong>.</p>
</x-guia-paso>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que la apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobada</td><td>Ya está en el cuadrante (DC) y se ha descontado del saldo.</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>Si ese día tiene asignado un <strong>turno extra</strong>, no se le puede poner compensación hasta que se lo quites.</li>
        <li>En el formulario puedes elegir otro <strong>agente</strong> y pedirlo <strong>en su nombre</strong>: se comprueban las mismas reglas que si lo pidiera él, queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>Encima de la lista, <strong>Lo mío</strong> tiene lo tuyo y <strong>De todos</strong>, lo de la plantilla.</li>
        <li>Si pones una compensación directamente en el <strong>cuadrante general</strong> (toca su día y <strong>Poner una ausencia</strong>), es lo mismo que pedirla en su nombre, con las mismas reglas (días que le quedan, mínimo de agentes, Sant Antoni, otras ausencias…). Al elegir <strong>Compensación</strong> ves cuántos días y horas le quedan; si no le llega para un día, toca <strong>añádele días u horas</strong> y, al guardar, vuelves a ese día del cuadrante. Si falla alguna regla, no se pone y te dice por qué; si no, sale en esta lista <strong>aprobada</strong>, gasta un día de compensación y le llega un aviso. Si ese día tiene más de un turno, elige cuál en <strong>Turno</strong>. Si la cancelas desde la lista, el día del cuadrante vuelve a como estaba. Si en el cuadrante pones otra cosa encima (por ejemplo, <strong>Libre</strong>), la compensación queda cancelada, el turno extra que la cubría se retira si todavía no está asignado y le llega un aviso.</li>
        <li>Si ya no le quedan días, la app no la pone y te avisa: primero añádele días en <strong>Gestionar días</strong>.</li>
        <li>En <strong>Compensación de cada agente</strong>, eliges un agente y tocas <strong>Ver el desglose de su compensación</strong> para ver todo lo que lleva acumulado y por qué concepto. Solo te sale a ti.</li>
        <li>En <strong>Gestionar días</strong> llevas la cuenta de todos. En <strong>Añadir o quitar días u horas</strong> pones los de una formación u otro motivo (las horas, de media en media); en <strong>Días de cada agente</strong> ves lo que le queda a cada uno y, en <strong>Ver su compensación</strong>, cuánto lleva por cada concepto (<strong>Acumulado por concepto</strong>) y de qué es cada día. Si te equivocas, toca <strong>Anular</strong>.</li>
        <li>En <strong>Por</strong> eliges de qué es la compensación. La lista se cambia en <strong>Tipos de compensación</strong> (el administrador lo tiene también en Inicio): ahí puedes añadir tipos (<strong>Añadir tipo</strong>), cambiarles el nombre (<strong>Guardar nombre</strong>) y eliminar los que no se hayan usado. <strong>Horas extra</strong> es fijo: no se puede cambiar ni eliminar.</li>
        <li>En <strong>Reportes</strong> → <strong>Compensación por tipo</strong> ves cuánto se le ha dado a cada agente por cada tipo, con filtros por tipo, agente y fechas. Se puede imprimir o descargar.</li>
        <li>Arriba de esa pantalla pone cuántas horas son <strong>un día libre</strong>. Se cambia en <strong>Configuraciones</strong> → <strong>Permisos y ausencias</strong> → <strong>Días de compensación</strong> → <strong>Horas que son un día libre</strong>. Los días que ya tiene cada agente no varían.</li>
        @if (\App\Services\HojaHorasExtraService::activa())
        <li>En <strong>Pendientes de horas extra</strong> salen las hojas ya procesadas en las que el agente no ha pedido solo cobrar. Mira la hoja y <strong>pon tú</strong> lo que le corresponde, en días, en horas o las dos cosas: la app no propone nada. Si las horas o el tipo de día no cuadran con la opción marcada, te avisa para que lo revises. En <strong>Total que se le ha dado por horas extra</strong> ves lo que suma solo por horas extra, aunque ya haya gastado parte (la formación y los otros motivos no cuentan ahí), y, al escribir, cuánto será. Para ver toda su cuenta, toca <strong>Ver el desglose de toda su compensación</strong>. Con <strong>Guardar días</strong> se suman a su cuenta y le llega un aviso. Pon <strong>0</strong> si no le corresponde ninguno.</li>
        @else
        <li>Las hojas de horas extra se hacen <strong>en papel</strong>. Si a un agente le corresponden días u horas libres, añádeselos en <strong>Añadir o quitar días u horas</strong> y elige <strong>Horas extra</strong> en <strong>Por</strong>.</li>
        @endif
        <li>Tus propias solicitudes quedan pendientes y las puedes <strong>aprobar tú mismo</strong> cuando quieras.</li>
    </ul>
</div>
@endsection
