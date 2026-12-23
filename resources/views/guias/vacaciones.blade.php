@extends('guias._guia')

@section('guia-titulo', 'Com demanar vacances')
@section('guia-subtitulo', 'Demanar un dia solt o un tram de vacances i seguir-ne l\'aprovació')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Saber <strong>quants dies de vacances us queden</strong> aquest any.</li>
        <li>Demanar <strong>un dia solt, un tram o diversos trams</strong> d'una sola vegada.</li>
        <li>Saber qui les aprova, en quin estat estan i com retirar-les.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Els noms dels botons es mostren tal com surten a l'app (en castellà).</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Bo de saber</p>
    <ul class="mb-0">
        <li>De la quota anual <strong>només es descompten els dies que teníeu servei</strong>. Els dies lliures del tram no compten.</li>
        <li>No l'ha d'acceptar cap company: l'aprova <strong>l'administrador o un responsable del quadrant</strong>.</li>
        <li>Si diversos agents demanen el mateix període, la pantalla us diu la vostra <strong>prioritat per antiguitat</strong>.</li>
        <li>L'app comprova les normes de Configuraciones (quota anual, màxim d'agents per grup, que el grup no es quedi sense ningú…) i us avisa si alguna cosa no quadra.</li>
    </ul>
</div>

<h2 class="guia-part">Demanar les vacances</h2>

<x-guia-paso numero="1" titulo="Toqueu «Vacaciones»" img="v01-inicio.png" alt="Inici amb el botó Vacaciones">
    <p>A la pantalla d'<strong>Inicio</strong>, a <strong>Permisos y cambios</strong>, toqueu <strong>Vacaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mirau la quota i toqueu «Pedir vacaciones»" img="v02-lista.png" movil alt="Pantalla de vacances amb la quota i el botó Pedir vacaciones">
    <p>A dalt surt la <strong>quota anual</strong>: quants dies us queden aquest any (i, a final d'any, també el següent). Amb el botó <strong>Días por año</strong> veureu els gastats i els que us queden de cada any.</p>
    <p>A sota hi ha les vacances que ja heu demanat, amb l'any dels dies que gasten (<strong>Año de las vacaciones</strong>) i el seu estat.</p>
    <p>Toqueu el botó blau <strong>Pedir vacaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Posau les dates i toqueu «Enviar»" img="v03-formulario.png" movil alt="Formulari Solicitar vacaciones amb Desde i Hasta">
    <p>A <strong>Desde</strong> posau el primer dia. A <strong>Hasta</strong>, el darrer. Si el deixau buit, demanau <strong>un sol dia</strong>.</p>
    <p>A <strong>Año de las vacaciones</strong> triau de quin any són els dies que gastau: surt l'any de la data, però si us en queden de l'any anterior, triau aquell any.</p>
    <p>Si voleu més trams durant l'any, toqueu <strong>+ Añadir otro día o tramo</strong>: s'envien tots junts. Amb la <strong>×</strong> llevau un tram.</p>
    <p>Sota cada tram, l'app us diu quants serveis inclou i si hi ha algun problema. Un tram sense cap dia de servei no es pot enviar.</p>
    <p>Toqueu <strong>Enviar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Queda «Pendiente de aprobación»" img="v04-pendiente.png" movil alt="Vacances pendents d'aprovació">
    <p>Sortirà el missatge <strong>«Solicitud de vacaciones enviada. Queda pendiente de aprobación.»</strong> i l'administrador i els responsables del quadrant reben un avís.</p>
    <p>A la sol·licitud veureu els <strong>Servicios</strong> que inclou (els dies que es descompten) i la vostra prioritat per antiguitat.</p>
    <p>Mentre està pendent, les podeu canviar amb <strong>Editar</strong> o, si us penediu, retirar-les amb <strong>Retirar solicitud</strong> (sense motiu).</p>
</x-guia-paso>

<h2 class="guia-part">L'aprovació</h2>

<x-guia-paso numero="5" titulo="El responsable del quadrant toca «Aprobar y aplicar»" img="v05-aprobar.png" movil alt="Botó Aprobar y aplicar de les vacances">
    <p>L'administrador o un responsable del quadrant obre la sol·licitud i toca <strong>Aprobar y aplicar</strong>, o <strong>Rechazar</strong> amb el motiu.</p>
    <p>Vosaltres no podeu aprovar les vostres.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Fet: «Aprobada»" img="v06-aprobada.png" movil alt="Vacances aprovades">
    <p>Rebeu un avís i l'estat passa a <strong>Aprobada</strong>.</p>
    <p>A <strong>Mi cuadrante</strong> aquells dies ja surten amb una <strong>V</strong>.</p>
    <p>Un cop aprovades, només les pot anul·lar l'administrador o un responsable del quadrant. Si us cal, parlau amb ells.</p>
</x-guia-paso>

@include('guias._agents-a-carrec')

<h2 class="guia-part">Els estats d'una sol·licitud</h2>
<table class="guia-estados">
    <tr><td>Pendiente de aprobación</td><td>L'heu enviada i falta que l'aprovi l'administrador o un responsable del quadrant.</td></tr>
    <tr><td>Aprobada</td><td>Ja està al quadrant (V).</td></tr>
    <tr><td>Rechazada</td><td>No s'ha aprovat. El motiu surt a la sol·licitud.</td></tr>
    <tr><td>Cancelada</td><td>S'ha retirat.</td></tr>
</table>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Al formulari podeu triar un altre <strong>agent</strong> i demanar-ho <strong>en nom seu</strong>: es comproven les mateixes regles que si ho demanàs ell, queda <strong>aprovat i aplicat</strong> en guardar-ho i li arriba un avís.</li>
        <li>Si posau vacances directament al <strong>quadrant general</strong> (canviant els dies a mà), és el mateix que demanar-les en nom seu, amb les mateixes regles (dies que li queden, altres absències…). Si en falla alguna, no es posen i us diu per què; si no, surten en aquesta llista <strong>aprovades</strong> (els dies seguits, en un sol tram), gasten dies de les seves vacances i li arriba un avís. Si les cancel·lau des de la llista, els dies del quadrant tornen a com estaven. Si al quadrant hi posau una altra cosa damunt (per exemple, <strong>Libre</strong>), aquell dia deixa de ser de vacances i el torn extra que el cobria es retira si encara no està assignat.</li>
        <li>A <strong>Año de las vacaciones</strong> podeu triar que gastin dies de l'any anterior, també des del quadrant general. Amb <strong>Cambiar año</strong> ho podeu corregir després, també si ja estan aprovades.</li>
        <li>A <strong>Policías</strong> veis quants dies duu i quants n'hi queden a cada agent de cada any. Els responsables del quadrant ho poden consultar; les fitxes només les canvia l'administrador.</li>
        <li>Si ja no li queden prou dies, l'app no les posa i us avisa: primer li heu d'augmentar el cupo de vacances d'aquell any a la seva fitxa (<strong>Policías</strong>).</li>
        <li>Les vostres pròpies sol·licituds queden pendents i les podeu <strong>aprovar vosaltres mateixos</strong> quan vulgueu.</li>
    </ul>
</div>
@endsection
