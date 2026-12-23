@extends('guias._guia')

@section('guia-titulo', 'Com reportar hores d\'especialitat')
@section('guia-subtitulo', 'Torns i hores especials: VioGén, dron, tutor…')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Reportar les hores que heu fet d'una <strong>especialitat</strong> (per exemple, VioGén).</li>
        <li>Saber fins quan ho podeu fer i qui ho aprova.</li>
    </ul>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Només si teniu una especialitat assignada</p>
    <p class="mb-0">Les especialitats les assigna l'administrador. Si no en teniu cap, l'app us diu <strong>«No tienes ninguna especialidad asignada. Pide al administrador que te la asigne.»</strong></p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Hi ha un termini</p>
    <p class="mb-0">Les hores es reporten <strong>quan ja s'han fet</strong>, dins les hores següents al final del vostre darrer torn d'aquell dia (per defecte, 6 hores). La pantalla us diu fins quan sou a temps.</p>
</div>

<h2 class="guia-part">Reportar les hores</h2>

<x-guia-paso numero="1" titulo="Toqueu «Turnos/horas especiales»" img="x01-inicio.png" alt="Inici amb el botó Turnos/horas especiales">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Refuerzos y horas</strong>, toqueu <strong>Turnos/horas especiales</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Reportar horas»" img="x02-lista.png" movil alt="Pantalla Turnos extra específicos amb el botó Reportar horas">
    <p>Veureu les hores que ja heu reportat. Toqueu <strong>Reportar horas</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Omplir-ho i toqueu «Guardar»" img="x03-formulario.png" movil alt="Formulari Reportar horas de especialidad">
    <p>El requadre blau us diu <strong>de quins dies</strong> encara podeu reportar hores.</p>
    <p>Triau l'<strong>Especialidad</strong> i la <strong>Fecha</strong>, i posau les <strong>Horas</strong> i els <strong>Minutos</strong>.</p>
    <p>El <strong>Detalle</strong> és opcional (per exemple, «Seguiment de dos casos»). Toqueu <strong>Guardar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="x04-pendiente.png" movil alt="Hores d'especialitat pendents d'aprovació">
    <p>L'administrador i els responsables del quadrant reben un avís i un d'ells les aprova o les rebutja. Mentre estan pendents, les podeu corregir amb <strong>Editar</strong> o retirar amb <strong>Retirar solicitud</strong> (sense motiu).</p>
    <p>Les hores aprovades compten a la <strong>Prioridad horas extra</strong> (si qui les aprova no indica el contrari) i surten als <strong>Reportes</strong>.</p>
</x-guia-paso>

<h2 class="guia-part">Els estats</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>Falta que les aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobada</td><td>Ja compten a les vostres hores.</td></tr>
    <tr><td>Rechazada</td><td>No s'han aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'han retirat.</td></tr>
</table>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>A <strong>Turnos/horas especiales</strong> teniu el botó <strong>Asignar</strong>: triau l'<strong>Agente</strong> (qualsevol amb especialitat) i registrau les hores en nom seu. Queden aprovades en guardar-les i li arriba un avís.</li>
        <li>Les vostres pròpies hores queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong>.</li>
    </ul>
</div>
@endsection
