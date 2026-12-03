<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Con contraseña temporal, la sesión solo sirve para consultar la sesión, cambiar la contraseña o salir.
 */
class FhPasswordVigente
{
    private const PERMITIDAS = ['api/fh/getSesion', 'api/fh/cambiarMiPassword', 'api/fh/cerrarSesion'];

    public function handle(Request $request, Closure $next)
    {
        $usuario = $request->user();
        if ($usuario && $usuario->debe_cambiar_password && !$request->is(...self::PERMITIDAS)) {
            return response()->json([
                'success' => false,
                'message' => 'Debes cambiar tu contraseña temporal antes de continuar.',
                'data' => ['debe_cambiar_password' => true],
            ], 403);
        }
        return $next($request);
    }
}
