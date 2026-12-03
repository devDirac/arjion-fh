<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class TipoDocumento extends Model
{
    protected $table = 'fh_cat_tipos_documento';
    protected $guarded = ['id'];

    protected $casts = [
        'obligatorio' => 'boolean',
        'maneja_vencimiento' => 'boolean',
    ];
}
