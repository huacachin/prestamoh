<?php

namespace App\Livewire\Reports;

use Livewire\Component;

class Simulator extends Component
{
    public string $nombre = '';

    public $capital = '';

    public $interes = '';

    public bool $hasResult = false;

    public function rules(): array
    {
        return [
            'nombre' => 'nullable|string|max:150',
            'capital' => 'required|numeric|min:1',
            'interes' => 'required|numeric|min:0',
        ];
    }

    public function simulate(): void
    {
        $this->validate();
        $this->hasResult = true;
        // 10/10: las ventanitas de detalle abiertas eran de la simulación anterior; se cierran.
        $this->dispatch('simulacion-nueva');
    }

    public function render()
    {
        $capital = (float) ($this->capital ?: 0);
        $interes = (float) ($this->interes ?: 0);

        $mensual = [];
        $semanal = [];

        if ($this->hasResult && $capital > 0) {
            for ($i = 1; $i <= 60; $i++) {
                // Mensual: capital/i + interés fijo. La cuota real sale con el
                // esquema de cuota uniforme: redondeada hacia arriba a 0.10
                // (el delta se cobra como excedente).
                $capi2Mens = ($capital / $i) + (($capital * $interes) / 100);
                $cuotaMens = ceil(round($capi2Mens / 0.10, 6)) * 0.10;
                $moraMens = ($cuotaMens * $interes / 100) / 30 * 2;

                $mensual[$i] = [
                    'pagar' => round($cuotaMens, 2),
                    'mora' => round($moraMens, 2),
                ];

                // Semanal: capital/(i*4) + interés/4, misma cuota uniforme
                $cuomes = $i * 4;
                $capi2Sem = ($capital / $cuomes) + (($capital * $interes) / 100 / 4);
                $cuotaSem = ceil(round($capi2Sem / 0.10, 6)) * 0.10;
                $moraSem = ($cuotaSem * $interes / 100) / 30 * 2;

                $semanal[$i] = [
                    'pagar' => round($cuotaSem, 2),
                    'mora' => round($moraSem, 2),
                ];

                // 04/12/2026 (Antony: el simulador decía 12,400.20 y al cajero le salía 12,400.32): la ventanita de
                // detalle sacaba la cuota semanal dividiendo la mensual entre 4 (2,066.70 / 4 = 516.675, que se veía
                // 516.68 y daba 516.68 x 24 = 12,400.32), distinta de la real (516.70) y de la que copiaba. Ahora la
                // ventanita usa la cuota semanal real y la diaria con el mismo redondeo que ya copiaba: la mensual
                // entre 24 días, hacia arriba a 0.10. Así coinciden lo que se ve, lo que se copia y cada total.
                $mensual[$i]['semanal'] = $semanal[$i]['pagar'];
                $mensual[$i]['diario'] = round(ceil(round(($cuotaMens / 24) / 0.10, 6)) * 0.10, 2);
            }
        }

        return view('livewire.reports.simulator', [
            'mensual' => $mensual,
            'semanal' => $semanal,
            'bloques' => [
                [1, 12],
                [13, 24],
                [25, 36],
                [37, 48],
                [49, 60],
            ],
        ]);
    }
}
