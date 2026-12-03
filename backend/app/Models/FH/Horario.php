<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

class Horario extends Model
{
    protected $table = 'fh_horarios';
    protected $guarded = ['id'];

    protected $casts = [
        'es_default' => 'boolean',
    ];

    public function dias()
    {
        return $this->hasMany(HorarioDia::class, 'id_horario')->orderBy('dia_semana');
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function proyecto()
    {
        return $this->belongsTo(Proyecto::class, 'id_proyecto');
    }

    public function getEsPersonalizadoAttribute(): bool
    {
        return $this->id_colaborador !== null;
    }
}
