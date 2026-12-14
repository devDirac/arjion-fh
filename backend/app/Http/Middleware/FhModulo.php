<?php

namespace App\Http\Middleware;

use App\Services\FH\ModuloService;
use Closure;
use Illuminate\Http\Request;

/** Uso en rutas: ->middleware('fh.modulo:fh'). Exige acceso al módulo de la suite (ver ModuloService). */
class FhModulo
{
    public function __construct(private ModuloService $modulos)
    {
    }

    public function handle(Request $request, Closure $next, string $modulo)
    {
        $usuario = $request->user();
        if ($usuario && $this->modulos->tieneAcceso($usuario, $modulo)) {
            return $next($request);
        }
        return response()->json([
            'success' => false,
            'message' => 'No tienes acceso a este módulo. Pídeselo a Factor Humano.',
        ], 403);
    }
}
