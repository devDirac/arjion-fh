<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Bitacora extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'fh_bitacora';
    protected $guarded = ['id'];

    protected $casts = [
        'datos_anteriores' => 'array',
        'datos_nuevos' => 'array',
    ];

    public function usuario()
    {
        return $this->belongsTo(Colaborador::class, 'id_usuario');
    }
}
