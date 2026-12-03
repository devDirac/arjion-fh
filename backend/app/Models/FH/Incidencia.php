<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/** Home Office, vacaciones e incapacidades. Pasan por autorización (trámite INCIDENCIA). */
class Incidencia extends Model
{
    public const TRAMITE = 'INCIDENCIA';

    public const POR_AUTORIZAR = 'POR_AUTORIZAR';
    public const AUTORIZADA = 'AUTORIZADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';

    /** Las que ocupan días (para traslapes y consultas por defecto). */
    public const VIGENTES = [self::POR_AUTORIZAR, self::AUTORIZADA];

    protected $table = 'fh_incidencias';
    protected $guarded = ['id'];
    protected $hidden = ['archivo_path'];
    protected $appends = ['tiene_archivo'];

    public function getTieneArchivoAttribute(): bool
    {
        return !empty($this->attributes['archivo_path'] ?? null);
    }

    protected $casts = [
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
        'cancelado_at' => 'datetime',
    ];

    public function tipo()
    {
        return $this->belongsTo(TipoIncidencia::class, 'id_tipo_incidencia');
    }

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }

    public function registro()
    {
        return $this->belongsTo(Colaborador::class, 'registrado_por');
    }

    public function autorizaciones()
    {
        return $this->hasMany(Autorizacion::class, 'id_tramite')->where('tipo_tramite', self::TRAMITE)->orderBy('orden');
    }
}
