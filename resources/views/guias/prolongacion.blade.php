@extends('guias._guia')

@section('guia-titulo', 'Cómo comunicar una prolongación')
@section('guia-subtitulo', 'Cuando has tenido que quedarte más tiempo al acabar el turno')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Comunicar el tiempo que te has quedado <strong>después de acabar el turno</strong>.</li>
        <li>Saber hasta cuándo lo puedes hacer y quién lo aprueba.</li>
        <li>Qué hacer con la <strong>hoja de horas extra</strong> cuando te la aprueben.</li>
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
    <p class="guia-caja-titulo">Hay un plazo</p>
    <p class="mb-0">La prolongación se comunica <strong>cuando el turno ya se ha hecho</strong> y <strong>en las horas siguientes a su final</strong> (por defecto, 6 horas; la cifra exacta sale en la pantalla). Pasado el plazo, la app no la deja enviar y la tiene que poner el administrador o un responsable del cuadrante.</p>
</div>

<h2 class="guia-part">Comunicarla</h2>

<x-guia-paso numero="1" titulo="Toca «Prolongación»" img="p01-inicio.png" alt="Inicio con el botón Prolongación">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Refuerzos y horas</strong>, toca <strong>Prolongación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Comunicar prolongación»" img="p02-lista.png" movil alt="Pantalla Prolongación de jornada con el botón Comunicar prolongación">
    <p>Verás tus prolongaciones y su estado. Toca <strong>Comunicar prolongación</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Rellénala y toca «Guardar»" img="p03-formulario.png" movil alt="Formulario Comunicar prolongación">
    <p>El recuadro azul te dice <strong>para qué turnos todavía estás a tiempo</strong> y hasta qué hora.</p>
    <p>Pon la <strong>Fecha del turno prolongado</strong> y el <strong>Turno</strong>.</p>
    <p>La <strong>Hora de inicio</strong> sale puesta: es la hora a la que acaba el turno. En <strong>Hora de fin</strong>, pon a qué hora has terminado de verdad. La app calcula cuánto tiempo es.</p>
    <p>Escribe el <strong>Motivo</strong> (por ejemplo, «Detenido al final del turno»).</p>
    <p>Toca <strong>Guardar</strong>.</p>
    <p>El turno más la prolongación no pueden pasar de la jornada máxima seguida (16 horas, o la de la excepción que haya esos días).</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="p04-pendiente.png" movil alt="Prolongación pendiente de aprobación">
    <p>El administrador y los responsables del cuadrante reciben un aviso y uno de ellos la aprueba o la rechaza. Tú no puedes aprobar la tuya (el administrador y los responsables del cuadrante sí pueden aprobar la suya).</p>
    <p>Normalmente <strong>no cuenta</strong> para las horas extra, porque suele ser por fuerza mayor. Si tiene que contar, quien la aprueba marca la casilla <strong>Cuenta para horas extra</strong>. En la prolongación aprobada sale si cuenta o no.</p>
    <p>Mientras está pendiente, la puedes corregir con <strong>Editar</strong> o retirar con <strong>Retirar solicitud</strong> (sin motivo).</p>
</x-guia-paso>

<h2 class="guia-part">Cuando te la aprueben: la hoja de horas extra</h2>

@if (\App\Services\HojaHorasExtraService::activa())
<x-guia-paso numero="5" titulo="Toca «Rellenar hoja de horas extra»" img="p05-hoja.png" movil alt="Prolongación aprobada con el botón Rellenar hoja de horas extra">
    <p>La prolongación lleva la <strong>misma hoja</strong> que los turnos extra, cuente o no para las horas extra. La puedes rellenar <strong>en cuanto te la aprueban</strong>: recibes un aviso, y arriba en <strong>Inicio</strong> y en <strong>Prolongación</strong> te sale un recuadro con el botón <strong>Rellenar hoja</strong>.</p>
    <p>También la puedes abrir desde la prolongación aprobada, con <strong>Rellenar hoja de horas extra</strong>, o en <strong>Mis hojas de horas extra</strong>.</p>
    <p>La fecha, las horas, el motivo y el tipo (prolongación de jornada) ya salen puestos. Revísalos, completa lo que falte y toca <strong>Enviar</strong>. Mientras no esté <strong>procesada</strong>, la puedes corregir o tocar <strong>Cancelar envío</strong>.</p>
</x-guia-paso>
@else
@include('guias._hoja-en-papel', ['numero' => 5, 'cuando' => 'Cuando te aprueban la prolongación'])
@endif

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Para qué sirve</p>
    <ul class="mb-0">
        <li>Las prolongaciones aprobadas <strong>solo</strong> cuentan como <strong>horas de cobertura</strong> en el <strong>Cómputo actual horas extra</strong> si quien la aprueba ha marcado <strong>Cuenta para horas extra</strong>.</li>
        <li>En <strong>Reportes</strong> → <strong>Horas extra</strong> salen <strong>solo</strong> las que cuentan para las horas extra. Las demás están en <strong>Reportes</strong> → <strong>Permisos, ausencias y cambios</strong> (lo ven el administrador y los responsables del cuadrante).</li>
        <li>El administrador o un responsable del cuadrante también puede ponerte una prolongación directamente. En ese caso recibes un aviso.</li>
        <li>En la lista, cada agente ve <strong>solo las suyas</strong>. El administrador y los responsables del cuadrante ven las de todos: encima de la lista, <strong>Lo mío</strong> tiene las suyas y <strong>De todos</strong>, las de la plantilla. Ahí, en <strong>Agente</strong>, se elige a uno.</li>
        <li>Si eres administrador o responsable del cuadrante, en <strong>Prolongación</strong> tienes el botón <strong>Asignar</strong>: elige el <strong>Agente</strong> y regístrala en su nombre (de cualquier agente). Queda aprobada al guardarla y le llega un aviso.</li>
    </ul>
</div>

@include('guias._agentes-a-cargo')

<h2 class="guia-part">Los estados</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que la apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobada</td><td>Ya está registrada. Te falta rellenar {{ \App\Services\HojaHorasExtraService::activa() ? 'y enviar la hoja de horas extra' : 'la hoja de horas extra, en papel' }}.</td></tr>
    <tr><td>Rechazada</td><td>No se ha aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se ha retirado.</td></tr>
</table>
@endsection
