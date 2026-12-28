<?php

namespace App\Providers;

use App\Services\PushMovilService;
use App\Support\AppState;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una lectura de cuadrante_app_state por petición.
        $this->app->scoped(AppState::class);
        // Junta los avisos al móvil de toda la petición para enviarlos a la vez al terminar.
        $this->app->scoped(PushMovilService::class);

        // Límites de intentos (login, PIN, contraseña…). En Wasmer cada petición puede
        // caer en una instancia nueva, así que una caché en memoria o en disco no los cuenta:
        // se guardan en la tabla `cache` de la base (la crea la migración).
        // CacheServiceProvider es diferido y registra su RateLimiter al pedirlo por primera vez, lo
        // que pisaría un singleton propio: por eso se extiende el suyo en vez de sustituirlo.
        $this->app->extend(RateLimiter::class, function ($limiter, $app) {
            if ($app->runningUnitTests()) {
                return $limiter;
            }

            return new RateLimiter($app->make('cache')->driver('database'));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // La comisaría entera sale a internet por la misma conexión: al entrar se cuentan los intentos de cada usuario y, aparte,
        // un tope más alto por conexión. Al resolverse, para no pedir la caché en todas las peticiones.
        $this->callAfterResolving(RateLimiter::class, function (RateLimiter $limites) {
            $limites->for('login', function (Request $request) {
                $usuario = $request->input('username');
                $usuario = is_string($usuario) ? mb_strtolower(trim(explode('@', $usuario)[0])) : '';

                return [Limit::perMinute(10)->by('usuario|'.$request->ip().'|'.$usuario), Limit::perMinute(60)->by('conexion|'.$request->ip())];
            });
            $limites->for('login-verificar', fn (Request $request) => [
                Limit::perMinute(10)->by('sesion|'.$request->session()->getId()), Limit::perMinute(60)->by('conexion|'.$request->ip()),
            ]);
        });
    }
}
