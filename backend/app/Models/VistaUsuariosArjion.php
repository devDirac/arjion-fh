<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VistaUsuariosArjion extends Model
{
    use HasFactory;
    protected $connection = 'mysql_arjion';
    protected $table = 'v_usuarios_dirac';
    protected $fillable = [
        'id_usuario',
        'usuario',
        'no_control',
        'nombre',
        'apellidos',
        'genero',
        'correo',
        'imagen',
        'telefono',
        'id_direccion',
        'status',
        'id_director_area',
        'nivel',
        'eliminado',
        'fecha_ingreso',
        'fecha_nacimiento',
        'curp',
        'rfc',
        'fecha_registro',
        'id_empresa',
        'jefe_inmediato',
        'fecha_baja',
        'fecha_fin_relacion',
        'motivo_baja',
        'ubicacion',
        'transporte',
        'rfid',
        'privilegios',
        'direccion',
        'id_area',
        'area',
        'id_piso',
        'id_colonia',
        'calle',
        'numero',
        'nombre_contacto',
        'tel_contacto',
        'tel_empresa',
        'tel_celular',
        'tipo_sangre',
        'alergias',
        'foto',
        'lat',
        'lon',
        'id_escolaridad',
        'sueldo_contrato',
        'escolaridad',
        'valor_escolaridad',
        'titulado',
        'certificaciones',
        'nss',
        'numero_int',
        'correo_personal',
        'no_dependientes',
        'titulo_profesional',
        'titulo_abrev',
        'id_pais',
        'pais',
        'id_estado',
        'estado',
        'id_ciudad',
        'ciudad',
        'nombre_colonia',
        'id_cp',
        'valor',
        'id_proyecto',
        'proyecto',
        'id_perfil',
        'puesto',
        'puesto_ingles',
        'evaluacion',
        'id_perfil_sgi',
        'perfil_sgi',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];
}
