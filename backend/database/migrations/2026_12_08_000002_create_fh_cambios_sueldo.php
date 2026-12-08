<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cambio de sueldo como trámite (08/12/2026): Factor Humano lo solicita, lo autoriza Dirección General
 * y se aplica al historial en su fecha de inicio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fh_cambios_sueldo', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_colaborador')->constrained('fh_colaboradores');
            $table->decimal('sueldo', 12, 2);
            $table->decimal('compensaciones', 12, 2)->default(0);
            $table->decimal('viaticos', 12, 2)->default(0);
            $table->decimal('compensacion_especial', 12, 2)->default(0);
            $table->decimal('prima_vacacional', 12, 2)->default(0);
            $table->decimal('otros', 12, 2)->default(0);
            $table->decimal('sueldo_anterior', 12, 2)->nullable();
            $table->date('fecha_inicio');
            $table->string('motivo', 255);
            $table->string('estatus', 15)->default('PENDIENTE'); // PENDIENTE, AUTORIZADA, APLICADA, RECHAZADA, CANCELADA
            $table->foreignId('solicitado_por')->nullable()->constrained('fh_colaboradores');
            $table->unsignedBigInteger('id_historial')->nullable();
            $table->timestamp('aplicada_at')->nullable();
            $table->timestamps();
            $table->index(['id_colaborador', 'estatus']);
        });

        // Flujo: lo autoriza la Dirección General de la empresa del colaborador (configurable en el panel)
        if (!DB::table('fh_flujos_autorizacion')->where('tipo_tramite', 'SUELDO')->exists()) {
            DB::table('fh_flujos_autorizacion')->insert([
                'tipo_tramite' => 'SUELDO', 'orden' => 1, 'tipo_autorizador' => 'DIRECTOR_GENERAL',
                'estatus' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('fh_flujos_autorizacion')->where('tipo_tramite', 'SUELDO')->delete();
        Schema::dropIfExists('fh_cambios_sueldo');
    }
};
