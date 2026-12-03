<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Expediente: documentos, CV (educación, experiencia, certificaciones, idiomas),
 * cursos y esquema de vacunación.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Arjion: usuarios_archivos (estatus 1 Cargado, 2 Pendiente, 3 No aplica, 4 No cuenta)
        Schema::create('fh_colaborador_documentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_tipo_documento')->constrained('fh_cat_tipos_documento');
            $table->string('estatus', 15)->default('CARGADO'); // CARGADO, NO_APLICA, NO_CUENTA
            $table->string('archivo_path', 255)->nullable();
            $table->string('nombre_original', 255)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('tamanio')->nullable(); // bytes
            $table->date('fecha_vencimiento')->nullable();
            $table->string('validacion', 15)->default('PENDIENTE'); // PENDIENTE, VALIDADO, RECHAZADO
            $table->unsignedBigInteger('validado_por')->nullable();
            $table->timestamp('validado_at')->nullable();
            $table->string('comentario', 255)->nullable();
            $table->boolean('vigente')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'id_tipo_documento', 'vigente'], 'fh_col_doc_vigente_idx');
        });

        Schema::create('fh_colaborador_educacion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_escolaridad')->nullable()->constrained('fh_cat_escolaridades');
            $table->string('institucion', 200);
            $table->string('carrera', 200)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->string('estatus_titulo', 15)->nullable(); // TITULADO, PASANTE, TRUNCO, EN_CURSO
            $table->string('cedula_profesional', 20)->nullable();
            $table->timestamps();
        });

        Schema::create('fh_colaborador_experiencia', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->string('empresa', 200);
            $table->string('puesto', 150);
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->text('funciones')->nullable();
            $table->timestamps();
        });

        Schema::create('fh_colaborador_certificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_certificacion')->constrained('fh_cat_certificaciones');
            $table->string('folio', 60)->nullable();
            $table->date('fecha_obtencion')->nullable();
            $table->date('fecha_vencimiento')->nullable();
            $table->string('archivo_path', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('fh_colaborador_idiomas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->string('idioma', 60);
            $table->string('nivel', 15); // BASICO, INTERMEDIO, AVANZADO, NATIVO
            $table->timestamps();
        });

        // Arjion: gfh_registro_capacitaciones + gfh_capacitaciones_archivos
        Schema::create('fh_colaborador_cursos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->string('nombre', 200);
            $table->string('institucion', 200)->nullable();
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->decimal('total_horas', 6, 1)->nullable();
            $table->string('estatus', 15)->default('CONCLUIDO'); // EN_CURSO, CONCLUIDO
            $table->string('archivo_path', 255)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        // Arjion: gfh_vacunacion
        Schema::create('fh_colaborador_vacunas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_vacuna')->constrained('fh_cat_vacunas');
            $table->tinyInteger('no_dosis')->default(1);
            $table->date('fecha_aplicacion')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->unique(['id_colaborador', 'id_vacuna', 'no_dosis']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_colaborador_vacunas');
        Schema::dropIfExists('fh_colaborador_cursos');
        Schema::dropIfExists('fh_colaborador_idiomas');
        Schema::dropIfExists('fh_colaborador_certificaciones');
        Schema::dropIfExists('fh_colaborador_experiencia');
        Schema::dropIfExists('fh_colaborador_educacion');
        Schema::dropIfExists('fh_colaborador_documentos');
    }
};
