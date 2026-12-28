@extends('guias._guia')

@section('guia-titulo', 'Cómo comunicar horas de servicios especiales')
@section('guia-subtitulo', 'VioGén, ORA, vados, dron…')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Comunicar las horas que haces de una <strong>especialidad</strong> (por ejemplo, VioGén).</li>
        <li>Saber de qué días las puedes comunicar y quién las aprueba.</li>
        <li>Qué hacer con la <strong>hoja de horas extra</strong> cuando te las aprueben.</li>
    </ul>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Solo si tienes una especialidad asignada</p>
    <p class="mb-0">Las especialidades las asigna el administrador. Si no tienes ninguna, la app te dice <strong>«No tienes ninguna especialidad asignada. Pide al administrador que te la asigne.»</strong></p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cualquier día y cuando quieras</p>
    <p class="mb-0">Sirven para un día que trabajas, <strong>antes o después de tu turno</strong>, o para un <strong>día libre</strong>. No hay plazo: las puedes comunicar antes de hacerlas o después.</p>
</div>

<h2 class="guia-part">Comunicar las horas</h2>

<x-guia-paso numero="1" titulo="Toca «Horas de servicios especiales»" img="x01-inicio.png" alt="Inicio con el botón Horas de servicios especiales">
    <p>En la pantalla de <strong>Inicio</strong>, en <strong>Refuerzos y horas</strong>, toca <strong>Horas de servicios especiales</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toca «Comunicar horas»" img="x02-lista.png" movil alt="Pantalla Horas de servicios especiales con el botón Comunicar horas">
    <p>Verás las horas que ya has comunicado. Toca <strong>Comunicar horas</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Rellénalo y toca «Guardar»" img="x03-formulario.png" movil alt="Formulario Comunicar horas de servicios especiales">
    <p>Elige la <strong>Especialidad</strong> y la <strong>Fecha</strong>, y pon la <strong>Hora de inicio</strong> y la <strong>Hora de fin</strong>. La app calcula cuánto tiempo es.</p>
    <p>Esas horas no se pueden pisar con tu turno ni con otro servicio que ya tengas (un turno extra, las horas de policía tutor…). Siguen las mismas reglas que el cuadrante: entre todo no se puede pasar de la <strong>jornada máxima</strong> ni quedarte sin el <strong>descanso</strong>. Tampoco valen para un día que estés de baja, de vacaciones o con otra ausencia.</p>
    <p>El <strong>Detalle</strong> es opcional (por ejemplo, «Seguimiento de dos casos»). Toca <strong>Guardar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="x04-pendiente.png" movil alt="Horas de especialidad pendientes de aprobación">
    <p>El administrador y los responsables del cuadrante reciben un aviso y uno de ellos las aprueba o las rechaza. Mientras están pendientes, las puedes corregir con <strong>Editar</strong> o retirar con <strong>Retirar solicitud</strong> (sin motivo).</p>
    <p>Las horas aprobadas cuentan en el <strong>Cómputo actual horas extra</strong> (si quien las aprueba no indica lo contrario) y salen en <strong>Reportes</strong> → <strong>Horas extra</strong>, junto a los turnos extra y las prolongaciones. Con <strong>Qué incluir</strong> eliges qué quieres ver.</p>
</x-guia-paso>

<h2 class="guia-part">Cuando te las aprueben: la hoja de horas extra</h2>

@if (\App\Services\HojaHorasExtraService::activa())
<x-guia-paso numero="5" titulo="Toca «Rellenar hoja de horas extra»" img="x05-hoja.png" movil alt="Horas de especialidad aprobadas con el botón Rellenar hoja de horas extra">
    <p>Son horas extra, así que llevan la <strong>misma hoja</strong> que los turnos extra. Cuando te las aprueban recibes un aviso, y arriba en <strong>Inicio</strong> y en <strong>Horas de servicios especiales</strong> te sale un recuadro con el botón <strong>Rellenar hoja</strong>.</p>
    <p>También la puedes abrir desde las horas aprobadas, con <strong>Rellenar hoja de horas extra</strong>, o en <strong>Mis hojas de horas extra</strong>.</p>
    <p>La puedes rellenar y enviar cuando están aprobadas, desde la hora en que empiezan; el recuadro sale cuando acaban.</p>
    <p>La fecha, las horas y el motivo ya salen puestos. Revísalos, completa lo que falte y toca <strong>Enviar</strong>. Mientras no esté <strong>procesada</strong>, la puedes corregir o tocar <strong>Cancelar envío</strong>.</p>
</x-guia-paso>
@else
@include('guias._hoja-en-papel', ['numero' => 5, 'cuando' => 'Cuando te aprueban las horas (y, si son para más adelante, también cuando acaban)'])
@endif

<h2 class="guia-part">Los estados</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que las apruebe el administrador o un responsable del cuadrante.</td></tr>
    <tr><td>Aprobada</td><td>Ya cuentan en tus horas. Te falta rellenar {{ \App\Services\HojaHorasExtraService::activa() ? 'y enviar la hoja de horas extra' : 'la hoja de horas extra, en papel' }}.</td></tr>
    <tr><td>Rechazada</td><td>No se han aprobado. El motivo sale en la solicitud.</td></tr>
    <tr><td>Cancelada</td><td>Se han retirado.</td></tr>
</table>

@include('guias._agentes-a-cargo')

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si eres administrador o responsable del cuadrante</p>
    <ul class="mb-0">
        <li>Cada agente ve <strong>solo sus horas</strong> (y su responsable, las de sus agentes); tú ves las de todos. Encima de la lista, <strong>Lo mío</strong> tiene las tuyas y <strong>De todos</strong>, las de la plantilla. Ahí, en <strong>Agente</strong>, eliges a uno.</li>
        <li>En <strong>Horas de servicios especiales</strong> tienes el botón <strong>Asignar</strong>: elige el <strong>Agente</strong> (cualquiera con especialidad) y registra las horas en su nombre. Quedan aprobadas al guardarlas y le llega un aviso{{ \App\Services\HojaHorasExtraService::activa() ? ' y le sale la hoja de horas extra por rellenar (la puede enviar desde la hora en que empiezan)' : ', que también le recuerda que rellene la hoja de horas extra' }}.</li>
        <li>La app no deja asignarlas ni comunicarlas si se pisan con otro servicio del agente, si no le dejan el descanso o si se pasa de la jornada máxima. Tampoco le dejará coger después un turno extra que no encaje con ellas.</li>
        <li>Tus propias horas quedan pendientes y las puedes <strong>aprobar tú mismo</strong>.</li>
    </ul>
</div>
@endsection
