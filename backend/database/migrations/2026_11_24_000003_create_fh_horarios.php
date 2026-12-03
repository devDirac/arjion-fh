<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horarios como plantillas. Un horario puede ser:
 *  - general de una empresa o proyecto (es_default = true para heredarse),
 *  - personalizado de un colaborador (id_colaborador no nulo).
 * Arjion actual: cat_horario_usuario (texto libre por día).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_horarios', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 120);
            $table->string('descripcion', 255)->nullable();
            $table->foreignId('id_empresa')->nullable()->constrained('fh_cat_empresas');
            $table->foreignId('id_proyecto')->nullable()->constrained('fh_cat_proyectos');
            $table->unsignedBigInteger('id_colaborador')->nullable()->index(); // FK en migración de colaboradores
            $table->boolean('es_default')->default(false);
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
        });

        Schema::create('fh_horario_dias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_horario')->constrained('fh_horarios')->cascadeOnDelete();
            $table->tinyInteger('dia_semana'); // 1 = lunes ... 7 = domingo (ISO-8601)
            $table->time('hora_entrada')->nullable();
            $table->time('hora_salida')->nullable();
            $table->smallInteger('minutos_comida')->default(0);
            $table->boolean('laborable')->default(true);
            $table->timestamps();
            $table->unique(['id_horario', 'dia_semana']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_horario_dias');
        Schema::dropIfExists('fh_horarios');
    }
};
