<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Colaborador = expediente central. Sustituye a usuarios_dirac + direcciones (domicilio)
 * + usuario_area_direccion + usuario_perfil_dirac de Arjion.
 *
 * Adscripción: id_area (de ella se deducen dirección y empresa; id_empresa se guarda
 * por rendimiento y se valida contra el área).
 * Línea de reporte: id_jefe_inmediato (un solo jefe, histórico en fh_historial_jefe_inmediato).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_colaboradores', function (Blueprint $table) {
            $table->id();
            $table->integer('legacy_id_usuario')->nullable()->unique(); // usuarios_dirac.id_usuario
            $table->string('no_control', 20)->nullable()->unique();
            $table->string('usuario', 60)->nullable()->unique();

            // Datos personales
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->nullable();
            $table->char('genero', 1)->nullable(); // M, F, X
            $table->date('fecha_nacimiento')->nullable();
            $table->string('curp', 18)->nullable()->unique();
            $table->string('rfc', 13)->nullable();
            $table->string('nss', 11)->nullable();
            $table->string('tipo_sangre', 5)->nullable();
            $table->text('alergias')->nullable();
            $table->tinyInteger('no_dependientes')->nullable();
            $table->string('foto_path', 255)->nullable();

            // Contacto
            $table->string('correo', 150)->nullable()->unique();
            $table->string('correo_personal', 150)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('telefono_empresa', 20)->nullable();
            $table->string('extension', 10)->nullable();
            $table->string('celular', 20)->nullable();

            // Escolaridad resumida (el detalle va en fh_colaborador_educacion)
            $table->foreignId('id_escolaridad')->nullable()->constrained('fh_cat_escolaridades');
            $table->string('estatus_titulo', 15)->nullable(); // TITULADO, PASANTE, TRUNCO
            $table->string('titulo_profesional', 150)->nullable();
            $table->string('titulo_abrev', 20)->nullable();

            // Adscripción y reporte
            $table->foreignId('id_empresa')->nullable()->constrained('fh_cat_empresas');
            $table->foreignId('id_area')->nullable()->constrained('fh_cat_areas');
            $table->foreignId('id_puesto')->nullable()->constrained('fh_cat_puestos');
            $table->foreignId('id_jefe_inmediato')->nullable()->constrained('fh_colaboradores');
            $table->foreignId('id_ubicacion')->nullable()->constrained('fh_cat_ubicaciones');
            $table->foreignId('id_transporte')->nullable()->constrained('fh_cat_transportes');
            $table->foreignId('id_horario')->nullable()->constrained('fh_horarios');
            $table->string('rfid', 50)->nullable();

            // Relación laboral
            $table->date('fecha_ingreso')->nullable();
            $table->string('estatus', 15)->default('BORRADOR')->index(); // BORRADOR, ACTIVO, BAJA
            $table->date('fecha_baja')->nullable();
            $table->foreignId('id_motivo_baja')->nullable()->constrained('fh_cat_motivos_baja');
            $table->text('comentario_baja')->nullable();
            $table->date('fecha_fin_relacion')->nullable();
            $table->boolean('rotacion')->nullable();
            $table->boolean('recontratable')->nullable();
            $table->decimal('sueldo_contrato', 12, 2)->nullable();
            $table->integer('odoo_id')->nullable();

            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->index(['apellido_paterno', 'nombre']);
        });

        Schema::create('fh_colaborador_domicilios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->unique()->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->string('calle', 150)->nullable();
            $table->string('numero_ext', 20)->nullable();
            $table->string('numero_int', 20)->nullable();
            $table->string('colonia', 150)->nullable();
            $table->string('municipio', 150)->nullable();
            $table->string('estado', 100)->nullable();
            $table->string('codigo_postal', 5)->nullable();
            $table->string('pais', 60)->default('México');
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->string('contacto_emergencia_nombre', 150)->nullable();
            $table->string('contacto_emergencia_telefono', 20)->nullable();
            $table->string('contacto_emergencia_parentesco', 50)->nullable();
            $table->timestamps();
        });

        Schema::create('fh_historial_jefe_inmediato', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_jefe')->nullable()->constrained('fh_colaboradores');
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->unsignedBigInteger('registrado_por')->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'fecha_fin']);
        });

        // FKs diferidas hacia colaboradores
        Schema::table('fh_empresa_direccion', function (Blueprint $table) {
            $table->foreign('id_director')->references('id')->on('fh_colaboradores')->nullOnDelete();
        });
        Schema::table('fh_cat_areas', function (Blueprint $table) {
            $table->foreign('id_responsable')->references('id')->on('fh_colaboradores')->nullOnDelete();
        });
        Schema::table('fh_horarios', function (Blueprint $table) {
            $table->foreign('id_colaborador')->references('id')->on('fh_colaboradores')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('fh_horarios', fn (Blueprint $t) => $t->dropForeign(['id_colaborador']));
        Schema::table('fh_cat_areas', fn (Blueprint $t) => $t->dropForeign(['id_responsable']));
        Schema::table('fh_empresa_direccion', fn (Blueprint $t) => $t->dropForeign(['id_director']));
        Schema::dropIfExists('fh_historial_jefe_inmediato');
        Schema::dropIfExists('fh_colaborador_domicilios');
        Schema::dropIfExists('fh_colaboradores');
    }
};
