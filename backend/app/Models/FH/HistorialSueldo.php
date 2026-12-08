<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class HistorialSueldo extends Model
{
    protected $table = 'fh_historial_sueldos';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'sueldo' => 'decimal:2',
        'compensaciones' => 'decimal:2',
        'viaticos' => 'decimal:2',
        'compensacion_especial' => 'decimal:2',
        'prima_vacacional' => 'decimal:2',
        'otros' => 'decimal:2',
    ];

    public function registradoPor()
    {
        return $this->belongsTo(Colaborador::class, 'registrado_por');
    }

    public function transferencia()
    {
        return $this->belongsTo(Transferencia::class, 'id_transferencia');
    }
}
