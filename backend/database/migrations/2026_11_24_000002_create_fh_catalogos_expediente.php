<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_cat_escolaridades', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->smallInteger('valor')->default(0); // orden para comparar grados
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_certificaciones', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('descripcion', 255)->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_tipos_documento', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->string('descripcion', 255)->nullable();
            $table->boolean('obligatorio')->default(false);
            $table->boolean('maneja_vencimiento')->default(false);
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('fh_cat_vacunas', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 150);
            $table->tinyInteger('dosis')->default(1);
            $table->tinyInteger('estatus')->default(1);
            $table->integer('legacy_id')->nullable()->index();
            $table->timestamps();
        });

        // HOME_OFFICE, VACACIONES, INCAPACIDAD (Arjion: gfh_home_office, gfh_vacations, gfh_incapacidad)
        Schema::create('fh_cat_tipos_incidencia', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 20)->unique();
            $table->string('nombre', 100);
            $table->boolean('descuenta_vacaciones')->default(false);
            $table->boolean('requiere_folio')->default(false);
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
        });

        Schema::create('fh_cat_motivos_baja', function (Blueprint $table) {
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
        Schema::dropIfExists('fh_cat_motivos_baja');
        Schema::dropIfExists('fh_cat_tipos_incidencia');
        Schema::dropIfExists('fh_cat_vacunas');
        Schema::dropIfExists('fh_cat_tipos_documento');
        Schema::dropIfExists('fh_cat_certificaciones');
        Schema::dropIfExists('fh_cat_escolaridades');
    }
};
