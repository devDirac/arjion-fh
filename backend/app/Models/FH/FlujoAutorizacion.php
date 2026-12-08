<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class FlujoAutorizacion extends Model
{
    protected $table = 'fh_flujos_autorizacion';
    protected $guarded = ['id'];

    public const JEFE_INMEDIATO = 'JEFE_INMEDIATO';
    public const DIRECTOR_ORIGEN = 'DIRECTOR_ORIGEN';
    public const DIRECTOR_DESTINO = 'DIRECTOR_DESTINO';
    public const ROL = 'ROL';
    public const COLABORADOR = 'COLABORADOR';
    /** Cualquier colaborador activo con el rol DIRECTOR_GENERAL en la empresa del trámite. */
    public const DIRECTOR_GENERAL = 'DIRECTOR_GENERAL';

    public const TIPOS = [self::JEFE_INMEDIATO, self::DIRECTOR_ORIGEN, self::DIRECTOR_DESTINO, self::DIRECTOR_GENERAL, self::ROL, self::COLABORADOR];

    /** Trámites que usan el motor de autorizaciones. */
    public const TRAMITES = ['TRANSFERENCIA', 'REQUISICION', 'INCIDENCIA', 'SUELDO'];

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol');
    }
}
