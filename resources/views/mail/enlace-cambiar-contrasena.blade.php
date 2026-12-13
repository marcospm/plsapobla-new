<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;line-height:1.5">
    <p>Hola{{ $policia->nombre ? ' '.$policia->nombre : '' }} (usuario {{ $policia->username }}):</p>
    <p>Has pedido cambiar la contraseña de la app del cuadrante de la Policía Local de Sa Pobla.</p>
    <p><a href="{{ $url }}" style="display:inline-block;background:#1e3a8a;color:#fff;padding:.6rem 1rem;border-radius:6px;text-decoration:none">Poner una contraseña nueva</a></p>
    <p>El enlace sirve una sola vez y caduca en {{ $minutos }} minutos.</p>
    <p>Si no lo has pedido tú, ignora este correo: tu contraseña no cambia.</p>
</body>
</html>
