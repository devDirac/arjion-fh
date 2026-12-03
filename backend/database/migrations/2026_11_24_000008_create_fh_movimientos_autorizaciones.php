<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Asignaciones a proyectos (con porcentaje y vigencia), transferencias entre proyectos/direcciones
 * y el motor genérico de autorizaciones (también lo usará la requisición de personal).
 * Arjion: usuario_trayectoria, usuario_proyecto, dcmx_asignaciones_usuarios.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_transferencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores');
            $table->string('tipo', 15); // PROYECTO, DIRECCION, AMBOS

            // Situación al solicitar
            $table->foreignId('id_area_origen')->nullable()->constrained('fh_cat_areas');
            $table->foreignId('id_proyecto_origen')->nullable()->constrained('fh_cat_proyectos');
            $table->foreignId('id_puesto_origen')->nullable()->constrained('fh_cat_puestos');
            $table->foreignId('id_jefe_origen')->nullable()->constrained('fh_colaboradores');

            // Situación solicitada
            $table->foreignId('id_area_destino')->nullable()->constrained('fh_cat_areas');
            $table->foreignId('id_proyecto_destino')->nullable()->constrained('fh_cat_proyectos');
            $table->foreignId('id_puesto_destino')->nullable()->constrained('fh_cat_puestos');
            $table->foreignId('id_jefe_destino')->nullable()->constrained('fh_colaboradores');
            $table->decimal('sueldo_destino', 12, 2)->nullable();
            $table->decimal('compensaciones_destino', 12, 2)->nullable();
            $table->decimal('viaticos_destino', 12, 2)->nullable();
            // Si el colaborador tiene subordinados y cambia de dirección, a quién pasan a reportar
            $table->foreignId('id_jefe_reemplazo')->nullable()->constrained('fh_colaboradores');

            $table->date('fecha_efectiva');
            $table->text('motivo');
            $table->string('estatus', 15)->default('PENDIENTE'); // PENDIENTE, AUTORIZADA, RECHAZADA, CANCELADA, APLICADA
            $table->foreignId('solicitado_por')->constrained('fh_colaboradores');
            $table->timestamp('aplicada_at')->nullable();
            $table->timestamps();
            $table->index(['estatus', 'fecha_efectiva']);
        });

        Schema::create('fh_asignaciones_proyecto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_proyecto')->constrained('fh_cat_proyectos');
            $table->decimal('porcentaje', 5, 2);
            $table->boolean('es_principal')->default(false);
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable(); // null = vigente
            $table->foreignId('id_transferencia')->nullable()->constrained('fh_transferencias');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'fecha_fin']);
        });

        // Configuración: quién autoriza cada tipo de trámite y en qué orden
        Schema::create('fh_flujos_autorizacion', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_tramite', 30); // TRANSFERENCIA, REQUISICION
            $table->tinyInteger('orden');
            // JEFE_INMEDIATO, DIRECTOR_ORIGEN, DIRECTOR_DESTINO, ROL, COLABORADOR
            $table->string('tipo_autorizador', 20);
            $table->foreignId('id_rol')->nullable()->constrained('fh_roles');
            $table->foreignId('id_colaborador')->nullable()->constrained('fh_colaboradores');
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
            $table->unique(['tipo_tramite', 'orden']);
        });

        // Pasos concretos de autorización de cada trámite
        Schema::create('fh_autorizaciones', function (Blueprint $table) {
            $table->id();
            $table->string('tipo_tramite', 30);
            $table->unsignedBigInteger('id_tramite');
            $table->tinyInteger('orden');
            $table->foreignId('id_autorizador')->constrained('fh_colaboradores');
            $table->foreignId('id_respondio')->nullable()->constrained('fh_colaboradores'); // si respondió un suplente
            $table->string('estatus', 15)->default('EN_ESPERA'); // EN_ESPERA, PENDIENTE, AUTORIZADA, RECHAZADA, CANCELADA
            $table->string('comentario', 500)->nullable();
            $table->timestamp('respondida_at')->nullable();
            $table->timestamps();
            $table->index(['tipo_tramite', 'id_tramite']);
            $table->index(['id_autorizador', 'estatus']);
        });

        Schema::create('fh_delegaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_autorizador')->constrained('fh_colaboradores');
            $table->foreignId('id_suplente')->constrained('fh_colaboradores');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->tinyInteger('estatus')->default(1);
            $table->timestamps();
            $table->index(['id_autorizador', 'fecha_inicio', 'fecha_fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_delegaciones');
        Schema::dropIfExists('fh_autorizaciones');
        Schema::dropIfExists('fh_flujos_autorizacion');
        Schema::dropIfExists('fh_asignaciones_proyecto');
        Schema::dropIfExists('fh_transferencias');
    }
};
