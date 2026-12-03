<?php

namespace App\Support;

/** Convierte importes a letra en español de México: 15250.5 -> "QUINCE MIL DOSCIENTOS CINCUENTA PESOS 50/100 M.N." */
class NumeroALetras
{
    private const UNIDADES = ['', 'UN', 'DOS', 'TRES', 'CUATRO', 'CINCO', 'SEIS', 'SIETE', 'OCHO', 'NUEVE', 'DIEZ',
        'ONCE', 'DOCE', 'TRECE', 'CATORCE', 'QUINCE', 'DIECISÉIS', 'DIECISIETE', 'DIECIOCHO', 'DIECINUEVE', 'VEINTE',
        'VEINTIÚN', 'VEINTIDÓS', 'VEINTITRÉS', 'VEINTICUATRO', 'VEINTICINCO', 'VEINTISÉIS', 'VEINTISIETE', 'VEINTIOCHO', 'VEINTINUEVE'];
    private const DECENAS = ['', '', '', 'TREINTA', 'CUARENTA', 'CINCUENTA', 'SESENTA', 'SETENTA', 'OCHENTA', 'NOVENTA'];
    private const CENTENAS = ['', 'CIENTO', 'DOSCIENTOS', 'TRESCIENTOS', 'CUATROCIENTOS', 'QUINIENTOS', 'SEISCIENTOS',
        'SETECIENTOS', 'OCHOCIENTOS', 'NOVECIENTOS'];

    public static function pesos(float|string|null $importe): string
    {
        $importe = round((float) $importe, 2);
        $enteros = (int) floor($importe);
        $centavos = (int) round(($importe - $enteros) * 100);
        $letras = $enteros === 0 ? 'CERO' : self::entero($enteros);
        $moneda = $enteros === 1 ? 'PESO' : (($enteros > 0 && $enteros % 1000000 === 0) ? 'DE PESOS' : 'PESOS');
        return trim("{$letras} {$moneda} " . str_pad((string) $centavos, 2, '0', STR_PAD_LEFT) . '/100 M.N.');
    }

    public static function entero(int $n): string
    {
        if ($n >= 1000000) {
            $millones = intdiv($n, 1000000);
            $resto = $n % 1000000;
            $texto = $millones === 1 ? 'UN MILLÓN' : self::entero($millones) . ' MILLONES';
            return trim($texto . ($resto ? ' ' . self::entero($resto) : ''));
        }
        if ($n >= 1000) {
            $miles = intdiv($n, 1000);
            $resto = $n % 1000;
            $texto = $miles === 1 ? 'MIL' : self::centenas($miles) . ' MIL';
            return trim($texto . ($resto ? ' ' . self::centenas($resto) : ''));
        }
        return self::centenas($n);
    }

    private static function centenas(int $n): string
    {
        if ($n === 100) {
            return 'CIEN';
        }
        $c = intdiv($n, 100);
        $resto = $n % 100;
        return trim(self::CENTENAS[$c] . ' ' . self::decenas($resto));
    }

    private static function decenas(int $n): string
    {
        if ($n < 30) {
            return self::UNIDADES[$n];
        }
        $d = intdiv($n, 10);
        $u = $n % 10;
        return self::DECENAS[$d] . ($u ? ' Y ' . self::UNIDADES[$u] : '');
    }
}
