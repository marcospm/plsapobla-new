@extends('guias._guia')

@section('guia-titulo', 'Guia fàcil, pas a pas')
@section('guia-subtitulo', "Entrar a l'app de la Policia Local de Sa Pobla i configurar el vostre perfil")

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Entrar a l'app nova: <strong>policialocalsapobla.es</strong></li>
        <li>Rebre els avisos de l'app al vostre <strong>Telegram</strong> <span class="guia-rojo">(totalment opcional: de moment no és necessari)</span>.</li>
        <li>Posar el vostre <strong>email</strong>, per poder recuperar la contrasenya si l'oblidau.</li>
        <li>Posar la vostra <strong>data d'antiguitat</strong>.</li>
        <li>Tenir l'app (i, si voleu, la vista directa del quadrant) com una icona al mòbil.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>Seguiu els passos en ordre.</li>
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Si teniu qualsevol problema o dubte, contactau amb <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</li>
    </ol>
</div>

<h2 class="guia-part">Abans de començar</h2>
<div class="guia-caja guia-alerta text-center">
    <p class="guia-caja-titulo">Adreça de l'app</p>
    <p style="font-size:1.25rem;font-weight:700">policialocalsapobla.es</p>
</div>
<p>Només necessitau el vostre <strong>mòbil</strong>. Comprovau que:</p>
<ul>
    <li>Teniu <strong>internet</strong> al mòbil (dades mòbils o wifi).</li>
    <li>Sabeu quin <strong>email</strong> voleu posar (un que mireu sovint).</li>
    <li>Si voleu configurar Telegram (opcional): teniu <strong>Telegram</strong> instal·lat i actualitzat i hi heu entrat amb el vostre <strong>número de telèfon</strong>.</li>
</ul>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Les vostres dades per entrar a l'app</p>
    <p class="mb-1">Adreça de l'app: <strong>policialocalsapobla.es</strong></p>
    <p class="mb-1">Número de CP interno: <strong>el vostre número intern</strong> (per exemple: <strong>50</strong>)</p>
    <p>Contrasenya: <strong>la mateixa que a l'app anterior</strong>. Si no l'havíeu canviada, és el vostre número + sapobla, tot junt i en minúscules (per exemple: <strong>50sapobla</strong>).</p>
</div>
<ul class="guia-indice">
    <li><a href="#part-1">Part 1 · Entrar a l'app i posar l'email i l'antiguitat</a></li>
    <li><a href="#part-2">Part 2 · Posar l'app a la pantalla del mòbil</a></li>
    <li><a href="#part-3">Part 3 · Configurar Telegram</a> <span class="guia-rojo">(TOTALMENT OPCIONAL · de moment no és necessari)</span></li>
</ul>
<p>La configuració <strong>només s'ha de fer una vegada</strong>: 5 passos per entrar i posar les dades (part 1) i 8 més si voleu configurar Telegram (part 3).</p>

<h2 class="guia-part" id="part-1">Part 1 · Entrar a l'app i posar l'email i l'antiguitat</h2>
<p>Primer entrareu a l'app nova i posareu el vostre <strong>email</strong> i la vostra <strong>data d'antiguitat</strong>.</p>

<x-guia-paso numero="1" titulo="Entrau a policialocalsapobla.es" img="b01-login.jpg" alt="Pantalla d'iniciar sessió">
    <p>Obriu l'adreça <strong>policialocalsapobla.es</strong> al navegador del mòbil.</p>
    <p><strong>Número de CP interno</strong>: el vostre número intern (ex.: 50).</p>
    <p><strong>Contraseña</strong>: la mateixa de l'app anterior (si no l'havíeu canviada: número + sapobla, ex.: 50sapobla).</p>
    <p>Toqueu el botó blau <strong>Continuar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Verificació: escriviu un número d'agent" img="b02-verificacion.jpg" alt="Pantalla de verificació">
    <p>Després de tocar Continuar, sortirà una pantalla de <strong>verificació</strong>.</p>
    <p>Al requadre <strong>Nº de agente</strong> escriviu el número d'agent de <strong>qualsevol company en actiu</strong> (el vostre o el d'un altre).</p>
    <p>Toqueu el botó blau <strong>Entrar</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Bo de saber</p>
        <p>En aquest mòbil <strong>no us ho tornarà a demanar en 30 dies</strong>.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Toqueu el vostre número (Perfil)">
    <p>Ja sou dins de l'app.</p>
    <p>A la barra blava de dalt, toqueu el botó amb la <strong>icona de persona i el vostre número</strong> (marcat en vermell). S'obrirà <strong>Mi perfil</strong>.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b03-barra.jpg') }}" alt="Barra de dalt amb el botó del perfil" loading="lazy"></figure>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Escriviu el vostre email i guardau-lo" img="b04-email.jpg" alt="Apartat Email de Mi perfil">
    <p>A <strong>Mi perfil</strong>, cercau l'apartat <strong>Email</strong>.</p>
    <p>Escriviu el vostre <strong>email</strong> i toqueu el botó <strong>Guardar email</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Per què és necessari?</p>
        <p>Si un dia oblidau la contrasenya, l'app vos la deixarà recuperar <strong>només per email</strong>. Sense email no la podreu recuperar vosaltres mateixos.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Posau la vostra data d'antiguitat i guardau-la" img="b05-antiguedad.jpg" alt="Apartat Fecha de antigüedad">
    <p>Més avall hi ha l'apartat <strong>Fecha de antigüedad</strong>.</p>
    <p>Posau el <strong>mes i l'any</strong> en què vau entrar. El dia no importa: podeu posar <strong>1</strong> (per exemple, 01/01/2026).</p>
    <p>Toqueu el botó <strong>Guardar antigüedad</strong> i confirmau-ho.</p>
    <p><strong>Revisau-la bé abans de guardar:</strong> només la podeu posar <strong>una vegada</strong>. Després ja no la podreu canviar vosaltres; si està malament, demanau a l'administrador o a un responsable del quadrant que la corregeixi.</p>
</x-guia-paso>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">IMPORTANT</p>
    <p>Cada apartat té <strong>el seu propi botó de guardar</strong>: <strong>Guardar email</strong> (pas 4) i <strong>Guardar antigüedad</strong> (pas 5). Toqueu-los tots dos.</p>
    <p>Mentre us falti l'email o l'antiguitat, a dalt de l'app i a <strong>Mi perfil</strong> us sortirà un avís que us ho recorda.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Recomanat: canviau la contrasenya</p>
    <p>Si encara usau la contrasenya inicial (número + sapobla), us recomanam que la canvieu per una de vostra.</p>
    <p>A <strong>Mi perfil</strong>, al final de tot, hi ha l'apartat <strong>Cambiar contraseña</strong>:</p>
    <ul>
        <li><strong>Contraseña actual</strong>: la que usau ara.</li>
        <li><strong>Nueva contraseña</strong> i <strong>Repetir nueva contraseña</strong>: la nova, dues vegades (mínim 8 caràcters).</li>
    </ul>
    <p>Toqueu el botó <strong>Cambiar contraseña</strong>. Si un dia l'oblidau, la podreu recuperar amb l'email del pas 4.</p>
</div>
<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">✔ Ja podeu usar l'app</p>
    <p>Amb això ja ho teniu tot per fer servir l'app. La part 3 (Telegram) és <span class="guia-rojo">totalment opcional i de moment no és necessària</span>, tot i que es recomana.</p>
</div>

<x-guia-paso numero="?" etiqueta="SI OBLIDAU LA CONTRASENYA" titulo="Toqueu «¿Has olvidado tu contraseña?»" img="b06-olvidada.jpg" alt="Enllaç ¿Has olvidado tu contraseña?">
    <p>A la pantalla d'entrar, toqueu <strong>¿Has olvidado tu contraseña?</strong>.</p>
    <p>Escriviu l'email que vau guardar al <strong>pas 4</strong> i seguiu les instruccions que us arribaran al correu.</p>
    <p>Si no vau posar email, contactau amb <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</p>
</x-guia-paso>

<h2 class="guia-part" id="part-2">Part 2 · Posar l'app a la pantalla del mòbil</h2>
<p>Així tindreu l'app com una icona més al mòbil i no haureu d'escriure l'adreça cada vegada. <strong>Només s'ha de fer una vegada.</strong></p>
<p><strong>Si teníeu la icona de l'app antiga</strong>, esborrau-la: ja no funciona.</p>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Nota sobre les fotos</p>
    <p>A les captures d'aquesta part es veu l'adreça antiga (<strong>plsapobla.netlify.app</strong>). Aquesta adreça <strong>ja no s'usa</strong>: hem reutilitzat les imatges per fer la guia. Vosaltres heu d'obrir <strong>policialocalsapobla.es</strong>. Els passos són exactament els mateixos.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Dues icones possibles</p>
    <p>Podeu posar <strong>dues icones diferents</strong> a la pantalla del mòbil, segons el que vulgueu. Els passos per afegir-les són els mateixos (iPhone o Android, a continuació); només canvia l'adreça que obriu:</p>
    <p class="mb-1"><strong>1. L'app completa</strong>: <strong>policialocalsapobla.es</strong></p>
    <p>Per fer-ho tot (perfil, quadrant, permisos…). Cal iniciar sessió.</p>
    <p class="mb-1"><strong>2. Vista directa del quadrant</strong>: <strong>policialocalsapobla.es/vista</strong></p>
    <p>Per consultar ràpidament el quadrant del mes <strong>sense iniciar sessió</strong>, amb un <strong>PIN</strong>. S'actualitza tota sola cada minut.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b07-vista.jpg') }}" alt="Vista directa del quadrant" loading="lazy"></figure>
    <p class="text-muted texto-peq">Així es veu la vista directa del quadrant (policialocalsapobla.es/vista).</p>
</div>
<div class="guia-caja guia-nota" id="pin-vista">
    <p class="guia-caja-titulo">La vista directa demana un PIN</p>
    <p>La primera vegada que obriu <strong>policialocalsapobla.es/vista</strong> us demanarà un <strong>PIN</strong>. Escriviu-lo i toqueu <strong>Ver cuadrante</strong>. Al mateix mòbil <strong>no us el tornarà a demanar</strong> (només si el PIN es canvia).</p>
    <p>El PIN l'heu de demanar a <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>. Si ja heu iniciat sessió a l'app, no cal posar-lo.</p>
</div>

<h3 class="guia-sub">Si teniu iPhone</h3>
<x-guia-paso numero="1" titulo="Toqueu el botó de compartir" img="b-ios-1.jpg" alt="Botó de compartir a l'iPhone" movil>
    <p>Obriu al navegador l'adreça que vulgueu posar com a icona (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>A dalt, al costat de l'adreça, toqueu el <strong>botó de compartir</strong> (un quadre amb una fletxa cap amunt).</p>
    <p>(Si usau Safari, aquest botó és <strong>a baix</strong> de la pantalla.)</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toqueu «Ver más»" img="b-ios-2.jpg" alt="Menú de compartir amb Ver más" movil>
    <p>S'obrirà un menú.</p>
    <p>A baix a la dreta, toqueu <strong>Ver más</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toqueu «Añadir a pantalla de inicio»" img="b-ios-3.jpg" alt="Opció Añadir a pantalla de inicio" movil>
    <p>A la llista, toqueu <strong>Añadir a pantalla de inicio</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toqueu «Añadir»">
    <p>A dalt a la dreta, toqueu <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ HO HEU FET BÉ SI…</p>
        <p>…a la pantalla del vostre mòbil apareix una <strong>icona nova de la Policia Local</strong>. A partir d'ara, toqueu-la per entrar a l'app.</p>
    </div>
</x-guia-paso>

<h3 class="guia-sub">Si teniu Android</h3>
<x-guia-paso numero="1" titulo="Toqueu els tres punts ⋮" img="b-and-1.jpg" alt="Menú de tres punts a Chrome" movil>
    <p>Obriu amb el navegador <strong>Chrome</strong> l'adreça que vulgueu posar com a icona (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>A dalt a la dreta, toqueu els <strong>tres punts ⋮</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toqueu «Instalar y crear acceso directo»" img="b-and-2.jpg" alt="Opció Instalar y crear acceso directo" movil>
    <p>S'obrirà un menú.</p>
    <p>Toqueu <strong>Instalar y crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toqueu «Crear acceso directo»" img="b-and-3.jpg" alt="Opció Crear acceso directo" movil>
    <p>A baix sortiran dues opcions.</p>
    <p>Toqueu <strong>Crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toqueu «Añadir»" img="b-and-4.jpg" alt="Botó Añadir amb el nom de l'app" movil>
    <p>Sortirà el nom <strong>Policia Local de Sa Pobla</strong>.</p>
    <p>Toqueu <strong>Añadir</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="5" titulo="Toqueu «Añadir» una altra vegada" img="b-and-5.jpg" alt="Confirmació Añadir" movil>
    <p>El mòbil us demana confirmació.</p>
    <p>Toqueu <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ HO HEU FET BÉ SI…</p>
        <p>…a la pantalla del vostre mòbil apareix una <strong>icona nova de la Policia Local</strong>. A partir d'ara, toqueu-la per entrar a l'app.</p>
    </div>
</x-guia-paso>

<h2 class="guia-part" id="part-3">Part 3 · Configurar Telegram (TOTALMENT OPCIONAL)</h2>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">⚠ AQUESTA PART ÉS TOTALMENT OPCIONAL</p>
    <p><strong>De moment NO és necessari fer-la.</strong> L'app funciona i es pot usar perfectament sense configurar Telegram.</p>
    <p>Tot i així, es recomana: si el configurau, podreu aprofitar l'app de manera més eficaç i més eficient, perquè us arribaran els avisos directament al mòbil, sense haver d'entrar a l'app per veure si hi ha novetats.</p>
    <p>Si el voleu configurar, són 8 passos curts i només s'ha de fer una vegada.</p>
</div>
<p>Ara aconseguirem un número que identifica el vostre Telegram (el «ID») i saludarem el bot de la Policia. L'app ho necessita per poder-vos enviar avisos.</p>

<x-guia-paso numero="6" titulo="Obriu Telegram i cercau «myidbot»" img="b-tg-06.jpg" alt="Barra de cerca de Telegram" movil>
    <p>Obriu l'aplicació <strong>Telegram</strong>.</p>
    <p>A dalt de tot hi ha la <strong>barra de cerca</strong> (marcada en vermell). Toqueu-la.</p>
    <p>Escriviu: <strong>myidbot</strong></p>
</x-guia-paso>
<x-guia-paso numero="7" titulo="Toqueu «IDBot»" img="b-tg-07.jpg" alt="Resultat IDBot" movil>
    <p>Sortirà una llista.</p>
    <p>Toqueu <strong>IDBot</strong>: és el que té la <strong>icona blava amb una empremta digital</strong>.</p>
    <div class="guia-caja guia-alerta">
        <p class="guia-caja-titulo">⚠ ATENCIÓ</p>
        <p>Hi ha altres noms semblants (MyIdBot, @myidbot…). Triau <strong>IDBot</strong>, el de la icona blava.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="8" titulo="Toqueu el botó «Start»" img="b-tg-08.jpg" alt="Botó Start" movil>
    <p>A baix de la pantalla hi ha un botó blau que diu <strong>Start</strong>.</p>
    <p>Toqueu-lo.</p>
</x-guia-paso>
<x-guia-paso numero="9" titulo="Escriviu /getid i apuntau el número" img="b-tg-09.jpg" alt="Resposta del bot amb l'ID" movil>
    <p>Al quadre de missatge escriviu: <strong>/getid</strong> (amb la barra / davant i tot junt).</p>
    <p>Envieu el missatge.</p>
    <p>El bot respondrà: «Your own ID is:» i un número llarg. Aquest és el <strong>vostre ID</strong>.</p>
    <div class="guia-caja guia-nota">
        <p class="guia-caja-titulo">IMPORTANT</p>
        <p>Apuntau-vos aquest número o copiau-lo: el necessitareu al <strong>pas 12</strong>.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="10" titulo="Cercau «plsapobla»" img="b-tg-10.jpg" alt="Resultat plsapobla">
    <p>Igual que al pas 6, toqueu la barra de cerca de Telegram.</p>
    <p>Ara escriviu: <strong>plsapobla</strong></p>
    <p>Toqueu <strong>plsapobla</strong> (el de l'escut de la Policia).</p>
</x-guia-paso>
<x-guia-paso numero="11" titulo="Envieu un missatge a plsapobla" img="b-tg-11.jpg" alt="Missatge hola a plsapobla" movil>
    <p>Dins del xat de plsapobla, escriviu qualsevol missatge, per exemple: <strong>hola</strong></p>
    <p>Envieu el missatge.</p>
    <div class="guia-caja guia-alerta">
        <p class="guia-caja-titulo">⚠ ATENCIÓ</p>
        <p>Aquest pas és <strong>imprescindible</strong>: si no envieu cap missatge a plsapobla, l'app no us podrà enviar avisos, encara que guardeu bé l'ID.</p>
    </div>
</x-guia-paso>
<x-guia-paso numero="12" titulo="Tornau a l'app i guardau el vostre ID de Telegram" img="b-tg-12.jpg" alt="Apartat Telegram de Mi perfil">
    <p>Tornau a l'app, a <strong>Mi perfil</strong> (com al pas 3).</p>
    <p>Cercau l'apartat <strong>Telegram</strong>.</p>
    <p>Al requadre <strong>Chat ID</strong> escriviu el número que heu apuntat al pas 9.</p>
    <p>Toqueu el botó <strong>Guardar chat ID</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="13" titulo="Feu la prova: toqueu «Probar Telegram»" img="b-tg-13.jpg" alt="Botó Probar Telegram">
    <p>Al mateix apartat <strong>Telegram</strong>, toqueu el botó <strong>Probar Telegram</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ HO HEU FET BÉ SI…</p>
        <p>…al Telegram, al xat de plsapobla, us arriba un missatge de prova com aquest.</p>
        <figure class="guia-captura guia-captura-movil"><img src="{{ \App\Support\Recurso::url('images/guias/b-tg-13b.jpg') }}" alt="Missatge de prova a Telegram" loading="lazy"></figure>
    </div>
    <p>Si no us arriba, comprovau que heu fet el pas 11 (enviar «hola» a plsapobla) i que el número del pas 12 és correcte.</p>
</x-guia-paso>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">Enhorabona! Ja ho teniu tot configurat.</p>
    <p>No ho haureu de tornar a fer. A partir d'ara, l'app us enviarà els avisos per Telegram.</p>
</div>
@endsection
