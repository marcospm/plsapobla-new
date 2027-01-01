@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir vacaciones')
@section('guia-subtitulo', 'Pedir un día suelto o un tramo de vacaciones y seguir su aprobación')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Saber <strong>cuántos días de vacaciones te quedan</strong> este año.</li>
        <li>Pedir <strong>un día suelto, un tramo o varios tramos</strong> de una sola vez.</li>
        <li>Saber quién las aprueba, en qué estado están y cómo retirarlas.</li>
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
        <li>De la cuota anual <strong>solo se descuentan los días en que tenías servicio</strong>. Los días libres del tramo no cuentan.</li>
        <li>Si ese día tienes asignado un <strong>turno extra</strong>, no puedes pedir vacaciones: pide antes al administrador o a un responsable del cuadrante que te lo quite.</li>
        <li>Si eres <strong>policía tutor</strong>, los días de vacaciones aprobados dejan de ser de policía tutor. Si se cancelan, vuelven.</li>
        <li>No las tiene que aceptar ningún compañero: las aprueba <strong>el administrador o un responsable del cuadrante</strong>.</li>
        <li>Si varios agentes piden el mismo periodo, la pantalla te dice tu <strong>prioridad por antigüedad</strong>.</li>
        <li>La app comprueba las normas de Configuraciones (cuota anual, máximo de agentes por grupo, que el grupo no se quede sin nadie…) y te avisa si algo no cuadra.</li>
    </ul>
</div>

<h2 class="guia-part">Pedir las vacaciones</h2>

<x-guia-paso numero="1" titulo="Toca «Vacaciones»" img="v01-inicio.png" alt="Inicio con el botón Vacaciones">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Permisos y cambios</strong>, toca <strong>Vacaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mira la cuota y toca «Pedir vacaciones»" img="v02-lista.png" movil alt="Pantalla de vacaciones con la cuota y el botón Pedir vacaciones">
    <p>Arriba sale la <strong>cuota anual</strong>: cuántos días te quedan este año (y, a final de año, también el siguiente). Con el botón <strong>Días por año</strong> verás los gastados y los que te quedan de cada año.</p>
    <p>Debajo están las vacaciones que ya has pedido, con el año de los días que gastan (<strong>Año de las vacaciones</strong>) y su estado.</p>
    <p>Toca el botón azul <strong>Pedir vacaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Pon las fechas y toca «Enviar»" img="v03-formulario.png" movil alt="Formulario Solicitar vacaciones con Desde y Hasta">
    <p>En <strong>Desde</strong> pon el primer día. En <strong>Hasta</strong>, el último. Si lo dejas vacío, pides <strong>un solo día</strong>.</p>
    <p>En <strong>Año de las vacaciones</strong> ves de qué año son los días que gastas: el de la fecha. Si te quedan días del año anterior y ese año no te sale, habla con el administrador o un responsable del cuadrante: ellos los pueden registrar.</p>
    <p>En el cuadro <strong>Días de vacaciones por año</strong> ves cuántos te quedan de cada año.</p>
    <p>Si quieres más tramos durante el año, toca <strong>+ Añadir otro día o tramo</strong>: se envían todos juntos. Con la <strong>×</strong> quitas un tramo.</p>
    <p>Debajo de cada tramo, la app te dice cuántos servicios incluye y si hay algún problema (por ejemplo, si coge días de <strong>Sant Antoni</strong>, en los que no se pueden pedir). Un tramo sin ningún día de servicio no se puede enviar.</p>
    <p>Toca <strong>Enviar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="v04-pendiente.png" movil alt="Vacaciones pendientes de aprobación">
    <p>Saldrá el mensaje <strong>«Solicitud de vacaciones enviada. Queda pendiente de aprobación.»</strong> y el administrador y los responsables del cuadrante reciben un aviso.</p>
    <p>En la solicitud verás los <strong>Servicios</strong> que incluye (los días que se descuentan) y tu prioridad por antigüedad.</p>
    <p>Mientras está pendiente, las puedes cambiar con <strong>Editar</strong> o, si te arrepientes, retirarlas con <strong>Retirar solicitud</strong> (sin motivo).</p>
</x-guia-paso>

<h2 class="guia-part">La aprobación</h2>

<x-guia-paso numero="5" titulo="El responsable del cuadrante toca «Aprobar y aplicar»" img="v05-aprobar.png" movil alt="Botón Aprobar y aplicar de las vacaciones">
    <p>El administrador o un responsable del cuadrante abre la solicitud y toca <strong>Aprobar y aplicar</strong>, o <strong>Rechazar</strong> con el motivo.</p>
    <p>Tú no puedes aprobar las tuyas.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Hecho: «Aprobada»" img="v06-aprobada.png" movil alt="Vacaciones aprobadas">
    <p>Recibes un aviso y el estado pasa a <strong>Aprobada</strong>.</p>
    <p>En <strong>Mi cuadrante</strong> esos días ya salen con una <strong>V</strong>.</p>
    <p>Una vez aprobadas, solo las puede anular el administrador o un responsable del cuadrante. Si lo necesitas, habla con ellos.</p>
</x-guia-paso>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados de una solicitud</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>La has enviado y falta que la apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobada</td><td>Ya está en el cuadrante (V).</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>En el formulario puedes elegir otro <strong>agente</strong> y pedirlo <strong>en su nombre</strong>: se comprueban las mismas reglas que si lo pidiera él, queda <strong>aprobado y aplicado</strong> al guardarlo y le llega un aviso.</li>
        <li>Encima de la lista, <strong>Lo mío</strong> tiene lo tuyo y <strong>De todos</strong>, lo de la plantilla.</li>
        <li>Si pones vacaciones directamente en el <strong>cuadrante general</strong> (toca su día, <strong>Poner una ausencia</strong> y <strong>Vacaciones</strong>), es lo mismo que pedirlas en su nombre, con las mismas reglas (días que le quedan, otras ausencias…). Si falla alguna, no se ponen y te dice por qué; si no, salen en esta lista <strong>aprobadas</strong> (los días seguidos, en un solo tramo), gastan días de sus vacaciones y le llega un aviso. Si las cancelas desde la lista, los días del cuadrante vuelven a como estaban. Si en el cuadrante pones otra cosa encima (por ejemplo, <strong>Libre</strong>), ese día deja de ser de vacaciones y el turno extra que lo cubría se retira si todavía no está asignado.</li>
        <li>En <strong>Año de las vacaciones</strong> puedes elegir que gasten días del año anterior, también desde el cuadrante general; los agentes no siempre lo pueden elegir. Con <strong>Cambiar año</strong> lo puedes corregir después, también si ya están aprobadas.</li>
        <li>En <strong>Policías</strong> ves cuántos días lleva y cuántos le quedan a cada agente de cada año. Los responsables del cuadrante lo pueden consultar; las fichas solo las cambia el administrador.</li>
        <li>Si ya no le quedan días suficientes, la app no las pone y te avisa: primero tienes que aumentarle el cupo de vacaciones de ese año en su ficha (<strong>Policías</strong>).</li>
        <li>Tus propias solicitudes quedan pendientes y las puedes <strong>aprobar tú mismo</strong> cuando quieras.</li>
    </ul>
</div>
@endsection
