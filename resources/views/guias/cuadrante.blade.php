@extends('guias._guia')

@section('guia-titulo', 'Cómo consultar el cuadrante')
@section('guia-subtitulo', 'Tu cuadrante, el de toda la plantilla y qué significa cada letra')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Ver <strong>tus turnos</strong> de cada mes.</li>
        <li>Ver <strong>quién trabaja</strong> cualquier día.</li>
        <li>Apuntarte <strong>notas</strong> en un día de tu cuadrante.</li>
        <li><strong>Compartir</strong> tu cuadrante con la familia con un link y un PIN.</li>
        @if (\App\Services\CalendarioExternoService::activo())
            <li>Ver en él los eventos de tu calendario de Google o de Apple (<strong>Mis calendarios</strong>).</li>
            <li>Ver tus turnos en Google Calendar o en el calendario del iPhone.</li>
        @endif
        <li>Entender las letras y los colores, y descargarlo en PDF.</li>
    </ul>
</div>

<h2 class="guia-part">Tu cuadrante</h2>

<x-guia-paso numero="1" titulo="Toca «Mi cuadrante»" img="q01-inicio.png" alt="Inicio con los botones azules Mi cuadrante, Ver cuadrante completo, Cambios de turno y Turnos extra">
    <p>Arriba en la pantalla de <strong>Inicio</strong>, en azul porque son los que más se usan, están <strong>Mi cuadrante</strong> (solo tus turnos), <strong>Ver cuadrante completo</strong> (toda la plantilla), <strong>Cambios de turno</strong> y <strong>Turnos extra</strong>.</p>
    <p>Al entrar en la app también se abre directamente tu cuadrante. Si tienes algo por responder o por hacer (un cambio de turno,{{ \App\Services\HojaHorasExtraService::activa() ? ' una hoja de horas extra por enviar,' : '' }} turnos extra por ordenar, una solicitud por aprobar…), arriba te sale un aviso con lo que es y el botón <strong>Ver pendientes</strong>. En esa lista, <strong>Ver detalle</strong> abre cada solicitud entera, y <strong>← Volver</strong> te devuelve a la lista.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Cambia de mes" img="q02-mio.png" movil alt="Mi cuadrante en forma de calendario">
    <p>Sale como un calendario: cada día, la letra de tu turno. Hoy está remarcado.</p>
    <p>Con las flechas <strong>←</strong> y <strong>→</strong>, o eligiendo el mes en la lista, cambias de mes. En el móvil también puedes deslizar el calendario hacia la izquierda (mes siguiente) o hacia la derecha (mes anterior). Solo salen los años que tienen cuadrante creado: en el primer y en el último mes, la flecha queda desactivada.</p>
    <p>En <strong>Más ▾</strong>, con <strong>Descargar PDF</strong> lo descargas para imprimirlo o guardarlo, y con <strong>Plantilla</strong> ves el de toda la plantilla.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Toca un día para apuntar notas" img="q04-notas.png" movil alt="Día abierto de Mi cuadrante con Mis notas de este día">
    <p><strong>Toca cualquier día</strong> del calendario: si ese día tienes turno, primero salen, grandes y en azul, los botones <strong>Pedir cambio de turno</strong>, <strong>Pedir AP</strong> y <strong>Pedir permiso</strong>, con la fecha ya puesta (si todavía es pronto para pedir el AP de ese día, te dice a partir de cuándo podrás). Debajo, en <strong>Quién trabaja ese día</strong>, los números de quienes trabajan de día y de tarde; si trabajas tú, también sale el tuyo, con el contorno marcado. Al final, dentro de un recuadro azul con la marca ✎ y plegado, está <strong>Mis notas de este día</strong> (con cuántas tienes entre paréntesis): tócalo para abrirlo y ver, añadir o borrar notas. Desde el móvil es más rápido con el botón <strong>+ Nota</strong> de arriba: abre el día elegido (u hoy) con las notas abiertas y el cursor ya puesto para escribir.</p>
    <p>Escríbela en <strong>Añadir nota</strong> y toca <strong>Guardar nota</strong>. Puedes poner más de una el mismo día, y cada una se puede <strong>Editar</strong> o <strong>Borrar</strong>.</p>
    <p>Si marcas <strong>Recordármelo</strong>, elige cuántos días antes (<strong>Días antes</strong>, 0 = el mismo día) y a qué hora (<strong>A las</strong>). A partir de ese momento te sale un aviso arriba en <strong>Mi cuadrante</strong> con la nota, hasta que toques <strong>Entendido</strong>.</p>
    <p>Si tienes el rol de <strong>jefe de policía</strong> y no tienes cuadrante propio, el calendario sale vacío: toca un día y verás quién trabaja, de día y de tarde.</p>
    <p>Los días con notas llevan la marca <strong>✎</strong> en el calendario. Las notas son tuyas: no las ve nadie más.</p>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Compártelo con la familia" img="q05-compartir.png" movil alt="Recuadro Compartir mi cuadrante con el link y el PIN">
    <p>Toca <strong>Más ▾</strong> → <strong>Compartir</strong>, pon un PIN de 4 a 8 cifras y toca <strong>Generar link</strong>.</p>
    <p>Con <strong>Copiar link</strong> puedes enviarlo por WhatsApp a quien quieras (pareja, padres…). Envíale también el PIN: lo pide la primera vez que lo abre.</p>
    <p>Quien lo tenga ve tu calendario de cada mes, solo para consultar: sin tus notas ni datos de los compañeros.</p>
    <p>Cuando quieras, vuelve a abrirlo con <strong>Compartir</strong>: con <strong>Cambiar PIN</strong> lo cambias (habrá que ponerlo otra vez) y con <strong>Borrar link</strong> ya no puede abrirlo nadie.</p>
</x-guia-paso>

<h2 class="guia-part">El cuadrante de toda la plantilla</h2>

@if (\App\Services\CalendarioExternoService::activo())
<x-guia-paso numero="5" titulo="Ve en él tu calendario de Google o de Apple">
    <p>Si quieres, toca <strong>Más ▾</strong> → <strong>Mis calendarios</strong> para ver en tu cuadrante los eventos de tu Google Calendar o del calendario de Apple. Solo los ves tú, y se cambian en Google o en el iPhone.</p>
    <p><strong>Google Calendar:</strong> en el ordenador, en calendar.google.com, rueda ⚙️ → Configuración → tu calendario → Integrar el calendario, y copia la <strong>dirección secreta en formato iCal</strong> (acaba en <code>basic.ics</code>).</p>
    <p><strong>Calendario de Apple:</strong> en el iPhone, Calendario → Calendarios → la ⓘ del calendario → activa <strong>Calendario público</strong> y copia el enlace (empieza por <code>webcal://</code>).</p>
    <p>Pega el enlace en <strong>Enlace del calendario</strong> y toca <strong>Conectar</strong>. Los días con eventos llevan la marca <strong>C</strong>; al tocar el día, salen en <strong>De tus calendarios</strong>. Se actualizan solos cada media hora al abrir el cuadrante (si hay cambios, sale un aviso con <strong>Verlos</strong>), o con <strong>Actualizar ahora</strong>. Con <strong>Desconectar</strong> dejan de salir.</p>
    <p>No pases el enlace a nadie: quien lo tenga ve tu calendario.</p>
</x-guia-paso>

<x-guia-paso numero="6" titulo="Pon tu cuadrante en Google Calendar o en el iPhone" img="q06-calendario.png" movil alt="Enlace privado de Mi cuadrante con los pasos para Google Calendar y el iPhone">
    <p>También al revés: en <strong>Más ▾</strong> → <strong>Mis calendarios</strong>, en <strong>Ver mi cuadrante en Google Calendar o en el iPhone</strong>, toca <strong>Crear mi enlace</strong>. Se pone una sola vez.</p>
    <p><strong>Google Calendar:</strong> toca <strong>Copiar enlace</strong> y, en el ordenador, en calendar.google.com, ve a <strong>Otros calendarios</strong> → <strong>+</strong> → <strong>Desde URL</strong>, pégalo y toca <strong>Añadir calendario</strong>. Después sale también en la app del móvil.</p>
    <p><strong>iPhone:</strong> desde el propio iPhone, abre <strong>Ponerlo en el iPhone</strong>, toca <strong>Añadir al iPhone</strong> y acepta la suscripción.</p>
    <p>Salen tus turnos con las horas en el título (por ejemplo, «Turno de tarde 18:00–06:00»), tus turnos extra y tus ausencias (AP, vacaciones, permisos, bajas…). Los libres y tus notas no salen.</p>
    <p>Los turnos que acaban al día siguiente se dibujan solo hasta las 00:00, para que no ocupen dos días: la hora de verdad es la del título.</p>
    <p>Se actualiza solo, pero <strong>no al momento</strong>: Google y el iPhone deciden cuándo, y pueden tardar varias horas. Para un cambio de última hora, mira <strong>Mi cuadrante</strong>.</p>
    <p>No le des el enlace a nadie: no pide PIN. Con <strong>Borrar enlace</strong> deja de funcionar.</p>
</x-guia-paso>
@endif

<x-guia-paso numero="{{ \App\Services\CalendarioExternoService::activo() ? 7 : 5 }}" titulo="Toca «Ver cuadrante completo»" img="q03-mensual.png" movil alt="Cuadrante mensual de toda la plantilla">
    <p>Salen todos los agentes, por grupos, y todos los días del mes. En el móvil, desliza de lado para ver todos los días.</p>
    <p>Con <strong>Descargar PDF</strong> lo descargas en una sola hoja, con el mes arriba.</p>
    <p><strong>Toca un día</strong> para ver solo esa columna y quién trabaja. Tócalo otra vez para verlo todo.</p>
    <p><strong>Toca la casilla de un agente</strong> en un día para ver su turno: si es Día o Tarde, el horario, si es extra o si está ausente. Si ese día se ha <strong>cambiado a mano</strong>, te dice qué había <strong>antes</strong>, qué hay <strong>ahora</strong> y el motivo.</p>
    <p>Cuando alguien está de vacaciones, de baja, tiene un cambio de turno o un turno extra, ya sale reflejado aquí.</p>
</x-guia-paso>

<h2 class="guia-part">Qué significa cada letra</h2>
<table class="guia-estados">
    <tr><td>D</td><td>Día, de 06:00 a 18:00.</td></tr>
    <tr><td>T</td><td>Tarde (noche), de 18:00 a 06:00.</td></tr>
    <tr><td>L</td><td>Libre de ciclo.</td></tr>
    <tr><td>E · D* · T*</td><td>Turno extra: por horas (E), de día (D*) o de tarde (T*).</td></tr>
    <tr><td>D+E · E+T</td><td>Dos cosas el mismo día: un turno y unas horas extra. La casilla sale con los dos colores.</td></tr>
    <tr><td>V</td><td>Vacaciones.</td></tr>
    <tr><td>AP</td><td>Asuntos propios.</td></tr>
    <tr><td>DC</td><td>Día de compensación.</td></tr>
    <tr><td>B</td><td>Baja.</td></tr>
    <tr><td>P</td><td>Permiso.</td></tr>
    <tr><td>PT</td><td>Policía tutor.</td></tr>
    <tr><td>CP</td><td>Cap de Policia, en el cuadrante de toda la plantilla.</td></tr>
    <tr><td>◷</td><td>Ese día el turno tiene otro horario (cuadrante de toda la plantilla).</td></tr>
    <tr><td>Borde morado</td><td>El responsable del cuadrante ha cambiado ese día a mano (cuadrante de toda la plantilla).</td></tr>
    <tr><td>✎</td><td>Tienes una nota ese día (en <strong>Mi cuadrante</strong>).</td></tr>
    <tr><td>2/3</td><td>Abajo en el cuadrante de toda la plantilla: policías de servicio ese día y turno, y los mínimos.</td></tr>
    <tr><td>!</td><td>Ese turno tiene menos policías de los mínimos (solo lo ven los supervisores, el administrador y los responsables del cuadrante).</td></tr>
</table>
<p>La leyenda completa sale debajo del cuadrante; en <strong>Mi cuadrante</strong> está plegada para ganar espacio: toca <strong>Ver leyenda</strong> para abrirla. Si <strong>pasas el ratón por encima de un color o lo tocas</strong>, justo debajo te dice qué significa. Tócalo otra vez para ocultarlo.</p>
<p><strong>Puedes elegir tus colores</strong>: al lado de cada color de la leyenda hay un círculo; tócalo y elige el color que quieras (por ejemplo, el de los libres o el de las tardes). Se guarda solo y lo verás en <strong>Mi cuadrante</strong>, en el cuadrante general y en Inicio. Solo lo ves tú. Con <strong>Volver a los colores de siempre</strong> vuelven los de siempre.</p>

<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Si te cambian un día</p>
    <p class="mb-0">Si el administrador o un responsable del cuadrante te cambia a mano un día de hoy en adelante, te llega un aviso con lo que tenías y lo que tienes ahora.</p>
</div>

@if (\App\Http\Controllers\GuiaController::visible('cambio-de-turno'))
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">¿Y si quiero cambiar un turno?</p>
    <p class="mb-0">Mira la guía <a href="{{ route('guias.show', 'cambio-de-turno') }}">Cómo pedir un cambio de turno</a>.</p>
</div>
@endif
@endsection
