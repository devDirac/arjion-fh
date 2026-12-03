<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Delegacion extends Model
{
    protected $table = 'fh_delegaciones';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
    ];

    public function suplente()
    {
        return $this->belongsTo(Colaborador::class, 'id_suplente');
    }

    public function autorizador()
    {
        return $this->belongsTo(Colaborador::class, 'id_autorizador');
    }
}
