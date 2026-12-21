@extends('guias._guia')

@section('guia-titulo', 'Com apuntar-se a un torn extra')
@section('guia-subtitulo', 'Apuntar-se a un torn solt i ordenar els torns d\'un mes per preferència')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Apuntar-vos a un <strong>torn extra</strong> (un torn solt, fora del vostre quadrant).</li>
        <li>Si us apuntau a diversos torns del mateix mes (per exemple, de gener), indicar <strong>quin preferiu</strong>.</li>
        <li>Saber com i quan es reparteixen.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre. No cal fer-ho tot d'una vegada.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Els noms dels botons es mostren tal com surten a l'app (en castellà).</li>
    </ol>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Com funciona, en tres idees</p>
    <ol class="mb-0">
        <li><strong>Us apuntau</strong> als torns que voleu fer, mentre el termini està obert.</li>
        <li><strong>Els ordenau</strong>: el número 1 és el que més us interessa.</li>
        <li>Quan acaba el termini, <strong>es reparteixen</strong> i rebeu un avís amb els que us han tocat.</li>
    </ol>
    <p class="mb-0"><strong>Important:</strong> apuntar-vos a un sol torn o a tots els del mes no és el mateix. Si només triau un torn i el vol algú amb més prioritat, us podeu quedar sense res. Ho explicam a <a href="#solt-o-tot-el-mes">Un torn solt o tots els del mes?</a></p>
</div>

<h2 class="guia-part">Primera part: apuntar-se</h2>

<x-guia-paso numero="1" titulo="Toqueu «Turnos extra»" img="e01-inicio.png" alt="Botó Turnos extra a l'inici">
    <p>A la pantalla d'<strong>Inicio</strong>, a l'apartat <strong>Refuerzos y horas</strong>, toqueu <strong>Turnos extra</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Toqueu «Ver los turnos»" img="e02-que-hacer.png" alt="Requadre amb els torns disponibles">
    <p>A dalt, el requadre blau us diu <strong>quants torns hi ha</strong> als quals us podeu apuntar.</p>
    <p>Toqueu <strong>Ver los turnos</strong> i la pantalla baixarà fins a la llista.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Triau el torn i toqueu «Apuntarme»" img="e03-tarjeta.png" movil alt="Targeta d'un torn extra amb el botó Apuntarme">
    <p>Els torns estan agrupats <strong>per mesos</strong>. Cada targeta mostra:</p>
    <ul>
        <li>el <strong>dia</strong>;</li>
        <li>el <strong>torn</strong> (Día o Tarde) i l'horari;</li>
        <li>el <strong>motiu</strong> del servei;</li>
        <li>les <strong>places lliures</strong> i fins quan us hi podeu apuntar.</li>
    </ul>
    <p>Si el voleu fer, toqueu <strong>Apuntarme</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Ja hi estau apuntats" img="e04-apuntado.png" movil alt="Targeta amb el missatge Estás apuntado">
    <p>La targeta es posa en verd i surt <strong>«✓ Estás apuntado»</strong>.</p>
    <p>Encara <strong>no teniu el torn assignat</strong>: només heu dit que el voleu fer. L'assignació es fa quan acaba el termini.</p>
    <p>Si us heu equivocat, toqueu <strong>Quitarme</strong>.</p>
    <p>Podeu repetir el pas 3 amb tots els torns que vulgueu.</p>
</x-guia-paso>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Per què un torn diu «No puedes»?</p>
    <p>L'app comprova el vostre quadrant. Si aquell dia ja treballau, o si fer el torn suposaria massa hores seguides, no us hi deixa apuntar i us n'explica el motiu.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e03c-no-puedes.png') }}" alt="Torn on no us podeu apuntar, amb el motiu" loading="lazy"></figure>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Apuntar-vos a tots els torns d'un mes</p>
    <p>Al costat del nom del mes hi ha el botó <strong>Apuntarme a todos</strong>, que us apunta d'un cop a tots els torns d'aquell mes que podeu fer. L'app us demanarà que ho confirmeu.</p>
    <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/e03b-todos.png') }}" alt="Botó Apuntarme a todos" loading="lazy"></figure>
</div>

<h2 class="guia-part">Segona part: ordenar els torns d'un mes</h2>

<p>Si us heu apuntat a diversos torns del mateix mes (per exemple, a tres torns de <strong>gener</strong>), heu d'indicar quin preferiu. Així, si no vos poden donar tots, us donaran primer els que més us interessen.</p>

<x-guia-paso numero="5" titulo="Baixau fins a «Tu orden de preferencia»" img="e05-orden.png" movil alt="Llista Tu orden de preferencia amb els botons Subir i Bajar">
    <p>Davall de la llista de torns hi ha el requadre <strong>2 · Tu orden de preferencia</strong>.</p>
    <p>Hi surten els torns on estau apuntats, <strong>separats per mesos</strong>. Cada mes s'ordena per separat.</p>
    <p>Els torns nous surten amb l'etiqueta <strong>Sin ordenar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Pujau el que més us interessa" img="e06-movido.png" movil alt="Llista ordenada amb números 1, 2 i 3">
    <p>Toqueu <strong>▲ Subir</strong> per pujar un torn i <strong>▼ Bajar</strong> per baixar-lo.</p>
    <p><strong>El número 1 (el de dalt) és el que més us interessa.</strong></p>
    <p>Cada vegada que toqueu un botó, l'ordre <strong>es desa tot sol</strong> i el torn que heu mogut queda ressaltat.</p>
    <p>Si l'ordre que surt ja us va bé, toqueu <strong>Sí, guardar este orden</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="7" titulo="Si ja no voleu un torn, toqueu «Quitarme»" img="e07-quitar.png" alt="Enllaç Quitarme d'un torn">
    <p>Mentre el termini estigui obert, us podeu llevar d'un torn tocant <strong>Quitarme</strong>. L'app us demanarà que ho confirmeu.</p>
</x-guia-paso>

<h2 class="guia-part">Tercera part: el repartiment</h2>

<div class="guia-caja guia-info" id="com-es-reparteixen">
    <p class="guia-caja-titulo">Com es reparteixen</p>
    <p>Quan acaba el termini, l'administrador reparteix els torns del mes <strong>per voltes</strong>, d'un en un:</p>
    <ol>
        <li>Els agents es posen en <strong>ordre de prioritat</strong>: primer qui té <strong>menys hores extra</strong> aquest any; si empaten, qui té <strong>més antiguitat</strong>.</li>
        <li><strong>Primera volta:</strong> seguint aquest ordre, cada agent rep <strong>un sol torn</strong>: el de més amunt de la seva llista que encara tengui plaça i que pugui fer (sense passar-se d'hores ni de descans).</li>
        <li><strong>Segona volta:</strong> quan tothom que podia rebre un torn ja en té un, es torna a començar i cadascú rep el seu segon torn. I així fins que no queden places.</li>
    </ol>
    <p><strong>Ningú no rep un segon torn mentre un altre que en pot fer algun encara no n'ha rebut cap.</strong></p>
    <p>Normalment rebeu el vostre preferit. Si el servei ho necessita, l'administrador us en pot assignar un altre <strong>dels que vosaltres heu triat</strong>, mai un al qual no us hàgiu apuntat.</p>
    <p class="mb-0">Els torns que deixeu <strong>sense ordenar</strong> van al final de la vostra llista, per data.</p>
</div>

<div class="guia-caja guia-nota" id="solt-o-tot-el-mes">
    <p class="guia-caja-titulo">Un torn solt o tots els del mes? Quina diferència hi ha</p>
    <table class="guia-estados">
        <tr><td>Només un torn solt</td><td>Si una altra persona amb més prioritat també el vol i no hi ha més places, <strong>us quedau sense cap torn</strong> aquell mes. No us en donaran cap altre, perquè no n'heu triat cap més.</td></tr>
        <tr><td>Diversos o tots («Apuntarme a todos»)</td><td>Si el vostre preferit ja l'ha agafat algú amb més prioritat, <strong>rebeu el següent de la vostra llista</strong> que quedi lliure. Teniu moltes més possibilitats de fer algun torn.</td></tr>
        <tr><td>I si els ordenau</td><td>Decidiu <strong>quin us donen primer</strong>. Si no els ordenau, el primer és el de data més propera, encara que no sigui el que més us interessa.</td></tr>
    </table>
    <p>Apuntar-vos a tots <strong>no vol dir que vos els donin tots</strong>: a cada volta només en rebeu un, i els altres agents també hi tenen torn. Apuntau-vos només als torns que de veritat estau disposats a fer, perquè vos en poden assignar qualsevol.</p>
</div>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un exemple</p>
    <p>Al gener hi ha tres torns amb una plaça cada un: el dia <strong>5</strong>, el <strong>12</strong> i el <strong>19</strong>. En Joan té menys hores extra que na Maria, així que en Joan va primer.</p>
    <ul>
        <li>En Joan s'apunta als tres i els ordena així: 12, 5, 19.</li>
        <li><strong>Cas A:</strong> na Maria només s'apunta al dia 12. A la primera volta en Joan rep el 12. Na Maria no rep res: el seu únic torn ja no té plaça. A la segona volta en Joan rep el 5, i a la tercera, el 19. <span class="guia-rojo">Na Maria es queda sense cap torn.</span></li>
        <li><strong>Cas B:</strong> na Maria s'apunta als tres i posa primer el 12. A la primera volta en Joan rep el 12 i na Maria, el següent de la seva llista que queda lliure (el 5). A la segona volta en Joan rep el 19. <strong>Tots dos fan algun torn.</strong></li>
    </ul>
    <p class="mb-0">Per això, si voleu fer hores extra un mes, us convé apuntar-vos a tots els torns que podríeu fer i <strong>ordenar-los</strong> al pas 6.</p>
</div>

<x-guia-paso numero="8" titulo="Consultau la vostra posició" img="e08-prioridad.png" movil alt="Pantalla Prioridad horas extra amb la vostra posició">
    <p>A <strong>Inicio → Prioridad horas extra</strong> veureu la vostra <strong>posició</strong> i les hores que portau aquest any.</p>
    <p>Cada <strong>1 de gener</strong> tothom torna a començar de zero.</p>
</x-guia-paso>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">I després?</p>
    <ul class="mb-0">
        <li>Rebreu un <strong>avís</strong> amb els torns que us han assignat. Sortiran a <strong>Tus próximos turnos extra</strong> i al vostre quadrant.</li>
        <li>Un cop fet el torn, heu d'entregar la hoja a <strong>Mis hojas de horas extra</strong>.</li>
    </ul>
</div>

<h2 class="guia-part">Resum ràpid</h2>
<table class="guia-estados">
    <tr><td>Apuntarme</td><td>Dieu que voleu fer el torn. Encara no està assignat.</td></tr>
    <tr><td>✓ Estás apuntado</td><td>Ja hi sou a la llista d'aquell torn.</td></tr>
    <tr><td>Sin ordenar</td><td>Encara no heu dit quina preferència té. Ordenau-lo al pas 6.</td></tr>
    <tr><td>Pendiente de reparto</td><td>El termini ha acabat i s'està repartint.</td></tr>
    <tr><td>Quitarme</td><td>Us llevau d'aquell torn.</td></tr>
</table>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si sou administrador o responsable del quadrant</p>
    <ul class="mb-0">
        <li>Mentre el termini és obert, podeu <strong>apuntar un agent en nom seu</strong>: a la fitxa del torn, a <strong>Apuntar a un agente</strong>, triau l'agent i toqueu <strong>Apuntar</strong>. També hi arribau des de <strong>Turnos por cubrir</strong> amb el botó <strong>Apuntar agente</strong> (o <strong>Ver ficha</strong> per veure qui hi ha apuntat).</li>
        <li>Es comproven les mateixes regles que si s'apuntàs ell, queda com un apuntat més (es reparteix igual, per prioritat) i li arriba un avís. Ell es pot llevar.</li>
        <li>A <strong>Gestión</strong>, la primera casella diu quants <strong>policías faltan en turnos bajo mínimo</strong> a tot el quadrant: són les places per publicar més les ja convocades sense assignar, i per què falten (vacances, AP…). Serveix per comprovar que el compte quadra amb les absències. El mateix compte surt també a <strong>Inicio</strong>, damunt de tot.</li>
        <li>A <strong>Ver por agente</strong>, escriviu el número o el nom de l'agent i triau-lo de la llista per veure tot el que té a veure amb ell: quants torns extra han <strong>generats per les seves absències</strong> (i quantes places ja tenen agent), les <strong>absències seves per publicar</strong> a <strong>Turnos por cubrir</strong>, i els torns on està assignat o apuntat. La llista <strong>Todos los turnos convocados</strong> queda filtrada amb els seus torns.</li>
        <li>Si voleu repartir abans que acabi el termini, a la fitxa del torn toqueu <strong>Cerrar periodo de inscripción</strong> i confirmau-ho: ningú més s'hi podrà apuntar i ja podeu assignar les places entre els apuntats, sense haver de canviar la data.</li>
        <li>Per tancar-ne uns quants de cop, anau a <strong>Turnos por cubrir</strong>, a <strong>Cambiar el plazo de los convocados marcados</strong>: a la fila del dia en què acaben, tocau <strong>Cerrar periodo</strong> (els marcats d'aquell dia o, si no n'heu marcat cap, tots els d'aquell dia), o marcau els que vulgueu i tocau <strong>Cerrar periodo de inscripción</strong> a baix.</li>
    </ul>
</div>
@endsection
