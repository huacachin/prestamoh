<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Models\Credit;
use App\Support\MoraExonerada;
use App\Support\ResumenDeudaCredito;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Show extends Component
{
    public Client $client;

    /** Resumen de cobranza del crédito abierto desde su código (23/10): ver ResumenDeudaCredito. */
    public ?array $resumen = null;

    public function verResumen(int $creditId): void
    {
        $credit = Credit::with(['installments' => fn ($q) => $q->orderBy('num_cuota')])
            ->where('client_id', $this->client->id)->find($creditId);
        if ($credit === null) {
            $this->dispatch('errorAlert', ['message' => 'Ese crédito no es de este cliente.']);

            return;
        }
        $this->resumen = ResumenDeudaCredito::de($credit, $this->client);
        $this->dispatch('resumen-credito-listo');
    }

    public function mount(int $id)
    {
        $this->client = Client::with(['asesor:id,name', 'headquarter:id,name'])
            ->findOrFail($id);

        // Analista (scope-propio): solo SUS clientes
        abort_if(
            (auth()->user()?->can('clientes.scope-propio') ?? false)
            && (int) $this->client->asesor_id !== (int) auth()->id(),
            403, 'Este cliente no pertenece a tu cartera.'
        );
    }

    public function render()
    {
        // Cargar créditos del cliente ordenados por fecha
        $credits = DB::table('credits')
            ->where('client_id', $this->client->id)
            ->orderBy('fecha_prestamo')
            ->get();

        $creditIds = $credits->pluck('id')->all();

        // Saldo real del cronograma por crédito. La fórmula legacy de la fila
        // (importe + interés teórico − pagado) asume interés completo; en una
        // cancelación anticipada el interés no devengado se CONDONA en el
        // cronograma, así que quedaría un falso pendiente rojo. Si el
        // cronograma está saldado, no hay deuda real.
        $cronAgg = empty($creditIds) ? collect() : DB::table('credit_installments')
            ->whereIn('credit_id', $creditIds)
            ->selectRaw('credit_id, SUM(importe_cuota + importe_interes - importe_aplicado - interes_aplicado) s, SUM(importe_interes) int_cron, COUNT(*) n_cuotas')
            ->groupBy('credit_id')
            ->get()
            ->keyBy('credit_id');
        $saldoCronByCredit = $cronAgg->map(fn ($r) => (float) $r->s);
        // Interés realmente devengado según el cronograma. En una cancelación
        // anticipada el cronograma condona el interés no devengado, así que este
        // valor (< interés pactado) es el interés real cobrado.
        $interesCronByCredit = $cronAgg->map(fn ($r) => (float) $r->int_cron);

        // Pre-cargar pagos relevantes (no-Gat) por crédito
        $sumNoMoraByCredit = []; // ap = sum(totalgeneral) WHERE NOT MORA y NOT Gat
        $sumInteresByCredit = []; // interés realmente pagado (pagos documento=INTERES)
        $sumMoraByCredit = [];   // mora cobrada con la cuota (sin la acumulada)
        // 04/12/2026 (Antony, cliente 1387: "debe haber una columna de mora, otra de mora acumulada y otra de
        // excedente"): cada una en su columna. Antes la acumulada cobrada iba dentro de "Mora" y el excedente
        // dentro de "Capital R." (por eso un préstamo pagado mostraba un saldo de capital negativo).
        $sumMoraAcumByCredit = []; // mora acumulada cobrada (documento 'MORA ACUM.')
        $sumExcedenteByCredit = []; // excedente de redondeo de la cuota
        $maxFechaByCredit = [];  // max fecha de pago (no Gat)
        $idcanRefSet = [];       // ids que han sido referenciados como idcan (para "verSt")

        if (! empty($creditIds)) {
            $allPays = DB::table('payments')
                ->whereIn('credit_id', $creditIds)
                ->whereRaw("(detalle IS NULL OR RIGHT(detalle, 3) <> 'Gat')")
                ->select('credit_id', 'fecha', 'monto', 'documento', 'tipo')
                ->get();

            foreach ($allPays as $p) {
                $isMora = (strtoupper(substr($p->documento ?? '', 0, 4)) === 'MORA');
                if ($isMora && strtoupper(trim((string) $p->documento)) === 'MORA ACUM.') {
                    $sumMoraAcumByCredit[$p->credit_id] = ($sumMoraAcumByCredit[$p->credit_id] ?? 0) + (float) $p->monto;
                } elseif ($isMora) {
                    $sumMoraByCredit[$p->credit_id] = ($sumMoraByCredit[$p->credit_id] ?? 0) + (float) $p->monto;
                } elseif ($p->tipo === 'EXCEDENTE') {
                    $sumExcedenteByCredit[$p->credit_id] = ($sumExcedenteByCredit[$p->credit_id] ?? 0) + (float) $p->monto;
                } else {
                    $sumNoMoraByCredit[$p->credit_id] = ($sumNoMoraByCredit[$p->credit_id] ?? 0) + (float) $p->monto;
                    if (strtoupper($p->documento ?? '') === 'INTERES') {
                        $sumInteresByCredit[$p->credit_id] = ($sumInteresByCredit[$p->credit_id] ?? 0) + (float) $p->monto;
                    }
                }
                if ($p->fecha) {
                    $f = Carbon::parse($p->fecha)->format('Y-m-d');
                    $maxFechaByCredit[$p->credit_id] = isset($maxFechaByCredit[$p->credit_id])
                        ? max($maxFechaByCredit[$p->credit_id], $f)
                        : $f;
                }
            }

            // Créditos referenciados como idcan (refinanciados)
            $refs = DB::table('credits')
                ->whereIn('idcan', $creditIds)
                ->pluck('idcan')->unique()->all();
            $idcanRefSet = array_flip($refs);
        }

        // Mora acumulada SIN COBRAR por crédito (la de las cuotas que se pagaron con atraso sin cobrarles la
        // mora): la misma de la fila Totales de su cronograma. Dos límites:
        //  · solo préstamos de 2 o más cuotas, la regla del resumen de esta misma ficha (25/10, #29413);
        //  · solo los activos y los cerrados después de la migración: los que cerró el sistema anterior
        //    llevaban otra mora, y calcularla para todos haría lenta la ficha de quien tiene cientos.
        $migradoHasta = substr((string) config('expediente.migrado_hasta', '1970-01-01'), 0, 10);
        $idsConSinCobrar = $credits
            ->filter(fn ($c) => (int) ($cronAgg[$c->id]->n_cuotas ?? 0) >= 2
                && ($c->situacion === 'Activo' || ($c->fecha_cancelacion && substr((string) $c->fecha_cancelacion, 0, 10) > $migradoHasta)))
            ->pluck('id')->all();
        $moraSinCobrarByCredit = [];
        foreach (Credit::whereKey($idsConSinCobrar)->get() as $credit) {
            $moraSinCobrarByCredit[$credit->id] = round(array_sum(array_column(MoraExonerada::porCuota($credit), 'monto')), 2);
        }

        // Procesar cada crédito
        $rows = [];
        $totals = [
            'capital' => 0,    // sum importe
            'interes_t' => 0,    // sum interes_total (legacy 'interestot')
            'total_a_pag' => 0,    // sum (importe + interes)
            'capital_r' => 0,    // sum rftq
            'interes_g' => 0,    // sum iminte
            'mora' => 0,    // sum resulMor (mora cobrada con la cuota)
            'mora_acum' => 0,    // mora acumulada cobrada
            'mora_sin_cobrar' => 0,    // mora acumulada que quedó sin cobrar (no suma a lo pagado)
            'excedente' => 0,    // excedente de redondeo cobrado
            'total_pag' => 0,    // sum (rftq + iminte + mora)
            'saldo_capital' => 0,    // sum saldo2
            'mora_x_dia' => 0,    // sum mora x dia
        ];
        $count = 0;

        foreach ($credits as $cr) {
            $count++;
            $importe = (float) $cr->importe;
            $interesPct = (float) $cr->interes;
            $apSum = (float) ($sumNoMoraByCredit[$cr->id] ?? 0); // suma pagos no-MORA
            $moraSum = (float) ($sumMoraByCredit[$cr->id] ?? 0);
            $moraAcumSum = (float) ($sumMoraAcumByCredit[$cr->id] ?? 0);
            $moraSinCobrar = (float) ($moraSinCobrarByCredit[$cr->id] ?? 0);
            $excedenteSum = (float) ($sumExcedenteByCredit[$cr->id] ?? 0);

            // Interés a mostrar/usar en el saldo: el devengado real del
            // cronograma (condona lo no devengado en cancelaciones anticipadas,
            // así paga menos interés). Fallback al pactado si no hay cronograma.
            $interezPactado = round($importe * ($interesPct / 100), 2);
            $totinteres = isset($interesCronByCredit[$cr->id])
                ? round((float) $interesCronByCredit[$cr->id], 2)
                : $interezPactado;
            $tintere = $totinteres;

            // Interés G. (ganado) = interés REALMENTE pagado (suma de pagos INTERES),
            // no un solo período. Corrige el bug legacy que solo mostraba importe×%
            // de una cuota en créditos de varias cuotas. Capital R. = resto de lo
            // pagado no-mora. Como rftq + iminte siguen sumando apSum, el Total
            // Pagado y el Saldo no cambian respecto al legacy.
            $iminte = min((float) ($sumInteresByCredit[$cr->id] ?? 0), $apSum);
            $rftq = $apSum - $iminte;

            $saldo2 = $importe + $tintere - $rftq - $iminte;

            // Cancelación anticipada: interés no devengado condonado en el
            // cronograma → si el cronograma está saldado, la deuda real es 0.
            if ($saldo2 > 0 && isset($saldoCronByCredit[$cr->id]) && (float) $saldoCronByCredit[$cr->id] <= 0.01) {
                $saldo2 = 0.0;
            }

            // Background colors
            $bg = '';
            $color = 'black';
            if (round($saldo2, 2) > 0) {
                $bg = 'red';
                $color = 'white';
                if (isset($idcanRefSet[$cr->id])) {
                    $bg = '';
                    $color = 'black';
                }
            }
            if ((int) $cr->estado === 1) {
                $bg = 'yellow';
                $color = 'red';
            }

            // Días: fechacan − fechafin (con signo). Positivo = días de mora
            // (canceló después de vencer); negativo = días de adelanto (canceló
            // antes de vencer, pago adelantado). Se muestra crudo, igual que el
            // reporte de cancelados. La mora (mora_s/mxd) sigue guardada solo
            // cuando días > 0, así que un adelanto no genera mora.
            $newdias = 0;
            if ($cr->fecha_cancelacion && $cr->fecha_vencimiento) {
                $newdias = (int) Carbon::parse($cr->fecha_vencimiento)->diffInDays(
                    Carbon::parse($cr->fecha_cancelacion), false
                );
            }
            // Mora por día sobre el interés PACTADO (comportamiento legacy),
            // independiente de la condonación por pago adelantado.
            $intediasdias = round($interezPactado / 30, 2);
            $mxd = $newdias > 0 ? round($newdias * $intediasdias, 2) : 0;

            // Estado label/imagen (legacy: estado=0 → Activado, estado=1 → Desactivado)
            $estadoActivado = (int) $cr->estado === 0;

            $rows[] = [
                'n' => $count,
                'usuario' => $cr->usuario ?? '',  // legacy 'user' field (cajero/usuario que registró)
                'codigo' => $cr->id,
                'estado_activado' => $estadoActivado,
                'cod_ant' => $cr->idcan,
                'f_credito' => $cr->fecha_prestamo ? Carbon::parse($cr->fecha_prestamo)->format('Y-m-d') : '',
                'f_vcto' => $cr->fecha_vencimiento ? Carbon::parse($cr->fecha_vencimiento)->format('Y-m-d') : '',
                'f_pago' => $maxFechaByCredit[$cr->id] ?? '',
                'f_cancelado' => $cr->fecha_cancelacion ? Carbon::parse($cr->fecha_cancelacion)->format('Y-m-d') : '',
                'capital' => $importe,
                'interes_pct' => round($interesPct, 2),
                'interes' => $totinteres,
                'cuotas' => $cr->cuotas,
                'total' => $importe + $totinteres,
                'capital_r' => $rftq,
                'interes_g' => $iminte,
                'mora' => $moraSum,
                'mora_acum' => $moraAcumSum,
                'mora_sin_cobrar' => $moraSinCobrar,
                'excedente' => $excedenteSum,
                // Todo lo que pagó: lo mismo que antes, solo que ahora cada parte va en su columna.
                'total_pag' => $rftq + $iminte + $moraSum + $moraAcumSum + $excedenteSum,
                'saldo_capital' => $saldo2,
                'mora_s' => $mxd,                                    // S/ = newdias × intediasdias
                'mxd' => $newdias > 0 ? $intediasdias : 0,        // MxD = intediasdias
                'dias' => $newdias,
                'gat' => (float) $cr->gat,
                'asesor' => $cr->asesor ?? '',
                'bg' => $bg,
                'color' => $color,
            ];

            $totals['capital'] += $importe;
            $totals['interes_t'] += $totinteres;
            $totals['total_a_pag'] += round($importe + $totinteres, 2);
            $totals['capital_r'] += $rftq;
            $totals['interes_g'] += $iminte;
            $totals['mora'] += $moraSum;
            $totals['mora_acum'] += $moraAcumSum;
            $totals['mora_sin_cobrar'] += $moraSinCobrar;
            $totals['excedente'] += $excedenteSum;
            $totals['total_pag'] += $rftq + $iminte + $moraSum + $moraAcumSum + $excedenteSum;
            $totals['saldo_capital'] += $saldo2;
            $totals['mora_x_dia'] += $mxd;
        }

        // ─── Línea de crédito (informativa): 25% del capital declarado ────
        // Usado = suma del capital (importe) de los créditos con situación Activo.
        $lineaCredito = $this->client->credito; // null si no tiene capital registrado
        $usadoCredito = $credits->where('situacion', 'Activo')->sum(fn ($c) => (float) $c->importe);
        $disponibleCredito = $lineaCredito !== null ? round($lineaCredito - $usadoCredito, 2) : null;

        return view('livewire.clients.show', [
            'rows' => $rows,
            'totals' => $totals,
            'lineaCredito' => $lineaCredito,
            'usadoCredito' => $usadoCredito,
            'disponibleCredito' => $disponibleCredito,
        ]);
    }
}
