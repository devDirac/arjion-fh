<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/** Módulo de la suite de Arjion (tarjeta del portal). Ver la migración create_fh_modulos_suite. */
class Modulo extends Model
{
    public const INTERNO = 'INTERNO';
    public const ARJION_ID = 'ARJION_ID';
    public const EXTERNO = 'EXTERNO';
    public const TIPOS = [self::INTERNO, self::ARJION_ID, self::EXTERNO];

    public const ACTIVO = 'ACTIVO';
    public const PROXIMAMENTE = 'PROXIMAMENTE';
    public const INACTIVO = 'INACTIVO';
    public const ESTADOS = [self::ACTIVO, self::PROXIMAMENTE, self::INACTIVO];

    /** Factor Humano: sin acceso a este módulo no se puede usar su API (middleware fh.modulo:fh). */
    public const FH = 'fh';

    protected $table = 'fh_modulos';
    protected $guarded = ['id'];
    protected $casts = ['acceso_general' => 'boolean', 'orden' => 'integer'];

    public function colaboradores()
    {
        return $this->belongsToMany(Colaborador::class, 'fh_colaborador_modulo', 'id_modulo', 'id_colaborador')
            ->withTimestamps();
    }
}
