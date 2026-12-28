@extends('layouts.app')

{{-- PIN de las consultas sin sesión: la de toda la plantilla (/vista), las farmacias de guardia (/farmacias) y el link compartido de un agente. --}}
@php
    $titulo ??= 'Cuadrante mensual';
    $explicacion ??= 'Escribe el PIN de la vista del cuadrante. En este dispositivo no se volverá a pedir en '.\App\Support\PinVista::HORAS.' horas.';
    $accion ??= route('vista.pin');
    $boton ??= 'Ver cuadrante';
    // Lo que se estaba consultando, para volver a ello tras el PIN.
    $campos ??= ['mes' => $mes];
@endphp

@section('title', $titulo.' · PIN')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla-md.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">{{ $titulo }}</h1>
            <p class="text-muted login-brand-subtitle">{{ $explicacion }}</p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ $accion }}">
                    @csrf
                    @foreach ($campos as $campo => $valor)<input type="hidden" name="{{ $campo }}" value="{{ $valor }}">@endforeach
                    <div class="form-group">
                        <label class="form-label" for="pin">PIN</label>
                        <input class="form-control" type="password" id="pin" name="pin" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">{{ $boton }}</button>
                    @unless ($compartido ?? false)
                        <p class="text-center" style="margin-top:.75rem"><a href="{{ route('login') }}">Entrar en la app</a></p>
                    @endunless
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
