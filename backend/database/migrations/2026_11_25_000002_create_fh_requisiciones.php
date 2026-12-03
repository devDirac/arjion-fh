<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Requisición de personal (Arjion: fh_req_personal, fh_notificacionAlta, gfh_candidatos_*, fh_bitacora/fh_proceso).
 *
 * Flujo: el director la solicita -> autorizan director de la dirección y Dirección General (fh_flujos_autorizacion,
 * tipo REQUISICION) -> Factor Humano registra candidatos -> quien solicitó entrevista y selecciona ->
 * FH captura la notificación de alta -> alta del colaborador -> al activarse, la plaza queda cubierta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_requisiciones', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->integer('legacy_id')->nullable()->unique(); // fh_req_personal.id

            // Vacante
            $table->foreignId('id_empresa')->constrained('fh_cat_empresas');
            $table->foreignId('id_area')->constrained('fh_cat_areas');
            $table->foreignId('id_puesto')->constrained('fh_cat_puestos');
            $table->foreignId('id_proyecto')->nullable()->constrained('fh_cat_proyectos');
            $table->foreignId('id_ubicacion')->nullable()->constrained('fh_cat_ubicaciones');
            $table->unsignedTinyInteger('plazas')->default(1);
            $table->string('tipo_vacante', 15); // NUEVA, SUSTITUCION
            $table->foreignId('id_colaborador_sustituye')->nullable()->constrained('fh_colaboradores');
            $table->string('temporalidad', 15)->default('INDETERMINADO'); // INDETERMINADO, DETERMINADO, PROYECTO
            $table->unsignedSmallInteger('duracion_meses')->nullable();
            $table->decimal('sueldo_pretendido', 12, 2);
            $table->decimal('sueldo_autorizado', 12, 2)->nullable(); // lo puede ajustar quien autoriza
            $table->date('fecha_requerida')->nullable();
            $table->text('justificacion');

            // Perfil (requisitos de competencia y laborales)
            $table->foreignId('id_escolaridad')->nullable()->constrained('fh_cat_escolaridades');
            $table->text('experiencia')->nullable();
            $table->text('formacion')->nullable();
            $table->text('habilidades')->nullable();
            $table->text('funciones');
            $table->text('actividades_ocasionales')->nullable();
            $table->string('especialidad', 150)->nullable();
            $table->text('caracteristicas_especiales')->nullable();
            $table->boolean('requiere_computo')->default(false);
            $table->foreignId('id_jefe')->nullable()->constrained('fh_colaboradores'); // a quién reportará
            $table->foreignId('id_entrevistador')->nullable()->constrained('fh_colaboradores');

            // POR_AUTORIZAR, AUTORIZADA (en reclutamiento), RECHAZADA, CANCELADA, CUBIERTA
            $table->string('estatus', 15)->default('POR_AUTORIZAR')->index();
            $table->foreignId('solicitado_por')->constrained('fh_colaboradores');
            $table->timestamp('autorizada_at')->nullable();
            $table->timestamp('cubierta_at')->nullable();
            $table->string('motivo_cancelacion', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('fh_requisicion_candidatos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_requisicion')->constrained('fh_requisiciones')->cascadeOnDelete();
            $table->string('nombre', 100);
            $table->string('apellido_paterno', 100);
            $table->string('apellido_materno', 100)->nullable();
            $table->string('correo', 150)->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('curp', 18)->nullable();
            $table->string('cv_path', 255)->nullable();
            $table->string('cv_nombre', 255)->nullable();
            // REGISTRADO, EN_ENTREVISTA, SELECCIONADO, DESCARTADO, CONTRATADO
            $table->string('estatus', 15)->default('REGISTRADO');
            $table->dateTime('fecha_entrevista')->nullable();
            $table->string('comentario', 1000)->nullable();

            // Notificación de alta y contratación (formato SC-FO-DAF-03)
            $table->date('fecha_notificacion')->nullable();
            $table->date('fecha_inicio_labores')->nullable();
            $table->decimal('sueldo_base', 12, 2)->nullable();
            $table->decimal('compensacion', 12, 2)->nullable();
            $table->string('lugar_labores', 255)->nullable();

            $table->foreignId('id_colaborador')->nullable()->constrained('fh_colaboradores'); // alta generada
            $table->unsignedBigInteger('registrado_por')->nullable();
            $table->timestamps();
            $table->index(['id_requisicion', 'estatus']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_requisicion_candidatos');
        Schema::dropIfExists('fh_requisiciones');
    }
};
