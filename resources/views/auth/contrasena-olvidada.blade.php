@extends('layouts.app')

@section('title', 'Contraseña olvidada · Cuadrante')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla-md.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">¿Has olvidado tu contraseña?</h1>
            <p class="text-muted login-brand-subtitle">Escribe tu número de usuario o tu email y te enviaremos un enlace para poner una nueva.</p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if (session('status'))
                    <div class="alert alert-success">{{ session('status') }}</div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('password.email') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="usuario">Nº de usuario o email</label>
                        <input class="form-control" type="text" id="usuario" name="usuario" value="{{ old('usuario') }}" autocomplete="username" required autofocus>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Enviar enlace</button>
                    <p class="text-center" style="margin-top:.75rem"><a href="{{ route('login') }}">Volver al inicio de sesión</a></p>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
