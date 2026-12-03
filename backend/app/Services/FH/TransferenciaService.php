<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Area;
use App\Models\FH\AsignacionProyecto;
use App\Models\FH\Colaborador;
use App\Models\FH\HistorialSueldo;
use App\Models\FH\Proyecto;
use App\Models\FH\Transferencia;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Transferencia de un colaborador entre proyectos y/o direcciones.
 * Flujo: solicitar -> autorizaciones (director que recibe y Dirección General) -> AUTORIZADA ->
 * aplicar (en la fecha efectiva) -> APLICADA. Nada cambia en el expediente antes de la última autorización.
 * Con porcentaje < 100 solo esa parte del tiempo pasa al proyecto destino (asignación adicional).
 */
class TransferenciaService
{
    public function __construct(
        private AutorizacionService $autorizaciones,
        private AsignacionService $asignaciones,
        private JerarquiaService $jerarquia,
        private NotificacionService $notificaciones,
    ) {
    }

    public function solicitar(Colaborador $colaborador, array $datos, Colaborador $solicitante): Transferencia
    {
        if ($colaborador->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('Solo se pueden transferir colaboradores activos.');
        }
        $abierta = Transferencia::where('id_colaborador', $colaborador->id)
            ->whereIn('estatus', [Transferencia::PENDIENTE, Transferencia::AUTORIZADA])->exists();
        if ($abierta) {
            throw new ReglaNegocioException('El colaborador ya tiene una transferencia en proceso.');
        }

        $principal = AsignacionProyecto::where('id_colaborador', $colaborador->id)->vigentes()
            ->where('es_principal', true)->first();
        $areaOrigen = $colaborador->area()->with('empresaDireccion')->first();
        $areaDestino = !empty($datos['id_area_destino'])
            ? Area::with('empresaDireccion')->find($datos['id_area_destino']) : null;

        $cambiaDireccion = $areaDestino && $areaOrigen
            && $areaDestino->id_empresa_direccion !== $areaOrigen->id_empresa_direccion;
        $cambiaArea = $areaDestino && $areaDestino->id !== $colaborador->id_area;
        $cambiaProyecto = !empty($datos['id_proyecto_destino'])
            && (int) $datos['id_proyecto_destino'] !== (int) $principal?->id_proyecto;

        if (!$cambiaArea && !$cambiaProyecto) {
            throw new ReglaNegocioException('La transferencia debe cambiar el área o el proyecto principal.');
        }

        // Transferencia parcial: solo una parte del tiempo pasa al proyecto destino; el resto sigue en el principal
        $porcentaje = round((float) ($datos['porcentaje'] ?? 100), 2);
        if ($porcentaje < 100) {
            if (!$cambiaProyecto) {
                throw new ReglaNegocioException('Para transferir una parte del tiempo indica el proyecto destino.');
            }
            if ($cambiaArea) {
                throw new ReglaNegocioException('Una transferencia parcial no cambia de área; para cambiar de área transfiere el 100%.');
            }
            $yaAsignado = AsignacionProyecto::where('id_colaborador', $colaborador->id)->vigentes()
                ->where('id_proyecto', $datos['id_proyecto_destino'])->exists();
            if ($yaAsignado) {
                throw new ReglaNegocioException('El colaborador ya tiene una asignación en ese proyecto; ajústala desde Proyectos.');
            }
            $disponible = $this->asignaciones->disponible($colaborador);
            if ($porcentaje >= $disponible) {
                throw new ReglaNegocioException(sprintf(
                    'El proyecto principal debe conservar una parte del tiempo: puedes transferir menos de %s%%.', rtrim(rtrim(number_format($disponible, 2), '0'), '.')
                ));
            }
        }
        $tipo = match (true) {
            $cambiaDireccion && $cambiaProyecto => Transferencia::TIPO_AMBOS,
            $cambiaArea => Transferencia::TIPO_DIRECCION,
            default => Transferencia::TIPO_PROYECTO,
        };

        if (!empty($datos['id_jefe_destino'])) {
            $this->jerarquia->validarJefe($colaborador, (int) $datos['id_jefe_destino']);
        }

        // Quien tiene equipo y cambia de dirección deja a sus subordinados con otro jefe
        $tieneEquipo = Colaborador::where('id_jefe_inmediato', $colaborador->id)->activos()->exists();
        if ($cambiaDireccion && $tieneEquipo && empty($datos['id_jefe_reemplazo'])) {
            throw new ReglaNegocioException(
                'El colaborador tiene subordinados y cambia de dirección: indique a quién reportarán (id_jefe_reemplazo).'
            );
        }

        $t = Transferencia::create([
            'id_colaborador' => $colaborador->id,
            'tipo' => $tipo,
            'id_area_origen' => $colaborador->id_area,
            'id_proyecto_origen' => $principal?->id_proyecto,
            'id_puesto_origen' => $colaborador->id_puesto,
            'id_jefe_origen' => $colaborador->id_jefe_inmediato,
            'id_area_destino' => $cambiaArea ? $areaDestino->id : null,
            'id_proyecto_destino' => $cambiaProyecto ? (int) $datos['id_proyecto_destino'] : null,
            'porcentaje' => $porcentaje,
            'id_puesto_destino' => $datos['id_puesto_destino'] ?? null,
            'id_jefe_destino' => $datos['id_jefe_destino'] ?? null,
            'id_jefe_reemplazo' => $datos['id_jefe_reemplazo'] ?? null,
            'sueldo_destino' => $datos['sueldo_destino'] ?? null,
            'compensaciones_destino' => $datos['compensaciones_destino'] ?? null,
            'viaticos_destino' => $datos['viaticos_destino'] ?? null,
            'fecha_efectiva' => $datos['fecha_efectiva'],
            'motivo' => $datos['motivo'],
            'estatus' => Transferencia::PENDIENTE,
            'solicitado_por' => $solicitante->id,
        ]);

        $resultado = $this->autorizaciones->iniciar(Transferencia::TRAMITE, $t->id, [
            'colaborador' => $colaborador,
            'solicitante' => $solicitante,
            'area_origen' => $areaOrigen,
            'area_destino' => $cambiaArea ? $areaDestino : null,
            'proyecto_destino' => $cambiaProyecto ? Proyecto::find($datos['id_proyecto_destino']) : null,
            'descripcion' => $this->describir($t),
        ]);

        BitacoraService::registrar('SOLICITAR_TRANSFERENCIA', $t, $this->describir($t), null, $t->toArray(), $colaborador->id);

        if ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
            $this->marcarAutorizada($t);
        }
        return $t->fresh();
    }

    public function responder(Transferencia $t, int $idAutorizacion, Colaborador $usuario, bool $autoriza, ?string $comentario): Transferencia
    {
        if ($t->estatus !== Transferencia::PENDIENTE) {
            throw new ReglaNegocioException('La transferencia ya no está pendiente de autorización.');
        }
        $a = $t->autorizaciones()->whereKey($idAutorizacion)->firstOrFail();
        $resultado = $this->autorizaciones->responder($a, $usuario, $autoriza, $comentario, $this->describir($t));

        if ($resultado === AutorizacionService::RESULTADO_RECHAZADO) {
            $t->update(['estatus' => Transferencia::RECHAZADA]);
            BitacoraService::registrar('RECHAZAR_TRANSFERENCIA', $t, $comentario, null, null, $t->id_colaborador);
            $this->notificaciones->resultadoTramite($t->solicitante, 'Transferencia', 'Rechazada', $this->describir($t) . " Motivo: {$comentario}");
        } elseif ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
            $this->marcarAutorizada($t);
        }
        return $t->fresh();
    }

    public function cancelar(Transferencia $t, string $motivo): void
    {
        if (!in_array($t->estatus, [Transferencia::PENDIENTE, Transferencia::AUTORIZADA], true)) {
            throw new ReglaNegocioException('Solo se cancelan transferencias pendientes o autorizadas sin aplicar.');
        }
        $this->autorizaciones->cancelar(Transferencia::TRAMITE, $t->id);
        $t->update(['estatus' => Transferencia::CANCELADA]);
        BitacoraService::registrar('CANCELAR_TRANSFERENCIA', $t, $motivo, null, null, $t->id_colaborador);
    }

    /** Aplica los cambios al expediente. Se llama al autorizar (si la fecha ya llegó) o desde el comando diario. */
    public function aplicar(Transferencia $t): void
    {
        if ($t->estatus !== Transferencia::AUTORIZADA) {
            throw new ReglaNegocioException('Solo se aplican transferencias autorizadas.');
        }

        DB::transaction(function () use ($t) {
            $c = $t->colaborador;
            $fecha = $t->fecha_efectiva->toDateString();
            $antes = $c->only(['id_area', 'id_empresa', 'id_puesto', 'id_jefe_inmediato']);

            if ($t->id_jefe_reemplazo) {
                $this->jerarquia->reasignarSubordinados($c, $t->id_jefe_reemplazo, $fecha);
            }
            if ($t->id_area_destino) {
                $area = Area::with('empresaDireccion')->find($t->id_area_destino);
                $c->id_area = $area->id;
                $c->id_empresa = $area->empresaDireccion->id_empresa;
            }
            if ($t->id_puesto_destino) {
                $c->id_puesto = $t->id_puesto_destino;
            }
            $c->save();

            if ($t->id_jefe_destino) {
                $this->jerarquia->cambiarJefe($c, $t->id_jefe_destino, $fecha);
            }
            if ($t->id_proyecto_destino && (float) $t->porcentaje < 100) {
                // Parcial: el colaborador reparte su tiempo; el principal conserva el resto
                $this->asignaciones->asignarAdicional($c, $t->id_proyecto_destino, (float) $t->porcentaje, $fecha, $t->id);
            } elseif ($t->id_proyecto_destino) {
                $this->asignaciones->asignarPrincipal($c, $t->id_proyecto_destino, $fecha, $t->id);
            }
            if ($t->sueldo_destino !== null) {
                HistorialSueldo::where('id_colaborador', $c->id)->whereNull('fecha_fin')->update(['fecha_fin' => $fecha]);
                HistorialSueldo::create([
                    'id_colaborador' => $c->id,
                    'sueldo' => $t->sueldo_destino,
                    'compensaciones' => $t->compensaciones_destino ?? 0,
                    'viaticos' => $t->viaticos_destino ?? 0,
                    'fecha_inicio' => $fecha,
                    'motivo' => "Transferencia #{$t->id}",
                    'id_transferencia' => $t->id,
                    'registrado_por' => auth()->id(),
                ]);
                $c->update(['sueldo_contrato' => $t->sueldo_destino]);
            }

            $t->update(['estatus' => Transferencia::APLICADA, 'aplicada_at' => now()]);
            BitacoraService::registrar(
                'APLICAR_TRANSFERENCIA', $t, $this->describir($t), $antes,
                $c->fresh()->only(['id_area', 'id_empresa', 'id_puesto', 'id_jefe_inmediato']), $c->id
            );
        });
    }

    /** Aplica las transferencias autorizadas cuya fecha efectiva ya llegó. */
    public function aplicarVencidas(): int
    {
        $pendientes = Transferencia::where('estatus', Transferencia::AUTORIZADA)
            ->whereDate('fecha_efectiva', '<=', Carbon::today())->get();
        foreach ($pendientes as $t) {
            $this->aplicar($t);
        }
        return $pendientes->count();
    }

    private function marcarAutorizada(Transferencia $t): void
    {
        $t->update(['estatus' => Transferencia::AUTORIZADA]);
        $this->notificaciones->resultadoTramite($t->solicitante, 'Transferencia', 'Autorizada', $this->describir($t));
        if ($t->fecha_efectiva->lte(Carbon::today())) {
            $this->aplicar($t->fresh());
        }
    }

    public function describir(Transferencia $t): string
    {
        $t->loadMissing(['colaborador', 'areaDestino', 'proyectoDestino']);
        $partes = ["Transferencia de {$t->colaborador->nombre_completo}"];
        if ($t->areaDestino) {
            $partes[] = "al área {$t->areaDestino->nombre}";
        }
        if ($t->proyectoDestino) {
            $partes[] = "al proyecto {$t->proyectoDestino->nombre}"
                . ((float) $t->porcentaje < 100 ? ' con el ' . rtrim(rtrim(number_format((float) $t->porcentaje, 2), '0'), '.') . '% de su tiempo' : '');
        }
        $partes[] = 'a partir del ' . $t->fecha_efectiva->format('d/m/Y') . '.';
        return implode(' ', $partes);
    }
}
