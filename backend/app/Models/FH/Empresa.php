<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Empresa extends Model
{
    protected $table = 'fh_cat_empresas';
    protected $guarded = ['id'];

    public function direcciones()
    {
        return $this->belongsToMany(Direccion::class, 'fh_empresa_direccion', 'id_empresa', 'id_direccion')
            ->withPivot(['id', 'id_director', 'estatus']);
    }
}
