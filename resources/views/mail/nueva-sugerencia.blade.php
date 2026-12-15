<!DOCTYPE html>
<html lang="es">
<body style="font-family:Arial,Helvetica,sans-serif;color:#1f2937;line-height:1.5">
    <p>Hola{{ $destinatario->nombre ? ' '.$destinatario->nombre : '' }}:</p>
    <p>Ha llegado una nueva sugerencia de servicio al buzón de la app del cuadrante.</p>
    <p><strong>De:</strong> {{ $de }}</p>
    <div style="border-left:4px solid #1e3a8a;background:#f3f4f6;padding:.75rem 1rem;white-space:pre-line">{{ $mensaje }}</div>
    <p><a href="{{ $url }}" style="display:inline-block;background:#1e3a8a;color:#fff;padding:.6rem 1rem;border-radius:6px;text-decoration:none">Abrir en la app</a></p>
    <p style="color:#6b7280;font-size:.9em">Para marcarla como leída, ábrela en la app.</p>
</body>
</html>
