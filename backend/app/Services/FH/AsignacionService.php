<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\AsignacionProyecto;
use App\Models\FH\Colaborador;
use App\Models\FH\Proyecto;
use Illuminate\Support\Carbon;

/**
 * Reglas de asignación a proyectos:
 *  - Cada colaborador activo tiene exactamente un proyecto principal vigente.
 *  - Las asignaciones adicionales llevan porcentaje fijo; el principal se queda con el resto
 *    (100 - suma de adicionales), así el total siempre es 100%.
 *  - Nada se borra: un cambio cierra la asignación (fecha_fin) y abre otra.
 */
class AsignacionService
{
    public function vigentes(Colaborador $c)
    {
        return AsignacionProyecto::with('proyecto:id,clave,nombre')
            ->where('id_colaborador', $c->id)
            ->vigentes()
            ->orderByDesc('es_principal')
            ->get();
    }

    /** Fija (o cambia) el proyecto principal. Si ya era adicional, deja de serlo. */
    public function asignarPrincipal(Colaborador $c, int $idProyecto, ?string $fecha = null, ?int $idTransferencia = null): AsignacionProyecto
    {
        $this->validarProyecto($idProyecto);
        $fecha = $fecha ?? Carbon::today()->toDateString();

        $principal = $this->principalVigente($c);
        if ($principal && $principal->id_proyecto === $idProyecto) {
            return $principal;
        }
        $principal?->update(['fecha_fin' => $fecha]);

        // Si el nuevo principal era un adicional, ese adicional se cierra
        AsignacionProyecto::where('id_colaborador', $c->id)->vigentes()
            ->where('es_principal', false)->where('id_proyecto', $idProyecto)
            ->update(['fecha_fin' => $fecha]);

        $nueva = AsignacionProyecto::create([
            'id_colaborador' => $c->id,
            'id_proyecto' => $idProyecto,
            'porcentaje' => 100 - $this->sumaAdicionales($c),
            'es_principal' => true,
            'fecha_inicio' => $fecha,
            'id_transferencia' => $idTransferencia,
            'created_by' => auth()->id(),
        ]);
        BitacoraService::registrar('ASIGNAR_PRINCIPAL', $nueva, 'Proyecto principal asignado', null, $nueva->toArray(), $c->id);

        return $nueva;
    }

    /** Agrega un proyecto adicional con porcentaje; el principal se recalcula. */
    public function asignarAdicional(Colaborador $c, int $idProyecto, float $porcentaje, ?string $fecha = null, ?int $idTransferencia = null): AsignacionProyecto
    {
        $this->validarProyecto($idProyecto);
        $fecha = $fecha ?? Carbon::today()->toDateString();

        $principal = $this->principalVigente($c);
        if (!$principal) {
            throw new ReglaNegocioException('El colaborador no tiene proyecto principal; asígnelo primero.');
        }
        if ($principal->id_proyecto === $idProyecto) {
            throw new ReglaNegocioException('Ese proyecto ya es el proyecto principal del colaborador.');
        }
        $yaAsignado = AsignacionProyecto::where('id_colaborador', $c->id)->vigentes()
            ->where('id_proyecto', $idProyecto)->exists();
        if ($yaAsignado) {
            throw new ReglaNegocioException('El colaborador ya está asignado a ese proyecto.');
        }
        if ($porcentaje <= 0) {
            throw new ReglaNegocioException('El porcentaje debe ser mayor a 0.');
        }
        $restante = 100 - $this->sumaAdicionales($c) - $porcentaje;
        if ($restante <= 0) {
            throw new ReglaNegocioException(
                'El proyecto principal debe conservar más de 0%. Disponible para asignar: ' . (100 - $this->sumaAdicionales($c)) . '% (sin llegar a ese tope).'
            );
        }

        $nueva = AsignacionProyecto::create([
            'id_colaborador' => $c->id,
            'id_proyecto' => $idProyecto,
            'porcentaje' => $porcentaje,
            'es_principal' => false,
            'fecha_inicio' => $fecha,
            'id_transferencia' => $idTransferencia,
            'created_by' => auth()->id(),
        ]);
        $this->recalcularPrincipal($c, $fecha);
        BitacoraService::registrar('ASIGNAR_ADICIONAL', $nueva, "Asignación adicional al {$porcentaje}%", null, $nueva->toArray(), $c->id);

        return $nueva;
    }

    /** Porcentaje que todavía se puede repartir sin dejar al proyecto principal en 0. */
    public function disponible(Colaborador $c): float
    {
        return 100 - $this->sumaAdicionales($c);
    }

    /** Cierra una asignación adicional; el porcentaje regresa al principal. */
    public function finalizarAdicional(AsignacionProyecto $a, ?string $fecha = null): void
    {
        if ($a->es_principal) {
            throw new ReglaNegocioException('El proyecto principal no se finaliza; se cambia mediante una transferencia.');
        }
        if ($a->fecha_fin !== null) {
            throw new ReglaNegocioException('La asignación ya estaba finalizada.');
        }
        $fecha = $fecha ?? Carbon::today()->toDateString();
        $a->update(['fecha_fin' => $fecha]);
        $this->recalcularPrincipal($a->colaborador, $fecha);
        BitacoraService::registrar('FINALIZAR_ASIGNACION', $a, 'Asignación adicional finalizada', null, null, $a->id_colaborador);
    }

    /** Cierra todas las asignaciones vigentes (baja del colaborador). */
    public function cerrarTodas(Colaborador $c, string $fecha): void
    {
        AsignacionProyecto::where('id_colaborador', $c->id)->vigentes()->update(['fecha_fin' => $fecha]);
    }

    private function recalcularPrincipal(Colaborador $c, string $fecha): void
    {
        $principal = $this->principalVigente($c);
        if (!$principal) {
            return;
        }
        $nuevo = 100 - $this->sumaAdicionales($c);
        if (abs($principal->porcentaje - $nuevo) < 0.001) {
            return;
        }
        // Se conserva el histórico del porcentaje anterior
        $principal->update(['fecha_fin' => $fecha]);
        AsignacionProyecto::create([
            'id_colaborador' => $c->id,
            'id_proyecto' => $principal->id_proyecto,
            'porcentaje' => $nuevo,
            'es_principal' => true,
            'fecha_inicio' => $fecha,
            'id_transferencia' => $principal->id_transferencia,
            'created_by' => auth()->id(),
        ]);
    }

    private function principalVigente(Colaborador $c): ?AsignacionProyecto
    {
        return AsignacionProyecto::where('id_colaborador', $c->id)->vigentes()->where('es_principal', true)->first();
    }

    private function sumaAdicionales(Colaborador $c): float
    {
        return (float) AsignacionProyecto::where('id_colaborador', $c->id)->vigentes()
            ->where('es_principal', false)->sum('porcentaje');
    }

    public function validarProyecto(int $idProyecto): void
    {
        $proyecto = Proyecto::find($idProyecto);
        if (!$proyecto || (int) $proyecto->estatus !== 1) {
            throw new ReglaNegocioException('El proyecto no existe o está inactivo.');
        }
    }
}
