<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\CambioSueldo;
use App\Models\FH\Colaborador;
use App\Models\FH\HistorialSueldo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Cambio de sueldo como trámite: Factor Humano lo solicita, lo autoriza la Dirección General (flujo SUELDO,
 * configurable) y no cambia nada hasta que se autoriza. Ya autorizado, se aplica al historial en su fecha
 * de inicio (al momento si ya llegó; si no, con el comando diario fh:aplicar-transferencias).
 */
class CambioSueldoService
{
    public function __construct(
        private AutorizacionService $autorizaciones,
        private SueldoService $sueldos,
        private NotificacionService $notificaciones,
    ) {
    }

    public function solicitar(Colaborador $c, array $datos, Colaborador $solicitante): CambioSueldo
    {
        if ($c->estatus !== Colaborador::ACTIVO) {
            throw new ReglaNegocioException('Solo se cambia el sueldo de colaboradores activos.');
        }
        if (CambioSueldo::where('id_colaborador', $c->id)->whereIn('estatus', [CambioSueldo::PENDIENTE, CambioSueldo::AUTORIZADA])->exists()) {
            throw new ReglaNegocioException('Ya hay un cambio de sueldo en trámite para este colaborador; espera a que se aplique o cancélalo.');
        }
        $vigente = HistorialSueldo::where('id_colaborador', $c->id)->whereNull('fecha_fin')->latest('fecha_inicio')->first();
        $inicio = Carbon::parse($datos['fecha_inicio'])->toDateString();
        if ($vigente && $vigente->fecha_inicio->toDateString() > $inicio) {
            throw new ReglaNegocioException(
                "El sueldo vigente empezó el {$vigente->fecha_inicio->format('d/m/Y')}; el nuevo debe empezar ese día o después.",
                ['fecha_inicio' => ['Debe ser igual o posterior al inicio del sueldo vigente.']]
            );
        }

        return DB::transaction(function () use ($c, $datos, $solicitante, $inicio) {
            $cs = CambioSueldo::create([
                'id_colaborador' => $c->id,
                'sueldo_anterior' => $c->sueldo_contrato,
                'fecha_inicio' => $inicio,
                'motivo' => $datos['motivo'],
                'estatus' => CambioSueldo::PENDIENTE,
                'solicitado_por' => $solicitante->id,
            ] + collect(SueldoService::CONCEPTOS)->mapWithKeys(fn ($k) => [$k => (float) ($datos[$k] ?? 0)])->all());

            $resultado = $this->autorizaciones->iniciar(CambioSueldo::TRAMITE, $cs->id, [
                'colaborador' => $c,
                'solicitante' => $solicitante,
                'area_origen' => $c->area,
                'descripcion' => $this->describir($cs),
            ]);
            BitacoraService::registrar('SOLICITAR_CAMBIO_SUELDO', $cs, $this->describir($cs), null, null, $c->id);

            if ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
                $this->marcarAutorizada($cs);
            }
            return $cs->fresh(['autorizaciones']);
        });
    }

    public function responder(CambioSueldo $cs, int $idAutorizacion, Colaborador $usuario, bool $autoriza, ?string $comentario): CambioSueldo
    {
        if ($cs->estatus !== CambioSueldo::PENDIENTE) {
            throw new ReglaNegocioException('El cambio de sueldo ya no está pendiente de autorización.');
        }
        $a = $cs->autorizaciones()->whereKey($idAutorizacion)->firstOrFail();
        return DB::transaction(function () use ($cs, $a, $usuario, $autoriza, $comentario) {
            $resultado = $this->autorizaciones->responder($a, $usuario, $autoriza, $comentario, $this->describir($cs));
            if ($resultado === AutorizacionService::RESULTADO_RECHAZADO) {
                $cs->update(['estatus' => CambioSueldo::RECHAZADA]);
                BitacoraService::registrar('RECHAZAR_CAMBIO_SUELDO', $cs, $comentario, null, null, $cs->id_colaborador);
                if ($cs->solicitante) {
                    $this->notificaciones->resultadoTramite($cs->solicitante, 'Cambio de sueldo', 'Rechazado', $this->describir($cs) . " Motivo: {$comentario}");
                }
            } elseif ($resultado === AutorizacionService::RESULTADO_AUTORIZADO) {
                $this->marcarAutorizada($cs);
            }
            return $cs->fresh(['autorizaciones']);
        });
    }

    public function cancelar(CambioSueldo $cs, ?string $motivo = null): void
    {
        if (!in_array($cs->estatus, [CambioSueldo::PENDIENTE, CambioSueldo::AUTORIZADA], true)) {
            throw new ReglaNegocioException('Solo se cancelan cambios de sueldo pendientes o autorizados sin aplicar.');
        }
        $this->autorizaciones->cancelar(CambioSueldo::TRAMITE, $cs->id);
        $cs->update(['estatus' => CambioSueldo::CANCELADA]);
        BitacoraService::registrar('CANCELAR_CAMBIO_SUELDO', $cs, $motivo ?: 'Cancelado', null, null, $cs->id_colaborador);
    }

    public function aplicar(CambioSueldo $cs): void
    {
        if ($cs->estatus !== CambioSueldo::AUTORIZADA) {
            throw new ReglaNegocioException('Solo se aplican cambios de sueldo autorizados.');
        }
        DB::transaction(function () use ($cs) {
            $c = $cs->colaborador;
            if ($c->estatus !== Colaborador::ACTIVO) {
                $cs->update(['estatus' => CambioSueldo::CANCELADA]);
                BitacoraService::registrar('CANCELAR_CAMBIO_SUELDO', $cs, 'El colaborador ya no está activo', null, null, $c->id);
                return;
            }
            $historial = $this->sueldos->cambiar($c, $cs->only(SueldoService::CONCEPTOS) + [
                'fecha_inicio' => $cs->fecha_inicio->toDateString(),
                'motivo' => "{$cs->motivo} (cambio de sueldo #{$cs->id})",
            ], null, false);
            // En el historial queda como quien lo registró el que lo solicitó (no quien lo autorizó)
            $historial->update(['registrado_por' => $cs->solicitado_por]);
            $cs->update(['estatus' => CambioSueldo::APLICADA, 'aplicada_at' => now(), 'id_historial' => $historial->id]);
        });
    }

    /** Aplica los cambios autorizados cuya fecha de inicio ya llegó. */
    public function aplicarVencidos(): int
    {
        $pendientes = CambioSueldo::where('estatus', CambioSueldo::AUTORIZADA)
            ->whereDate('fecha_inicio', '<=', Carbon::today())->get();
        foreach ($pendientes as $cs) {
            $this->aplicar($cs);
        }
        return $pendientes->count();
    }

    private function marcarAutorizada(CambioSueldo $cs): void
    {
        $cs->update(['estatus' => CambioSueldo::AUTORIZADA]);
        if ($cs->solicitante) {
            $this->notificaciones->resultadoTramite($cs->solicitante, 'Cambio de sueldo', 'Autorizado', $this->describir($cs));
        }
        if ($cs->fecha_inicio->lte(Carbon::today())) {
            $this->aplicar($cs->fresh());
        }
    }

    public function describir(CambioSueldo $cs): string
    {
        $cs->loadMissing('colaborador');
        $monto = number_format((float) $cs->sueldo, 2);
        return "Cambio de sueldo de {$cs->colaborador->nombre_completo} a \${$monto} desde el {$cs->fecha_inicio->format('d/m/Y')}";
    }
}
