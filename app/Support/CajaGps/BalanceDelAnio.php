<?php

namespace App\Support\CajaGps;

use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El balance de un año de la caja del GPS, como la hoja «Balance» del Excel que se llevaba a mano:
 * por mes, lo cobrado, lo gastado en sus dos columnas —Ruhavik (con las penalidades, como en el
 * libro) y recargas de SIM— y la diferencia. De las recargas solo cuentan las de equipos que se
 * pagan de la caja.
 */
class BalanceDelAnio
{
    /**
     * @return array{meses: list<array{mes: int, nombre: string, ingreso: float, ruhavik: float, recarga: float, total: float, renglones: int}>, totales: array{ingreso: float, ruhavik: float, recarga: float, total: float}}
     */
    public static function de(int $anio): array
    {
        $porMes = CajaGpsMovimiento::query()
            ->whereYear('periodo', $anio)
            ->groupBy(DB::raw('MONTH(periodo)'))
            ->selectRaw('MONTH(periodo) AS mes')
            ->selectRaw('SUM(ingreso) AS ingreso')
            ->selectRaw('SUM(egreso_ruhavik + egreso_penalidad) AS ruhavik')
            ->selectRaw('COUNT(*) AS renglones')
            ->get()->keyBy(fn ($fila): int => (int) $fila->mes);

        $recargas = CajaGpsRecarga::query()->queCuentan()
            ->whereYear('periodo', $anio)
            ->groupBy(DB::raw('MONTH(periodo)'))
            ->selectRaw('MONTH(periodo) AS mes')
            ->selectRaw('SUM(monto) AS monto')
            ->pluck('monto', 'mes');

        $meses = [];
        $totales = ['ingreso' => 0.0, 'ruhavik' => 0.0, 'recarga' => 0.0, 'total' => 0.0];
        for ($mes = 1; $mes <= 12; $mes++) {
            $fila = $porMes->get($mes);
            $ingreso = round((float) ($fila->ingreso ?? 0), 2);
            $ruhavik = round((float) ($fila->ruhavik ?? 0), 2);
            $recarga = round((float) ($recargas[$mes] ?? 0), 2);
            $delMes = [
                'mes' => $mes,
                'nombre' => ucfirst(Carbon::create($anio, $mes, 1)->locale('es')->translatedFormat('F')),
                'ingreso' => $ingreso,
                'ruhavik' => $ruhavik,
                'recarga' => $recarga,
                'total' => round($ingreso - $ruhavik - $recarga, 2),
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
