@extends('layouts.app')

@section('title', 'Contraseña nueva · Cuadrante')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ \App\Support\Recurso::url('images/logo-policia-sa-pobla-md.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">Contraseña nueva</h1>
            <p class="text-muted login-brand-subtitle">Mínimo 8 caracteres.</p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @endif
                <form method="POST" action="{{ route('password.update') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <input type="hidden" name="email" value="{{ $email }}">
                    <div class="form-group">
                        <label class="form-label" for="password">Contraseña nueva</label>
                        <input class="form-control" type="password" id="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required autofocus>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="password_confirmation">Repite la contraseña</label>
                        <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Guardar contraseña</button>
                    <p class="text-center" style="margin-top:.75rem"><a href="{{ route('password.request') }}">Pedir otro enlace</a></p>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
