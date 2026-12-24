@extends('guias._guia')

@section('guia-titulo', 'Las notificaciones')
@section('guia-subtitulo', 'Los avisos de la app, los mensajes generales y qué avisos quieres recibir')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Ver los <strong>avisos</strong> que te envía la app (aprobaciones, turnos extra, órdenes…).</li>
        <li>Marcarlos como leídos y borrar los viejos.</li>
        <li>Elegir <strong>qué avisos quieres recibir</strong>, en la app y por Telegram.</li>
        <li>Entender los <strong>mensajes generales</strong> de la administración.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
        <li>Para recibir avisos por Telegram, primero lo tienes que configurar: lo explica la guía <a href="{{ route('guias.show', 'pasos-basicos') }}">Pasos básicos</a>.</li>
    </ol>
</div>

<h2 class="guia-part">Ver los avisos</h2>

<x-guia-paso numero="1" titulo="La campana de arriba" img="n02-campana.png" alt="Campana de notificaciones con el número de avisos sin leer">
    <p>Arriba en cualquier pantalla hay una <strong>campana</strong>. El número rojo es cuántos avisos tienes <strong>sin leer</strong>.</p>
    <p>Tócala para abrir <strong>Mis notificaciones</strong>. También llegas desde <strong>Inicio → Mi cuenta → Mis notificaciones</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="El panel de Inicio" img="n06-panel.png" alt="Panel Ver mis notificaciones desplegado en Inicio">
    <p>Si tienes alguna sin leer, arriba en <strong>Inicio</strong> también sale <strong>Ver mis notificaciones</strong>. Tócalo para desplegarlo: son las mismas de la campana. Toca un aviso para abrirlo o pulsa <strong>Marcar como leída</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="3" titulo="La lista de avisos" img="n03-lista.png" movil alt="Lista Mis notificaciones con filtros">
    <p>Los avisos salen agrupados por día, los más nuevos arriba. Los que no has leído llevan la marca <strong>Nueva</strong>.</p>
    <p><strong>Toca un aviso</strong> para ir a la pantalla donde está lo que te explica (por ejemplo, tu solicitud de vacaciones). Al abrirlo, queda leído.</p>
    <p>Con <strong>Sin leer</strong> ves solo los que no has leído, y con los botones de cada tipo (Vacaciones, Turnos extra…) los filtras por tema.</p>
    <p><strong>Marcar todo leído</strong> los marca todos como leídos, y <strong>Borrar leídas</strong> borra los que ya has leído.</p>
</x-guia-paso>

<h2 class="guia-part">Elegir qué avisos quieres recibir</h2>

<x-guia-paso numero="4" titulo="«Qué avisos quiero recibir»" img="n04-preferencias.png" movil alt="Tabla de preferencias de avisos con las columnas App y Telegram">
    <p>Debajo de la lista está el cuadro <strong>Qué avisos quiero recibir</strong>. Por defecto lo recibes <strong>todo</strong>.</p>
    <p>Hay una fila para cada tema y dos columnas: <strong>App</strong> (la campana) y <strong>Telegram</strong>. Desmarca lo que no quieras recibir.</p>
    <p>Si desmarcas <strong>Recibir avisos en la aplicación</strong>, no recibirás ninguno en la campana.</p>
    <p>Toca <strong>Guardar preferencias</strong>.</p>
</x-guia-paso>

<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Las convocatorias de turnos extra llegan siempre</p>
    <p class="mb-0">Las convocatorias de turnos extra llegan por Telegram a toda la plantilla aunque desmarques este tipo.</p>
</div>

<h2 class="guia-part">Los mensajes generales</h2>

<x-guia-paso numero="5" titulo="Léelo y toca «Marcar como leído»" img="n05-mensaje-general.png" alt="Mensaje general en una ventana con el botón Marcar como leído">
    <p>Cuando la administración publica un aviso para toda la plantilla, te sale <strong>en una ventana encima de cualquier pantalla</strong> y no puedes hacer nada más hasta que lo marcas como leído. También le sale a quien lo ha escrito.</p>
    <p>Si lo modifican antes de que lo leas, verás directamente el texto nuevo.</p>
    <p>Toca <strong>Marcar como leído</strong> y ya no te volverá a salir. Si tienes más de uno sin leer, salen de uno en uno (abajo te dice cuántos tienes): al tocar <strong>Marcar como leído</strong> sale el siguiente. La administración ve quién lo ha leído y cuándo, y te lo puede volver a mostrar (te volverá a salir hasta que toques otra vez <strong>Marcar como leído</strong>).</p>
</x-guia-paso>
@endsection
