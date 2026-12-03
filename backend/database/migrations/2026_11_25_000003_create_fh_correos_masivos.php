<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Envío masivo de correos a colaboradores, con historial y estatus por destinatario. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_correos_masivos', function (Blueprint $table) {
            $table->id();
            $table->string('asunto', 200);
            $table->longText('cuerpo_html');
            $table->json('filtros')->nullable();   // filtros con los que se armó la lista
            $table->json('adjuntos')->nullable();  // [{path, nombre, tamano}]
            $table->unsignedInteger('total')->default(0);
            $table->unsignedInteger('enviados')->default(0);
            $table->unsignedInteger('errores')->default(0);
            $table->string('estatus', 15)->default('EN_COLA'); // EN_COLA, ENVIANDO, TERMINADO
            $table->foreignId('enviado_por')->constrained('fh_colaboradores');
            $table->timestamp('terminado_at')->nullable();
            $table->timestamps();
        });

        Schema::create('fh_correo_destinatarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_correo')->constrained('fh_correos_masivos')->cascadeOnDelete();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores');
            $table->string('correo', 150)->nullable();
            $table->string('estatus', 15)->default('PENDIENTE'); // PENDIENTE, ENVIADO, ERROR, SIN_CORREO
            $table->string('error', 500)->nullable();
            $table->timestamp('enviado_at')->nullable();
            $table->index(['id_correo', 'estatus']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fh_correo_destinatarios');
        Schema::dropIfExists('fh_correos_masivos');
    }
};
