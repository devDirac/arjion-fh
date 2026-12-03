<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Home Office, vacaciones e incapacidades en una sola tabla.
        Schema::create('fh_incidencias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->foreignId('id_tipo_incidencia')->constrained('fh_cat_tipos_incidencia');
            $table->date('fecha_inicio');
            $table->date('fecha_fin');
            $table->smallInteger('dias')->default(0);
            $table->string('estatus', 15)->default('REGISTRADA'); // REGISTRADA, CANCELADA
            $table->string('folio', 40)->nullable(); // folio de incapacidad IMSS
            $table->string('archivo_path', 255)->nullable();
            $table->string('comentario', 255)->nullable();
            $table->unsignedBigInteger('registrado_por')->nullable();
            $table->unsignedBigInteger('cancelado_por')->nullable();
            $table->timestamp('cancelado_at')->nullable();
            $table->string('motivo_cancelacion', 255)->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'fecha_inicio']);
        });

        // Arjion: dcmx_historico_sueldo
        Schema::create('fh_historial_sueldos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores')->cascadeOnDelete();
            $table->decimal('sueldo', 12, 2);
            $table->decimal('compensaciones', 12, 2)->default(0);
            $table->decimal('viaticos', 12, 2)->default(0);
            $table->date('fecha_inicio');
            $table->date('fecha_fin')->nullable();
            $table->string('motivo', 255)->nullable();
            $table->unsignedBigInteger('id_transferencia')->nullable();
            $table->unsignedBigInteger('registrado_por')->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'fecha_fin']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_historial_sueldos');
        Schema::dropIfExists('fh_incidencias');
    }
};
