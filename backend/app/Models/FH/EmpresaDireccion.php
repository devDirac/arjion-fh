<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/**
 * Vínculo de una dirección del catálogo con una empresa. Guarda al director de esa
 * dirección en esa empresa y es el padre de las áreas.
 */
class EmpresaDireccion extends Model
{
    protected $table = 'fh_empresa_direccion';
    protected $guarded = ['id'];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function direccion()
    {
        return $this->belongsTo(Direccion::class, 'id_direccion');
    }

    public function director()
    {
        return $this->belongsTo(Colaborador::class, 'id_director');
    }

    public function areas()
    {
        return $this->hasMany(Area::class, 'id_empresa_direccion');
    }
}
