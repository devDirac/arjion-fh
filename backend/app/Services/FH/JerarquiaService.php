<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\HistorialJefeInmediato;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Árbol de jefe inmediato (un solo jefe por colaborador, profundidad libre).
 * Usa consultas recursivas (MySQL 8 / SQLite) en lugar de recorrer nivel por nivel.
 */
class JerarquiaService
{
    private const PROFUNDIDAD_MAXIMA = 50;

    /** Ids de todos los colaboradores que reportan directa o indirectamente a $idJefe. */
    public function subordinadosIds(int $idJefe, bool $soloActivos = false): array
    {
        $filtro = $soloActivos ? "AND c.estatus = 'ACTIVO'" : '';
        $sql = "
            WITH RECURSIVE arbol (id, nivel) AS (
                SELECT c.id, 1 FROM fh_colaboradores c WHERE c.id_jefe_inmediato = ? {$filtro}
                UNION ALL
                SELECT c.id, a.nivel + 1 FROM fh_colaboradores c
                JOIN arbol a ON c.id_jefe_inmediato = a.id
                WHERE a.nivel < ? {$filtro}
            )
            SELECT DISTINCT id FROM arbol";

        return array_map(fn ($r) => (int) $r->id, DB::select($sql, [$idJefe, self::PROFUNDIDAD_MAXIMA]));
    }

    /** Cadena de mando de abajo hacia arriba: [jefe inmediato, jefe del jefe, ...]. */
    public function cadenaMando(int $idColaborador): array
    {
        $sql = "
            WITH RECURSIVE cadena (id, id_jefe_inmediato, nivel) AS (
                SELECT j.id, j.id_jefe_inmediato, 1
                FROM fh_colaboradores c JOIN fh_colaboradores j ON j.id = c.id_jefe_inmediato
                WHERE c.id = ?
                UNION ALL
                SELECT j.id, j.id_jefe_inmediato, ca.nivel + 1
                FROM fh_colaboradores j JOIN cadena ca ON j.id = ca.id_jefe_inmediato
                WHERE ca.nivel < ?
            )
            SELECT id, nivel FROM cadena ORDER BY nivel";

        $filas = DB::select($sql, [$idColaborador, self::PROFUNDIDAD_MAXIMA]);
        $ids = array_map(fn ($r) => (int) $r->id, $filas);
        if (!$ids) {
            return [];
        }
        $colaboradores = Colaborador::with('puesto:id,nombre')
            ->whereIn('id', $ids)
            ->get(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'id_puesto'])
            ->keyBy('id');

        return array_values(array_filter(array_map(fn ($id) => $colaboradores->get($id), $ids)));
    }

    /** Lanza excepción si $idJefe no puede ser jefe de $colaborador. */
    public function validarJefe(Colaborador $colaborador, ?int $idJefe): void
    {
        if ($idJefe === null) {
            return;
        }
        if ($colaborador->exists && $colaborador->id === $idJefe) {
            throw new ReglaNegocioException('Un colaborador no puede ser su propio jefe inmediato.');
        }
        $jefe = Colaborador::find($idJefe);
        if (!$jefe || $jefe->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('El jefe inmediato debe ser un colaborador activo.');
        }
        if ($colaborador->exists && in_array($idJefe, $this->subordinadosIds($colaborador->id), true)) {
            throw new ReglaNegocioException(
                "{$jefe->nombre_completo} reporta (directa o indirectamente) a {$colaborador->nombre_completo}; asignarlo como jefe formaría un ciclo."
            );
        }
    }

    /** Cambia el jefe inmediato y deja histórico. */
    public function cambiarJefe(Colaborador $colaborador, ?int $idJefe, ?string $fecha = null): void
    {
        if ((int) $colaborador->id_jefe_inmediato === (int) $idJefe) {
            return;
        }
        $this->validarJefe($colaborador, $idJefe);
        $fecha = $fecha ?? Carbon::today()->toDateString();

        HistorialJefeInmediato::where('id_colaborador', $colaborador->id)
            ->whereNull('fecha_fin')
            ->update(['fecha_fin' => $fecha]);

        HistorialJefeInmediato::create([
            'id_colaborador' => $colaborador->id,
            'id_jefe' => $idJefe,
            'fecha_inicio' => $fecha,
            'registrado_por' => auth()->id(),
        ]);

        $anterior = $colaborador->id_jefe_inmediato;
        $colaborador->id_jefe_inmediato = $idJefe;
        $colaborador->save();

        BitacoraService::registrar(
            'CAMBIO_JEFE',
            $colaborador,
            'Cambio de jefe inmediato',
            ['id_jefe_inmediato' => $anterior],
            ['id_jefe_inmediato' => $idJefe],
            $colaborador->id
        );
    }

    /** Pasa a todos los subordinados directos activos de $de a reportar a $a. */
    public function reasignarSubordinados(Colaborador $de, int $idNuevoJefe, ?string $fecha = null): int
    {
        $subordinados = Colaborador::where('id_jefe_inmediato', $de->id)->activos()->get();
        foreach ($subordinados as $s) {
            $this->cambiarJefe($s, $idNuevoJefe, $fecha);
        }
        return $subordinados->count();
    }

    /**
     * Organigrama como árbol anidado. Sin $idRaiz devuelve todos los árboles (los colaboradores
     * sin jefe o cuyo jefe quedó fuera del filtro son raíces).
     */
    public function organigrama(?int $idRaiz = null, array $idsPermitidos = null): array
    {
        $query = Colaborador::activos()
            ->with(['puesto:id,nombre', 'area:id,nombre'])
            ->select(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'id_jefe_inmediato', 'id_puesto', 'id_area', 'foto_path']);

        if ($idRaiz !== null) {
            $ids = $this->subordinadosIds($idRaiz, true);
            $ids[] = $idRaiz;
            $query->whereIn('id', $ids);
        }
        if ($idsPermitidos !== null) {
            $query->whereIn('id', $idsPermitidos);
        }

        $nodos = [];
        foreach ($query->get() as $c) {
            $nodos[$c->id] = [
                'id' => $c->id,
                'nombre' => $c->nombre_completo,
                'puesto' => $c->puesto?->nombre,
                'area' => $c->area?->nombre,
                'tiene_foto' => $c->tiene_foto,
                'id_jefe_inmediato' => $c->id_jefe_inmediato,
                'subordinados' => [],
            ];
        }

        $raices = [];
        foreach (array_keys($nodos) as $id) {
            $jefe = $nodos[$id]['id_jefe_inmediato'];
            $esRaiz = $idRaiz !== null ? $id === $idRaiz : ($jefe === null || !isset($nodos[$jefe]));
            if ($esRaiz) {
                $raices[] = $id;
            }
        }

        $construir = function (int $id) use (&$construir, &$nodos, $idRaiz) {
            $nodo = $nodos[$id];
            foreach ($nodos as $hijoId => $hijo) {
                if ($hijo['id_jefe_inmediato'] === $id && $hijoId !== $idRaiz) {
                    $nodo['subordinados'][] = $construir($hijoId);
                }
            }
            return $nodo;
        };

        return array_map($construir, $raices);
    }
}
