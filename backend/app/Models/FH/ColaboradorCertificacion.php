<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorCertificacion extends Model
{
    protected $table = 'fh_colaborador_certificaciones';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_obtencion' => 'date:Y-m-d',
        'fecha_vencimiento' => 'date:Y-m-d',
    ];

    public function certificacion()
    {
        return $this->belongsTo(Certificacion::class, 'id_certificacion');
    }
}
