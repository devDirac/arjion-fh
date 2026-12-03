<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Proyecto extends Model
{
    protected $table = 'fh_cat_proyectos';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function direccion()
    {
        return $this->belongsTo(Direccion::class, 'id_direccion');
    }
}
