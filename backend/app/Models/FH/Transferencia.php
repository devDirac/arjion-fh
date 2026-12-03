<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Transferencia extends Model
{
    public const TRAMITE = 'TRANSFERENCIA';

    public const PENDIENTE = 'PENDIENTE';
    public const AUTORIZADA = 'AUTORIZADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';
    public const APLICADA = 'APLICADA';

    public const TIPO_PROYECTO = 'PROYECTO';
    public const TIPO_DIRECCION = 'DIRECCION';
    public const TIPO_AMBOS = 'AMBOS';

    protected $table = 'fh_transferencias';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_efectiva' => 'date:Y-m-d',
        'aplicada_at' => 'datetime',
        'sueldo_destino' => 'decimal:2',
        'porcentaje' => 'float',
        'compensaciones_destino' => 'decimal:2',
        'viaticos_destino' => 'decimal:2',
    ];

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }

    public function solicitante()
    {
        return $this->belongsTo(Colaborador::class, 'solicitado_por');
    }

    public function areaOrigen()
    {
        return $this->belongsTo(Area::class, 'id_area_origen');
    }

    public function areaDestino()
    {
        return $this->belongsTo(Area::class, 'id_area_destino');
    }

    public function proyectoOrigen()
    {
        return $this->belongsTo(Proyecto::class, 'id_proyecto_origen');
    }

    public function proyectoDestino()
    {
        return $this->belongsTo(Proyecto::class, 'id_proyecto_destino');
    }

    public function puestoDestino()
    {
        return $this->belongsTo(Puesto::class, 'id_puesto_destino');
    }

    public function jefeDestino()
    {
        return $this->belongsTo(Colaborador::class, 'id_jefe_destino');
    }

    public function autorizaciones()
    {
        return $this->hasMany(Autorizacion::class, 'id_tramite')
            ->where('tipo_tramite', self::TRAMITE)
            ->orderBy('orden');
    }
}
