<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Roles y permisos independientes del puesto (sustituye el campo "nivel" A/B de Arjion).
 * Cada permiso de un rol tiene un alcance: PROPIO, EQUIPO, AREA, DIRECCION, EMPRESA, TODO.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_roles', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 100);
            $table->string('descripcion', 255)->nullable();
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
        });

        Schema::create('fh_permisos', function (Blueprint $table) {
            $table->id();
            $table->string('clave', 80)->unique(); // ej. colaboradores.editar
            $table->string('modulo', 40);
            $table->string('nombre', 150);
            $table->timestamps();
        });

        Schema::create('fh_rol_permiso', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_rol')->constrained('fh_roles')->cascadeOnDelete();
            $table->foreignId('id_permiso')->constrained('fh_permisos')->cascadeOnDelete();
            $table->string('alcance', 15)->default('PROPIO');
            $table->timestamps();
            $table->unique(['id_rol', 'id_permiso']);
        });

        Schema::create('fh_colaborador_rol', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_rol')->constrained('fh_roles')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['id_colaborador', 'id_rol']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_colaborador_rol');
        Schema::dropIfExists('fh_rol_permiso');
        Schema::dropIfExists('fh_permisos');
        Schema::dropIfExists('fh_roles');
    }
};
