<?php

namespace App\Livewire\Reports;

use App\Models\CashOpening;
use App\Models\Credit;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Support\FechaLarga;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Livewire\Component;

class CashGeneral2 extends Component
{
    #[Url(as: 'mes')]
    public $month;

    #[Url(as: 'anio')]
    public $year;

    public function mount()
    {
        if (! request()->has('mes')) {
            $this->month = (int) date('m');
        }
        if (! request()->has('anio')) {
            $this->year = (int) date('Y');
        }
    }

    public function search() {}

    public function render()
    {
        $year = (int) $this->year;
        $month = (int) $this->month;

        $startMonth = Carbon::create($year, $month, 1)->format('Y-m-d');
        $endMonth = Carbon::create($year, $month)->endOfMonth()->format('Y-m-d');
        $today = Carbon::today()->format('Y-m-d');
        $endLimit = min($endMonth, $today);

        // 11/12/2026 (Antony: "que el usuario sepa que está jalando esa info del mes anterior"): Caja 2 es un
        // saldo que se arrastra. La apertura es el total general con que cerró el mes anterior y el total
        // general de este mes es la apertura del siguiente; el reporte lo dice con el nombre de cada mes.
        $mesAnterior = Carbon::create($year, $month, 1)->subMonthNoOverflow();
        $mesSiguiente = Carbon::create($year, $month, 1)->addMonthNoOverflow();
        $nombreMesAnterior = $mesAnterior->locale('es')->translatedFormat('F Y');
        $nombreMesSiguiente = $mesSiguiente->locale('es')->translatedFormat('F Y');
        $nombreMes = Carbon::create($year, $month, 1)->locale('es')->translatedFormat('F Y');
        $mesCerrado = $endMonth < $today;

        // 11/12/2026 (Antony: "¿dónde hace referencia a ese 1.07 que se está sumando?"): el excedente de
        // redondeo va dentro de la fila CREDITO de cada día y, por la apertura, se arrastra al mes siguiente
        // sin verse. El reporte lo nombra: en la fila del día, en la apertura (lo que ya traía el saldo) y
        // bajo el total general (lo que pasa al mes siguiente: lo del mes más lo anterior).
        $excedenteAnterior = round((float) Payment::query()
            ->where('tipo', 'EXCEDENTE')
            ->where('fecha', '<', $startMonth)
            ->whereHas('credit')
            ->sum('monto'), 2);
        $excedenteDelMes = 0.0;

        // ─── PRECARGAS DEL MES (1 query c/u) ───────────────────────────
        $allPayments = Payment::query()
            ->where('fecha', '>=', $startMonth)
            ->where('fecha', '<=', $endLimit)
            ->with(['credit:id,tipo_planilla,refinanciado,fecha_cancelacion,importe,interes,cuotas'])
            ->get();

        $allCredits = Credit::query()
            ->where('fecha_actualizacion', '>=', $startMonth)
            ->where('fecha_actualizacion', '<=', $endLimit)
            ->get(['id', 'fecha_actualizacion', 'importe']);

        $allOpenings = CashOpening::query()
            ->where('fecha', '>=', $startMonth)
            ->where('fecha', '<=', $endLimit)
            ->get(['id', 'fecha', 'saldo_inicial']);

        $allIncomes = Income::query()
            ->where('caja', 1)
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->whereIn('modo', ['Otros', 'Fijos'])
            ->with('user:id,name,username')
            ->get();

        $allExpenses = Expense::query()
            ->where('caja', 1)
            ->where('date', '>=', $startMonth)
            ->where('date', '<=', $endLimit)
            ->whereIn('modo', ['Otros', 'Fijos'])
            ->with('user:id,name,username')
            ->get();

        // Pre-calcular pagos previos para REFI cancelados
        $refiCancelIds = $allPayments
            ->pluck('credit')
            ->filter(fn ($c) => $c && $c->refinanciado &&
                $c->fecha_cancelacion?->format('Y-m-d') >= $startMonth &&
                $c->fecha_cancelacion?->format('Y-m-d') <= $endLimit)
            ->pluck('id')
            ->unique()
            ->values();

        $pagosPreviosPorCredito = [];
        if ($refiCancelIds->isNotEmpty()) {
            $rows = DB::table('payments as p')
                ->join('credits as c', 'p.credit_id', '=', 'c.id')
                ->whereIn('p.credit_id', $refiCancelIds)
                ->whereColumn('p.fecha', '<', 'c.fecha_cancelacion')
                ->groupBy('p.credit_id')
                ->select('p.credit_id', DB::raw('SUM(p.monto) as total'))
                ->get();
            foreach ($rows as $r) {
                $pagosPreviosPorCredito[$r->credit_id] = (float) $r->total;
            }
        }

        // Agrupar por fecha
        $paymentsByDate = $allPayments->groupBy(fn ($p) => $p->fecha->format('Y-m-d'));
        $creditsByDate = $allCredits->groupBy(fn ($c) => $c->fecha_actualizacion->format('Y-m-d'));
        $openingsByDate = $allOpenings->groupBy(fn ($o) => $o->fecha->format('Y-m-d'));
        $incomesByDate = $allIncomes->groupBy(fn ($i) => $i->date->format('Y-m-d'));
        $expensesByDate = $allExpenses->groupBy(fn ($e) => $e->date->format('Y-m-d'));

        // ─── PROCESAR DÍA POR DÍA ──────────────────────────────────────
        $rows = [];
        $balanceAcumulado = 0; // legacy: $totalImporte0
        $daysInMonth = Carbon::create($year, $month)->daysInMonth;

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = Carbon::create($year, $month, $d)->format('Y-m-d');
            if ($date > $today) {
                break;
            }

            $items = [];
            $cont = 0;
            $sumIngresoDay = 0;
            $sumEgresoDay = 0;

            // 1. APERTURA DE MES (caja)
            foreach ($openingsByDate->get($date, collect()) as $op) {
                $cont++;
                $monto = (float) $op->saldo_inicial;
                $items[] = [
                    'n' => $cont, 'fecha' => $date,
                    'cliente' => 'APERTURA DE MES',
                    'detalle' => 'SALDO FINAL DE '.mb_strtoupper($nombreMesAnterior).' (total general de Caja 2 de ese mes'
                        .($excedenteAnterior > 0 ? '; incluye excedente '.number_format($excedenteAnterior, 2) : '').')',
                    'ver_mes' => ['mes' => $mesAnterior->month, 'anio' => $mesAnterior->year, 'nombre' => $mesAnterior->locale('es')->translatedFormat('F')],
                    'ingreso' => $monto, 'egreso' => 0,
                ];
                $sumIngresoDay += $monto;
                $balanceAcumulado += $monto;
            }

            // 2. INGRESO CRÉDITO (sum total con mora + lógica REFI igual a CashGeneral1)
            $dayPayments = $paymentsByDate->get($date, collect());
            $totalIngresoCredito = $this->calcularTotalIngresoCredito($dayPayments, $date, $pagosPreviosPorCredito);
            if ($totalIngresoCredito > 0) {
                $cont++;
                $excedenteDelDia = $this->excedenteDelDia($dayPayments);
                $excedenteDelMes += $excedenteDelDia;
                $items[] = [
                    'n' => $cont, 'fecha' => $date,
                    'cliente' => 'CLIENTE',
                    'detalle' => 'CREDITO',
                    // Parte del ingreso que es excedente; las vistas la anotan al lado del detalle solo si hubo.
                    'excedente' => $excedenteDelDia,
                    'nota' => $excedenteDelDia > 0 ? '(incluye excedente '.number_format($excedenteDelDia, 2).')' : null,
                    'ingreso' => $totalIngresoCredito, 'egreso' => 0,
                ];
                $sumIngresoDay += $totalIngresoCredito;
                $balanceAcumulado += $totalIngresoCredito;
            }

            // 3. EGRESO CRÉDITO (créditos cuyo fecha_actualizacion = date)
            $sumCreditEgreso = (float) $creditsByDate->get($date, collect())->sum('importe');
            if ($sumCreditEgreso > 0) {
                $cont++;
                $items[] = [
                    'n' => $cont, 'fecha' => $date,
                    'cliente' => 'CLIENTE',
                    'detalle' => 'CREDITO',
                    'ingreso' => 0, 'egreso' => $sumCreditEgreso,
                ];
                $sumEgresoDay += $sumCreditEgreso;
            }

            // 4. INGRESO Otros/Fijos
            foreach ($incomesByDate->get($date, collect()) as $inc) {
                $cont++;
                $userName = $inc->user?->username ?? $inc->user?->name ?? '';
                $items[] = [
                    'n' => $cont, 'fecha' => $date,
                    'cliente' => trim("{$userName}-{$inc->reason}-{$inc->asesor}"),
                    'detalle' => $inc->detail ?? '',
                    'ingreso' => (float) $inc->total, 'egreso' => 0,
                ];
                $sumIngresoDay += (float) $inc->total;
                $balanceAcumulado += (float) $inc->total;
            }

            // 5. EGRESO Otros/Fijos
            foreach ($expensesByDate->get($date, collect()) as $exp) {
                $cont++;
                $userName = $exp->user?->username ?? $exp->user?->name ?? '';
                $items[] = [
                    'n' => $cont, 'fecha' => $date,
                    'cliente' => trim("{$userName}-{$exp->reason}"),
                    'detalle' => $exp->detail ?? '',
                    'ingreso' => 0, 'egreso' => (float) $exp->total,
                ];
                $sumEgresoDay += (float) $exp->total;
            }

            if (count($items) === 0) {
                continue;
            }

            // El TOTAL del día en la columna INGRESO es ACUMULADO, no el
            // ingreso suelto: el legacy imprime ahí $totalImporte0 —el saldo
            // del día anterior MÁS los ingresos de hoy— y por eso en su
            // reporte se cumple TOTAL − EGRESO = SALDO en TODOS los
            // renglones (reporte2a.php:277 imprime $totalImporte0 y :281 le
            // resta los mismos egresos que pinta la celda de al lado,
            // $totgdescuento = $totalImporte3 + $totalImporte7, línea 265).
            //
            // Nosotros publicábamos $sumIngresoDay, que se reinicia cada día,
            // así que la resta solo cuadraba el PRIMER día del mes: de ahí en
            // adelante faltaba exactamente el saldo del día anterior. El
            // saldo en sí siempre estuvo bien —$balanceAcumulado sí se
            // arrastra—, lo que no arrastraba era lo que se enseña.
            $ingresoAcumulado = $balanceAcumulado;

            // Saldo acumulado del día (legacy: $tottoto2 = $totalImporte0 - egresos)
            $saldoDia = $balanceAcumulado - $sumEgresoDay;
            $balanceAcumulado = $saldoDia; // reasignar como legacy

            $rows[] = [
                'date' => $date,
                'date_label' => FechaLarga::etiqueta($date), // "Viernes 24 de Febrero del 2026", como el legacy
                'items' => $items,
                'total_ingreso' => $ingresoAcumulado,
                'total_egreso' => $sumEgresoDay,
                'saldo' => $saldoDia,
            ];
        }

        return view('livewire.reports.cash-general-2', [
            'report' => [
                'days' => $rows,
                'balance_general' => $balanceAcumulado, // legacy: $totalImporte0 final
                // Con el mes ya cerrado el total es definitivo; con el mes en curso todavía se mueve.
                'nota_cierre' => $mesCerrado
                    ? "Este saldo pasa como apertura de {$nombreMesSiguiente}."
                    : "Al cerrar el mes, este saldo pasa como apertura de {$nombreMesSiguiente}.",
                'nota_excedente' => $this->notaExcedente(round($excedenteDelMes, 2), $excedenteAnterior, $nombreMes, $nombreMesSiguiente, $mesCerrado),
            ],
        ]);
    }

    /**
     * Excedente que `calcularTotalIngresoCredito` suma al ingreso por créditos del día (los cobros de tipo
     * EXCEDENTE de créditos que existen).
     */
    private function excedenteDelDia($dayPayments): float
    {
        return round((float) $dayPayments
            ->filter(fn (Payment $pago): bool => $pago->tipo === 'EXCEDENTE' && $pago->credit !== null)
            ->sum('monto'), 2);
    }

    /**
     * Línea bajo el total general: cuánto excedente lleva el saldo que pasa al mes siguiente, separado en lo
     * cobrado este mes y lo que ya venía en la apertura. Sin excedente no hay línea.
     */
    private function notaExcedente(float $delMes, float $anterior, string $nombreMes, string $nombreMesSiguiente, bool $mesCerrado): ?string
    {
        if ($delMes <= 0 && $anterior <= 0) {
            return null;
        }

        $origen = match (true) {
            $anterior <= 0 => "de {$nombreMes}",
            $delMes <= 0 => 'de meses anteriores',
            default => number_format($delMes, 2)." de {$nombreMes} + ".number_format($anterior, 2).' de meses anteriores',
        };
        $encabezado = $mesCerrado
            ? "Excedente que pasa a {$nombreMesSiguiente}"
            : "Excedente que pasará a {$nombreMesSiguiente}, hasta hoy";

        return $encabezado.': '.number_format($delMes + $anterior, 2)." ({$origen}).";
    }

    /**
     * Calcula el ingreso crédito del día replicando la lógica del legacy CashGeneral1.
     * Equivale a sum por crédito de (montotX + mora), que se guardaba en huaca_totalesmor.
     *
     * 04/12/2026 (Antony: "no cuadra con Caja General 1 y parece que no se está sumando el excedente"): suma
     * también los cobros de tipo EXCEDENTE, que existen desde el 11/09/2026 y Caja General 1 ya contaba. La
     * diferencia entre los dos reportes era, día por día, exactamente ese excedente.
     */
    private function calcularTotalIngresoCredito($dayPayments, string $date, array $pagosPreviosPorCredito): float
    {
        $totalConMora = 0;
        $byCredit = $dayPayments->groupBy('credit_id');

        foreach ($byCredit as $cid => $pays) {
            $credit = $pays->first()->credit;
            if (! $credit) {
                continue;
            }

            $tipoplani = (int) $credit->tipo_planilla;
            $isRefi = (bool) $credit->refinanciado;
            $fechaCan = $credit->fecha_cancelacion?->format('Y-m-d');
            $totalSinMora = (float) $pays->whereIn('tipo', ['CAPITAL', 'INTERES'])->sum('monto');
            $mora = (float) $pays->where('tipo', 'MORA')->sum('monto');
            // Excedente de redondeo de la cuota uniforme: efectivo que entra a caja aparte del capital, el
            // interés y la mora. Caja General 1 lo suma en su propia columna.
            $excedente = (float) $pays->where('tipo', 'EXCEDENTE')->sum('monto');

            if ($isRefi && $fechaCan === $date) {
                // RAMA REFI cancelado este día
                $interesTotal = in_array($tipoplani, [1, 4])
                    ? round(($credit->importe * $credit->interes) / 100, 2)
                    : round(($credit->importe * $credit->interes) / 100, 2) * $credit->cuotas;

                $montotX = (float) $credit->importe + $interesTotal;
                $pagosPrevios = $pagosPreviosPorCredito[$cid] ?? 0.0;
                if ($pagosPrevios > 0) {
                    $montotX -= $pagosPrevios;
                }
            } else {
                $montotX = $totalSinMora;
            }

            $totalConMora += $montotX + $excedente + $mora;
        }

        return $totalConMora;
    }
}
