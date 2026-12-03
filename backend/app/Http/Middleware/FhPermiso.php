<?php

namespace App\Http\Middleware;

use App\Services\FH\PermisoService;
use Closure;
use Illuminate\Http\Request;

/**
 * Uso en rutas: ->middleware('fh.permiso:colaboradores.ver')
 * Varios permisos separados por "|" = basta con tener uno.
 */
class FhPermiso
{
    public function __construct(private PermisoService $permisos)
    {
    }

    public function handle(Request $request, Closure $next, string $permisos)
    {
        $usuario = $request->user();
        foreach (explode('|', $permisos) as $permiso) {
            if ($usuario && $this->permisos->puede($usuario, $permiso)) {
                return $next($request);
            }
        }
        return response()->json([
            'success' => false,
            'message' => 'No tienes permiso para realizar esta acción.',
        ], 403);
    }
}
