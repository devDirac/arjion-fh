<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorVacuna extends Model
{
    protected $table = 'fh_colaborador_vacunas';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_aplicacion' => 'date:Y-m-d',
    ];

    public function vacuna()
    {
        return $this->belongsTo(Vacuna::class, 'id_vacuna');
    }
}
