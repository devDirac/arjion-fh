<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El Sandbox SGI ahora se publica dentro del sitio de la suite (https://suite.arjion.com/sandbox/, ver
 * servidor/sandbox-en-suite.sh): su dirección pasa a ser relativa. Solo si nadie la cambió a mano.
 */
return new class extends Migration
{
    private const ANTES = 'https://10.0.8.45:8443/sandbox/app/sandbox';
    private const AHORA = '/sandbox/app/sandbox';

    public function up(): void
    {
        DB::table('fh_modulos')->where('clave', 'sandbox')->where('url', self::ANTES)
            ->update(['url' => self::AHORA, 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('fh_modulos')->where('clave', 'sandbox')->where('url', self::AHORA)
            ->update(['url' => self::ANTES, 'updated_at' => now()]);
    }
};
