<?php

use App\Http\Middleware\AgenteActivo;
use App\Http\Middleware\Inactividad;
use App\Http\Middleware\ModuloActivo;
use App\Http\Middleware\RegistrarAccion;
use App\Http\Middleware\Rol;
use App\Support\AvisoPendiente;
use App\Support\ErrorNegocio;
use App\Support\RegistroErrores;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Log;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(function (Request $request) {
            AvisoPendiente::recordar($request);

            return '/login';
        });
        $middleware->redirectUsersTo('/inicio');
        // Wasmer sirve la app detrás de un proxy HTTPS.
        $middleware->trustProxies(at: '*');
        $middleware->alias(['rol' => Rol::class, 'modulo' => ModuloActivo::class]);
        $middleware->appendToGroup('web', AgenteActivo::class);
        $middleware->appendToGroup('web', Inactividad::class);
        // Antes que el control de sesión y los límites de intentos, para guardar también lo que rechazan.
        $middleware->appendToGroup('web', RegistrarAccion::class);
        $middleware->appendToPriorityList(ShareErrorsFromSession::class, RegistrarAccion::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Contexto en todos los logs: quién, dónde y una referencia que también ve el usuario.
        $exceptions->context(fn () => [
            'ref' => RegistroErrores::ref(),
            'usuario' => rescue(fn () => auth()->id(), null, false),
            'url' => rescue(fn () => request()->method().' '.request()->fullUrl(), null, false),
        ]);
        // Además del log, los errores inesperados quedan en Auditoría (persistente y visible para el admin).
        $exceptions->reportable(function (Throwable $e) {
            RegistroErrores::guardar($e);
        });

        // Regla de negocio incumplida: se vuelve al formulario con el mensaje, sin perder lo escrito.
        $exceptions->dontReport(ErrorNegocio::class);
        $exceptions->render(function (ErrorNegocio $e, Request $request) {
            Log::info('Acción rechazada por una regla', ['motivo' => $e->getMessage(), 'usuario' => $request->user()?->id, 'url' => $request->path()]);
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput($request->except(['password', 'actual', 'nueva', 'nueva2']))
                ->withErrors(['error' => $e->getMessage()]);
        });

        // Formulario caducado (sesión expirada): volver a entrar sin una página 419 en blanco.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return redirect()->route('login')->withErrors(['username' => 'La sesión ha caducado. Vuelve a iniciar sesión.']);
        });

        // Una lista donde se espera un texto («?texto[]=x»): solo pasa si se manipula la dirección o el formulario.
        $exceptions->render(function (Throwable $e, Request $request) {
            $deEntrada = str_contains($e->getMessage(), 'Array to string conversion') || str_contains($e->getMessage(), 'array given') || str_contains($e->getMessage(), 'offset of type array');
            if (! $deEntrada || $request->expectsJson() || ! array_filter($request->isMethod('GET') ? $request->query() : $request->all(), 'is_array')) {
                return null;
            }

            return ($request->isMethod('GET') ? redirect($request->url()) : back())->withErrors(['error' => 'Los datos enviados no son válidos.']);
        });

        // Un día que no existe en la dirección («?fecha=2027-13-01»): se avisa en vez de dar un error.
        $exceptions->render(function (Throwable $e, Request $request) {
            $imposible = fn ($v) => is_string($v) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m) && ! checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
            if ($e instanceof HttpException || ! $request->isMethod('GET') || ! array_filter($request->query(), $imposible)) {
                return null;
            }
            $aviso = 'Esa fecha no existe. Revisa el día y el mes.';

            return $request->expectsJson() ? response()->json(['message' => $aviso], 422) : redirect($request->url())->withErrors(['error' => $aviso]);
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 403 && ! $request->expectsJson() && $request->user()) {
                return redirect()->route('dashboard')->withErrors(['permiso' => $e->getMessage() ?: 'No tienes permiso para esta acción.']);
            }

            return null;
        });
    })->create();
