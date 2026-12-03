<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class HistorialJefeInmediato extends Model
{
    protected $table = 'fh_historial_jefe_inmediato';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
    ];

    public function jefe()
    {
        return $this->belongsTo(Colaborador::class, 'id_jefe');
    }
}
