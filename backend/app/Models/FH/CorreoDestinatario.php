<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class CorreoDestinatario extends Model
{
    public const PENDIENTE = 'PENDIENTE';
    public const ENVIADO = 'ENVIADO';
    public const ERROR = 'ERROR';
    public const SIN_CORREO = 'SIN_CORREO';

    public $timestamps = false;
    protected $table = 'fh_correo_destinatarios';
    protected $guarded = ['id'];
    protected $casts = ['enviado_at' => 'datetime'];

    public function correoMasivo()
    {
        return $this->belongsTo(CorreoMasivo::class, 'id_correo');
    }

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }
}
