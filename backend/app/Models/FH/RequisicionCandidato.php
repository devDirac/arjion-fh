<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class RequisicionCandidato extends Model
{
    public const REGISTRADO = 'REGISTRADO';
    public const EN_ENTREVISTA = 'EN_ENTREVISTA';
    public const SELECCIONADO = 'SELECCIONADO';
    public const DESCARTADO = 'DESCARTADO';
    public const CONTRATADO = 'CONTRATADO';
    public const ESTATUS = [self::REGISTRADO, self::EN_ENTREVISTA, self::SELECCIONADO, self::DESCARTADO, self::CONTRATADO];

    protected $table = 'fh_requisicion_candidatos';
    protected $guarded = ['id'];
    protected $hidden = ['cv_path'];
    protected $appends = ['nombre_completo', 'tiene_cv'];

    protected $casts = [
        'fecha_entrevista' => 'datetime:Y-m-d H:i',
        'fecha_notificacion' => 'date:Y-m-d',
        'fecha_inicio_labores' => 'date:Y-m-d',
        'sueldo_base' => 'decimal:2',
        'compensacion' => 'decimal:2',
    ];

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido_paterno} {$this->apellido_materno}");
    }

    public function getTieneCvAttribute(): bool
    {
        return !empty($this->attributes['cv_path'] ?? null);
    }

    public function requisicion()
    {
        return $this->belongsTo(Requisicion::class, 'id_requisicion');
    }

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }
}
