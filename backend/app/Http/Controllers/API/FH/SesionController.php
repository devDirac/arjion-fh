<?php

namespace App\Http\Controllers\API\FH;

use App\Models\FH\Colaborador;
use App\Services\FH\AccesoService;
use App\Services\FH\ModuloService;
use App\Services\FH\PermisoService;
use Illuminate\Validation\Rules\Password;
use Illuminate\Http\Request;

/**
 * Entrada a la suite (login principal, con los usuarios de Factor Humano) y desde Arjion. Arjion abre la app con ?id=<id_usuario cifrado> (igual que Compras);
 * aquí se descifra una sola vez y se emite un token de Sanctum. Todas las demás rutas exigen ese token.
 */
class SesionController extends FhController
{
    public function iniciarSesion(Request $request, PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($request, $permisos) {
            $datos = $this->validar($request, ['id' => 'required|string']);

            try {
                $idLegacy = descifrarTexto($datos['id'], config('app.key_arjion'));
            } catch (\Throwable) {
                $idLegacy = null; // cadena mal formada
            }
            if (!$idLegacy || !ctype_digit((string) $idLegacy)) {
                return $this->sendError('El identificador de sesión no es válido.', [], 401);
            }

            $colaborador = Colaborador::where('legacy_id_usuario', (int) $idLegacy)->first();
            if (!$colaborador) {
                return $this->sendError('Tu usuario aún no está registrado en el módulo de Factor Humano.', [], 404);
            }
            if ($colaborador->estatus !== Colaborador::ACTIVO) {
                return $this->sendError('Tu usuario no está activo.', [], 403);
            }

            return $this->abrirSesion($colaborador, $permisos, 'fh-arjion');
        }, 'Error al iniciar sesión.');
    }

    /** Entrada directa con usuario (o correo) y contraseña. */
    public function iniciarSesionUsuario(Request $request, PermisoService $permisos, AccesoService $acceso)
    {
        return $this->ejecutar(function () use ($request, $permisos, $acceso) {
            $datos = $this->validar($request, ['usuario' => 'required|string|max:120', 'password' => 'required|string|max:200']);
            $colaborador = $acceso->validarCredenciales($datos['usuario'], $datos['password'], (string) $request->ip());
            return $this->abrirSesion($colaborador, $permisos, 'fh-usuario');
        }, 'Error al iniciar sesión.', false);
    }

    /** El propio colaborador cambia su contraseña (obligatorio si es temporal). */
    public function cambiarMiPassword(Request $request, AccesoService $acceso, PermisoService $permisos)
    {
        return $this->ejecutar(function () use ($request, $acceso, $permisos) {
            $datos = $this->validar($request, [
                'password_actual' => 'nullable|string|max:200',
                'password' => ['required', 'string', 'max:200', 'confirmed', Password::min(8)->letters()->numbers()],
            ]);
            $c = $this->usuario();
            $acceso->cambiarPassword($c, $datos['password_actual'] ?? null, $datos['password']);
            return [
                'usuario' => $this->datosSesion($c->fresh()),
                'permisos' => $permisos->permisosDe($c),
            ];
        }, 'Error al cambiar la contraseña.');
    }

    private function abrirSesion(Colaborador $colaborador, PermisoService $permisos, string $nombreToken): array
    {
        $token = $colaborador->createToken(
            $nombreToken,
            ['*'],
            now()->addMinutes((int) config('fh.duracion_sesion'))
        )->plainTextToken;
        $colaborador->forceFill(['ultimo_acceso_at' => now()])->saveQuietly();

        return [
            'token' => $token,
            'usuario' => $this->datosSesion($colaborador),
            'permisos' => $permisos->permisosDe($colaborador),
        ];
    }

    public function getSesion(PermisoService $permisos)
    {
        return $this->ejecutar(fn () => [
            'usuario' => $this->datosSesion($this->usuario()),
            'permisos' => $permisos->permisosDe($this->usuario()),
        ], 'Error al obtener la sesión.', false);
    }

    public function cerrarSesion(Request $request)
    {
        return $this->ejecutar(function () use ($request) {
            $request->user()->currentAccessToken()?->delete();
            return ['cerrada' => true];
        }, 'Error al cerrar sesión.');
    }

    private function datosSesion(Colaborador $c): array
    {
        $c->loadMissing(['puesto:id,nombre', 'area:id,nombre,id_empresa_direccion', 'area.empresaDireccion.direccion:id,nombre', 'empresa:id,clave,nombre']);
        return [
            'id' => $c->id,
            'id_usuario' => $c->legacy_id_usuario,
            'usuario' => $c->usuario,
            'tiene_password' => (bool) $c->password,
            // Con contraseña temporal solo puede cambiarla; la API bloquea lo demás (FhPasswordVigente)
            'debe_cambiar_password' => (bool) $c->debe_cambiar_password,
            'nombre' => $c->nombre,
            'nombre_completo' => $c->nombre_completo,
            'correo' => $c->correo,
            'tiene_foto' => $c->tiene_foto,
            // Quien tiene colaboradores a su cargo registra vacaciones propias y de su equipo
            'tiene_equipo' => Colaborador::where('id_jefe_inmediato', $c->id)->activos()->exists(),
            'id_area' => $c->id_area,
            'direccion' => $c->area?->empresaDireccion?->direccion?->nombre,
            'puesto' => $c->puesto?->nombre,
            'area' => $c->area?->nombre,
            'empresa' => $c->empresa?->nombre,
            // Módulos de la suite a los que puede entrar (el portal muestra además los que vienen próximamente)
            'modulos' => app(ModuloService::class)->clavesConAcceso($c),
        ];
    }
}
