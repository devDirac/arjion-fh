<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Model;

/**
 * Paso de autorización de un trámite. Solo el paso con estatus PENDIENTE puede responderse;
 * los siguientes esperan en EN_ESPERA.
 * Se asigna a una persona (id_autorizador) o a un rol (id_rol, opcionalmente limitado a id_empresa):
 * en ese caso cualquiera con el rol puede responder.
 */
class Autorizacion extends Model
{
    public const EN_ESPERA = 'EN_ESPERA';
    public const PENDIENTE = 'PENDIENTE';
    public const AUTORIZADA = 'AUTORIZADA';
    public const RECHAZADA = 'RECHAZADA';
    public const CANCELADA = 'CANCELADA';

    protected $table = 'fh_autorizaciones';
    protected $guarded = ['id'];

    protected $casts = [
        'respondida_at' => 'datetime',
    ];

    public function autorizador()
    {
        return $this->belongsTo(Colaborador::class, 'id_autorizador');
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol');
    }

    public function empresa()
    {
        return $this->belongsTo(Empresa::class, 'id_empresa');
    }

    public function respondio()
    {
        return $this->belongsTo(Colaborador::class, 'id_respondio');
    }
}
