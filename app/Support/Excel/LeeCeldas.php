<?php

namespace App\Support\Excel;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;

/**
 * Cómo se lee una celda de los Excel que las áreas llevaban a mano (la caja del Área Legal y la del
 * GPS): textos sin espacios de más, números que vienen como texto, fechas como serial o como
 * día/mes/año, y la forma de pago escrita siempre igual.
 */
trait LeeCeldas
{
    private static function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (int) $valor;
        }
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $valor));

        return $texto === '' ? null : $texto;
    }

    /** Expediente y código vienen como número: sin decimales ni espacios. */
    private static function entero(mixed $valor): ?string
    {
        $texto = self::texto($valor);
        if ($texto === null) {
            return null;
        }

        return is_numeric($texto) ? (string) (int) round((float) $texto) : $texto;
    }

    private static function placa(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        return $texto === null ? null : mb_strtoupper($texto);
    }

    private static function monto(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }
        if (is_numeric($valor)) {
            return round((float) $valor, 2);
        }
        $limpio = str_replace([',', 'S/', ' '], '', (string) $valor);

        return is_numeric($limpio) ? round((float) $limpio, 2) : 0.0;
    }

    private static function montoONada(mixed $valor): ?float
    {
        $monto = self::monto($valor);

        return $monto > 0 ? $monto : null;
    }

    /** «efectivo», «Cta. Bcp» y «Cta. Bcp Pers.» quedan escritos de una sola forma. */
    private static function formaDePago(mixed $valor): ?string
    {
        $texto = self::texto($valor);
        if ($texto === null) {
            return null;
        }
        $clave = self::sinAcentos(mb_strtolower($texto));

        return match (true) {
            str_starts_with($clave, 'efectivo') => 'Efectivo',
            str_starts_with($clave, 'cta') && str_contains($clave, 'pers') => 'Cta. BCP Pers.',
            str_starts_with($clave, 'cta') => 'Cta. BCP',
            default => $texto,
        };
    }

    /** Fecha de una celda: serial de Excel o texto día/mes/año (repara «13/03//2026»). */
    private static function fecha(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_numeric($valor)) {
            $serial = (float) $valor;
            if ($serial < 20000 || $serial > 80000) {
                return null;
            }

            return Carbon::instance(FechaExcel::excelToDateTimeObject($serial))->startOfDay();
        }
        $texto = (string) preg_replace('#/+#', '/', trim((string) $valor));
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $texto, $partes) && checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return Carbon::create((int) $partes[3], (int) $partes[2], (int) $partes[1])->startOfDay();
        }

        return null;
    }

    private static function sinAcentos(string $texto): string
    {
        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    }
}
