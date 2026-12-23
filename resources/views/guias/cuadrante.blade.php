@extends('guias._guia')

@section('guia-titulo', 'Com consultar el quadrant')
@section('guia-subtitulo', 'El vostre quadrant, el de tota la plantilla i què vol dir cada lletra')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Què aconseguireu amb aquesta guia</p>
    <ul class="mb-0">
        <li>Veure <strong>els vostres torns</strong> de cada mes.</li>
        <li>Veure <strong>qui treballa</strong> qualsevol dia.</li>
        <li>Apuntar-vos <strong>notes</strong> en un dia del vostre quadrant.</li>
        <li><strong>Compartir</strong> el vostre quadrant amb la família amb un link i un PIN.</li>
        @if (\App\Services\CalendarioExternoService::activo())
            <li>Veure-hi els esdeveniments del vostre calendari de Google o d'Apple (<strong>Mis calendarios</strong>).</li>
        @endif
        <li>Entendre les lletres i els colors, i descarregar-lo en PDF.</li>
    </ul>
</div>

<h2 class="guia-part">El vostre quadrant</h2>

<x-guia-paso numero="1" titulo="Toqueu «Mi cuadrante»" img="q01-inicio.png" alt="Inici amb els botons blaus Mi cuadrante, Ver cuadrante completo i Cambios de turno">
    <p>A dalt de la pantalla d'<strong>Inicio</strong>, en blau perquè són els que més s'usen, hi ha <strong>Mi cuadrante</strong> (només els vostres torns), <strong>Ver cuadrante completo</strong> (tota la plantilla) i <strong>Cambios de turno</strong>.</p>
    <p>En entrar a l'app també s'obre directament el vostre quadrant.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Canviau de mes" img="q02-mio.png" movil alt="Mi cuadrante en forma de calendari">
    <p>Surt com un calendari: cada dia, la lletra del vostre torn. Avui està remarcat.</p>
    <p>Amb les fletxes <strong>←</strong> i <strong>→</strong>, o triant el mes a la llista, canviau de mes. Al mòbil també podeu lliscar el calendari cap a l'esquerra (mes següent) o cap a la dreta (mes anterior). Només surten els anys que tenen quadrant creat: al primer i al darrer mes, la fletxa queda desactivada.</p>
    <p>A <strong>Más ▾</strong>, amb <strong>Descargar PDF</strong> el descarregau per imprimir-lo o guardar-lo, i amb <strong>Plantilla</strong> veieu el de tota la plantilla.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Toqueu un dia per apuntar-hi notes" img="q04-notas.png" movil alt="Dia obert de Mi cuadrante amb Mis notas de este día">
    <p><strong>Toqueu qualsevol dia</strong> del calendari: primer surt, gros i en blau, el botó <strong>Pedir cambio de turno</strong>. Davall, a <strong>Quién trabaja ese día</strong>, els números de qui treballa de dia i de tarda; si hi treballau, també hi surt el vostre, amb el contorn marcat. Al final, dins un requadre blau amb la marca ✎ i plegat, hi ha <strong>Mis notas de este día</strong> (amb quantes en teniu entre parèntesis): toqueu-lo per obrir-lo i veure, afegir o esborrar notes. Des del mòbil és més ràpid amb el botó <strong>+ Nota</strong> de dalt: obre el dia triat (o avui) amb les notes obertes i el cursor ja posat per escriure.</p>
    <p>Escriviu-la a <strong>Añadir nota</strong> i toqueu <strong>Guardar nota</strong>. Podeu posar-ne més d'una el mateix dia, i cada una es pot <strong>Editar</strong> o <strong>Borrar</strong>.</p>
    <p>Si marcau <strong>Recordármelo</strong>, triau quants dies abans (<strong>Días antes</strong>, 0 = el mateix dia) i a quina hora (<strong>A las</strong>). A partir d'aquell moment us surt un avís a dalt de <strong>Mi cuadrante</strong> amb la nota, fins que toqueu <strong>Entendido</strong>.</p>
    <p>Si teniu el rol de <strong>cap de policia</strong> i no teniu quadrant propi, el calendari surt buit: toqueu un dia i veureu qui treballa, de dia i de tarda.</p>
    <p>Els dies amb notes duen la marca <strong>✎</strong> al calendari. Les notes són vostres: no les veu ningú més.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Compartiu-lo amb la família" img="q05-compartir.png" movil alt="Requadre Compartir mi cuadrante amb el link i el PIN">
    <p>Toqueu <strong>Más ▾</strong> → <strong>Compartir</strong>, posau un PIN de 4 a 8 xifres i toqueu <strong>Generar link</strong>.</p>
    <p>Amb <strong>Copiar link</strong> el podeu enviar per WhatsApp a qui vulgueu (parella, pares…). Enviau-li també el PIN: el demana la primera vegada que l'obre.</p>
    <p>Qui el tengui veu el vostre calendari de cada mes, només per consultar: sense les vostres notes ni dades dels companys.</p>
    <p>Quan vulgueu, el tornau a obrir amb <strong>Compartir</strong>: amb <strong>Cambiar PIN</strong> el canviau (s'haurà de tornar a posar) i amb <strong>Borrar link</strong> ja no el pot obrir ningú.</p>
</x-guia-paso>

<h2 class="guia-part">El quadrant de tota la plantilla</h2>

@if (\App\Services\CalendarioExternoService::activo())
<x-guia-paso numero="5" titulo="Vegeu-hi el vostre calendari de Google o d'Apple">
    <p>Si voleu, toqueu <strong>Más ▾</strong> → <strong>Mis calendarios</strong> per veure al vostre quadrant els esdeveniments del vostre Google Calendar o del calendari d'Apple. Només els veis vosaltres, i es canvien a Google o a l'iPhone.</p>
    <p><strong>Google Calendar:</strong> a l'ordinador, a calendar.google.com, roda ⚙️ → Configuració → el vostre calendari → Integra el calendari, i copiau l'<strong>adreça secreta en format iCal</strong> (acaba en <code>basic.ics</code>).</p>
    <p><strong>Calendari d'Apple:</strong> a l'iPhone, Calendari → Calendaris → la ⓘ del calendari → activau <strong>Calendari públic</strong> i copiau l'enllaç (comença per <code>webcal://</code>).</p>
    <p>Aferrau l'enllaç a <strong>Enlace del calendario</strong> i toqueu <strong>Conectar</strong>. Els dies amb esdeveniments duen la marca <strong>C</strong>; en tocar el dia, surten a <strong>De tus calendarios</strong>. S'actualitzen tots sols cada mitja hora en obrir el quadrant (si hi ha canvis, surt un avís amb <strong>Verlos</strong>), o amb <strong>Actualizar ahora</strong>. Amb <strong>Desconectar</strong> deixen de sortir.</p>
    <p>No passeu l'enllaç a ningú: qui el tengui veu el vostre calendari.</p>
</x-guia-paso>
@endif

<x-guia-paso numero="{{ \App\Services\CalendarioExternoService::activo() ? 6 : 5 }}" titulo="Toqueu «Ver cuadrante completo»" img="q03-mensual.png" movil alt="Quadrant mensual de tota la plantilla">
    <p>Surten tots els agents, per grups, i tots els dies del mes. Al mòbil, llisqueu de costat per veure tots els dies.</p>
    <p>Amb <strong>Descargar PDF</strong> el descarregau en un sol full, amb el mes a dalt.</p>
    <p><strong>Toqueu un dia</strong> per veure només aquella columna i qui treballa. Tornau-lo a tocar per veure-ho tot.</p>
    <p>Quan algú està de vacances, de baixa, té un canvi de torn o un torn extra, ja surt reflectit aquí.</p>
</x-guia-paso>

<h2 class="guia-part">Què vol dir cada lletra</h2>
<table class="guia-estados">
    <tr><td>D</td><td>Dia, de 06:00 a 18:00.</td></tr>
    <tr><td>T</td><td>Tarda (nit), de 18:00 a 06:00.</td></tr>
    <tr><td>L</td><td>Lliure de cicle.</td></tr>
    <tr><td>E · D*</td><td>Torn extra (per hores o de dia/tarda).</td></tr>
    <tr><td>D+E · E+T</td><td>Un torn i unes hores extra el mateix dia.</td></tr>
    <tr><td>V</td><td>Vacances.</td></tr>
    <tr><td>AP</td><td>Assumptes propis.</td></tr>
    <tr><td>DC</td><td>Dia de compensació.</td></tr>
    <tr><td>B</td><td>Baixa.</td></tr>
    <tr><td>2/3</td><td>A baix del quadrant de tota la plantilla: policies de servei aquell dia i torn, i els mínims.</td></tr>
    <tr><td>!</td><td>Aquell torn té menys policies dels mínims (només ho veuen els supervisors, l'administrador i els responsables del quadrant).</td></tr>
</table>
<p>La llegenda completa surt davall del quadrant; a <strong>Mi cuadrante</strong> està plegada per guanyar espai: toqueu <strong>Ver leyenda</strong> per obrir-la. Si <strong>passau el ratolí per damunt d'un color o el tocau</strong>, just davall us diu què vol dir. Tornau-lo a tocar per amagar-ho.</p>
<p><strong>Podeu triar els vostres colors</strong>: al costat de cada color de la llegenda hi ha un cercle; tocau-lo i triau el color que vulgueu (per exemple, el dels lliures o el de les tardes). Es guarda tot sol i el veureu a <strong>Mi cuadrante</strong>, al quadrant general i a l'Inici. Només el veis vosaltres. Amb <strong>Volver a los colores de siempre</strong> tornen els colors de sempre.</p>

@if (\App\Http\Controllers\GuiaController::visible('cambio-de-turno'))
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">I si vull canviar un torn?</p>
    <p class="mb-0">Mirau la guia <a href="{{ route('guias.show', 'cambio-de-turno') }}">Com demanar un canvi de torn</a>.</p>
</div>
@endif
@endsection
