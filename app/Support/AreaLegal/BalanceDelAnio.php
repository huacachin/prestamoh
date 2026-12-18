<?php

namespace App\Support\AreaLegal;

use App\Models\AreaLegalMovimiento;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El balance de un año de la caja del Área Legal, como la hoja «Balance» del Excel del área: por
 * mes, lo cobrado, lo gastado, la diferencia y el total de los préstamos garantizados (constituciones)
 * y cancelados (cancelaciones) en el SIGM.
 */
class BalanceDelAnio
{
    /**
     * @return array{meses: list<array{mes: int, nombre: string, ingreso: float, egreso: float, total: float, garantias: float, cancelados: float, renglones: int}>, totales: array{ingreso: float, egreso: float, total: float, garantias: float, cancelados: float}}
     */
    public static function de(int $anio): array
    {
        $porMes = AreaLegalMovimiento::query()
            ->whereYear('periodo', $anio)
            ->groupBy(DB::raw('MONTH(periodo)'))
            ->selectRaw('MONTH(periodo) AS mes')
            ->selectRaw('SUM(ingreso) AS ingreso')
            ->selectRaw('SUM(egreso_sigm + egreso_notaria + egreso_otros) AS egreso')
            ->selectRaw("SUM(CASE WHEN tipo = 'constitucion' THEN COALESCE(monto_prestamo, 0) ELSE 0 END) AS garantias")
            ->selectRaw("SUM(CASE WHEN tipo = 'cancelacion' THEN COALESCE(monto_prestamo, 0) ELSE 0 END) AS cancelados")
            ->selectRaw('COUNT(*) AS renglones')
            ->get()->keyBy(fn ($fila): int => (int) $fila->mes);

        $meses = [];
        $totales = ['ingreso' => 0.0, 'egreso' => 0.0, 'total' => 0.0, 'garantias' => 0.0, 'cancelados' => 0.0];
        for ($mes = 1; $mes <= 12; $mes++) {
            $fila = $porMes->get($mes);
            $ingreso = round((float) ($fila->ingreso ?? 0), 2);
            $egreso = round((float) ($fila->egreso ?? 0), 2);
            $delMes = [
                'mes' => $mes,
                'nombre' => ucfirst(Carbon::create($anio, $mes, 1)->locale('es')->translatedFormat('F')),
                'ingreso' => $ingreso,
                'egreso' => $egreso,
                'total' => round($ingreso - $egreso, 2),
                'garantias' => round((float) ($fila->garantias ?? 0), 2),
                'cancelados' => round((float) ($fila->cancelados ?? 0), 2),
                'renglones' => (int) ($fila->renglones ?? 0),
            ];
            $meses[] = $delMes;
            foreach (array_keys($totales) as $clave) {
                $totales[$clave] = round($totales[$clave] + $delMes[$clave], 2);
            }
        }

        return ['meses' => $meses, 'totales' => $totales];
    }
}
