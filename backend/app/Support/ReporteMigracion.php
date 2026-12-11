<?php

namespace App\Support;

use Illuminate\Console\Command;

/** Resumen en pantalla y CSV de avisos de los comandos de migración desde Arjion. */
class ReporteMigracion
{
    public static function mostrar(Command $cmd, array $conteo, array $avisos, string $prefijo, bool $simular): void
    {
        $cmd->table(
            ['Qué', 'Nuevos', 'Actualizados', 'Vinculados a existentes', 'Omitidos'],
            collect($conteo)->map(fn ($c, $que) => [$que, ...$c])->values()->all()
        );

        $archivo = storage_path("app/private/migracion-arjion/{$prefijo}" . now()->format('Ymd-His-v') . ($simular ? '-simulacion' : '') . '.csv');
        @mkdir(dirname($archivo), 0775, true);
        $f = fopen($archivo, 'w');
        fwrite($f, "\xEF\xBB\xBF"); // BOM para que Excel respete acentos
        fputcsv($f, ['Qué', 'Id en Arjion', 'Estatus en Arjion', 'Aviso']);
        foreach ($avisos as $a) {
            fputcsv($f, $a);
        }
        fclose($f);

        if ($avisos) {
            $cmd->warn(count($avisos) . ' avisos (datos que se dejaron vacíos o no se migraron). Resumen:');
            $resumen = collect($avisos)->map(fn ($a) => preg_replace(['/«[^»]*»/u', '/: .*\/.*$/u', '/\d+/'], ['«…»', ': …', 'N'], $a[3]))
                ->countBy()->sortDesc();
            $cmd->table(['Aviso', 'Veces'], $resumen->map(fn ($n, $t) => [$t, $n])->values()->all());
        }
        $cmd->line("Detalle de avisos: {$archivo}");
    }
}
