{{--
    Guía de «Gestión» de turnos extra, solo para el administrador y los responsables del cuadrante. No sale en el índice de
    guías: se abre con el botón de la portada de Gestión (GuiaController::gestionTurnosExtra). Capturas de ordenador (t01…).
--}}
@extends('guias._guia')

@section('guia-titulo', 'Com gestionar els torns extra')
@section('guia-subtitulo', 'Publicar, esperar i repartir, pas a pas. Només per a administradors i responsables del quadrant')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">La idea, en tres passos</p>
    <ol>
        <li><strong>Publicar:</strong> l'app us diu a quins torns falten policies. Vosaltres triau quins publicau i fins quan s'hi poden apuntar.</li>
        <li><strong>Esperar:</strong> els agents s'hi apunten. Normalment no heu de fer res.</li>
        <li><strong>Repartir:</strong> quan acaba el termini, l'app us diu a qui li toca i vosaltres assignau.</li>
    </ol>
    <p class="mb-0">Heu de tenir clar que <strong>apuntar-se no és tenir el torn</strong>. L'agent només el té quan vosaltres li assignau al pas 3.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ul class="mb-0">
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>. Toqueu la foto per veure-la més gran.</li>
        <li>Els noms dels botons surten com a l'app (en castellà). Les fotos són d'ordinador: al mòbil hi ha els mateixos botons, un davall l'altre.</li>
        <li>A cada pas hi ha un requadre amb el que <strong>podeu</strong> i el que <strong>no podeu</strong> fer.</li>
    </ul>
</div>

<h2 class="guia-part">Abans de començar</h2>

<x-guia-paso numero="1" titulo="Entrau a «Gestión»" img="t01-gestion.png" ancha alt="Pantalla Turnos extra amb la pestanya Gestión marcada">
    <p>A <strong>Inicio</strong>, toqueu <strong>Turnos extra</strong>. A dalt hi ha dues pestanyes:</p>
    <ul>
        <li><strong>Mis turnos extra:</strong> el vostre, com a agent (apuntar-vos i ordenar).</li>
        <li><strong>Gestión:</strong> el de tots. És la que explica aquesta guia.</li>
    </ul>
    <p>Si el vostre usuari no fa torns, no hi ha pestanyes: entrau directament a la gestió.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Mirau per on heu de començar" img="t02-pasos.png" ancha alt="Els tres passos de la gestió amb el que toca fer marcat">
    <p>Hi surten els <strong>tres passos</strong>, cada un amb el que hi ha pendent. El que heu de fer primer duu l'etiqueta <strong>Empieza por aquí</strong>.</p>
    <p>Si hi ha torns per repartir, l'app us envia primer al pas 3; si no, al pas 1. Quan surt <strong>Todo al día</strong>, no heu de fer res.</p>
</x-guia-paso>

<h2 class="guia-part">Pas 1 de l'app: Publicar</h2>

<x-guia-paso numero="3" titulo="Si voleu, mirau per què falten policies" img="t03-desglose.png" ancha alt="Finestra Desglose amb els motius i els torns">
    <p>Toqueu <strong>Desglose</strong>. Surten els motius (vacances, AP, baixa…) amb quants policies falten. Toqueu un motiu per veure els mesos, i un mes per veure els torns i qui hi falta. Amb <strong>Por mes</strong> s'agrupa primer per mesos.</p>
    <p>És només per consultar: aquí no es publica ni es canvia res.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Marcau els torns que voleu publicar" img="t04-marcar.png" ancha alt="Llista de torns per publicar amb les caselles i el botó Continuar">
    <p>Toqueu <strong>Publicar turnos</strong> i triau el mes. Cada línia diu el dia, el torn, quants policies hi ha, qui hi falta i quantes places es publicaran.</p>
    <p>Marcau els que vulgueu, o <strong>Seleccionar todos los de…</strong> per marcar tot el mes. Després toqueu <strong>Continuar</strong>. Encara no s'ha publicat res.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Marcar torns de <strong>diversos mesos</strong> a la vegada: el que heu marcat es conserva quan canviau de mes.</li>
        <li>Publicar-ne només alguns i deixar els altres per més endavant.</li>
        <li>Canviar les places o el motiu d'un torn abans de publicar-lo, amb <strong>Cambiar datos</strong>.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Publicar des d'aquí un torn que <strong>ja té el mínim</strong> de policies: no surt a la llista, encara que algú estigui de vacances. Si el voleu, publicau-lo a mà (pas 14).</li>
        <li>Fer una <strong>segona convocatòria</strong> del mateix dia i torn. Si ja n'hi ha una i falten més places, obriu la seva fitxa, toqueu <strong>Editar</strong> i pujau les <strong>Plazas</strong>.</li>
        <li>Publicar un torn que ja ha començat.</li>
    </x-slot:no>
</x-guia-si-no>

<x-guia-paso numero="5" titulo="Triau el termini i publicau" img="t05-plazo.png" ancha alt="Elecció del termini amb el resum i el botó Publicar">
    <p>Triau fins quan s'hi poden apuntar: <strong>3 días</strong>, <strong>1 semana</strong>, <strong>10 días</strong>, o els dies que vulgueu a <strong>O escribe los días</strong>, comptats <strong>desde hoy</strong> o <strong>antes del turno</strong>. La data d'<strong>Apuntarse hasta</strong> s'omple tota sola i també la podeu canviar a mà.</p>
    <p>Llegiu el resum <strong>Vas a publicar</strong> i, si és correcte, toqueu el botó <strong>Publicar</strong>. Si us heu equivocat de torns, toqueu <strong>Cambiar los turnos marcados</strong>.</p>
</x-guia-paso>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">En publicar s'avisa tota la plantilla</p>
    <p>Repassau-ho bé abans. Si publicau diversos torns junts, la plantilla rep <strong>un sol avís</strong>. Si els publicau d'un en un, en rep un per cada torn: és millor publicar-los tots d'una vegada.</p>
</div>
<x-guia-si-no>
    <x-slot:si>
        <li>Posar un termini curt (d'unes hores) si el torn corre pressa.</li>
        <li>Canviar el termini després de publicar (pas 7).</li>
    </x-slot:si>
    <x-slot:no>
        <li>Publicar sense termini un torn de Sa Pobla: és obligatori, perquè el repartiment es fa quan acaba.</li>
        <li>Posar un termini que ja ha passat o que acabi després de començar el torn.</li>
        <li>Posar terminis diferents en una mateixa publicació: tots els torns marcats duen el mateix. Si en voleu de diferents, publicau-los en dues vegades.</li>
    </x-slot:no>
</x-guia-si-no>

<h2 class="guia-part">Pas 2 de l'app: Esperar que s'hi apuntin</h2>

<x-guia-paso numero="6" titulo="Mirau qui s'hi ha apuntat" img="t06-abiertos.png" ancha alt="Turnos abiertos amb els apuntats i els botons de cada torn">
    <p>Toqueu <strong>Ver apuntados</strong>. A <strong>Turnos abiertos</strong> hi ha cada torn publicat, amb les places lliures, fins quan s'hi poden apuntar i quants agents s'hi han apuntat. Toqueu el nombre d'apuntats per veure'n els números.</p>
    <p>Quan acaba el termini, el torn passa <strong>tot sol</strong> al pas 3, <strong>Repartir</strong>. L'app no reparteix: ho heu de fer vosaltres.</p>
</x-guia-paso>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">L'avís «Ojo: se acercan y siguen sin asignar»</p>
    <p>Surt quan a un torn obert li falten pocs dies i encara no està assignat. Podeu esperar que acabi el termini o tocar <strong>Cerrar ya</strong> per repartir-lo abans. Els dies es canvien al final d'aquesta pantalla, a <strong>Avisar de los turnos sin asignar desde estos días antes</strong>: el canvi val per a tots els que gestionen, i amb un 0 no s'avisa.</p>
</div>

<x-guia-paso numero="7" titulo="Canviau el termini o tancau-lo" img="t07-cambiar-plazo.png" ancha alt="Formulari Cambiar el plazo d'un torn obert">
    <p><strong>Cambiar plazo:</strong> triau els dies o la data nova i toqueu <strong>Guardar el plazo</strong>. Serveix per allargar-lo o per escurçar-lo.</p>
    <p><strong>Cerrar ya:</strong> el termini acaba en aquell moment i el torn passa a <strong>Repartir</strong>. L'app us demana que ho confirmeu.</p>
    <p>Per fer-ho amb més d'un torn, marcau-los i usau els mateixos botons a la barra de davall.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Tornar a obrir un torn amb el termini acabat: és a <strong>Con el plazo ya terminado</strong>, al final de la llista. Toqueu <strong>Cambiar plazo</strong>.</li>
        <li>Canviar el termini sense perdre ningú: els apuntats continuen apuntats.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Confiar que la plantilla ho sabrà: quan canviau o tancau un termini, <strong>no s'avisa ningú</strong>. Si voleu que tothom ho sàpiga, usau <strong>Avisar de nuevo a la plantilla</strong> (pas 12).</li>
        <li>Posar un termini posterior al començament del torn.</li>
    </x-slot:no>
</x-guia-si-no>

<x-guia-paso numero="8" titulo="Apuntau un agent en nom seu" img="t08-apuntar.png" ancha alt="Requadre Apuntar a un agente a la fitxa del torn">
    <p>Si un agent us demana que l'apunteu, toqueu <strong>Apuntar agente</strong> al torn, triau-lo de la llista i toqueu <strong>Apuntar</strong>. Rep un avís.</p>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Fer-ho mentre el termini està obert. Queda apuntat igual que si ho hagués fet ell, i ell mateix es pot llevar.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Saltar-vos les regles: no podeu apuntar qui aquell dia ja fa aquell torn, està de vacances, AP o baixa, o faria massa hores seguides. L'app us diu el motiu.</li>
        <li>Donar-li el torn així: només està <strong>apuntat</strong>, i no té cap avantatge en el repartiment.</li>
        <li>Apuntar-lo amb el termini acabat. Primer l'heu de tornar a obrir.</li>
    </x-slot:no>
</x-guia-si-no>

<h2 class="guia-part">Pas 3 de l'app: Repartir</h2>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Com decideix l'app a qui li toca</p>
    <ol>
        <li><strong>Per mesos:</strong> es reparteixen junts tots els torns del mes que tenen el termini acabat.</li>
        <li><strong>Per voltes:</strong> ningú no rep un segon torn aquell mes mentre un altre que en pot fer algun encara no n'ha rebut cap.</li>
        <li><strong>Per prioritat:</strong> dins cada volta va primer qui té <strong>menys hores</strong> aquell any (torns extra, altres municipis, prolongacions i hores especials). Si empaten, qui té més antiguitat; després, el número d'agent més baix; i després, qui no està en pràctiques.</li>
    </ol>
    <p class="mb-0">No heu de calcular res: qui surt a dalt de tot amb <strong>Le toca ahora</strong> és a qui li toca.</p>
</div>

<x-guia-paso numero="9" titulo="Assignau un torn a qui li toca" img="t09-repartir.png" ancha alt="Llista d'agents per ordre amb el primer obert i els botons Asignar">
    <p>Toqueu <strong>Repartir</strong> i triau el mes. L'agent a qui li toca surt obert, amb els seus torns per ordre de preferència. El botó blau <strong>Asignar</strong> és el del seu preferit.</p>
    <p>Toqueu <strong>Asignar</strong> i confirmau. El torn entra al seu quadrant, se li sumen les hores, rep un avís i la llista es torna a ordenar. Seguiu amb el següent fins que surti <strong>Reparto terminado</strong> o no quedin torns.</p>
</x-guia-paso>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Abans de repartir un mes, esperau que hagin acabat tots els terminis</p>
    <p>Si en queda algun d'obert, l'app us ho diu a baix de tot. Podeu repartir els que ja estan a punt, però és més just fer-los tots junts: així cada agent rep el que prefereix de tot el mes.</p>
</div>
<x-guia-si-no>
    <x-slot:si>
        <li>Donar a qui li toca <strong>qualsevol dels seus torns</strong> que pugui fer, no només el preferit.</li>
        <li>Veure els torns d'un altre agent tocant la seva línia, i les seves hores amb <strong>Ver sus horas</strong>.</li>
        <li>Deixar el repartiment a mitges i continuar un altre dia.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Repartir un torn amb el termini encara obert. Si corre pressa, tancau-lo primer amb <strong>Cerrar ya</strong> (pas 7).</li>
        <li>Assignar un torn a qui surt amb <strong>No puede</strong>: l'app en diu el motiu (ja treballa, està de vacances, faria massa hores…).</li>
        <li>Assignar aquí un torn a algú que <strong>no s'hi ha apuntat</strong>. Per a això hi ha <strong>Asignar por urgencia</strong> (pas 13).</li>
    </x-slot:no>
</x-guia-si-no>

<x-guia-paso numero="10" titulo="Si us equivocau, toqueu «Deshacer»" img="t10-deshacer.png" ancha alt="Missatge d'assignat amb el botó Deshacer">
    <p>Després d'assignar surt un missatge amb el botó <strong>Deshacer</strong>. El torn surt del quadrant de l'agent, la plaça torna a quedar lliure i ell continua apuntat.</p>
    <p>El botó només hi és <strong>just després</strong> d'assignar. Si ja no hi és, obriu la fitxa del torn i toqueu <strong>Desasignar</strong> (pas 13): fa el mateix.</p>
</x-guia-paso>

<x-guia-paso numero="11" titulo="Si ho heu de fer fora d'ordre, explicau per què" img="t11-fuera-orden.png" ancha alt="Asignar fuera de orden amb el torn i el motiu">
    <p>Obriu la línia de l'agent, toqueu <strong>Asignar fuera de orden</strong>, triau el torn i escriviu el <strong>motiu</strong> (10 caràcters com a mínim).</p>
    <p>Usau-ho només quan faci falta: queden registrats el motiu, qui ho ha fet i a qui li tocava, al torn i a l'auditoria.</p>
</x-guia-paso>

<x-guia-paso numero="12" titulo="Si un torn queda sense ningú, tornau-lo a obrir" img="t12-reabrir.png" ancha alt="Avís de places lliures amb un termini nou i el botó Avisar de nuevo a la plantilla">
    <p>Al repartiment surten a <strong>Turnos que nadie puede hacer</strong>. Toqueu <strong>Volver a abrir</strong>: a la fitxa, posau un termini nou i toqueu <strong>Avisar de nuevo a la plantilla</strong>. Tothom torna a rebre l'avís per apuntar-s'hi.</p>
    <p>Si no hi ha temps, usau <strong>Asignar por urgencia</strong> (pas següent).</p>
</x-guia-paso>

<h2 class="guia-part">Corregir un torn: la fitxa</h2>

<x-guia-paso numero="13" titulo="Obriu la fitxa del torn" img="t13-ficha.png" ancha alt="Fitxa d'un torn amb els assignats i els botons de gestió">
    <p>Hi arribau amb <strong>Ver ficha</strong> o <strong>Ver</strong>. Hi ha qui el té assignat, qui s'hi ha apuntat (per ordre de prioritat). A baix de tot hi ha els altres botons:</p>
    <figure class="guia-captura"><a href="{{ \App\Support\Recurso::url('images/guias/t16-ficha-botones.png') }}" target="_blank" rel="noopener" title="Veure la foto més gran"><img src="{{ \App\Support\Recurso::url('images/guias/t16-ficha-botones.png') }}" alt="Botons Asignar por urgencia, Editar i Eliminar al final de la fitxa" loading="lazy"></a></figure>
    <table class="guia-estados">
        <tr><td>Desasignar</td><td>Lleva el torn a l'agent i del seu quadrant. Ell rep un avís; la resta, no. La plaça queda lliure i ell continua apuntat.</td></tr>
        <tr><td>Intercambiar (Art. 13)</td><td>Canvia els torns extra de dos agents que ja els tenen assignats. Només surt si hi ha un altre torn extra assignat amb qui canviar.</td></tr>
        <tr><td>Asignar por urgencia</td><td>Dona el torn a qualsevol agent, encara que no s'hi hagi apuntat i sense seguir l'ordre.</td></tr>
        <tr><td>Editar</td><td>Canvia la data, l'horari, les places, el motiu o el termini. <strong>S'avisa la plantilla.</strong></td></tr>
        <tr><td>Eliminar</td><td>Esborra la convocatòria sencera. Si algú la tenia assignada, el torn surt del seu quadrant. <strong>S'avisa la plantilla.</strong></td></tr>
    </table>
</x-guia-paso>
<x-guia-si-no>
    <x-slot:si>
        <li>Assignar per urgència amb el termini encara obert o amb el torn ja cobert (s'hi afegeix una plaça).</li>
        <li>Marcar <strong>Asignar igualmente</strong> quan l'app avisa que l'agent no compleix la jornada o el descans. És decisió i responsabilitat vostra: pensau-ho abans.</li>
    </x-slot:si>
    <x-slot:no>
        <li>Assignar per urgència qui no té quadrant aquell dia o ja fa aquell mateix torn.</li>
        <li>Posar menys places que agents assignats: primer n'heu de desassignar algun.</li>
        <li>Canviar la data o l'horari si un agent assignat no pot fer el nou: primer l'heu de desassignar.</li>
        <li>Recuperar un torn eliminat: s'hauria de tornar a publicar, i els apuntats s'hi haurien de tornar a apuntar.</li>
    </x-slot:no>
</x-guia-si-no>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si una absència canvia després de publicar</p>
    <ul class="mb-0">
        <li><strong>S'anul·la l'absència</strong> (per exemple, l'agent ja no fa vacances): repassau el torn. La convocatòria no sempre s'esborra tota sola; si ja no fa falta, eliminau-la.</li>
        <li><strong>L'agent assignat agafa la baixa:</strong> quan la baixa s'aprova, la plaça torna a quedar lliure. No s'avisa la plantilla: heu de decidir vosaltres si la tornau a obrir (pas 12) o l'assignau per urgència.</li>
    </ul>
</div>

<h2 class="guia-part">Altres botons de la gestió</h2>

<x-guia-paso numero="14" titulo="Publicar un torn a mà" img="t14-a-mano.png" ancha alt="Formulari Publicar un turno extra a mano">
    <p>Toqueu <strong>Publicar un turno a mano</strong> per a un reforç, un esdeveniment, un horari diferent o un torn d'un altre municipi. Ompliu el municipi, l'horari, la data, les places, el motiu i el termini, i toqueu <strong>Publicar</strong>. S'avisa la plantilla.</p>
    <ul>
        <li><strong>Plazas buides:</strong> no hi ha límit. El torn no es tanca tot sol: quan en tengueu prou, toqueu <strong>Marcar cubierto</strong> a la fitxa.</li>
        <li><strong>Un altre municipi:</strong> no entra al quadrant, però les hores compten per a la prioritat. El termini és opcional i cada torn s'assigna <strong>a la seva fitxa</strong>, no per voltes: hi arribau des de <strong>Repartir</strong>, a <strong>Turnos de otros municipios</strong>.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="15" titulo="Consultar els torns i preparar el missatge de WhatsApp" img="t15-consultar.png" ancha alt="Consultar turnos amb Ver por agente, els filtres i el text per a WhatsApp">
    <p>Toqueu <strong>Consultar turnos</strong>:</p>
    <ul>
        <li><strong>Ver por agente:</strong> escriviu el número o el nom. Surten els torns que han generat les seves absències, els que falten per publicar i on està assignat o apuntat.</li>
        <li><strong>Todos los turnos convocados:</strong> la llista completa, amb filtres per estat, inscripció, dates i agent.</li>
        <li><strong>Generar texto para WhatsApp:</strong> fa un missatge amb els torns que deixa el filtre. Podeu retocar-lo i copiar-lo. L'app <strong>no l'envia</strong>: l'heu d'aferrar vosaltres al grup.</li>
    </ul>
</x-guia-paso>

<x-guia-paso numero="16" titulo="Repassar els fulls d'hores">
    <p>Un cop fet el torn, l'agent omple i envia el seu full. A <strong>Hojas de horas por revisar</strong> els podeu veure, imprimir o descarregar en PDF. Quan l'hàgiu tramitat, toqueu <strong>Procesada</strong>.</p>
    <p>A <strong>Prioridad horas extra</strong> veis l'ordre de tots els agents amb les hores que duen aquest any. A <strong>Cuadrar con las ausencias</strong> hi ha el recompte de policies que falten i per què.</p>
</x-guia-paso>

<h2 class="guia-part">Qui rep un avís cada vegada</h2>
<table class="guia-estados">
    <tr><td>Publicar</td><td><strong>Tota la plantilla</strong>, menys qui publica. Un sol avís si publicau diversos torns junts.</td></tr>
    <tr><td>Cambiar plazo · Cerrar ya</td><td>Ningú.</td></tr>
    <tr><td>Apuntar agente</td><td>Només aquell agent.</td></tr>
    <tr><td>Asignar</td><td>Només aquell agent. Els que no reben el torn no reben cap avís.</td></tr>
    <tr><td>Deshacer · Desasignar</td><td>Només aquell agent.</td></tr>
    <tr><td>Avisar de nuevo a la plantilla</td><td>Tota la plantilla.</td></tr>
    <tr><td>Editar · Eliminar</td><td>Tota la plantilla.</td></tr>
</table>

<h2 class="guia-part">Dubtes habituals</h2>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">He publicat un torn per error. Què faig?</p>
    <p>Obriu la seva fitxa i toqueu <strong>Eliminar</strong>. La plantilla rep un avís que s'ha eliminat.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un torn que falta cobrir no surt a «Publicar turnos». Per què?</p>
    <p>Perquè ja té el mínim de policies o perquè ja està publicat. Si està publicat, el trobareu a <strong>Turnos abiertos</strong>, a <strong>Repartir</strong> o a <strong>Consultar turnos</strong>.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Un agent ja no pot fer el torn que té assignat</p>
    <p>Ell no s'hi pot llevar tot sol: us ho ha de dir. Obriu la fitxa, toqueu <strong>Desasignar</strong> i donau la plaça a un altre des de <strong>Repartir</strong>, o tornau-la a obrir. Com que continua apuntat, <strong>li pot tornar a tocar</strong>: si és així, no li assigneu.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Ho pot fer qualsevol?</p>
    <p>No. Tot el que explica aquesta guia ho poden fer l'administrador i els responsables del quadrant. Un agent només es pot apuntar, llevar i ordenar els seus torns.</p>
</div>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">Resum: el que heu de fer cada mes</p>
    <ol class="mb-0">
        <li>Entrau a <strong>Gestión</strong> i publicau <strong>tots els torns del mes junts</strong>, amb el mateix termini.</li>
        <li>Esperau que acabi el termini.</li>
        <li>Entrau a <strong>Repartir</strong> i assignau, un per un, a qui surt amb <strong>Le toca ahora</strong>.</li>
        <li>Tornau a obrir els que hagin quedat sense ningú.</li>
    </ol>
</div>
@endsection
