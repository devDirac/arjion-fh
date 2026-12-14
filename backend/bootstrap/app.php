<?php

use App\Http\Middleware\FhPermiso;
use Illuminate\Auth\AuthenticationException;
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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'fh.permiso' => FhPermiso::class,
            'fh.password' => \App\Http\Middleware\FhPasswordVigente::class,
            'fh.modulo' => \App\Http\Middleware\FhModulo::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API sin pantalla de login: un token inválido o vencido responde 401 en JSON
        // (el interceptor de axios del front ya redirige con 401).
        $exceptions->render(function (AuthenticationException $e, $request) {
            if ($request->is('api/*')) {
                return response()->json(['success' => false, 'message' => 'Sesión no válida o vencida.'], 401);
            }
        });
    })->create();
