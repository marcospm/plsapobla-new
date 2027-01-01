<!DOCTYPE html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="icon" href="{{ \App\Support\Recurso::url('favicon.ico') }}" sizes="any">
<link rel="icon" href="{{ \App\Support\Recurso::url('favicon-32.png') }}" type="image/png" sizes="32x32">
<title>Hojas de servicio para imprimir</title>
@include('hojas-servicio._papel-css')
<style>
body { margin: 0; background: #fff; }
.barra { position: sticky; top: 0; padding: .75rem; background: #1a3a5c; color: #fff; font-family: Arial, Helvetica, sans-serif; text-align: center; }
.barra button { min-height: 2.75rem; margin-left: .75rem; padding: .5rem 1.25rem; border: 0; border-radius: .4rem; font: inherit; font-weight: 700; cursor: pointer; }
@media screen {
    body { background: #e5e7eb; }
    .parte-pagina { width: 210mm; max-width: 100%; min-height: 297mm; margin: 1rem auto; padding: 9mm 10mm; background: #fff; box-shadow: 0 1px 6px rgba(0, 0, 0, .3); }
}
@media print { .barra { display: none; } }
</style>
</head>
<body>
<div class="barra" lang="es">
    {{ count($partes) === 1 ? '1 parte' : count($partes).' partes' }}, {{ count($partes) * 2 }} páginas.
    <button type="button" onclick="window.print()">Imprimir</button>
</div>
@foreach ($partes as $parte)
    @include('hojas-servicio._papel', ['parte' => $parte])
@endforeach
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
</body>
</html>
