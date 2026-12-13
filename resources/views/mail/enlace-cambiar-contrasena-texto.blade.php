Hola{!! $policia->nombre ? ' '.$policia->nombre : '' !!} (usuario {!! $policia->username !!}):

Has pedido cambiar la contraseña de la app del cuadrante de la Policía Local de Sa Pobla.

Abre este enlace para poner una contraseña nueva:
{!! $url !!}

El enlace sirve una sola vez y caduca en {{ $minutos }} minutos.

Si no lo has pedido tú, ignora este correo: tu contraseña no cambia.
