@extends('layouts.app')

@section('title', 'Iniciar sesión · Cuadrante')

@section('content')
<div class="container">
    <div class="login-page">
        <div class="login-brand">
            <img src="{{ asset('images/logo-policia-sa-pobla.png') }}" alt="Policía Local de Sa Pobla" class="app-logo app-logo-lg" width="140" height="140">
            <h1 class="login-brand-title">Iniciar sesión</h1>
            <p class="text-muted login-brand-subtitle">
                @if ($segundoPaso)
                    Verificación: escribe el número de agente de cualquier compañero en activo.
                @else
                    Escribe tu número de CP interno y tu contraseña.
                @endif
            </p>
        </div>
        <div class="card login-card">
            <div class="card-body">
                @if ($errors->any())
                    <div class="alert alert-danger">{{ $errors->first() }}</div>
                @elseif (session('status'))
                    <div class="alert alert-success">{{ session('status') }}</div>
                @endif
                <div class="alert alert-danger" id="aviso-sesion" hidden></div>
                @if ($segundoPaso)
                <form method="POST" action="{{ route('login.verificar') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="numero_agente">Nº de agente</label>
                        <input class="form-control" type="text" id="numero_agente" name="numero_agente" inputmode="numeric" pattern="[0-9]*"
                               autocomplete="off" required autofocus aria-describedby="numero_agente_ayuda">
                        <p class="form-help" id="numero_agente_ayuda">Vale cualquier número de agente que esté en activo (el tuyo o el de otro compañero). En este dispositivo no se volverá a pedir en 30 días.</p>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Entrar</button>
                    <p class="text-center" style="margin-top:.75rem"><a href="{{ route('login', ['reiniciar' => 1]) }}">No soy yo / volver</a></p>
                </form>
                @else
                <form method="POST" action="{{ url('/login') }}">
                    @csrf
                    <div class="form-group">
                        <label class="form-label" for="username">Número de CP interno</label>
                        {{-- En el móvil abre el teclado de números; «Teclado con letras» por si el usuario las lleva (p. ej. la cuenta admin). --}}
                        <input class="form-control" type="text" id="username" name="username" inputmode="numeric"
                               value="{{ old('username') }}" autocomplete="username" required autofocus>
                        <p class="form-help"><button type="button" class="btn-link" id="usuario-letras">Teclado con letras</button></p>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="password">Contraseña</label>
                        <input class="form-control" type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%">Continuar</button>
                    <p class="text-center" style="margin-top:.75rem"><a href="{{ route('password.request') }}">¿Has olvidado tu contraseña?</a></p>
                </form>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    var letras = document.getElementById('usuario-letras');
    if (letras) {
        letras.addEventListener('click', function () {
            var campo = document.getElementById('username');
            campo.setAttribute('inputmode', 'text');
            campo.blur();
            campo.focus();
            letras.parentNode.hidden = true;
        });
    }
})();
(function () {
    var aviso = '';
    try { aviso = localStorage.getItem('cuadrante-aviso-sesion') || ''; localStorage.removeItem('cuadrante-aviso-sesion'); } catch (e) {}
    var ya = document.querySelector('.login-card .alert:not(#aviso-sesion)');
    var box = document.getElementById('aviso-sesion');
    if (!aviso || !box) return;
    if (ya && ya.textContent.trim() && ya.textContent.indexOf('caducado') === -1) return;
    if (ya) ya.hidden = true;
    box.hidden = false;
    box.textContent = aviso;
})();
</script>
@endpush
