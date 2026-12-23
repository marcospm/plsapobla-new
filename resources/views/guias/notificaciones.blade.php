@extends('guias._guia')

@section('guia-titulo', 'Les notificacions')
@section('guia-subtitulo', 'Els avisos de l\'app, els missatges generals i quins avisos voleu rebre')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Veure els <strong>avisos</strong> que us envia l'app (aprovacions, torns extra, ordres…).</li>
        <li>Marcar-los com a llegits i esborrar els vells.</li>
        <li>Triar <strong>quins avisos voleu rebre</strong>, a l'app i per Telegram.</li>
        <li>Entendre els <strong>missatges generals</strong> de l'administració.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Com s'usa aquesta guia</p>
    <ol class="mb-0">
        <li>A cada foto, el que heu de tocar està <span class="guia-rojo">marcat en vermell</span>.</li>
        <li>Per rebre avisos per Telegram, primer l'heu de configurar: ho explica la guia <a href="{{ route('guias.show', 'pasos-basicos') }}">Passos bàsics</a>.</li>
    </ol>
</div>

<h2 class="guia-part">Veure els avisos</h2>

<x-guia-paso numero="1" titulo="La campana de dalt" img="n02-campana.png" alt="Campana de notificacions amb el número d'avisos sense llegir">
    <p>A dalt de qualsevol pantalla hi ha una <strong>campana</strong>. El número vermell és quants avisos teniu <strong>sense llegir</strong>.</p>
    <p>Toqueu-la per obrir <strong>Mis notificaciones</strong>. També hi arribau des d'<strong>Inicio → Mi cuenta → Mis notificaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="El plafó d'Inicio" img="n06-panel.png" alt="Plafó Ver mis notificaciones desplegat a Inicio">
    <p>Si en teniu cap sense llegir, a dalt d'<strong>Inicio</strong> també surt <strong>Ver mis notificaciones</strong>. Tocau-ho per desplegar-ho: són les mateixes de la campana. Tocau un avís per obrir-lo o pitjau <strong>Marcar como leída</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="La llista d'avisos" img="n03-lista.png" movil alt="Llista Mis notificaciones amb filtres">
    <p>Els avisos surten agrupats per dia, els més nous a dalt. Els que no heu llegit duen la marca <strong>Nueva</strong>.</p>
    <p><strong>Toqueu un avís</strong> per anar a la pantalla on hi ha allò que us explica (per exemple, la vostra sol·licitud de vacances). En obrir-lo, queda llegit.</p>
    <p>Amb <strong>Sin leer</strong> veieu només els que no heu llegit, i amb els botons de cada tipus (Vacaciones, Turnos extra…) els filtrau per tema.</p>
    <p><strong>Marcar todo leído</strong> els marca tots com a llegits, i <strong>Borrar leídas</strong> esborra els que ja heu llegit.</p>
</x-guia-paso>

<h2 class="guia-part">Triar quins avisos voleu rebre</h2>

<x-guia-paso numero="4" titulo="«Qué avisos quiero recibir»" img="n04-preferencias.png" movil alt="Taula de preferències d'avisos amb les columnes App i Telegram">
    <p>Davall de la llista hi ha el quadre <strong>Qué avisos quiero recibir</strong>. Per defecte ho rebeu <strong>tot</strong>.</p>
    <p>Hi ha una fila per a cada tema i dues columnes: <strong>App</strong> (la campana) i <strong>Telegram</strong>. Desmarcau el que no vulgueu rebre.</p>
    <p>Si desmarcau <strong>Recibir avisos en la aplicación</strong>, no en rebreu cap a la campana.</p>
    <p>Toqueu <strong>Guardar preferencias</strong>.</p>
</x-guia-paso>

<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Les convocatòries de torns extra arriben sempre</p>
    <p class="mb-0">Les convocatòries de torns extra arriben per Telegram a tota la plantilla encara que desmarqueu aquest tipus.</p>
</div>

<h2 class="guia-part">Els missatges generals</h2>

<x-guia-paso numero="5" titulo="Llegiu-lo i toqueu «Marcar como leído»" img="n05-mensaje-general.png" alt="Missatge general en una finestra amb el botó Marcar como leído">
    <p>Quan l'administració publica un avís per a tota la plantilla, us surt <strong>en una finestra al damunt de qualsevol pantalla</strong> i no podeu fer res més fins que el marcau com a llegit. També li surt a qui l'ha escrit.</p>
    <p>Si el modifiquen abans que el llegiu, veureu directament el text nou.</p>
    <p>Toqueu <strong>Marcar como leído</strong> i ja no us tornarà a sortir. Si en teniu més d'un sense llegir, surten d'un en un (a baix us diu quants en teniu): en tocar <strong>Marcar como leído</strong> surt el següent. L'administració veu qui l'ha llegit i quan, i us el pot tornar a mostrar (us tornarà a sortir fins que torneu a tocar <strong>Marcar como leído</strong>).</p>
</x-guia-paso>
@endsection
