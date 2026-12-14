<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Acceso propio al sistema: usuario y contraseña.
 * - Quien entra desde Arjion (?id= cifrado) no necesita contraseña aquí, pero se le puede generar.
 * - Factor Humano genera una contraseña temporal (al activar o cuando la pidan); el colaborador
 *   debe cambiarla en su primer ingreso. La temporal solo se muestra una vez y nunca se guarda en claro.
 */
class AccesoService
{
    public const INTENTOS = 5;
    public const BLOQUEO_SEGUNDOS = 900;

    // Sin caracteres que se confunden al dictarlos o copiarlos (0/O, 1/l/I)
    private const LETRAS = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';
    private const DIGITOS = '23456789';

    /** Usuario sugerido: inicial del nombre + apellido paterno, sin acentos; si existe, agrega un número. */
    public function asegurarUsuario(Colaborador $c): string
    {
        if ($c->usuario) {
            return $c->usuario;
        }
        $nombre = Str::of(Str::ascii($c->nombre ?? ''))->lower()->replaceMatches('/[^a-z]/', '')->substr(0, 1);
        $apellido = Str::of(Str::ascii($c->apellido_paterno ?? ''))->lower()->replaceMatches('/[^a-z]/', '');
        $base = (string) Str::of($nombre . $apellido)->substr(0, 50) ?: 'usuario';
        $usuario = $base;
        for ($n = 2; Colaborador::where('usuario', $usuario)->where('id', '!=', $c->id)->exists(); $n++) {
            $usuario = $base . $n;
        }
        $c->forceFill(['usuario' => $usuario])->save();
        BitacoraService::registrar('ASIGNAR_USUARIO', $c, "Usuario asignado: {$usuario}", null, ['usuario' => $usuario], $c->id);
        return $usuario;
    }

    public function generarTemporal(): string
    {
        $pick = fn (string $set, int $n) => collect(range(1, $n))->map(fn () => $set[random_int(0, strlen($set) - 1)])->implode('');
        return str_shuffle($pick(self::LETRAS, 6) . $pick(self::DIGITOS, 4));
    }

    /**
     * Genera usuario (si falta) y contraseña temporal. Devuelve los datos para mostrarlos una sola vez
     * y, si se pide, los manda al correo del colaborador.
     */
    public function generarAcceso(Colaborador $c, bool $enviarCorreo = false): array
    {
        if ($c->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('Primero activa al colaborador; después se le genera su acceso.');
        }
        $usuario = $this->asegurarUsuario($c);
        $temporal = $this->generarTemporal();
        $c->forceFill([
            'password' => Hash::make($temporal),
            'password_legacy' => null,
            'debe_cambiar_password' => true,
            'password_actualizado_at' => now(),
        ])->save();
        // Una contraseña nueva cierra las sesiones abiertas con la anterior
        $c->tokens()->delete();
        BitacoraService::registrar('GENERAR_ACCESO', $c, 'Contraseña temporal generada', null, ['usuario' => $usuario], $c->id);

        $enviadoA = null;
        if ($enviarCorreo) {
            $enviadoA = $this->enviarPorCorreo($c, $usuario, $temporal);
        }
        return [
            'usuario' => $usuario,
            'password_temporal' => $temporal,
            'enviado_a' => $enviadoA,
            'url' => config('fh.url_sistema'),
        ];
    }

    /** Valida usuario (o correo) y contraseña con límite de intentos. */
    public function validarCredenciales(string $usuario, string $password, string $ip): Colaborador
    {
        $usuario = trim($usuario);
        $llave = 'fh-login:' . Str::lower($usuario) . '|' . $ip;
        if (RateLimiter::tooManyAttempts($llave, self::INTENTOS)) {
            $min = (int) ceil(RateLimiter::availableIn($llave) / 60);
            throw new ReglaNegocioException("Demasiados intentos. Vuelve a intentarlo en {$min} min.");
        }
        $c = Colaborador::where('usuario', $usuario)
            ->orWhere(fn ($q) => $q->whereNotNull('correo')->where('correo', $usuario))
            ->first();
        if (!$c || !$this->passwordValida($c, $password)) {
            RateLimiter::hit($llave, self::BLOQUEO_SEGUNDOS);
            throw new ReglaNegocioException('Usuario o contraseña incorrectos.');
        }
        RateLimiter::clear($llave);
        if ($c->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('Tu usuario no está activo. Consulta a Factor Humano.');
        }
        return $c;
    }

    /**
     * Contraseña propia (bcrypt) o, si viene de Arjion y aún no tiene una propia, la de Arjion (MD5).
     * Al entrar con la de Arjion se guarda en bcrypt y se borra la anterior.
     */
    private function passwordValida(Colaborador $c, string $password): bool
    {
        if ($c->password) {
            return Hash::check($password, $c->password);
        }
        if ($c->password_legacy && hash_equals(strtolower($c->password_legacy), md5($password))) {
            $c->forceFill([
                'password' => Hash::make($password),
                'password_legacy' => null,
                'password_actualizado_at' => now(),
            ])->save();
            BitacoraService::registrar('ACTUALIZAR_PASSWORD_ARJION', $c, 'Entró con su contraseña de Arjion; se guardó con cifrado nuevo', null, null, $c->id);
            return true;
        }
        return false;
    }

    public function cambiarPassword(Colaborador $c, ?string $actual, string $nueva): void
    {
        if ($c->password && !Hash::check((string) $actual, $c->password)) {
            throw new ReglaNegocioException('La contraseña actual no es correcta.', ['password_actual' => ['La contraseña actual no es correcta.']]);
        }
        if ($c->password && Hash::check($nueva, $c->password)) {
            throw new ReglaNegocioException('La nueva contraseña debe ser distinta de la actual.', ['password' => ['Debe ser distinta de la actual.']]);
        }
        $this->asegurarUsuario($c);
        $c->forceFill([
            'password' => Hash::make($nueva),
            'password_legacy' => null,
            'debe_cambiar_password' => false,
            'password_actualizado_at' => now(),
        ])->save();
        // Conserva la sesión actual y cierra las demás
        $actualToken = $c->currentAccessToken();
        $c->tokens()->when($actualToken && isset($actualToken->id), fn ($q) => $q->where('id', '!=', $actualToken->id))->delete();
        BitacoraService::registrar('CAMBIAR_PASSWORD', $c, 'El colaborador cambió su contraseña', null, null, $c->id);
    }

    /** Lo que Factor Humano ve en el expediente (nunca la contraseña). */
    public function resumen(Colaborador $c): array
    {
        return [
            'usuario' => $c->usuario,
            'tiene_password' => (bool) $c->password,
            // Migrado de Arjion: puede entrar con su contraseña de allá hasta que la cambie
            'password_de_arjion' => !$c->password && (bool) $c->password_legacy,
            'debe_cambiar_password' => (bool) $c->debe_cambiar_password,
            'password_actualizado_at' => $c->password_actualizado_at?->toDateTimeString(),
            'ultimo_acceso_at' => $c->ultimo_acceso_at?->toDateTimeString(),
            'entra_por_arjion' => $c->legacy_id_usuario !== null,
        ];
    }

    private function enviarPorCorreo(Colaborador $c, string $usuario, string $temporal): ?string
    {
        $correo = $c->correo ?: $c->correo_personal;
        if (!$correo) {
            return null;
        }
        $url = e(config('fh.url_sistema'));
        $html = '<p>Hola ' . e($c->nombre) . ',</p>'
            . '<p>Ya tienes acceso a la suite de Arjion: Factor Humano y los módulos que tengas asignados.</p>'
            . '<p><b>Dirección:</b> <a href="' . $url . '">' . $url . '</a><br>'
            . '<b>Usuario:</b> ' . e($usuario) . '<br>'
            . '<b>Contraseña temporal:</b> ' . e($temporal) . '</p>'
            . '<p>Al entrar por primera vez el sistema te pedirá cambiarla.</p>';
        try {
            CorreoService::enviar($correo, $c->nombre_completo, 'Tu acceso a Arjion', $html,
                ['titulo' => 'Tu acceso a Arjion', 'boton' => ['texto' => 'Entrar a Arjion', 'url' => config('fh.url_sistema')]]);
            return $correo;
        } catch (\Throwable $e) {
            Log::warning('FH: no se pudo enviar el acceso por correo', ['colaborador' => $c->id, 'error' => $e->getMessage()]);
            return null;
        }
    }
}
