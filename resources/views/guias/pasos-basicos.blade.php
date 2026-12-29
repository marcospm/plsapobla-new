@extends('guias._guia')

@section('guia-titulo', 'Guía fácil, paso a paso')
@section('guia-subtitulo', 'Entrar en la app de la Policía Local de Sa Pobla, configurar tu perfil y activar los avisos')

@section('guia')
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Qué conseguirás con esta guía</p>
    <ul class="mb-0">
        <li>Entrar en la app nueva: <strong>policialocalsapobla.es</strong></li>
        <li>Poner tu <strong>email</strong>, para poder recuperar la contraseña si la olvidas.</li>
        <li>Poner tu <strong>fecha de antigüedad</strong>.</li>
        <li>Tener la app (y, si quieres, la vista directa del cuadrante) como un icono en el móvil.</li>
        <li>Recibir los <strong>avisos en el teléfono</strong>, como los de cualquier app.</li>
    </ul>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Cómo se usa esta guía</p>
    <ol class="mb-0">
        <li>Sigue los pasos en orden.</li>
        <li>En cada foto, lo que tienes que tocar está <span class="guia-rojo">marcado en rojo</span>.</li>
        <li>Si tienes cualquier problema o duda, contacta con <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</li>
    </ol>
</div>

<h2 class="guia-part">Antes de empezar</h2>
<div class="guia-caja guia-alerta text-center">
    <p class="guia-caja-titulo">Dirección de la app</p>
    <p style="font-size:1.25rem;font-weight:700">policialocalsapobla.es</p>
</div>
<p>Solo necesitas tu <strong>móvil</strong>. Comprueba que:</p>
<ul>
    <li>Tienes <strong>internet</strong> en el móvil (datos móviles o wifi).</li>
    <li>Sabes qué <strong>email</strong> quieres poner (uno que mires a menudo).</li>
</ul>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Tus datos para entrar en la app</p>
    <p class="mb-1">Dirección de la app: <strong>policialocalsapobla.es</strong></p>
    <p class="mb-1">Número de CP interno: <strong>tu número interno</strong> (por ejemplo: <strong>50</strong>)</p>
    <p>Contraseña: <strong>la misma que en la app anterior</strong>. Si no la habías cambiado, es tu número + sapobla, todo junto y en minúsculas (por ejemplo: <strong>50sapobla</strong>).</p>
</div>
<ul class="guia-indice">
    <li><a href="#part-1">Parte 1 · Entrar en la app y poner el email y la antigüedad</a></li>
    <li><a href="#part-2">Parte 2 · Poner la app en la pantalla del móvil</a></li>
    <li><a href="#part-3">Parte 3 · Activar las notificaciones en el teléfono</a></li>
</ul>
<p>La configuración <strong>solo hay que hacerla una vez</strong>: 5 pasos para entrar y poner los datos (parte 1) poner el icono en el móvil (parte 2) y activar las notificaciones (parte 3).</p>

<h2 class="guia-part" id="part-1">Parte 1 · Entrar en la app y poner el email y la antigüedad</h2>
<p>Primero entrarás en la app nueva y pondrás tu <strong>email</strong> y tu <strong>fecha de antigüedad</strong>.</p>

<x-guia-paso numero="1" titulo="Entra en policialocalsapobla.es" img="b01-login.jpg" alt="Pantalla de iniciar sesión">
    <p>Abre la dirección <strong>policialocalsapobla.es</strong> en el navegador del móvil.</p>
    <p><strong>Número de CP interno</strong>: tu número interno (ej.: 50).</p>
    <p><strong>Contraseña</strong>: la misma de la app anterior (si no la habías cambiado: número + sapobla, ej.: 50sapobla).</p>
    <p>Toca el botón azul <strong>Continuar</strong>.</p>
</x-guia-paso>

<x-guia-paso numero="2" titulo="Si te lo pide, escribe el código del correo" img="b02-codigo.png" alt="Pantalla para escribir el código del correo">
    <p>Por seguridad, al entrar desde un móvil u ordenador nuevo la app puede enviarte un <strong>código por correo</strong>. Si no te lo pide, pasa al paso 3.</p>
    <p>Abre tu correo, copia el código en <strong>Código del correo</strong> y toca el botón azul <strong>Entrar</strong>. Caduca en 10 minutos.</p>
    <p>Si no te llega, mira en la carpeta de <strong>spam</strong> o toca <strong>Enviar otro código</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">Bueno es saberlo</p>
        <p>En este móvil <strong>no te lo volverá a pedir en un tiempo</strong> (normalmente, 30 días). Si alguna vez te lo pide antes, es por seguridad: escribe el código nuevo.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="3" titulo="Toca tu número (Perfil)">
    <p>Ya estás dentro de la app.</p>
    <p>En la barra azul de arriba, toca el botón con el <strong>icono de persona y tu número</strong> (marcado en rojo). Se abrirá <strong>Mi perfil</strong>.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b03-barra.jpg') }}" alt="Barra de arriba con el botón del perfil" loading="lazy"></figure>
</x-guia-paso>

<x-guia-paso numero="4" titulo="Escribe tu email y guárdalo" img="b04-email.jpg" alt="Apartado Email de Mi perfil">
    <p>En <strong>Mi perfil</strong>, busca el apartado <strong>Email</strong>.</p>
    <p>Escribe tu <strong>email</strong> y toca el botón <strong>Guardar email</strong>.</p>
    <div class="guia-caja guia-info">
        <p class="guia-caja-titulo">¿Por qué es necesario?</p>
        <p>Si un día olvidas la contraseña, la app te dejará recuperarla <strong>solo por email</strong>. Sin email no podrás recuperarla por tu cuenta.</p>
        <p>También es donde te llega el <strong>código para entrar</strong> desde un móvil u ordenador nuevo.</p>
    </div>
</x-guia-paso>

<x-guia-paso numero="5" titulo="Pon tu fecha de antigüedad y guárdala" img="b05-antiguedad.jpg" alt="Apartado Fecha de antigüedad">
    <p>Más abajo está el apartado <strong>Fecha de antigüedad</strong>.</p>
    <p>Pon el <strong>mes y el año</strong> en que entraste. El día no importa: puedes poner <strong>1</strong> (por ejemplo, 01/01/2026).</p>
    <p>Toca el botón <strong>Guardar antigüedad</strong> y confírmalo.</p>
    <p><strong>Revísala bien antes de guardar:</strong> solo puedes ponerla <strong>una vez</strong>. Después ya no podrás cambiarla tú; si está mal, pide al administrador o a un responsable del cuadrante que la corrija.</p>
</x-guia-paso>

<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">IMPORTANTE</p>
    <p>Cada apartado tiene <strong>su propio botón de guardar</strong>: <strong>Guardar email</strong> (paso 4) y <strong>Guardar antigüedad</strong> (paso 5). Toca los dos.</p>
    <p>Mientras te falte el email o la antigüedad, arriba en la app y en <strong>Mi perfil</strong> te saldrá un aviso que te lo recuerda.</p>
</div>
<div class="guia-caja guia-info" id="volver-atras">
    <p class="guia-caja-titulo">Para volver atrás</p>
    <p>En la barra azul, arriba a la izquierda, hay una <strong>flecha</strong> en todas las pantallas menos en Inicio: te lleva a la pantalla en la que estabas. El botón <strong>← Volver</strong> hace lo mismo.</p>
</div>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Recomendado: cambia la contraseña</p>
    <p>Si todavía usas la contraseña inicial (número + sapobla), te recomendamos que la cambies por una tuya.</p>
    <p>En <strong>Mi perfil</strong>, al final del todo, está el apartado <strong>Cambiar contraseña</strong>:</p>
    <ul>
        <li><strong>Contraseña actual</strong>: la que usas ahora.</li>
        <li><strong>Nueva contraseña</strong> y <strong>Repetir nueva contraseña</strong>: la nueva, dos veces (mínimo 8 caracteres).</li>
    </ul>
    <p>Toca el botón <strong>Cambiar contraseña</strong>. Si un día la olvidas, podrás recuperarla con el email del paso 4.</p>
</div>
<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">✔ Ya puedes usar la app</p>
    <p>Con esto ya lo tienes todo para usar la app.</p>
</div>

<x-guia-paso numero="?" etiqueta="SI OLVIDAS LA CONTRASEÑA" titulo="Toca «¿Has olvidado tu contraseña?»" img="b06-olvidada.jpg" alt="Enlace ¿Has olvidado tu contraseña?">
    <p>En la pantalla de entrar, toca <strong>¿Has olvidado tu contraseña?</strong>.</p>
    <p>Escribe el email que guardaste en el <strong>paso 4</strong> y sigue las instrucciones que te llegarán al correo.</p>
    <p>Si no pusiste email, contacta con <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>.</p>
</x-guia-paso>

<h2 class="guia-part" id="part-2">Parte 2 · Poner la app en la pantalla del móvil</h2>
<p>Así tendrás la app como un icono más en el móvil y no tendrás que escribir la dirección cada vez. <strong>Solo hay que hacerlo una vez.</strong></p>
<p><strong>Si tenías el icono de la app antigua</strong>, bórralo: ya no funciona.</p>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Nota sobre las fotos</p>
    <p>En las capturas de esta parte se ve la dirección antigua (<strong>plsapobla.netlify.app</strong>). Esa dirección <strong>ya no se usa</strong>: hemos reutilizado las imágenes para hacer la guía. Tú tienes que abrir <strong>policialocalsapobla.es</strong>. Los pasos son exactamente los mismos.</p>
</div>
<div class="guia-caja guia-info">
    <p class="guia-caja-titulo">Dos iconos posibles</p>
    <p>Puedes poner <strong>dos iconos diferentes</strong> en la pantalla del móvil, según lo que quieras. Los pasos para añadirlos son los mismos (iPhone o Android, a continuación); solo cambia la dirección que abres:</p>
    <p class="mb-1"><strong>1. La app completa</strong>: <strong>policialocalsapobla.es</strong></p>
    <p>Para hacerlo todo (perfil, cuadrante, permisos…). Hay que iniciar sesión.</p>
    <p class="mb-1"><strong>2. Vista directa del cuadrante</strong>: <strong>policialocalsapobla.es/vista</strong></p>
    <p>Para consultar rápidamente el cuadrante del mes <strong>sin iniciar sesión</strong>, con un <strong>PIN</strong>. Es la misma página que ves en la app en Cuadrante mensual y se actualiza sola cada minuto.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b07-vista.png') }}" alt="Vista directa del cuadrante" loading="lazy"></figure>
    <p class="text-muted texto-peq">Así se ve la vista directa del cuadrante (policialocalsapobla.es/vista).</p>
</div>
<div class="guia-caja guia-nota" id="pin-vista">
    <p class="guia-caja-titulo">La vista directa pide un PIN</p>
    <p>Al abrir <strong>policialocalsapobla.es/vista</strong> te pedirá un <strong>PIN</strong>. Escríbelo y toca <strong>Ver cuadrante</strong>. En el mismo móvil <strong>no te lo volverá a pedir en 12 horas</strong>.</p>
    <p>El PIN se lo tienes que pedir a <strong>David Uribe</strong> o <strong>Marcos Pacheco</strong>. Si ya has iniciado sesión en la app, no hace falta ponerlo.</p>
    @if (\App\Http\Controllers\GuiaController::visible('otros'))
        <p>Con el mismo PIN puedes ver las <strong>farmacias de guardia</strong> en <strong>policialocalsapobla.es/farmacias</strong>. También puedes ponerla como icono.</p>
    @endif
</div>

<h3 class="guia-sub">Si tienes iPhone</h3>
<x-guia-paso numero="1" titulo="Toca el botón de compartir" img="b-ios-1.jpg" alt="Botón de compartir en el iPhone" movil>
    <p>Abre en el navegador la dirección que quieras poner como icono (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>Arriba, al lado de la dirección, toca el <strong>botón de compartir</strong> (un cuadrado con una flecha hacia arriba).</p>
    <p>(Si usas Safari, ese botón está <strong>abajo</strong> en la pantalla.)</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toca «Ver más»" img="b-ios-2.jpg" alt="Menú de compartir con Ver más" movil>
    <p>Se abrirá un menú.</p>
    <p>Abajo a la derecha, toca <strong>Ver más</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toca «Añadir a pantalla de inicio»" img="b-ios-3.jpg" alt="Opción Añadir a pantalla de inicio" movil>
    <p>En la lista, toca <strong>Añadir a pantalla de inicio</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toca «Añadir»">
    <p>Arriba a la derecha, toca <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en la pantalla de tu móvil aparece un <strong>icono nuevo de la Policía Local</strong>. A partir de ahora, tócalo para entrar en la app.</p>
    </div>
</x-guia-paso>

<h3 class="guia-sub">Si tienes Android</h3>
<x-guia-paso numero="1" titulo="Toca los tres puntos ⋮" img="b-and-1.jpg" alt="Menú de tres puntos en Chrome" movil>
    <p>Abre con el navegador <strong>Chrome</strong> la dirección que quieras poner como icono (<strong>policialocalsapobla.es</strong> o <strong>policialocalsapobla.es/vista</strong>).</p>
    <p>Arriba a la derecha, toca los <strong>tres puntos ⋮</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toca «Instalar y crear acceso directo»" img="b-and-2.jpg" alt="Opción Instalar y crear acceso directo" movil>
    <p>Se abrirá un menú.</p>
    <p>Toca <strong>Instalar y crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toca «Crear acceso directo»" img="b-and-3.jpg" alt="Opción Crear acceso directo" movil>
    <p>Abajo saldrán dos opciones.</p>
    <p>Toca <strong>Crear acceso directo</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Toca «Añadir»" img="b-and-4.jpg" alt="Botón Añadir con el nombre de la app" movil>
    <p>Saldrá el nombre <strong>Policia Local de Sa Pobla</strong>.</p>
    <p>Toca <strong>Añadir</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="5" titulo="Toca «Añadir» otra vez" img="b-and-5.jpg" alt="Confirmación Añadir" movil>
    <p>El móvil te pide confirmación.</p>
    <p>Toca <strong>Añadir</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en la pantalla de tu móvil aparece un <strong>icono nuevo de la Policía Local</strong>. A partir de ahora, tócalo para entrar en la app.</p>
    </div>
</x-guia-paso>

<h2 class="guia-part" id="part-3">Parte 3 · Activar las notificaciones en el teléfono</h2>
<p>Así te saltan los avisos en el teléfono (te aprueban unas vacaciones, sale un turno extra, tienes que rellenar una hoja…), <strong>aunque tengas la app cerrada</strong>. Si no lo activas, solo los verás en la campana al entrar en la app.</p>
<div class="guia-caja guia-nota">
    <p class="guia-caja-titulo">Si tienes iPhone</p>
    <p>Haz antes la <a href="#part-2">parte 2</a> con la <strong>app completa</strong> y ábrela <strong>desde ese icono</strong>: desde el navegador no se pueden activar. Hace falta iOS 16.4 o posterior.</p>
    <p class="mb-0">Si ya tenías el icono y no te sale el botón del paso 2, bórralo y vuelve a ponerlo.</p>
</div>

<x-guia-paso numero="1" titulo="Entra en «Mi perfil»">
    <p>Abre la app y, en la barra azul de arriba, toca el botón con el <strong>icono de persona y tu número</strong>.</p>
    <figure class="guia-captura"><img src="{{ \App\Support\Recurso::url('images/guias/b03-barra.jpg') }}" alt="Barra de arriba con el botón del perfil" loading="lazy"></figure>
</x-guia-paso>
<x-guia-paso numero="2" titulo="Toca «Activar en este móvil»" img="n07-activar-movil.png" movil alt="Apartado Avisos en el móvil con el botón Activar en este móvil">
    <p>Busca el apartado <strong>Avisos en el móvil</strong>.</p>
    <p>Toca <strong>Activar en este móvil</strong>.</p>
</x-guia-paso>
<x-guia-paso numero="3" titulo="Toca «Permitir»">
    <p>El teléfono te pregunta si dejas que la app te envíe notificaciones. Toca <strong>Permitir</strong>.</p>
    <p>Si en su lugar te dice que <strong>tienes bloqueados los avisos</strong>, permítelos en los ajustes del teléfono o del navegador y vuelve a abrir la página.</p>
</x-guia-paso>
<x-guia-paso numero="4" titulo="Haz la prueba" img="n08-probar-movil.png" movil alt="Botón Probar en 1 minuto">
    <p>Toca <strong>Probar en 1 minuto</strong> y <strong>bloquea el teléfono</strong>.</p>
    <div class="guia-caja guia-ok">
        <p class="guia-caja-titulo">✔ LO HAS HECHO BIEN SI…</p>
        <p>…en menos de un minuto te llega un <strong>aviso de prueba</strong>.</p>
    </div>
</x-guia-paso>
<div class="guia-caja guia-alerta">
    <p class="guia-caja-titulo">Hazlo solo en tu teléfono</p>
    <p class="mb-0">El texto de los avisos se puede ver con el teléfono bloqueado y te siguen llegando aunque cierres la sesión. No lo actives en un teléfono compartido.</p>
</div>

<div class="guia-caja guia-ok">
    <p class="guia-caja-titulo">¡Enhorabuena! Ya lo tienes todo configurado.</p>
    <p>No tendrás que volver a hacerlo. Para elegir qué avisos quieres recibir y cuáles no, mira la guía @if (\App\Http\Controllers\GuiaController::visible('notificaciones'))<a href="{{ route('guias.show', 'notificaciones') }}">Las notificaciones</a>@else<strong>Las notificaciones</strong>@endif.</p>
</div>
@endsection
