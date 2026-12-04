<?php

namespace App\Support;

use App\Models\Credit;
use Illuminate\Support\Facades\DB;

/**
 * La mora y el excedente de cada préstamo de un cliente, para las tablas que los listan: el "Historial de
 * Pagos" de la ficha (/clients/{id}) y la pestaña "Préstamos" (/clients/{id}/edit). 04/12/2026, Antony:
 * "debe haber una columna de mora, otra de mora acumulada y otra de excedente" y "MAP … la mora acumulada
 * sin cobrar".
 *
 *  · mora            → "Mora": la que se cobró junto con la cuota (pagos documento MORA).
 *  · mora_acum       → "Mora A.": la mora acumulada PAGADA (pagos documento 'MORA ACUM.').
 *  · excedente       → "Exce.": el excedente de redondeo de la cuota cobrado.
 *  · mora_sin_cobrar → "Mora A." con el título en ROJO: la mora acumulada PENDIENTE, la de las cuotas que
 *                      se pagaron con atraso sin cobrarles la mora (MoraExonerada; la misma de la fila
 *                      Totales del cronograma). Ya descontado lo pagado.
 *  · mora_acum_total → la pagada más la pendiente. Ese mismo día Antony pidió primero que la columna roja
 *                      mostrara este total ("que no se reste lo pagado", ficha 1450, #29378: 113.55) y al
 *                      verlo volvió a la pendiente ("sí hay que quitarle el monto pagado", 10.02). Queda
 *                      calculado por si lo vuelve a pedir; hoy ninguna pantalla lo muestra.
 *
 * La pendiente tiene dos límites: solo préstamos de 2 o más cuotas, la regla del resumen de la ficha
 * (25/10/2026, #29413: en los de una cuota repetía los días de su propia mora), y solo los activos o
 * cerrados después de la migración: los que cerró el sistema anterior llevaban otra mora, y calcularla
 * para todos haría lenta la ficha de quien tiene cientos de préstamos.
 */
class MoraDeLosPrestamos
{
    /**
     * @param  iterable<object>  $credits  créditos (modelo o fila) con id, situacion y fecha_cancelacion
     * @return array<int, array{mora: float, mora_acum: float, excedente: float, mora_sin_cobrar: float, mora_acum_total: float}> por id de crédito
     */
    public static function porCredito(iterable $credits): array
    {
        $porId = [];
        foreach ($credits as $credit) {
            $porId[(int) $credit->id] = $credit;
        }
        if ($porId === []) {
            return [];
        }

        $salida = array_fill_keys(array_keys($porId), ['mora' => 0.0, 'mora_acum' => 0.0, 'excedente' => 0.0, 'mora_sin_cobrar' => 0.0, 'mora_acum_total' => 0.0]);

        $cobrado = DB::table('payments')
            ->whereIn('credit_id', array_keys($porId))
            ->whereRaw("(detalle IS NULL OR RIGHT(detalle, 3) <> 'Gat')")
            ->selectRaw("credit_id,
                SUM(CASE WHEN UPPER(LEFT(documento, 4)) = 'MORA' AND UPPER(TRIM(documento)) <> 'MORA ACUM.' THEN monto ELSE 0 END) as mora,
                SUM(CASE WHEN UPPER(TRIM(documento)) = 'MORA ACUM.' THEN monto ELSE 0 END) as mora_acum,
                SUM(CASE WHEN tipo = 'EXCEDENTE' THEN monto ELSE 0 END) as excedente")
            ->groupBy('credit_id')
            ->get();
        foreach ($cobrado as $fila) {
            $salida[(int) $fila->credit_id] = [
                'mora' => round((float) $fila->mora, 2),
                'mora_acum' => round((float) $fila->mora_acum, 2),
                'excedente' => round((float) $fila->excedente, 2),
                'mora_sin_cobrar' => 0.0,
                'mora_acum_total' => 0.0,
            ];
        }

        foreach (Credit::whereKey(self::conPendienteCalculable($porId))->get() as $credit) {
            $salida[(int) $credit->id]['mora_sin_cobrar'] = round(array_sum(array_column(MoraExonerada::porCuota($credit), 'monto')), 2);
        }

        foreach ($salida as $id => $fila) {
            $salida[$id]['mora_acum_total'] = round($fila['mora_acum'] + $fila['mora_sin_cobrar'], 2);
        }

        return $salida;
    }

    /**
     * Los préstamos a los que se les calcula la mora acumulada pendiente: activos o cerrados después de la
     * migración, y con 2 o más cuotas.
     *
     * @param  array<int, object>  $porId
     * @return list<int>
     */
    private static function conPendienteCalculable(array $porId): array
    {
        $migradoHasta = substr((string) config('expediente.migrado_hasta', '1970-01-01'), 0, 10);

        $candidatos = [];
        foreach ($porId as $id => $credit) {
            $cancelado = $credit->fecha_cancelacion ? substr((string) $credit->fecha_cancelacion, 0, 10) : '';
            if ($credit->situacion === 'Activo' || ($cancelado !== '' && $cancelado > $migradoHasta)) {
                $candidatos[] = $id;
            }
        }
        if ($candidatos === []) {
            return [];
        }

        return DB::table('credit_installments')
            ->whereIn('credit_id', $candidatos)
            ->groupBy('credit_id')
            ->havingRaw('COUNT(*) >= 2')
            ->pluck('credit_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }
}
