@extends('guias._guia')

@section('guia-titulo', 'Cómo pedir un cambio de turno')
@section('guia-subtitulo', 'Pedírselo a un compañero, aceptarlo y aprobarlo')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Pedir a un compañero que te cambie un turno por uno de los suyos.</li>
        <li>Saber qué tiene que hacer el compañero para aceptarlo.</li>
        <li>Saber quién lo aprueba y cuándo sale en el cuadrante.</li>
        <li>Saber en qué estado está tu solicitud.</li>
        <li>Si eres administrador o responsable del cuadrante: hacer un cambio a mano entre dos agentes.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
        <li>Las fotos son de un ejemplo: el 103 pide un cambio al 104.</li>
    </ol>
</div>

<h2 class="guia-part">Cómo funciona un cambio de turno</h2>
<table class="guia-estados">
    <tr><td>1. Tú</td><td>Envías la propuesta: qué turno tuyo cedes y qué turno del compañero recibes.</td></tr>
    <tr><td>2. El compañero</td><td>La acepta (o la rechaza).</td></tr>
    <tr><td>3. El administrador o un responsable del cuadrante</td><td>Lo aprueba y el cambio <strong>se pone solo en el cuadrante</strong>.</td></tr>
</table>
<p>Hasta que no se aprueba (paso 3), <strong>el cuadrante no cambia</strong>.</p>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bueno es saberlo</p>
    <ul class="mb-0">
        <li>Se cambia <strong>turno por turno</strong>: un día libre no se intercambia.</li>
        <li>Hay que pedirlo con <strong>antelación</strong> (la pantalla te dice cuánta: ahora mismo, 72 horas).</li>
        <li>Un <strong>turno extra</strong> solo se puede cambiar por <strong>otro turno extra</strong>, y uno normal por otro normal. En la lista solo salen los que puedes elegir. Los turnos extra de <strong>otro municipio</strong> no se cambian.</li>
        <li>Si cambias un turno extra, <strong>cuentan las horas del turno que acabas haciendo</strong>: cedes uno de 12 h, haces uno de 5 h y sumas 5 h. Antes de enviarlo te lo dice la pantalla.</li>
        <li>La app comprueba sola las reglas (descanso, antelación…): si algo no cuadra, te lo dice y no deja enviarlo. Tampoco deja si uno de los dos está de vacaciones, de baja o de permiso alguno de los dos días.</li>
    </ul>
</div>

<h2 class="guia-part">Parte 1 · Pedir el cambio</h2>

<x-guia-paso numero="1" titulo="Toca «Cambios de turno»" img="c01-inicio.png" alt="Inicio con el botón Cambios de turno">
    <p>Entra en la app. En la pantalla de <strong>Inicio</strong>, toca el botón <strong>Cambios de turno</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Nuevo cambio»" img="c02-lista.png" alt="Botón Nuevo cambio">
    <p>En <strong>Mis cambios</strong> están los tuyos, con los que siguen en marcha primero y a quién se espera. Si otro agente te pide un cambio, sale aparte, debajo, en amarillo: el botón <strong>Ver pendientes de otros agentes</strong> te lleva a él. Si eres supervisor, administrador o responsable del cuadrante, encima de la lista tienes <strong>Lo mío</strong> y <strong>De todos</strong>.</p>
    <p>Toca el botón azul <strong>Nuevo cambio</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Elige tu día" img="c03-cedes.png" alt="Apartado Tu día con los próximos días con turno">
    <p>En <strong>Tu día</strong>, toca el día que quieres cambiar en <strong>Tus próximos días con turno</strong> (también puedes escribir la fecha arriba).</p>
    <p>El turno de ese día se rellena solo en <strong>Tu turno ese día</strong>, y debajo pone cuántas combinaciones hay.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Elige el cambio" img="c04-sugerencias.png" alt="Lista de combinaciones posibles">
    <p>Toca <strong>Ver combinaciones</strong>. Salen, mes a mes, los días y los compañeros que te pueden hacer el cambio cumpliendo todas las reglas.</p>
    <p>Toca el compañero del día que te vaya bien.</p>
    <p>¿Solo quieres cambiarlo con alguien en concreto? Escribe su número en <strong>Solo con el agente nº</strong>. Para varios, sepáralos con comas.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Bueno es saberlo</p>
        <p>Si ya lo has hablado con un compañero, no hace falta mirar las combinaciones: en <strong>O rellénalo a mano</strong> pon el compañero, el día y el turno.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Revisa y toca «Enviar propuesta»" img="c05-recibes.png" alt="Apartado Revisa y envía con el botón Enviar propuesta">
    <p>En <strong>Revisa y envía</strong>, comprueba qué turno <strong>dejas de hacer</strong>, cuál <strong>haces a cambio</strong> y <strong>con</strong> quién.</p>
    <p>Si quieres, escribe un <strong>motivo</strong> (es opcional).</p>
    <p>Toca <strong>Enviar propuesta</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Ya está enviada" img="c06-enviada.png" alt="Solicitud enviada, pendiente del compañero">
    <p>Saldrá el mensaje <strong>«Solicitud de cambio enviada a tu compañero»</strong> y el estado <strong>Pendiente del compañero</strong>.</p>
    <p>Abajo verás los pasos: lo que ya está hecho sale en verde y lo que falta, en gris.</p>
    <p>Al compañero le llega un aviso en la app.</p>
</x-guia-paso>

<h2 class="guia-part">Parte 2 · El compañero lo acepta</h2>

<x-guia-paso numero="7" titulo="El compañero abre el cambio" img="c07-inicio-companero.png" alt="Inicio del compañero con el cambio pendiente">
    <p>Al compañero le sale en <strong>Inicio</strong>, en <strong>Pendiente de tu respuesta</strong>, y en la campana de arriba.</p>
    <p>Toca <strong>Cambio de turno por responder</strong> (o entra en <strong>Cambios de turno</strong>).</p>
</x-guia-paso>

<x-guia-paso numero="8" titulo="Toca «Aceptar»" img="c09-confirmar.png" alt="Confirmación para aceptar el cambio" movil>
    <p>Revisa qué cede y qué recibe, y toca <strong>Aceptar</strong>. La app le pide confirmación: vuelve a tocar <strong>Aceptar</strong>.</p>
    <p>Si no le va bien, toca <strong>Rechazar</strong> y escribe el motivo.</p>
    <p>Una vez aceptado, el estado pasa a <strong>Pendiente de aprobación</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Parte 3 · El administrador o un responsable del cuadrante lo aprueba</h2>

<x-guia-paso numero="9" titulo="El responsable del cuadrante toca «Aprobar y aplicar»" img="c11-aprobar.png" alt="Botón Aprobar y aplicar">
    <p>Lo puede aprobar <strong>cualquier administrador o responsable del cuadrante</strong>. Los supervisores también reciben un aviso y lo ven igual, en <strong>Inicio</strong> y en <strong>Cambios de turno</strong>, pero no lo pueden aprobar ni rechazar. Si es de un agente a su cargo, el aviso empieza por <strong>«Un agente del que eres responsable»</strong>. Los de los demás no les llegan al móvil, salvo que los marquen en <strong>Mis notificaciones</strong>. Con <strong>Marcar como leída</strong> deja de salirles en Inicio; el cambio sigue en la lista.</p>
    <p>Antes de aprobarlo, la pantalla enseña <strong>cómo quedará</strong>: qué <strong>cede</strong> y qué <strong>recibe</strong> cada agente, su cuadrante esos días (<strong>Ahora</strong> y <strong>Quedará</strong>), cuántos policías habrá en cada turno y si se cumplen las reglas.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/c11b-resumen.png') }}" alt="Resumen de cómo queda el cambio para un agente" loading="lazy"></figure>
    <p>Toca <strong>Aprobar y aplicar</strong> y el cambio <strong>se pone solo en el cuadrante</strong> de los dos.</p>
</x-guia-paso>

<x-guia-paso numero="10" titulo="Hecho: «Aprobado y aplicado»" img="c12-aprobada.png" alt="Cambio aprobado y aplicado">
    <p>Los dos recibís un aviso. En la solicitud sale el estado <strong>Aprobado y aplicado</strong>, con los tres pasos en verde y quién lo ha aprobado.</p>
    <p>En <strong>Mi cuadrante</strong> ya verás el turno nuevo.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres responsable del cuadrante</p>
    <p>Si el cambio es tuyo (lo has pedido tú o te lo han pedido a ti), primero lo <strong>aceptas como agente</strong> y después lo puedes <strong>aprobar como mando</strong> con <strong>Aprobar y aplicar</strong>. No hace falta esperar a nadie más.</p>
</div>

<h2 class="guia-part">Parte 4 · Cambio a mano entre dos agentes (administrador y responsable del cuadrante)</h2>

<x-guia-paso numero="11" titulo="Toca «Cambio manual entre dos agentes»" img="c13-manual.png" alt="Formulario del cambio manual entre dos agentes">
    <p>El administrador y los responsables del cuadrante tienen este botón en <strong>Cambios de turno</strong>, al lado de <strong>Nuevo cambio</strong>.</p>
    <p>Elige el <strong>Primer agente</strong> y el <strong>Segundo agente</strong>, y de cada uno el día y el turno que cede. Si quieres, escribe un motivo.</p>
    <p>Toca <strong>Revisar el cambio</strong>. La app comprueba las <strong>mismas reglas</strong> que si lo pidieran ellos (antelación, descanso, jornada, mínimos de plantilla, ausencias…): si alguna no se cumple, te lo dice y no deja hacerlo.</p>
</x-guia-paso>

<x-guia-paso numero="12" titulo="Confírmalo" img="c14-confirmar-manual.png" alt="Pantalla para confirmar el cambio manual">
    <p>Sale la pantalla <strong>¿Confirmas este cambio de turno?</strong> con lo que hará cada uno. Todavía no se ha guardado nada.</p>
    <p>Toca <strong>Confirmar el cambio</strong>: queda <strong>aprobado y aplicado en el cuadrante</strong> al momento y los dos agentes reciben un aviso. Con <strong>Volver y corregir</strong> vuelves al formulario.</p>
</x-guia-paso>

<h2 class="guia-part">Los estados de un cambio</h2>
<table class="guia-estados">
    <tr><td>Pendiente del compañero</td><td>Lo has enviado y el compañero todavía no ha contestado.</td></tr>
    <tr><td>Pendiente de aprobación</td><td>El compañero lo ha aceptado; falta que lo apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobado y aplicado</td><td>Ya está en el cuadrante.</td></tr>
    <tr><td>Rechazado</td><td>El compañero no lo ha aceptado o el administrador o un responsable del cuadrante no lo ha aprobado. Puedes ver el motivo.</td></tr>
    <tr><td>Cancelado</td><td>Se ha retirado antes de aplicarse.</td></tr>
    <tr><td>Deshecho</td><td>Estaba aplicado y se ha deshecho: el cuadrante ha vuelto a como estaba.</td></tr>
</table>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">¿Y si te arrepientes?</p>
    <ul class="mb-0">
        <li>Mientras está <strong>pendiente</strong>, quien lo ha pedido lo puede retirar con <strong>Retirar solicitud</strong>. El compañero, una vez que lo ha aceptado, lo puede cancelar con <strong>Cancelar solicitud</strong>.</li>
        <li>Una vez <strong>aprobado</strong>, ya no lo puedes deshacer tú: pídeselo al administrador o a un responsable del cuadrante.</li>
    </ul>
</div>
@endsection
