<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class TipoIncidencia extends Model
{
    protected $table = 'fh_cat_tipos_incidencia';
    protected $guarded = ['id'];

    protected $casts = [
        'descuenta_vacaciones' => 'boolean',
        'requiere_folio' => 'boolean',
    ];

    public const HOME_OFFICE = 'HOME_OFFICE';
    public const VACACIONES = 'VACACIONES';
    public const INCAPACIDAD = 'INCAPACIDAD';
}
