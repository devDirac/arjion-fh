<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Area extends Model
{
    protected $table = 'fh_cat_areas';
    protected $guarded = ['id'];

    public function empresaDireccion()
    {
        return $this->belongsTo(EmpresaDireccion::class, 'id_empresa_direccion');
    }

    public function responsable()
    {
        return $this->belongsTo(Colaborador::class, 'id_responsable');
    }

    public function colaboradores()
    {
        return $this->hasMany(Colaborador::class, 'id_area');
    }
}
