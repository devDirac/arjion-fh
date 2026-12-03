<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorCurso extends Model
{
    protected $table = 'fh_colaborador_cursos';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'total_horas' => 'float',
    ];
}
