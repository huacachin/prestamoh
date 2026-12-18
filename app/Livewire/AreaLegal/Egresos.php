<?php

namespace App\Livewire\AreaLegal;

use App\Livewire\AreaLegal\Concerns\ConRenglones;
use App\Models\AreaLegalMovimiento;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Área Legal · Egreso (18/12/2026): lo gastado en el mes por la caja propia del área, en los tres
 * rubros del Excel que llevaban a mano —SIGM, Notaría y Otros—. Aquí se registran también las
 * cancelaciones SIGM: se elige el préstamo, se escribe el N° de formulario de cancelación y el
 * resto (cliente, placa, monto, formulario de constitución y la tasa SIGM) sale solo.
 */
class Egresos extends Component
{
    use ConRenglones;

    protected function permiso(): string
    {
        return 'legal.egresos';
    }

    public function render(): View
    {
        [$anio, $mes] = $this->periodo();

        $renglones = AreaLegalMovimiento::query()->delMes($anio, $mes)->conEgreso()
            ->buscar($this->buscar)->enOrden()->get();

        $totales = [
            'sigm' => (float) $renglones->sum('egreso_sigm'),
            'notaria' => (float) $renglones->sum('egreso_notaria'),
            'otros' => (float) $renglones->sum('egreso_otros'),
        ];

        return view('livewire.area-legal.egresos', [
            'renglones' => $renglones,
            'totales' => $totales,
            'total' => round(array_sum($totales), 2),
            'anios' => $this->aniosDisponibles(),
            'meses' => $this->meses(),
            'descripciones' => $this->formularioAbierto ? $this->descripcionesUsadas() : [],
            'formasDePago' => AreaLegalMovimiento::FORMAS_PAGO,
            'tipos' => AreaLegalMovimiento::TIPOS,
            'nombreDelMes' => $this->meses()[$mes].' '.$anio,
        ]);
    }
}
