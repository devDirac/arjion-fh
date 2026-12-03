<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class CorreoMasivo extends Model
{
    public const EN_COLA = 'EN_COLA';
    public const ENVIANDO = 'ENVIANDO';
    public const TERMINADO = 'TERMINADO';

    protected $table = 'fh_correos_masivos';
    protected $guarded = ['id'];

    protected $casts = [
        'filtros' => 'array',
        'adjuntos' => 'array',
        'terminado_at' => 'datetime',
    ];

    public function destinatarios()
    {
        return $this->hasMany(CorreoDestinatario::class, 'id_correo');
    }

    public function remitente()
    {
        return $this->belongsTo(Colaborador::class, 'enviado_por');
    }
}
