<?php

namespace App\Services\FH;

use App\Models\FH\Colaborador;
use App\Models\FH\Modulo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Qué módulos de la suite ve cada usuario y con qué enlace entra.
 *  - ACTIVO: lo ve quien tiene acceso (acceso general o asignado).
 *  - PROXIMAMENTE: lo ven todos, como aviso; no se puede entrar.
 *  - INACTIVO: no lo ve nadie.
 * Quien administra los accesos (modulos.asignar) siempre entra a Factor Humano, para no quedarse fuera.
 */
class ModuloService
{
    private array $cacheAsignados = [];

    public function __construct(private PermisoService $permisos)
    {
    }

    /** Ids de módulos asignados en lo particular al colaborador. */
    private function asignados(Colaborador $u): array
    {
        return $this->cacheAsignados[$u->id] ??= DB::table('fh_colaborador_modulo')
            ->where('id_colaborador', $u->id)->pluck('id_modulo')->all();
    }

    public function tieneAcceso(Colaborador $u, Modulo|string $modulo): bool
    {
        $m = $modulo instanceof Modulo ? $modulo : Modulo::where('clave', $modulo)->first();
        if (!$m) {
            return false;
        }
        if ($m->clave === Modulo::FH && $this->permisos->puede($u, 'modulos.asignar')) {
            return true;
        }
        return $m->estado === Modulo::ACTIVO
            && ($m->acceso_general || in_array($m->id, $this->asignados($u), true));
    }

    /** Claves de los módulos a los que puede entrar (van en la sesión). */
    public function clavesConAcceso(Colaborador $u): array
    {
        return Modulo::orderBy('orden')->get()
            ->filter(fn (Modulo $m) => $this->tieneAcceso($u, $m))
            ->pluck('clave')->values()->all();
    }

    /** Tarjetas del portal: los módulos con acceso y los que vienen próximamente. */
    public function tarjetas(Colaborador $u): Collection
    {
        return Modulo::where('estado', '!=', Modulo::INACTIVO)->orderBy('orden')->orderBy('id')->get()
            ->filter(fn (Modulo $m) => $m->estado === Modulo::PROXIMAMENTE || $this->tieneAcceso($u, $m))
            ->map(function (Modulo $m) use ($u) {
                $proximamente = $m->estado === Modulo::PROXIMAMENTE;
                $enlace = $proximamente ? null : $this->enlace($m, $u);
                return [
                    'clave' => $m->clave,
                    'nombre' => $m->nombre,
                    'descripcion' => $m->descripcion,
                    'icono' => $m->icono,
                    'color' => $m->color,
                    'tipo' => $m->tipo,
                    'estado' => $m->estado,
                    // El SGI tiene su propia página de "próximamente" (/sgi); los demás solo muestran la tarjeta
                    'ruta' => $m->tipo === Modulo::INTERNO ? $m->ruta : null,
                    'url' => $m->tipo === Modulo::INTERNO ? null : $enlace,
                    'disponible' => !$proximamente && $enlace !== null,
                    'externo' => $m->tipo !== Modulo::INTERNO,
                    'motivo' => $proximamente ? 'Próximamente' : ($enlace === null ? 'Aún no tiene dirección configurada' : null),
                ];
            })->values();
    }

    /**
     * Dirección de entrada. Las apps que reciben ?id= (Sandbox, Compras, Tareas) usan el id de usuario de Arjion
     * cifrado con la clave compartida (KEY_SECRET), igual que el menú de Arjion. Quien se dio de alta
     * directo en Factor Humano y no tiene id de Arjion entra como "fh-<id>".
     */
    public function enlace(Modulo $m, Colaborador $u): ?string
    {
        if ($m->tipo === Modulo::INTERNO) {
            return $m->ruta ?: null;
        }
        $url = trim((string) $m->url);
        if ($url === '') {
            return null;
        }
        if ($m->tipo === Modulo::EXTERNO) {
            return $url;
        }
        $clave = (string) config('app.key_arjion');
        if ($clave === '') {
            return null;
        }
        $id = $u->legacy_id_usuario ? (string) $u->legacy_id_usuario : "fh-{$u->id}";
        return $url . (str_contains($url, '?') ? '&' : '?') . 'id=' . cifrarTexto($id, $clave);
    }
}
