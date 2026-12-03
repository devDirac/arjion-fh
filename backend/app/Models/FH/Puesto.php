<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Puesto extends Model
{
    protected $table = 'fh_cat_puestos';
    protected $guarded = ['id'];

    protected $casts = [
        'requiere_titulo' => 'boolean',
        'evaluacion' => 'boolean',
    ];

    public function nivelJerarquico()
    {
        return $this->belongsTo(NivelJerarquico::class, 'id_nivel_jerarquico');
    }
}
