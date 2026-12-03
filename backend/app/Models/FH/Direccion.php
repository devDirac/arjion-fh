<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Direccion extends Model
{
    protected $table = 'fh_cat_direcciones';
    protected $guarded = ['id'];

    public function empresas()
    {
        return $this->belongsToMany(Empresa::class, 'fh_empresa_direccion', 'id_direccion', 'id_empresa')
            ->withPivot(['id', 'id_director', 'estatus']);
    }
}
