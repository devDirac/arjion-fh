<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Hasta el 15/12/2026 la app corrió en UTC (config/app.php no leía APP_TIMEZONE): las horas que pone el sistema
 * (created_at, updated_at, autorizada_at, enviado_at...) se guardaron 6 horas adelante. Desde ahora la app corre en
 * America/Mexico_City; esta migración pasa esas horas a la zona de México.
 * Solo toca columnas TIMESTAMP (las que llena el sistema). Las fechas y las DATETIME que captura la gente
 * (fecha_entrevista) se guardaron tal cual y no se mueven. En SQLite (pruebas) no hace nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->mover(false);
    }

    public function down(): void
    {
        $this->mover(true);
    }

    private function mover(bool $deshacer): void
    {
        if (!in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }
        $zona = config('app.timezone');
        if ($zona === 'UTC') {
            return;
        }
        // Minutos que UTC va adelante de la zona (México: 360; sin horario de verano desde 2022, es fijo)
        $minutos = intdiv(-(new DateTimeZone($zona))->getOffset(new DateTime('now', new DateTimeZone('UTC'))), 60);
        $minutos = $deshacer ? -$minutos : $minutos;
        // Las que llena MySQL solo (DEFAULT CURRENT_TIMESTAMP, como failed_jobs.failed_at) ya están en hora del servidor
        $columnas = DB::select(
            "SELECT TABLE_NAME AS tabla, COLUMN_NAME AS columna FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'timestamp'
               AND (COLUMN_DEFAULT IS NULL OR UPPER(COLUMN_DEFAULT) NOT LIKE 'CURRENT_TIMESTAMP%')"
        );
        foreach ($columnas as $c) {
            DB::statement("UPDATE `{$c->tabla}` SET `{$c->columna}` = DATE_SUB(`{$c->columna}`, INTERVAL ? MINUTE) WHERE `{$c->columna}` IS NOT NULL", [$minutos]);
        }
    }
};
