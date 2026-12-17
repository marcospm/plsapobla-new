@extends('layouts.app')

@section('title', 'Cuadrante mensual · PIN')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">Cuadrante mensual</h1>
            <p class="text-muted login-brand-subtitle">Escribe el PIN de la vista del cuadrante. En este dispositivo no se volverá a pedir.</p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('vista.pin') }}">
                    @csrf
                    <input type="hidden" name="mes" value="{{ $mes }}">
                    <div class="form-group">
                        <label class="form-label" for="pin">PIN</label>
                        <input class="form-control" type="password" id="pin" name="pin" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Ver cuadrante</button>
                    <p class="text-center" style="margin-top:.75rem"><a href="{{ route('login') }}">Entrar en la app</a></p>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
