<?php

namespace App\Http\Controllers\API\FH;

use App\Services\FH\BitacoraService;
use Illuminate\Http\Request;

/**
 * CRUD de todos los catálogos del módulo con las mismas cinco operaciones de Compras
 * (get, create, editar, activar, desactivar), definidas una sola vez.
 * Los catálogos disponibles y sus reglas están en CatalogoRegistry.
 */
class CatalogoController extends FhController
{
    public function getCatalogo(Request $request, string $catalogo)
    {
        return $this->ejecutar(function () use ($request, $catalogo) {
            $def = $this->definicion($catalogo);
            $query = $def['modelo']::query()->with($def['con'] ?? []);

            if ($request->filled('estatus')) {
                $query->where('estatus', (int) $request->estatus);
            }
            if ($request->filled('search') && !empty($def['buscar'])) {
                $texto = $request->search;
                $query->where(function ($q) use ($def, $texto) {
                    foreach ($def['buscar'] as $campo) {
                        $q->orWhere($campo, 'like', "%{$texto}%");
                    }
                });
            }
            foreach ($def['filtros'] ?? [] as $filtro) {
                if ($request->filled($filtro)) {
                    $query->where($filtro, $request->input($filtro));
                }
            }
            return $query->orderBy($def['orden'] ?? 'nombre')->get();
        }, 'Error al obtener el catálogo.', false);
    }

    public function createCatalogo(Request $request, string $catalogo)
    {
        return $this->ejecutar(function () use ($request, $catalogo) {
            $def = $this->definicion($catalogo);
            $datos = $this->validar($request, ($def['reglas'])(null));
            $registro = $def['modelo']::create($datos + ['estatus' => 1]);
            BitacoraService::registrar('CREAR', $registro, "Alta en catálogo {$catalogo}", null, $registro->toArray());
            return $registro->load($def['con'] ?? []);
        }, 'Error al guardar en el catálogo.');
    }

    public function editarCatalogo(Request $request, string $catalogo)
    {
        return $this->ejecutar(function () use ($request, $catalogo) {
            $def = $this->definicion($catalogo);
            $id = (int) $this->validar($request, ['id' => 'required|integer'])['id'];
            $registro = $def['modelo']::findOrFail($id);
            $datos = $this->validar($request, ($def['reglas'])($id));
            $registro->update($datos);
            BitacoraService::cambios($registro, "Edición en catálogo {$catalogo}");
            return $registro->load($def['con'] ?? []);
        }, 'Error al editar el catálogo.');
    }

    public function activarCatalogo(Request $request, string $catalogo)
    {
        return $this->cambiarEstatus($request, $catalogo, 1);
    }

    public function desactivarCatalogo(Request $request, string $catalogo)
    {
        return $this->cambiarEstatus($request, $catalogo, 0);
    }

    private function cambiarEstatus(Request $request, string $catalogo, int $estatus)
    {
        return $this->ejecutar(function () use ($request, $catalogo, $estatus) {
            $def = $this->definicion($catalogo);
            $id = (int) $this->validar($request, ['id' => 'required|integer'])['id'];
            $registro = $def['modelo']::findOrFail($id);
            $registro->update(['estatus' => $estatus]);
            BitacoraService::registrar($estatus ? 'ACTIVAR' : 'DESACTIVAR', $registro, "Catálogo {$catalogo}");
            return $registro;
        }, 'Error al cambiar el estatus.');
    }

    private function definicion(string $catalogo): array
    {
        $def = CatalogoRegistry::definicion($catalogo);
        abort_if(!$def, 404, "El catálogo '{$catalogo}' no existe.");
        return $def;
    }
}
