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
    <p>Arriba sale el <strong>saldo</strong>: cuántos días te quedan este año (en diciembre, también el del año siguiente).</p>
    <p>Toca <strong>Pedir compensación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige el día y toca «Enviar»" img="d03-formulario.png" movil alt="Formulario Nuevo día de compensación con los días con turno">
    <p>En <strong>Tus próximos días con turno</strong>, toca el día que quieres (o escribe la fecha en <strong>Fecha</strong>).</p>
    <p>Comprueba el <strong>Turno</strong>: se rellena solo. Si ese día tienes dos, elige cuál quieres compensar.</p>
    <p>La <strong>tarde</strong> (18:00–06:00) no se puede compensar en viernes, sábado, festivo ni en un evento de alta asistencia. En un evento normal, sí. El turno de día se puede compensar siempre que queden suficientes agentes.</p>
    <p>El <strong>Motivo</strong> es opcional. Toca <strong>Enviar</strong>.</p>
    <p>Si ya no te quedan días, la app te dice <strong>«No te quedan días de compensación»</strong>.</p>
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
        <li>En el formulario puedes elegir otro <strong>agente</strong> y pedirlo <strong>en su nombre</strong>: se comprueban las mismas reglas que si lo pidiera él, queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>Si pones una compensación directamente en el <strong>cuadrante general</strong> (cambiando el día a mano), es lo mismo que pedirla en su nombre, con las mismas reglas (días que le quedan, mínimo de agentes, otras ausencias…). Si falla alguna, no se pone y te dice por qué; si no, sale en esta lista <strong>aprobada</strong>, gasta un día de compensación y le llega un aviso. Si ese día tiene más de un turno, elige cuál en <strong>Turno</strong>. Si la cancelas desde la lista, el día del cuadrante vuelve a como estaba. Si en el cuadrante pones otra cosa encima (por ejemplo, <strong>Libre</strong>), la compensación queda cancelada, el turno extra que la cubría se retira si todavía no está asignado y le llega un aviso.</li>
        <li>Si ya no le quedan días, la app no la pone y te avisa: primero tienes que aumentarle los <strong>Días de compensación / año</strong> en su ficha (<strong>Policías</strong>).</li>
        <li>Tus propias solicitudes quedan pendientes y las puedes <strong>aprobar tú mismo</strong> cuando quieras.</li>
    </ul>
</div>
@endsection
