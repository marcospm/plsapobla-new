@extends('guias._guia')

@section('guia-titulo', 'Com comunicar una baixa')
@section('guia-subtitulo', 'Registrar els dies de baixa perquè surtin al quadrant')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Comunicar una <strong>baixa</strong> d'un o més dies.</li>
        <li>Corregir les dates mentre encara no està aprovada.</li>
        <li>Saber quan ja surt al quadrant.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
    </ol>
</div>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">L'app no substitueix l'avís</p>
    <p class="mb-0">Si estau de baixa per a un torn que comença aviat, avisau també el vostre responsable per telèfon. L'app serveix perquè quedi registrada i surti al quadrant.</p>
</div>

<h2 class="guia-part">Comunicar la baixa</h2>

<x-guia-paso numero="1" titulo="Toqueu «Bajas»" img="k01-inicio.png" alt="Inici amb el botó Bajas">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>Bajas</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Nueva baja»" img="k02-lista.png" movil alt="Llista de baixes amb el botó Nueva baja">
    <p>Veureu les baixes que ja heu comunicat. Toqueu <strong>Nueva baja</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Posau les dates i el motiu" img="k03-formulario.png" movil alt="Formulari Nueva baja">
    <p>Posau la <strong>Fecha de inicio</strong> i la <strong>Fecha de fin</strong>. Si encara no sabeu quan acaba, posau la data prevista: després la podreu corregir.</p>
    <p>Pot començar en dies ja passats: si us posau malalts avui, la podeu comunicar demà. Els dies passats només es marquen com a baixa al quadrant.</p>
    <p>Escriviu el <strong>Motivo</strong> i toqueu <strong>Enviar</strong>.</p>
    <p>El període ha de tenir algun dia de servei. Si no, l'app us diu <strong>«No tienes turnos de trabajo asignados en ese periodo.»</strong></p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda pendent: la podeu corregir" img="k04-pendiente.png" movil alt="Baixa pendent amb els botons Editar i Retirar solicitud">
    <p>Sortirà el missatge <strong>«Solicitud de baja creada. Queda pendiente hasta que la apruebe el administrador o un responsable del cuadrante.»</strong></p>
    <p>Mentre està pendent podeu tocar <strong>Editar</strong> per canviar les dates o el motiu, o <strong>Retirar solicitud</strong> per retirar-la (sense motiu).</p>
</x-guia-paso>

<x-guia-paso numero="5" titulo="El responsable del quadrant l'aprova">
    <p>L'administrador o un responsable del quadrant toca <strong>Aprobar y aplicar</strong>.</p>
    <p>Rebeu un avís i, a <strong>Mi cuadrante</strong>, aquells dies surten amb una <strong>B</strong>.</p>
</x-guia-paso>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si la baixa la registra un responsable del quadrant</p>
    <p class="mb-0">Un administrador o un responsable del quadrant pot registrar la vostra baixa directament. En aquest cas queda aprovada al moment i rebeu un avís. Si cal canviar-la quan ja està aprovada, ho fan ells.</p>
</div>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats d'una baixa</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>L'heu enviada i falta que l'aprovi l'administrador o un responsable del quadrant. La podeu editar.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant (B).</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Al formulari podeu triar un altre <strong>agent</strong> i demanar-ho <strong>en nom seu</strong>: es comproven les mateixes regles que si ho demanàs ell, queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>Si posau una baixa directament al <strong>quadrant general</strong> (canviant els dies a mà), és el mateix que registrar-la en nom seu, amb les mateixes regles (motiu, torns de feina en aquells dies, altres absències…). Si en falla alguna, no es posa i us diu per què; si no, surt en aquesta llista <strong>aprovada</strong> (els dies seguits, en una sola baixa) i li arriba un avís. Si la cancel·lau des de la llista, els dies del quadrant tornen a com estaven.</li>
        <li>Les vostres pròpies sol·licituds queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong> quan vulgueu.</li>
    </ul>
</div>
@endsection
