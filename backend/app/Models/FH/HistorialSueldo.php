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
    ];
}
