<?php

namespace App\Models\FH;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Expediente central del colaborador. Es también el modelo autenticable del módulo
 * (los tokens de Sanctum se emiten a nombre del colaborador).
 */
class Colaborador extends Authenticatable
{
    use HasApiTokens;

    public const BORRADOR = 'BORRADOR';
    public const ACTIVO = 'ACTIVO';
    public const BAJA = 'BAJA';
    public const ESTATUS = [self::BORRADOR, self::ACTIVO, self::BAJA];

    protected $table = 'fh_colaboradores';
    protected $guarded = ['id', 'created_by', 'updated_by'];

    // Datos que solo ve quien tiene el permiso colaboradores.ver_sensibles
    public const CAMPOS_SENSIBLES = ['sueldo_contrato', 'nss', 'curp', 'rfc', 'alergias', 'tipo_sangre'];

    protected $casts = [
        'fecha_nacimiento' => 'date:Y-m-d',
        'fecha_ingreso' => 'date:Y-m-d',
        'fecha_baja' => 'date:Y-m-d',
        'fecha_fin_relacion' => 'date:Y-m-d',
        'rotacion' => 'boolean',
        'recontratable' => 'boolean',
        'debe_cambiar_password' => 'boolean',
        'password_actualizado_at' => 'datetime',
        'ultimo_acceso_at' => 'datetime',
        'sueldo_contrato' => 'decimal:2',
    ];

    protected $appends = ['nombre_completo', 'tiene_foto'];
    protected $hidden = ['foto_path', 'remember_token', 'password', 'password_legacy'];

    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->nombre} {$this->apellido_paterno} {$this->apellido_materno}");
    }

    /** La foto se sirve por getFotoColaborador; aquí solo se indica si existe. */
    public function getTieneFotoAttribute(): bool
    {
        return !empty($this->attributes['foto_path'] ?? null);
    }

    /* ---------- Organización ---------- */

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

    public function jefeInmediato()
    {
        return $this->belongsTo(Colaborador::class, 'id_jefe_inmediato');
    }

    public function subordinados()
    {
        return $this->hasMany(Colaborador::class, 'id_jefe_inmediato');
    }

    public function ubicacion()
    {
        return $this->belongsTo(Ubicacion::class, 'id_ubicacion');
    }

    public function transporte()
    {
        return $this->belongsTo(Transporte::class, 'id_transporte');
    }

    public function horario()
    {
        return $this->belongsTo(Horario::class, 'id_horario');
    }

    public function escolaridad()
    {
        return $this->belongsTo(Escolaridad::class, 'id_escolaridad');
    }

    public function motivoBaja()
    {
        return $this->belongsTo(MotivoBaja::class, 'id_motivo_baja');
    }

    public function roles()
    {
        return $this->belongsToMany(Rol::class, 'fh_colaborador_rol', 'id_colaborador', 'id_rol')->withTimestamps();
    }

    /** Módulos de la suite asignados en lo particular (además de los de acceso general). */
    public function modulos()
    {
        return $this->belongsToMany(Modulo::class, 'fh_colaborador_modulo', 'id_colaborador', 'id_modulo')->withTimestamps();
    }

    /* ---------- Expediente ---------- */

    public function domicilio()
    {
        return $this->hasOne(ColaboradorDomicilio::class, 'id_colaborador');
    }

    public function documentos()
    {
        return $this->hasMany(ColaboradorDocumento::class, 'id_colaborador');
    }

    public function educacion()
    {
        return $this->hasMany(ColaboradorEducacion::class, 'id_colaborador');
    }

    public function experiencia()
    {
        return $this->hasMany(ColaboradorExperiencia::class, 'id_colaborador');
    }

    public function certificaciones()
    {
        return $this->hasMany(ColaboradorCertificacion::class, 'id_colaborador');
    }

    public function idiomas()
    {
        return $this->hasMany(ColaboradorIdioma::class, 'id_colaborador');
    }

    public function cursos()
    {
        return $this->hasMany(ColaboradorCurso::class, 'id_colaborador');
    }

    public function vacunas()
    {
        return $this->hasMany(ColaboradorVacuna::class, 'id_colaborador');
    }

    public function incidencias()
    {
        return $this->hasMany(Incidencia::class, 'id_colaborador');
    }

    public function historialSueldos()
    {
        return $this->hasMany(HistorialSueldo::class, 'id_colaborador');
    }

    public function historialJefes()
    {
        return $this->hasMany(HistorialJefeInmediato::class, 'id_colaborador');
    }

    public function asignaciones()
    {
        return $this->hasMany(AsignacionProyecto::class, 'id_colaborador');
    }

    public function asignacionesVigentes()
    {
        return $this->hasMany(AsignacionProyecto::class, 'id_colaborador')->whereNull('fecha_fin');
    }

    /* ---------- Scopes ---------- */

    public function scopeActivos(Builder $q): Builder
    {
        return $q->where('estatus', self::ACTIVO);
    }

    /**
     * Búsqueda libre: cada palabra debe aparecer en el nombre, algún apellido, número de control, correo o usuario.
     * Así "Edith Retana" o "Sandra Ruiz Osio" encuentran a la persona aunque cada parte esté en otro campo.
     */
    public function scopeBuscar(Builder $q, ?string $texto): Builder
    {
        $palabras = preg_split('/\s+/u', trim((string) $texto), -1, PREG_SPLIT_NO_EMPTY);
        foreach (array_slice($palabras, 0, 6) as $p) {
            $q->where(function ($w) use ($p) {
                $w->where('nombre', 'like', "%{$p}%")
                    ->orWhere('apellido_paterno', 'like', "%{$p}%")
                    ->orWhere('apellido_materno', 'like', "%{$p}%")
                    ->orWhere('no_control', 'like', "%{$p}%")
                    ->orWhere('correo', 'like', "%{$p}%")
                    ->orWhere('usuario', 'like', "%{$p}%");
            });
        }
        return $q;
    }
}
