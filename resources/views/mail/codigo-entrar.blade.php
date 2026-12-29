<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;line-height:1.5">
    <p>Hola{{ $policia->nombre ? ' '.$policia->nombre : '' }} (usuario {{ $policia->username }}):</p>
    <p>Tu código para entrar en la app del cuadrante de la Policía Local de Sa Pobla es:</p>
    <p style="font-size:1.75rem;font-weight:700;letter-spacing:.25rem">{{ $codigo }}</p>
    <p>Caduca en {{ $minutos }} minutos. No se lo des a nadie.</p>
    <p>Te lo enviamos por seguridad, porque se ha entrado con tu usuario y tu contraseña desde un dispositivo nuevo. Si no has sido tú, cambia la contraseña y avisa al administrador.</p>
</body>
</html>
