<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/** Requisición de personal (vacante a cubrir). */
class Requisicion extends Model
{
    public const TRAMITE = 'REQUISICION';

    public const POR_AUTORIZAR = 'POR_AUTORIZAR';
    public const AUTORIZADA = 'AUTORIZADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';
    public const CUBIERTA = 'CUBIERTA';
    public const ESTATUS = [self::POR_AUTORIZAR, self::AUTORIZADA, self::RECHAZADA, self::CANCELADA, self::CUBIERTA];

    public const TIPOS_VACANTE = ['NUEVA', 'SUSTITUCION'];
    public const TEMPORALIDADES = ['INDETERMINADO', 'DETERMINADO', 'PROYECTO'];

    protected $table = 'fh_requisiciones';
    protected $guarded = ['id'];

    protected $casts = [
        'fecha_requerida' => 'date:Y-m-d',
        'sueldo_pretendido' => 'decimal:2',
        'sueldo_autorizado' => 'decimal:2',
        'requiere_computo' => 'boolean',
        'autorizada_at' => 'datetime',
        'cubierta_at' => 'datetime',
    ];

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function area()
    {
        return $this->belongsTo(Area::class, 'id_area');
    }

    public function puesto()
    {
        return $this->belongsTo(Puesto::class, 'id_puesto');
    }

    public function proyecto()
    {
        return $this->belongsTo(Proyecto::class, 'id_proyecto');
    }

    public function ubicacion()
    {
        return $this->belongsTo(Ubicacion::class, 'id_ubicacion');
    }

    public function escolaridad()
    {
        return $this->belongsTo(Escolaridad::class, 'id_escolaridad');
    }

    public function jefe()
    {
        return $this->belongsTo(Colaborador::class, 'id_jefe');
    }

    public function entrevistador()
    {
        return $this->belongsTo(Colaborador::class, 'id_entrevistador');
    }

    public function sustituye()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador_sustituye');
    }

    public function solicitante()
    {
        return $this->belongsTo(Colaborador::class, 'solicitado_por');
    }

    public function candidatos()
    {
        return $this->hasMany(RequisicionCandidato::class, 'id_requisicion')->orderBy('id');
    }

    public function autorizaciones()
    {
        return $this->hasMany(Autorizacion::class, 'id_tramite')->where('tipo_tramite', self::TRAMITE)->orderBy('orden');
    }

    /** Sueldo con el que se cubre la plaza: el autorizado si lo ajustaron, si no el pretendido. */
    public function getSueldoVigenteAttribute(): ?string
    {
        return $this->sueldo_autorizado ?? $this->sueldo_pretendido;
    }

    public function contratados(): int
    {
        return $this->candidatos()->where('estatus', RequisicionCandidato::CONTRATADO)->count();
    }
}
