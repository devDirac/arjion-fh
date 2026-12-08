<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/** Solicitud de cambio de sueldo: la registra Factor Humano y la autoriza Dirección General. */
class CambioSueldo extends Model
{
    public const TRAMITE = 'SUELDO';
    public const PENDIENTE = 'PENDIENTE';
    public const AUTORIZADA = 'AUTORIZADA';
    public const APLICADA = 'APLICADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';

    protected $table = 'fh_cambios_sueldo';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'aplicada_at' => 'datetime',
        'sueldo' => 'decimal:2',
        'compensaciones' => 'decimal:2',
        'viaticos' => 'decimal:2',
        'compensacion_especial' => 'decimal:2',
        'prima_vacacional' => 'decimal:2',
        'otros' => 'decimal:2',
        'sueldo_anterior' => 'decimal:2',
    ];

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }

    public function solicitante()
    {
        return $this->belongsTo(Colaborador::class, 'solicitado_por');
    }

    public function autorizaciones()
    {
        return $this->hasMany(Autorizacion::class, 'id_tramite')
            ->where('tipo_tramite', self::TRAMITE)
            ->orderBy('orden');
    }
}
