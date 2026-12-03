<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class HorarioDia extends Model
{
    protected $table = 'fh_horario_dias';
    protected $guarded = ['id'];

    protected $casts = [
        'laborable' => 'boolean',
    ];
}
