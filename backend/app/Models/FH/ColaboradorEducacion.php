<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorEducacion extends Model
{
    protected $table = 'fh_colaborador_educacion';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
    ];

    public function escolaridad()
    {
        return $this->belongsTo(Escolaridad::class, 'id_escolaridad');
    }
}
