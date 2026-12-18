<?php

namespace App\Livewire\CajaGps;

use App\Livewire\CajaGps\Concerns\ConRenglones;
use App\Models\CajaGpsMovimiento;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * GPS · Ingreso (18/12/2026): lo cobrado en el mes por la caja propia del GPS —el equipo y su
 * recarga, la recarga sola, un cambio de SIM—, con su forma de pago. Es la columna «Gps S/» de la
 * hoja mensual del Excel que se llevaba a mano.
 */
class Ingresos extends Component
{
    use ConRenglones;

    protected function permiso(): string
    {
        return 'gps.ingresos';
    }

    public function render(): View
    {
        [$anio, $mes] = $this->periodo();

        $renglones = CajaGpsMovimiento::query()->delMes($anio, $mes)->conIngreso()
            ->buscar($this->buscar)->enOrden()->get();

        return view('livewire.caja-gps.ingresos', [
            'renglones' => $renglones,
            'total' => (float) $renglones->sum('ingreso'),
            'porFormaDePago' => $renglones->groupBy(fn (CajaGpsMovimiento $renglon): string => $renglon->forma_pago ?: 'Sin indicar')
                ->map(fn ($grupo): float => (float) $grupo->sum('ingreso'))->sortKeys()->all(),
            'anios' => $this->aniosDisponibles(),
            'meses' => $this->meses(),
            'descripciones' => $this->formularioAbierto ? $this->descripcionesUsadas() : [],
            'formasDePago' => CajaGpsMovimiento::FORMAS_PAGO,
            'nombreDelMes' => $this->meses()[$mes].' '.$anio,
        ]);
    }
}
