<?php

namespace App\Services\FH;

use App\Models\FH\Area;
use App\Models\FH\Colaborador;
use App\Models\FH\Rol;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Permisos por rol con alcance (PROPIO, EQUIPO, AREA, DIRECCION, EMPRESA, TODO).
 * Si un usuario tiene el mismo permiso por varios roles, gana el alcance mayor.
 */
class PermisoService
{
    private array $cache = [];
    private array $cacheAreas = [];
    private array $cacheEquipo = [];

    public function __construct(private JerarquiaService $jerarquia)
    {
    }

    /** Alcance del usuario para un permiso, o null si no lo tiene. */
    public function alcance(Colaborador $usuario, string $permiso): ?string
    {
        $mapa = $this->permisosDe($usuario);
        return $mapa[$permiso] ?? null;
    }

    public function puede(Colaborador $usuario, string $permiso): bool
    {
        return $this->alcance($usuario, $permiso) !== null;
    }

    /** Mapa permiso => alcance máximo del usuario. */
    public function permisosDe(Colaborador $usuario): array
    {
        if (isset($this->cache[$usuario->id])) {
            return $this->cache[$usuario->id];
        }

        $filas = DB::table('fh_colaborador_rol as cr')
            ->join('fh_roles as r', 'r.id', '=', 'cr.id_rol')
            ->join('fh_rol_permiso as rp', 'rp.id_rol', '=', 'r.id')
            ->join('fh_permisos as p', 'p.id', '=', 'rp.id_permiso')
            ->where('cr.id_colaborador', $usuario->id)
            ->where('r.estatus', 1)
            ->get(['p.clave', 'rp.alcance']);

        $orden = array_flip(Rol::ALCANCES);
        $mapa = [];
        foreach ($filas as $f) {
            $actual = $mapa[$f->clave] ?? null;
            if ($actual === null || $orden[$f->alcance] > $orden[$actual]) {
                $mapa[$f->clave] = $f->alcance;
            }
        }
        return $this->cache[$usuario->id] = $mapa;
    }

    /** Restringe una consulta de colaboradores a lo que el usuario puede ver con ese permiso. */
    public function filtrarColaboradores(Builder $query, Colaborador $usuario, string $permiso, string $tabla = 'fh_colaboradores'): Builder
    {
        $alcance = $this->alcance($usuario, $permiso);

        // Además de su empresa, dirección o área, cada quien alcanza a toda su cadena de mando (la gente a su
        // cargo directa e indirectamente), aunque esté registrada en otra área o dirección.
        $equipo = fn () => [...$this->equipo($usuario), $usuario->id];
        return match ($alcance) {
            Rol::TODO => $query,
            Rol::EMPRESA => $query->where(fn ($q) => $q->where("{$tabla}.id_empresa", $usuario->id_empresa)
                ->orWhereIn("{$tabla}.id", $equipo())),
            Rol::DIRECCION => $query->where(fn ($q) => $q->whereIn("{$tabla}.id_area", $this->areasDeMiDireccion($usuario))
                ->orWhereIn("{$tabla}.id", $equipo())),
            Rol::AREA => $query->where(fn ($q) => $q->where("{$tabla}.id_area", $usuario->id_area)
                ->orWhereIn("{$tabla}.id", $equipo())),
            Rol::EQUIPO => $query->whereIn("{$tabla}.id", $equipo()),
            Rol::PROPIO => $query->where("{$tabla}.id", $usuario->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** ¿Puede el usuario ejercer el permiso sobre este colaborador en particular? */
    public function puedeSobre(Colaborador $usuario, string $permiso, Colaborador $objetivo): bool
    {
        $alcance = $this->alcance($usuario, $permiso);
        if (in_array($alcance, [Rol::EMPRESA, Rol::DIRECCION, Rol::AREA], true)
            && ($objetivo->id === $usuario->id || in_array($objetivo->id, $this->equipo($usuario), true))) {
            return true; // su cadena de mando, aunque esté en otra área o dirección
        }
        return match ($alcance) {
            Rol::TODO => true,
            Rol::EMPRESA => $objetivo->id_empresa !== null && $objetivo->id_empresa === $usuario->id_empresa,
            Rol::DIRECCION => in_array($objetivo->id_area, $this->areasDeMiDireccion($usuario), true),
            Rol::AREA => $objetivo->id_area !== null && $objetivo->id_area === $usuario->id_area,
            Rol::EQUIPO => $objetivo->id === $usuario->id
                || in_array($objetivo->id, $this->equipo($usuario), true),
            Rol::PROPIO => $objetivo->id === $usuario->id,
            default => false,
        };
    }

    /**
     * Para lo que pertenece a un área y no a una persona (p. ej. requisiciones): ¿el alcance del usuario cubre el área?
     * EQUIPO y PROPIO no cubren áreas (en esos casos solo se ve lo propio, que el controlador agrega aparte).
     */
    public function puedeSobreArea(Colaborador $usuario, string $permiso, int $idArea, ?int $idEmpresa = null): bool
    {
        return match ($this->alcance($usuario, $permiso)) {
            Rol::TODO => true,
            Rol::EMPRESA => $usuario->id_empresa !== null
                && ($idEmpresa ?? Area::find($idArea)?->empresaDireccion?->id_empresa) === $usuario->id_empresa,
            Rol::DIRECCION => in_array($idArea, $this->areasDeMiDireccion($usuario), true),
            Rol::AREA => $idArea === $usuario->id_area,
            default => false,
        };
    }

    /** Restringe una consulta con columnas de área y empresa según el alcance del permiso. */
    public function filtrarPorArea(Builder $query, Colaborador $usuario, string $permiso, string $colArea, string $colEmpresa): Builder
    {
        return match ($this->alcance($usuario, $permiso)) {
            // Condición explícita: si la consulta va dentro de un grupo con OR, un grupo vacío se descartaría
            Rol::TODO => $query->whereRaw('1 = 1'),
            Rol::EMPRESA => $query->where($colEmpresa, $usuario->id_empresa),
            Rol::DIRECCION => $query->whereIn($colArea, $this->areasDeMiDireccion($usuario)),
            Rol::AREA => $query->where($colArea, $usuario->id_area),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** ¿Tiene al menos un subordinado activo (directo o indirecto)? */
    public function tieneEquipo(Colaborador $usuario): bool
    {
        return Colaborador::where('id_jefe_inmediato', $usuario->id)->activos()->exists();
    }

    /** Áreas de la dirección a la que pertenece y de las direcciones que dirige (pueden ser otras). */
    private function areasDeMiDireccion(Colaborador $usuario): array
    {
        return $this->cacheAreas[$usuario->id] ??= Area::whereIn('id_empresa_direccion', array_filter([
            $usuario->id_area ? Area::whereKey($usuario->id_area)->value('id_empresa_direccion') : null,
            ...\App\Models\FH\EmpresaDireccion::where('id_director', $usuario->id)->pluck('id')->all(),
        ]))->pluck('id')->all();
    }

    private function equipo(Colaborador $usuario): array
    {
        return $this->cacheEquipo[$usuario->id] ??= $this->jerarquia->subordinadosIds($usuario->id);
    }
}
