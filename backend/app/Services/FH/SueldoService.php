<?php

namespace App\Services\FH;

use App\Exceptions\ReglaNegocioException;
use App\Models\FH\Colaborador;
use App\Models\FH\HistorialSueldo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sueldo vigente e historial. Cada cambio cierra el registro vigente y abre uno nuevo; el sueldo vigente
 * (fh_colaboradores.sueldo_contrato) siempre es el del registro abierto. Los cambios llegan por aquí,
 * por una transferencia autorizada (TransferenciaService) o por la edición de datos generales.
 */
class SueldoService
{
    public const CONCEPTOS = ['sueldo', 'compensaciones', 'viaticos', 'compensacion_especial', 'prima_vacacional', 'otros'];

    public function cambiar(Colaborador $c, array $datos, ?int $idTransferencia = null, bool $validarFecha = true): HistorialSueldo
    {
        if ($c->estatus === Colaborador::BAJA) {
            throw new ReglaNegocioException('El colaborador está dado de baja: su sueldo ya no se puede cambiar.');
        }
        $inicio = Carbon::parse($datos['fecha_inicio'] ?? Carbon::today())->toDateString();
        $vigente = HistorialSueldo::where('id_colaborador', $c->id)->whereNull('fecha_fin')->latest('fecha_inicio')->first();
        if ($validarFecha && $vigente && $vigente->fecha_inicio->toDateString() > $inicio) {
            throw new ReglaNegocioException(
                "El sueldo vigente empezó el {$vigente->fecha_inicio->format('d/m/Y')}; el nuevo debe empezar ese día o después.",
                ['fecha_inicio' => ['Debe ser igual o posterior al inicio del sueldo vigente.']]
            );
        }

        return DB::transaction(function () use ($c, $datos, $inicio, $vigente, $idTransferencia) {
            $antes = $vigente?->only(self::CONCEPTOS);
            if ($vigente) {
                $vigente->update(['fecha_fin' => $inicio]);
            }
            $nuevo = HistorialSueldo::create([
                'id_colaborador' => $c->id,
                'fecha_inicio' => $inicio,
                'motivo' => $datos['motivo'] ?? null,
                'id_transferencia' => $idTransferencia,
                'registrado_por' => auth()->id(),
            ] + collect(self::CONCEPTOS)->mapWithKeys(fn ($k) => [$k => (float) ($datos[$k] ?? ($k === 'sueldo' ? 0 : ($vigente?->$k ?? 0)))])->all());
            $c->forceFill(['sueldo_contrato' => $nuevo->sueldo])->save();
            BitacoraService::registrar('CAMBIO_SUELDO', $c, 'Cambio de sueldo' . ($nuevo->motivo ? ": {$nuevo->motivo}" : ''),
                $antes, $nuevo->only(self::CONCEPTOS), $c->id);
            return $nuevo;
        });
    }

    /** Borrador: el sueldo aún no tiene historia; se corrige en su único registro (o se crea). */
    public function ajustarBorrador(Colaborador $c, $sueldo): void
    {
        $registro = HistorialSueldo::where('id_colaborador', $c->id)->whereNull('fecha_fin')->first();
        if ($sueldo === null || $sueldo === '') {
            $registro?->delete();
            return;
        }
        if ($registro) {
            $registro->update(['sueldo' => $sueldo, 'fecha_inicio' => $c->fecha_ingreso ?? $registro->fecha_inicio]);
        } else {
            HistorialSueldo::create([
                'id_colaborador' => $c->id, 'sueldo' => $sueldo, 'motivo' => 'Alta',
                'fecha_inicio' => $c->fecha_ingreso ?? Carbon::today(), 'registrado_por' => auth()->id(),
            ]);
        }
    }

    public function historial(Colaborador $c)
    {
        return HistorialSueldo::where('id_colaborador', $c->id)
            ->with(['registradoPor:id,nombre,apellido_paterno', 'transferencia:id'])
            ->orderByDesc('fecha_inicio')->orderByDesc('id')->get();
    }
}
