<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Migración de documentos de Arjion (10/12/2026): vínculo con usuarios_archivos.id para poder repetirla. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fh_colaborador_documentos', function (Blueprint $table) {
            $table->integer('legacy_id')->nullable()->index()->after('created_by');
        });
    }

    public function down(): void
    {
        Schema::table('fh_colaborador_documentos', function (Blueprint $table) {
            $table->dropColumn('legacy_id');
        });
    }
};
