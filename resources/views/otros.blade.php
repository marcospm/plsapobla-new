@extends('layouts.app')

@section('title', 'Otros · Policía Local de Sa Pobla')

@section('content')
<div class="container">
    <x-cabecera titulo="Otros" ayuda="Consultas útiles para el servicio." :volver="route('dashboard')" />

    <div class="normativa-lista">
        <a class="card normativa-tarjeta" href="{{ route('farmacias-guardia') }}">
            <div class="card-body">
                <h2 class="normativa-tarjeta-titulo">Farmacias de guardia</h2>
                <p class="text-muted mb-0">Qué farmacia está de guardia hoy u otro día, con su teléfono y su dirección.</p>
            </div>
        </a>
        <a class="card normativa-tarjeta" href="https://www.riacib.org/" target="_blank" rel="noopener noreferrer">
            <div class="card-body">
                <h2 class="normativa-tarjeta-titulo">RIACIB ↗</h2>
                <p class="text-muted mb-0">Registro de Identificación de Animales de Compañía de las Islas Baleares. Se abre su web en otra pestaña.</p>
            </div>
        </a>
        <a class="card normativa-tarjeta" href="https://www.sedecatastro.gob.es/" target="_blank" rel="noopener noreferrer">
            <div class="card-body">
                <h2 class="normativa-tarjeta-titulo">Catastro ↗</h2>
                <p class="text-muted mb-0">Buscar una parcela o un inmueble por dirección o referencia catastral y verlo en el mapa. Se abre su web en otra pestaña.</p>
            </div>
        </a>
        <a class="card normativa-tarjeta" href="https://www.aemet.es/es/eltiempo/prediccion/avisos?w=hoy&amp;k=bal" target="_blank" rel="noopener noreferrer">
            <div class="card-body">
                <h2 class="normativa-tarjeta-titulo">Avisos de AEMET ↗</h2>
                <p class="text-muted mb-0">Avisos de mal tiempo de hoy en Baleares (viento, lluvia, calor, costa…). Se abre su web en otra pestaña.</p>
            </div>
        </a>
    </div>
</div>
@endsection
