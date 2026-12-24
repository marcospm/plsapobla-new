<?php

namespace App\Providers;

use App\Services\PushMovilService;
use App\Support\AppState;
use Illuminate\Cache\RateLimiter;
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

        // Límites de intentos (login, PIN, contraseña, Telegram…). En Wasmer cada petición puede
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
        //
    }
}
