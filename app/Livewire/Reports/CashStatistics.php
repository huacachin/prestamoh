<?php

namespace App\Livewire\Reports;

use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Services\CajaDailyService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

class CashStatistics extends Component
{
    #[Url(as: 'mes')]
    public $month;

    #[Url(as: 'anio')]
    public $year;

    public function mount(): void
    {
        if (! request()->has('mes')) {
            $this->month = (int) now()->month;
        }
        if (! request()->has('anio')) {
            $this->year = (int) now()->year;
        }
    }

    public function search(): void {}

    /**
     * Versión de lo que guardan las caches del mes. Súbela cuando cambie qué se guarda o cómo se calcula:
     * las huellas anteriores dejan de valer y cada mes se reconstruye al abrirlo.
     * 2 (04/12/2026, Antony): el excedente de redondeo de la cuota cuenta como utilidad.
     */
    private const VERSION_CACHES = 2;

    /**
     * Reconstruye, desde datos vivos, las caches diarias del mes que este reporte
     * consume: cache_capital_cobrado (totcaj1a), cache_credit_totals (totcaj3) y
     * capital_neto (capineto). En el legacy estas las escribe reporte1a / un cron;
     * en Laravel las recomputamos al abrir el reporte (self-healing) para que la
     * tabla diaria y el resumen cuadren con cash-general-1 y el legacy. Sin cron.
     */
    /**
     * Huella barata de los datos que alimentan las caches del mes visto
     * (payments/incomes/expenses del mes + credits global). Si la huella no
     * cambió desde el último rebuild, las caches siguen válidas y el render
     * se ahorra ~65-94 escrituras + la hidratación pesada de CajaDailyService.
     * El self-healing se conserva: cualquier pago/ingreso/egreso/crédito nuevo
     * o editado cambia la huella y dispara el rebuild completo, igual que antes.
     */
    private function huellaCaches(int $year, int $month, string $endLimit): string
    {
        $start = Carbon::create($year, $month, 1)->format('Y-m-d');
        $end = Carbon::create($year, $month)->endOfMonth()->format('Y-m-d');

        $fp = [
            DB::table('payments')->whereBetween('fecha', [$start, $end])
                ->selectRaw('COUNT(*) c, COALESCE(SUM(monto),0) s, COALESCE(MAX(id),0) m')->first(),
            // Solo cajas 1 y 3: los asientos del Área Legal (caja=4) no entran a
            // este reporte y no deben invalidar su caché mensual.
            DB::table('incomes')->whereIn('caja', [1, 3])->whereBetween('date', [$start, $end])
                ->selectRaw('COUNT(*) c, COALESCE(SUM(total),0) s, COALESCE(MAX(id),0) m')->first(),
            DB::table('expenses')->whereIn('caja', [1, 3])->whereBetween('date', [$start, $end])
                ->selectRaw('COUNT(*) c, COALESCE(SUM(total),0) s, COALESCE(MAX(id),0) m')->first(),
            // credits completa: capital_neto y capitalActivado dependen de toda
            // la tabla (importe cubre ediciones raw que no toquen updated_at)
            DB::table('credits')
                ->selectRaw('COUNT(*) c, COALESCE(SUM(importe),0) s, COALESCE(MAX(updated_at),"") u')->first(),
        ];

        // endLimit dentro de la huella: al cruzar la medianoche cambia el
        // límite de días a materializar y toca reconstruir.
        // Y la versión de lo que se guarda: al cambiarla, cada mes se reconstruye la próxima vez que se abre.
        return md5(json_encode($fp).'|'.$endLimit.'|v'.self::VERSION_CACHES);
    }

    private function rebuildCajaCaches(int $year, int $month, string $endLimit): void
    {
        $svc = app(CajaDailyService::class);
        $ingresosPorDia = $svc->ingresosPorDia($year, $month, null, $endLimit);
        // Capital Neto (Capital T.) en vivo: 1 sola lectura de credits, evaluada
        // por día en memoria (porte de data_capineto.php). Sin cron.
        $capitalNetoPorDia = $svc->capitalNetoPorDia($year, $month, $endLimit);

        $daysInMonth = Carbon::create($year, $month)->daysInMonth;
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = Carbon::create($year, $month, $d)->format('Y-m-d');
            if ($date > $endLimit) {
                break;
            }

            $ings = $ingresosPorDia[$date] ?? [];
            $capitalCobrado = 0.0;
            $interesTotalDia = 0.0;
            $moraTotalDia = 0.0;
            $excedenteDia = 0.0;
            $byType = [1 => ['s' => 0.0, 'n' => 0], 3 => ['s' => 0.0, 'n' => 0], 4 => ['s' => 0.0, 'n' => 0]];
            foreach ($ings as $i) {
                $capitalCobrado += $i['capital'];
                $interesTotalDia += $i['interes'];
                $moraTotalDia += $i['mora'];
                $excedenteDia += $i['excedente'];
                $tp = $i['tipo_planilla'];
                if (isset($byType[$tp])) {
                    $byType[$tp]['s'] += $i['interes'];
                    if ($i['interes'] > 0) {
                        $byType[$tp]['n']++;
                    }
                }
            }

            DB::table('cache_capital_cobrado')->updateOrInsert(
                ['fecha' => $date],
                ['importe' => round($capitalCobrado, 2), 'updated_at' => now()]
            );
            DB::table('cache_credit_totals')->updateOrInsert(
                ['fecha' => $date],
                [
                    'interes' => round($interesTotalDia, 2),
                    'mora' => round($moraTotalDia, 2),
                    'excedente' => round($excedenteDia, 2),
                    'mensual' => round($byType[3]['s'], 2), 'n_mensual' => $byType[3]['n'],
                    'semanal' => round($byType[1]['s'], 2), 'n_semanal' => $byType[1]['n'],
                    'diario' => round($byType[4]['s'], 2), 'n_diario' => $byType[4]['n'],
                    'updated_at' => now(),
                ]
            );

            DB::table('capital_neto')->updateOrInsert(
                ['fecha' => $date],
                ['importe' => $capitalNetoPorDia[$date] ?? 0, 'updated_at' => now()]
            );
        }
    }

    /**
     * Recalcula y persiste cache_resumen_mensual para un mes/año, replicando
     * exactamente el UPDATE huaca_tbresumen del legacy caja-estadistica.php (L556).
     * Idempotente: se puede llamar en cada render.
     */
    private function recalcularResumenMes(int $year, int $month): void
    {
        $start = Carbon::create($year, $month, 1)->format('Y-m-d');
        $end = Carbon::create($year, $month)->endOfMonth()->format('Y-m-d');

        // capital cobrado (legacy: $totalImporteG = SUM huaca_totcaj1a)
        $capital = (float) DB::table('cache_capital_cobrado')
            ->whereBetween('fecha', [$start, $end])->sum('importe');

        // capital neto desembolsado (legacy: $totalImporteG1 = SUM huaca_capineto)
        $recucapi = (float) DB::table('capital_neto')
            ->whereBetween('fecha', [$start, $end])->sum('importe');

        // n / monto por tipo planilla (legacy: SUM huaca_totcaj3)
        $cct = DB::table('cache_credit_totals')
            ->whereBetween('fecha', [$start, $end])
            ->selectRaw('
                COALESCE(SUM(n_mensual),0) n1, COALESCE(SUM(mensual),0) ms,
                COALESCE(SUM(n_semanal),0) n2, COALESCE(SUM(semanal),0) ss,
                COALESCE(SUM(n_diario),0)  n3, COALESCE(SUM(diario),0)  ds,
                COALESCE(SUM(excedente),0) exc
            ')->first();

        // mora por tipo planilla (legacy: $tipo11/$tipo33/$tipo44, viene de
        // huaca_ingreso documento LIKE 'MORA%' JOIN cab tipoplani)
        $moras = DB::table('payments')
            ->join('credits', 'payments.credit_id', '=', 'credits.id')
            ->whereBetween('payments.fecha', [$start, $end])
            ->where('payments.tipo', 'MORA')
            ->whereIn('credits.tipo_planilla', [1, 3, 4])
            ->selectRaw('credits.tipo_planilla as tp, SUM(payments.monto) as t')
            ->groupBy('credits.tipo_planilla')
            ->pluck('t', 'tp');
        $mora1 = (float) ($moras[1] ?? 0); // semanal
        $mora3 = (float) ($moras[3] ?? 0); // mensual
        $mora4 = (float) ($moras[4] ?? 0); // diario

        // Excedente de redondeo de la cuota cobrado en el mes (04/12/2026, Antony: cuenta como utilidad).
        // El legacy no lo tenía; existe desde el 11/09/2026.
        $excedente = (float) $cct->exc;

        // total = mora del legacy. En el legacy ambos campos son lo mismo:
        // $tottoddG = $totalImporteG3 = sum por día de (mensual+semanal+diario+moras)
        $totalCredito = (float) $cct->ms + (float) $cct->ss + (float) $cct->ds
                      + $mora1 + $mora3 + $mora4 + $excedente;

        // caja 1 ingresos / egresos por modo (legacy: huaca_ingreso/huaca_entrada modo)
        $fijoi = (float) DB::table('incomes')->where('caja', 1)->where('modo', 'Fijos')
            ->whereBetween('date', [$start, $end])->sum('total');
        $otrosi = (float) DB::table('incomes')->where('caja', 1)->where('modo', 'Otros')
            ->whereBetween('date', [$start, $end])->sum('total');
        $fijoe = (float) DB::table('expenses')->where('caja', 1)->where('modo', 'Fijos')
            ->whereBetween('date', [$start, $end])->sum('total');
        $otrose = (float) DB::table('expenses')->where('caja', 1)->where('modo', 'Otros')
            ->whereBetween('date', [$start, $end])->sum('total');

        // caja 3 (legacy: huaca_ingreso3/huaca_entrada3)
        $otros2 = (float) DB::table('incomes')->where('caja', 3)
            ->whereBetween('date', [$start, $end])->sum('total');
        $egresov = (float) DB::table('expenses')->where('caja', 3)
            ->whereBetween('date', [$start, $end])->sum('total');

        // utilidad caja 3 (legacy: $newutix = SUM por día de tottodd + otros - egresov)
        $utilidad2 = $totalCredito + $otros2 - $egresov;

        // egreso (legacy: $totalImporteG5 = SUM por día de (créditos activados ese
        // día con cod_rem<>'REF' + egresos caja 1 modo Fijos/Otros))
        $capitalActivado = (float) DB::table('credits')
            ->where('fecha_actualizacion', '>=', $start)
            ->where('fecha_actualizacion', '<', Carbon::parse($end)->addDay()->format('Y-m-d'))
            ->where(function ($q) {
                $q->where('cod_rem', '<>', 'REF')->orWhereNull('cod_rem');
            })
            ->sum('importe');
        $egreso = $capitalActivado + $fijoe + $otrose;

        // otros del legacy = $totalImporteG4 = SUM ingresos caja 1 modo Fijos+Otros
        $otros = $fijoi + $otrosi;

        // utilidad global del legacy = $totalImporteGG = SUM por día de
        // (capital_neto + capital_cobrado + total_credito + otros - egreso)
        $utilidad = $recucapi + $capital + $totalCredito + $otros - $egreso;

        DB::table('cache_resumen_mensual')->updateOrInsert(
            ['idmes' => $month, 'idano' => $year],
            [
                'capital' => $capital,
                'recucapi' => $recucapi,
                'n1' => (int) $cct->n1,
                'n2' => (int) $cct->n2,
                'n3' => (int) $cct->n3,
                'mensual' => (float) $cct->ms,
                'semanal' => (float) $cct->ss,
                'diario' => (float) $cct->ds,
                'excedente' => $excedente,
                'mora1' => $mora1,
                'mora3' => $mora3,
                'mora4' => $mora4,
                'mora' => $totalCredito,
                'total' => $totalCredito,
                'otros' => $otros,
                'egreso' => $egreso,
                'utilidad' => $utilidad,
                'otros2' => $otros2,
                'egresov' => $egresov,
                'utilidad2' => $utilidad2,
                'fijoi' => $fijoi,
                'otrosi' => $otrosi,
                'fijoe' => $fijoe,
                'otrose' => $otrose,
                'updated_at' => now(),
            ]
        );
    }

    public function render()
    {
        $year = (int) $this->year;
        $month = (int) $this->month;

        $startMonth = Carbon::create($year, $month, 1)->format('Y-m-d');
        $endMonth = Carbon::create($year, $month)->endOfMonth()->format('Y-m-d');
        $today = Carbon::today()->format('Y-m-d');
        $endLimit = min($endMonth, $today);

        // Self-healing: recomputa las caches diarias del mes desde datos vivos
        // (igual que el legacy reporte1a/data_capineto las mantienen). DEBE ir
        // antes de recalcularResumenMes y de leer las caches para la tabla diaria.
        // Con huella: si los datos del mes no cambiaron desde el último rebuild,
        // se salta (antes eran 65-94 escrituras por CADA interacción Livewire).
        $huella = $this->huellaCaches($year, $month, $endLimit);
        $huellaKey = "cajacache-fp:{$year}-{$month}";
        if (Cache::get($huellaKey) !== $huella) {
            $this->rebuildCajaCaches($year, $month, $endLimit);

            // Replica el comportamiento del legacy caja-estadistica.php (L556):
            // recalcula y persiste el resumen del mes ANTES de leerlo.
            $this->recalcularResumenMes($year, $month);

            // La huella se guarda DESPUÉS del rebuild: si algo falla a medias,
            // el próximo render reintenta en vez de dar la cache por buena.
            Cache::put($huellaKey, $huella, now()->addDays(45));
        }

        // ─── PRECARGAR DATOS DEL MES (cacheados, igual al legacy) ──────
        // Capital T. (legacy: huaca_capineto)
        $capitalNetoByDate = DB::table('capital_neto')
            ->where('fecha', '>=', $startMonth)
            ->where('fecha', '<=', $endLimit)
            ->pluck('importe', 'fecha')
            ->mapWithKeys(fn ($v, $k) => [Carbon::parse($k)->format('Y-m-d') => (float) $v]);

        // Capital cobrado (legacy: huaca_totcaj1a)
        $capitalCobradoByDate = DB::table('cache_capital_cobrado')
            ->where('fecha', '>=', $startMonth)
            ->where('fecha', '<=', $endLimit)
            ->pluck('importe', 'fecha')
            ->mapWithKeys(fn ($v, $k) => [Carbon::parse($k)->format('Y-m-d') => (float) $v]);

        // Totales por tipo (legacy: huaca_totcaj3)
        $totcaj3ByDate = DB::table('cache_credit_totals')
            ->where('fecha', '>=', $startMonth)
            ->where('fecha', '<=', $endLimit)
            ->get()
            ->keyBy(fn ($r) => Carbon::parse($r->fecha)->format('Y-m-d'));

        // Mora por tipo (calculado de payments)
        $moraByTypeByDate = Payment::query()
            ->join('credits', 'payments.credit_id', '=', 'credits.id')
            ->where('payments.fecha', '>=', $startMonth)
            ->where('payments.fecha', '<=', $endLimit)
            ->where('payments.tipo', 'MORA')
            ->selectRaw('DATE(payments.fecha) as f, credits.tipo_planilla, SUM(payments.monto) as total')
            ->groupBy('f', 'credits.tipo_planilla')
            ->get()
            ->groupBy('f');

        // Incomes Caja 1 por día y modo
        $incomes1 = Income::query()
            ->where('caja', 1)
            ->whereIn('modo', ['Fijos', 'Otros'])
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->selectRaw('DATE(date) as f, modo, SUM(total) as total')
            ->groupBy('f', 'modo')
            ->get()
            ->groupBy('f');

        // Expenses Caja 1 por día y modo
        $expenses1 = Expense::query()
            ->where('caja', 1)
            ->whereIn('modo', ['Fijos', 'Otros'])
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->selectRaw('DATE(date) as f, modo, SUM(total) as total')
            ->groupBy('f', 'modo')
            ->get()
            ->groupBy('f');

        // Incomes Caja 3 por día (legacy: huaca_ingreso3)
        $incomes3 = Income::query()
            ->where('caja', 3)
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->selectRaw('DATE(date) as f, SUM(total) as total')
            ->groupBy('f')
            ->pluck('total', 'f');

        // Expenses Caja 3 por día (legacy: huaca_entrada3)
        $expenses3 = Expense::query()
            ->where('caja', 3)
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->selectRaw('DATE(date) as f, SUM(total) as total')
            ->groupBy('f')
            ->pluck('total', 'f');

        // ─── PROCESAR DÍA POR DÍA ──────────────────────────────────────
        $rows = [];
        $totals = [
            'capital_t' => 0, // capital desembolsado
            'capital_cobrado' => 0, // sum CAPITAL payments
            'mensual_n' => 0, 'mensual_s' => 0, 'mensual_mora' => 0,
            'semanal_n' => 0, 'semanal_s' => 0, 'semanal_mora' => 0,
            'diario_n' => 0, 'diario_s' => 0, 'diario_mora' => 0,
            'excedente' => 0, // excedente de redondeo de la cuota
            'total_credito' => 0, // sum interés + mora + excedente
            'otros_ing' => 0, // ingreso3
            'otros_egr' => 0, // entrada3
            'utilidad_caja3' => 0,
            'ing_fijos' => 0, 'ing_otros' => 0, 'ing_total' => 0,
            'egr_fijos' => 0, 'egr_otros' => 0, 'egr_total' => 0,
        ];

        $daysInMonth = Carbon::create($year, $month)->daysInMonth;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = Carbon::create($year, $month, $d)->format('Y-m-d');
            if ($date > $today) {
                break;
            }

            // Capital T. (legacy: capineto)
            $capitalT = $capitalNetoByDate[$date] ?? 0;

            // Capital cobrado (legacy: totcaj1a)
            $capitalCobrado = $capitalCobradoByDate[$date] ?? 0;

            // Totales por tipo planilla (legacy: totcaj3)
            $cache3 = $totcaj3ByDate->get($date);
            $mensualN = (int) ($cache3->n_mensual ?? 0);
            $mensualS = (float) ($cache3->mensual ?? 0);
            $semanalN = (int) ($cache3->n_semanal ?? 0);
            $semanalS = (float) ($cache3->semanal ?? 0);
            $diarioN = (int) ($cache3->n_diario ?? 0);
            $diarioS = (float) ($cache3->diario ?? 0);

            // Mora por tipo (calculado de payments)
            $moraDay = $moraByTypeByDate->get($date, collect())->keyBy('tipo_planilla');
            $mensualMora = (float) ($moraDay->get(3)->total ?? 0);
            $semanalMora = (float) ($moraDay->get(1)->total ?? 0);
            $diarioMora = (float) ($moraDay->get(4)->total ?? 0);

            // Excedente de redondeo de la cuota (04/12/2026): utilidad, junto al interés y la mora.
            $excedente = (float) ($cache3->excedente ?? 0);

            $totalCredito = $mensualS + $mensualMora + $semanalS + $semanalMora + $diarioS + $diarioMora + $excedente;

            // Otros movimientos
            $otrosIng = (float) ($incomes3[$date] ?? 0);
            $otrosEgr = (float) ($expenses3[$date] ?? 0);
            $utilidadCaja3 = $totalCredito + $otrosIng - $otrosEgr;

            // Ingreso Fijos/Otros (Caja 1)
            $incModos = $incomes1->get($date, collect())->keyBy('modo');
            $ingFijos = (float) ($incModos->get('Fijos')->total ?? 0);
            $ingOtros = (float) ($incModos->get('Otros')->total ?? 0);

            // Egreso Fijos/Otros (Caja 1)
            $expModos = $expenses1->get($date, collect())->keyBy('modo');
            $egrFijos = (float) ($expModos->get('Fijos')->total ?? 0);
            $egrOtros = (float) ($expModos->get('Otros')->total ?? 0);

            $row = [
                'fecha' => $date,
                'day' => $d,
                'is_sunday' => Carbon::parse($date)->dayOfWeek === 0,
                'capital_t' => $capitalT,
                'capital_cobrado' => $capitalCobrado,
                'mensual_n' => $mensualN,
                'mensual_s' => $mensualS,
                'mensual_mora' => $mensualMora,
                'semanal_n' => $semanalN,
                'semanal_s' => $semanalS,
                'semanal_mora' => $semanalMora,
                'diario_n' => $diarioN,
                'diario_s' => $diarioS,
                'diario_mora' => $diarioMora,
                'excedente' => $excedente,
                'total_credito' => $totalCredito,
                'otros_ing' => $otrosIng,
                'otros_egr' => $otrosEgr,
                'utilidad_caja3' => $utilidadCaja3,
                'ing_fijos' => $ingFijos,
                'ing_otros' => $ingOtros,
                'ing_total' => $ingFijos + $ingOtros,
                'egr_fijos' => $egrFijos,
                'egr_otros' => $egrOtros,
                'egr_total' => $egrFijos + $egrOtros,
            ];

            $rows[] = $row;

            foreach (array_keys($totals) as $k) {
                $totals[$k] += $row[$k] ?? 0;
            }
        }

        $months = [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo', 4 => 'Abril',
            5 => 'Mayo', 6 => 'Junio', 7 => 'Julio', 8 => 'Agosto',
            9 => 'Septiembre', 10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ];

        // ─── TABLA 2: RESUMEN MENSUAL (Enero..mes seleccionado) ────────
        $resumenMensual = DB::table('cache_resumen_mensual')
            ->where('idano', $year)
            ->where('idmes', '<=', $month)
            ->orderBy('idmes')
            ->get();

        // Capital Neto por mes (sum capital_neto por mes)
        $capNetoByMes = DB::table('capital_neto')
            ->whereBetween('fecha', ["{$year}-01-01", $endMonth])
            ->selectRaw('MONTH(fecha) as m, SUM(importe) as total')
            ->groupBy('m')
            ->pluck('total', 'm');

        // Egresos del mes por aa (Diario, Mensual, D.M)
        $egresosMonthly = DB::table('expenses')
            ->where('caja', 1)
            ->whereBetween('date', ["{$year}-01-01", $endMonth])
            ->whereIn('reason', ['Diario', 'Mensual', 'D.M'])
            ->selectRaw('MONTH(date) as m, reason, SUM(total) as total')
            ->groupBy('m', 'reason')
            ->get()
            ->groupBy('m');

        $monthRowsData = [];
        $monthTotals = [
            'capital' => 0, 'recucapi' => 0, 'n1' => 0, 'mensual' => 0, 'mora3' => 0,
            'n2' => 0, 'semanal' => 0, 'mora1' => 0, 'n3' => 0, 'diario' => 0, 'mora4' => 0,
            'excedente' => 0,
            'total' => 0, 'otros2' => 0, 'egresov' => 0, 'utilidad2' => 0,
            'fijoi' => 0, 'otrosi' => 0, 'fijoe' => 0, 'otrose' => 0,
        ];
        foreach ($resumenMensual as $r) {
            $row = [
                'idmes' => $r->idmes,
                'mes_nombre' => $months[$r->idmes] ?? '',
                'capineto' => (float) ($capNetoByMes[$r->idmes] ?? 0),
                'capital' => (float) $r->capital,    // capital2 (capital cobrado)
                'recucapi' => (float) $r->recucapi,
                'n1' => (int) $r->n1,
                'mensual' => (float) $r->mensual,
                'mora3' => (float) $r->mora3,
                'n2' => (int) $r->n2,
                'semanal' => (float) $r->semanal,
                'mora1' => (float) $r->mora1,
                'n3' => (int) $r->n3,
                'diario' => (float) $r->diario,
                'mora4' => (float) $r->mora4,
                'excedente' => (float) $r->excedente,
                'total' => (float) $r->total,
                'otros2' => (float) $r->otros2,
                'egresov' => (float) $r->egresov,
                'utilidad2' => (float) $r->utilidad2,
                'fijoi' => (float) $r->fijoi,
                'otrosi' => (float) $r->otrosi,
                'ingT' => (float) ($r->fijoi + $r->otrosi),
                'fijoe' => (float) $r->fijoe,
                'otrose' => (float) $r->otrose,
                'egrT' => (float) ($r->fijoe + $r->otrose),
            ];
            $monthRowsData[] = $row;
            foreach (['capital', 'recucapi', 'n1', 'mensual', 'mora3', 'n2', 'semanal', 'mora1', 'n3', 'diario', 'mora4', 'excedente', 'total', 'otros2', 'egresov', 'utilidad2', 'fijoi', 'otrosi', 'fijoe', 'otrose'] as $k) {
                $monthTotals[$k] += $row[$k] ?? 0;
            }
        }
        $monthTotals['capineto_sum'] = array_sum($capNetoByMes->all());

        // ─── TABLA 3: RESUMEN ANUAL (todos los años) ───────────────────
        $resumenAnual = DB::table('cache_resumen_mensual')
            ->select(
                'idano',
                DB::raw('SUM(capital) as capital'),
                DB::raw('SUM(recucapi) as recucapi'),
                DB::raw('SUM(n1) as n1'), DB::raw('SUM(mensual) as mensual'), DB::raw('SUM(mora3) as mora3'),
                DB::raw('SUM(n2) as n2'), DB::raw('SUM(semanal) as semanal'), DB::raw('SUM(mora1) as mora1'),
                DB::raw('SUM(n3) as n3'), DB::raw('SUM(diario) as diario'), DB::raw('SUM(mora4) as mora4'),
                DB::raw('SUM(excedente) as excedente'),
                DB::raw('SUM(total) as total'),
                DB::raw('SUM(otros2) as otros2'), DB::raw('SUM(egresov) as egresov'), DB::raw('SUM(utilidad2) as utilidad2'),
                DB::raw('SUM(fijoi) as fijoi'), DB::raw('SUM(otrosi) as otrosi'),
                DB::raw('SUM(fijoe) as fijoe'), DB::raw('SUM(otrose) as otrose')
            )
            ->groupBy('idano')->orderBy('idano')->get();

        $capNetoByYear = DB::table('capital_neto')
            ->selectRaw('YEAR(fecha) as y, SUM(importe) as total')
            ->groupBy('y')->pluck('total', 'y');

        $yearRowsData = [];
        $yearTotals = [
            'capineto' => 0, 'capital' => 0, 'n1' => 0, 'mensual' => 0, 'mora3' => 0,
            'n2' => 0, 'semanal' => 0, 'mora1' => 0, 'n3' => 0, 'diario' => 0, 'mora4' => 0,
            'excedente' => 0,
            'total' => 0, 'otros2' => 0, 'egresov' => 0, 'utilidad2' => 0,
            'fijoi' => 0, 'otrosi' => 0, 'fijoe' => 0, 'otrose' => 0,
        ];
        foreach ($resumenAnual as $r) {
            $row = [
                'idano' => $r->idano,
                'capineto' => (float) ($capNetoByYear[$r->idano] ?? 0),
                'capital' => (float) $r->capital,
                'n1' => (int) $r->n1,
                'mensual' => (float) $r->mensual,
                'mora3' => (float) $r->mora3,
                'n2' => (int) $r->n2,
                'semanal' => (float) $r->semanal,
                'mora1' => (float) $r->mora1,
                'n3' => (int) $r->n3,
                'diario' => (float) $r->diario,
                'mora4' => (float) $r->mora4,
                'excedente' => (float) $r->excedente,
                'total' => (float) $r->total,
                'otros2' => (float) $r->otros2,
                'egresov' => (float) $r->egresov,
                'utilidad2' => (float) $r->utilidad2,
                'fijoi' => (float) $r->fijoi,
                'otrosi' => (float) $r->otrosi,
                'ingT' => (float) ($r->fijoi + $r->otrosi),
                'fijoe' => (float) $r->fijoe,
                'otrose' => (float) $r->otrose,
                'egrT' => (float) ($r->fijoe + $r->otrose),
            ];
            $yearRowsData[] = $row;
            foreach ($yearTotals as $k => $v) {
                $yearTotals[$k] += $row[$k] ?? 0;
            }
        }

        $monthsCount = max(1, $month);

        return view('livewire.reports.cash-statistics', [
            'rows' => $rows,
            'totals' => $totals,
            'months' => $months,
            'monthRowsData' => $monthRowsData,
            'monthTotals' => $monthTotals,
            'monthsCount' => $monthsCount,
            'yearRowsData' => $yearRowsData,
            'yearTotals' => $yearTotals,
        ]);
    }
}
