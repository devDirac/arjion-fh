<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de sueldos (08/12/2026): conceptos que Arjion lleva en dcmx_historico_sueldo y vínculo con el
 * registro de origen para que la migración se pueda repetir sin duplicar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_historial_sueldos', function (Blueprint $table) {
            $table->decimal('compensacion_especial', 12, 2)->default(0)->after('viaticos');
            $table->decimal('prima_vacacional', 12, 2)->default(0)->after('compensacion_especial');
            $table->decimal('otros', 12, 2)->default(0)->after('prima_vacacional');
            $table->integer('legacy_id')->nullable()->index()->after('registrado_por'); // id_usuario de Arjion (sueldo migrado)
        });
    }

    public function down(): void
    {
        Schema::table('fh_historial_sueldos', function (Blueprint $table) {
            $table->dropColumn(['compensacion_especial', 'prima_vacacional', 'otros', 'legacy_id']);
        });
    }
};
