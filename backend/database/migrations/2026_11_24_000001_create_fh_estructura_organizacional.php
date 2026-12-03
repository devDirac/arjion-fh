<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Estructura organizacional: Empresa (N1) -> Dirección (N2, catálogo compartido) -> Área (N3).
 * Las áreas cuelgan del vínculo empresa–dirección, no de la dirección genérica.
 * Equivalencias con Arjion actual:
 *   cat_empresas            -> fh_cat_empresas
 *   cat_areas               -> fh_cat_direcciones   (en Arjion "cat_areas" guarda direcciones)
 *   cat_areas_direcciones   -> fh_cat_areas         (en Arjion guarda las áreas)
 *   cat_perfil_dirac        -> fh_cat_puestos
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_cat_empresas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('razon_social', 200)->nullable();
            $table->string('rfc', 13)->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_direcciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('descripcion', 255)->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        // Vínculo N:M empresa–dirección. El director se asigna aquí (id_director, FK en migración de colaboradores).
        Schema::create('fh_empresa_direccion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_empresa')->constrained('fh_cat_empresas');
            $table->foreignId('id_direccion')->constrained('fh_cat_direcciones');
            $table->unsignedBigInteger('id_director')->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
            $table->unique(['id_empresa', 'id_direccion']);
        });

        Schema::create('fh_cat_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_empresa_direccion')->constrained('fh_empresa_direccion');
            $table->string('clave', 20);
            $table->string('nombre', 150);
            $table->string('descripcion', 255)->nullable();
            $table->unsignedBigInteger('id_responsable')->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
            $table->unique(['id_empresa_direccion', 'clave']);
        });

        Schema::create('fh_cat_niveles_jerarquicos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 60);
            $table->smallInteger('orden')->unique(); // 1 = más alto
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
        });

        Schema::create('fh_cat_puestos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('nombre_ingles', 150)->nullable();
            $table->text('descripcion')->nullable();
            $table->foreignId('id_nivel_jerarquico')->nullable()->constrained('fh_cat_niveles_jerarquicos');
            $table->boolean('requiere_titulo')->default(false);
            $table->boolean('evaluacion')->default(false);
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_proyectos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 30)->unique();
            $table->string('nombre', 200);
            $table->foreignId('id_empresa')->nullable()->constrained('fh_cat_empresas');
            $table->foreignId('id_direccion')->nullable()->constrained('fh_cat_direcciones');
            $table->date('fecha_inicio')->nullable();
            $table->date('fecha_fin')->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        // Ubicación física (ej. OC - Oficinas Centrales)
        Schema::create('fh_cat_ubicaciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('domicilio', 255)->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_transportes', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 100);
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_cat_transportes');
        Schema::dropIfExists('fh_cat_ubicaciones');
        Schema::dropIfExists('fh_cat_proyectos');
        Schema::dropIfExists('fh_cat_puestos');
        Schema::dropIfExists('fh_cat_niveles_jerarquicos');
        Schema::dropIfExists('fh_cat_areas');
        Schema::dropIfExists('fh_empresa_direccion');
        Schema::dropIfExists('fh_cat_direcciones');
        Schema::dropIfExists('fh_cat_empresas');
    }
};
