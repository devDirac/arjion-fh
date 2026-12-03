<?php

namespace App\Services\FH;

use App\Models\FH\Bitacora;
use Illuminate\Database\Eloquent\Model;

class BitacoraService
{
    /** Campos que nunca se copian a la bitácora. */
    private const EXCLUIR = ['updated_at', 'created_at', 'remember_token'];

    public static function registrar(
        string $accion,
        Model $entidad,
        ?string $descripcion = null,
        ?array $antes = null,
        ?array $despues = null,
        ?int $idColaborador = null
    ): void {
        $usuario = auth()->user();

        Bitacora::create([
            'id_colaborador' => $idColaborador ?? ($entidad->id_colaborador ?? null),
            'entidad' => $entidad->getTable(),
            'id_entidad' => $entidad->getKey(),
            'accion' => $accion,
            'descripcion' => $descripcion ? mb_substr($descripcion, 0, 255) : null,
            'datos_anteriores' => $antes ? self::limpiar($antes) : null,
            'datos_nuevos' => $despues ? self::limpiar($despues) : null,
            'id_usuario' => $usuario?->getKey(),
            'ip' => request()?->ip(),
        ]);
    }

    /** Registra solo los campos que cambiaron en una actualización. */
    public static function cambios(Model $modelo, string $descripcion, ?int $idColaborador = null): void
    {
        $cambios = $modelo->getChanges();
        unset($cambios['updated_at']);
        if (empty($cambios)) {
            return;
        }
        $antes = array_intersect_key($modelo->getOriginal(), $cambios);
        self::registrar('EDITAR', $modelo, $descripcion, $antes, $cambios, $idColaborador);
    }

    private static function limpiar(array $datos): array
    {
        return array_diff_key($datos, array_flip(self::EXCLUIR));
    }
}
