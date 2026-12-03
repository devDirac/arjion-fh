<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Rol extends Model
{
    public const PROPIO = 'PROPIO';
    public const EQUIPO = 'EQUIPO';
    public const AREA = 'AREA';
    public const DIRECCION = 'DIRECCION';
    public const EMPRESA = 'EMPRESA';
    public const TODO = 'TODO';

    /** De menor a mayor alcance. */
    public const ALCANCES = [self::PROPIO, self::EQUIPO, self::AREA, self::DIRECCION, self::EMPRESA, self::TODO];

    protected $table = 'fh_roles';
    protected $guarded = ['id'];

    public function permisos()
    {
        return $this->belongsToMany(Permiso::class, 'fh_rol_permiso', 'id_rol', 'id_permiso')
            ->withPivot('alcance')
            ->withTimestamps();
    }

    public function colaboradores()
    {
        return $this->belongsToMany(Colaborador::class, 'fh_colaborador_rol', 'id_rol', 'id_colaborador');
    }
}
