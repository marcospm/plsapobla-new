@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir un AP')
@section('guia-subtitulo', 'Pedir un día de asuntos propios y seguir su aprobación')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Pedir un <strong>AP</strong> (asuntos propios) para uno de tus turnos.</li>
        <li>Saber quién lo aprueba y en qué estado está.</li>
        <li>Retirarlo si te arrepientes.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Un AP <strong>no lo tiene que aceptar ningún compañero</strong>: solo lo tiene que aprobar el administrador o un responsable del cuadrante.</li>
        <li>Si ese día tienes asignado un <strong>turno extra</strong>, no puedes pedir un AP: pide antes al administrador o a un responsable del cuadrante que te lo quite.</li>
        <li>Se pide con <strong>antelación</strong>: la pantalla te dice entre qué fechas lo puedes pedir (ahora mismo, entre 24 horas y 30 días antes del turno). Si es <strong>urgente</strong> y no llegas a la antelación mínima, ponte en contacto con el administrador o un responsable del cuadrante: ellos lo pueden registrar sin antelación mínima.</li>
        <li>En la pantalla de AP verás <strong>cuántos días te quedan</strong>. Con el botón <strong>Días por año</strong> verás los gastados y los que te quedan de cada año, para saber si todavía tienes del año pasado.</li>
    </ul>
</div>

<h2 class="guia-part">Pedir el AP</h2>

<x-guia-paso numero="1" titulo="Toca «AP»" img="a01-inicio.png" alt="Inicio con el botón AP">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Permisos y cambios</strong>, toca <strong>AP</strong>.</p>
    <p>También puedes ir a <strong>Mi cuadrante</strong>, tocar el día y luego <strong>Pedir AP</strong>: se abre el formulario del paso 3 con la fecha ya puesta.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Pedir AP»" img="a02-lista.png" alt="Botón Pedir AP">
    <p>Verás tus AP (si tienes), con el año de los días que gastan (<strong>Año de los AP</strong>), y los días que todavía puedes pedir.</p>
    <p>Toca el botón azul <strong>Pedir AP</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el día y el turno" img="a03-formulario.png" alt="Formulario de nuevo AP">
    <p>Arriba, el recuadro azul te dice <strong>entre qué fechas</strong> lo puedes pedir hoy.</p>
    <p>En <strong>Tus próximos días con turno</strong>, toca el día que quieres (o escribe la fecha). Solo salen los días que puedes pedir. En los días de <strong>Sant Antoni</strong> no se puede.</p>
    <p>Comprueba el <strong>Turno</strong> (se rellena solo). El <strong>Motivo</strong> es opcional: lo puedes dejar vacío.</p>
    <p>En <strong>Año de los AP</strong> ves de qué año es el día de AP que gastas. No lo eliges tú: la app gasta primero los que te quedan del año anterior y, cuando se acaban, los del año del día elegido.</p>
    <p>En el cuadro <strong>Días de AP por año</strong> ves cuántos te quedan de cada año. Es solo para que lo sepas: al elegir el día, la app marca de qué año se gasta.</p>
    <p>Toca <strong>Enviar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="a04-pendiente.png" alt="AP pendiente de aprobación">
    <p>Saldrá el mensaje <strong>«Solicitud de AP enviada. Queda pendiente de aprobación»</strong>.</p>
    <p>El administrador y los responsables del cuadrante reciben un aviso para aprobarlo.</p>
    <p>Mientras está pendiente lo puedes cambiar con <strong>Editar</strong> (se vuelven a comprobar las mismas reglas) o, si te arrepientes, retirarlo con <strong>Retirar solicitud</strong>, sin poner ningún motivo.</p>
    <p>Si ya está aprobado y lo quieres deshacer, pídeselo al administrador o a un responsable del cuadrante.</p>
</x-guia-paso>

<h2 class="guia-part">La aprobación</h2>

<x-guia-paso numero="5" titulo="El responsable del cuadrante toca «Aprobar y aplicar»" img="a05-aprobar.png" alt="Botón Aprobar y aplicar del AP">
    <p>El administrador o un responsable del cuadrante abre la solicitud y toca <strong>Aprobar y aplicar</strong> (o <strong>Rechazar</strong>, con el motivo).</p>
    <p>Tú no puedes aprobar tu propio AP.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Hecho: «Aprobada»" img="a06-aprobada.png" alt="AP aprobado">
    <p>Recibes un aviso y el estado pasa a <strong>Aprobada</strong>.</p>
    <p>En <strong>Mi cuadrante</strong> ese día ya sale como <strong>AP</strong>.</p>
</x-guia-paso>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados de un AP</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Lo has enviado y falta que lo apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobada</td><td>Ya está en el cuadrante.</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. Puedes ver el motivo en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>En el formulario puedes elegir otro <strong>agente</strong> y pedirlo <strong>en su nombre</strong>: se comprueban las mismas reglas que si lo pidiera él, <strong>excepto la antelación mínima</strong> (para las urgencias), queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>Encima de la lista, <strong>Lo mío</strong> tiene lo tuyo y <strong>De todos</strong>, lo de la plantilla.</li>
        <li>Si pones un AP directamente en el <strong>cuadrante general</strong> (toca su día, <strong>Poner una ausencia</strong> y <strong>AP</strong>), es lo mismo que pedirlo en su nombre, con las mismas reglas (antelación, días que le quedan, mínimo de agentes…). Si falla alguna, no se pone y te dice por qué; si no, sale en esta lista <strong>aprobado</strong>, gasta un día de sus AP y le llega un aviso. Si ese día tiene más de un turno, elige cuál en <strong>Turno</strong>; en <strong>Año de los AP</strong> ves de qué año es el día que gasta (primero los que le quedan del año anterior). Si lo cancelas desde la lista, el día del cuadrante vuelve a como estaba. Si en el cuadrante pones otra cosa encima (por ejemplo, <strong>Libre</strong>), el AP queda cancelado, el turno extra que lo cubría se retira si todavía no está asignado y le llega un aviso.</li>
        <li>Si ya no le quedan AP, la app no lo pone y te avisa: primero tienes que aumentarle el cupo de AP de ese año en su ficha (<strong>Policías</strong>).</li>
        <li>Dentro de un AP, con <strong>Cambiar año</strong> puedes cambiar de qué año son los días que gasta, también si ya está aprobado (por ejemplo, un AP del año pasado que se hace ahora). Se comprueba que le queden de ese año, y no deja pasarlo al año nuevo mientras pueda gastar los del anterior. No toca el cuadrante.</li>
        <li>En <strong>Policías</strong> ves cuántos AP lleva y cuántos le quedan a cada agente de cada año. Los responsables del cuadrante lo pueden consultar; las fichas solo las cambia el administrador.</li>
        <li>Tus propias solicitudes quedan pendientes y las puedes <strong>aprobar tú mismo</strong> cuando quieras.</li>
    </ul>
</div>
@endsection
