<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SetApiLocale;
use Illuminate\Http\Request;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            EnsureUserIsActive::class,
        ]);
        $middleware->api(prepend: [SetApiLocale::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request, Throwable $e): bool => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $message = match ($e->getStatusCode()) {
                403 => 'No tienes permiso para realizar esta acción.',
                404 => 'El recurso solicitado no está disponible.',
                405 => 'El método solicitado no está permitido.',
                429 => 'Demasiadas solicitudes. Inténtalo más tarde.',
                default => 'No se pudo completar la solicitud.',
            };

            return response()->json(['message' => $message], $e->getStatusCode(), $e->getHeaders());
        });
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, Request $request) {
            return $request->is('api/*')
                ? response()->json(['message' => 'Debes iniciar sesión para continuar.'], 401)
                : null;
        });
        $exceptions->respond(function ($response, Throwable $e, Request $request) {
            if ($request->is('api/*') && $response->getStatusCode() >= 500) {
                return response()->json(['message' => 'Ocurrió un error interno. Inténtalo más tarde.'], 500);
            }

            return $response;
        });
    })->create();
