<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class ColaboradorDocumento extends Model
{
    public const CARGADO = 'CARGADO';
    public const NO_APLICA = 'NO_APLICA';
    public const NO_CUENTA = 'NO_CUENTA';

    public const PENDIENTE = 'PENDIENTE';
    public const VALIDADO = 'VALIDADO';
    public const RECHAZADO = 'RECHAZADO';

    protected $table = 'fh_colaborador_documentos';
    protected $guarded = ['id'];
    protected $hidden = ['archivo_path'];

    protected $casts = [
        'fecha_vencimiento' => 'date:Y-m-d',
        'validado_at' => 'datetime',
        'vigente' => 'boolean',
    ];

    public function tipoDocumento()
    {
        return $this->belongsTo(TipoDocumento::class, 'id_tipo_documento');
    }

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }
}
