<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Asignación de un colaborador a un proyecto con porcentaje y vigencia.
 * Exactamente una asignación vigente es la principal; la suma de las vigentes no pasa de 100.
 */
class AsignacionProyecto extends Model
{
    protected $table = 'fh_asignaciones_proyecto';
    protected $guarded = ['id'];

    protected $casts = [
        'porcentaje' => 'float',
        'es_principal' => 'boolean',
        'fecha_inicio' => 'date:Y-m-d',
        'fecha_fin' => 'date:Y-m-d',
    ];

    public function proyecto()
    {
        return $this->belongsTo(Proyecto::class, 'id_proyecto');
    }

    public function colaborador()
    {
        return $this->belongsTo(Colaborador::class, 'id_colaborador');
    }

    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('fecha_fin');
    }
}
