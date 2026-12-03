<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorDomicilio extends Model
{
    protected $table = 'fh_colaborador_domicilios';
    protected $guarded = ['id'];

    protected $casts = [
        'latitud' => 'float',
        'longitud' => 'float',
    ];
}
