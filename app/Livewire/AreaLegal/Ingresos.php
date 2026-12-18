<?php

namespace App\Livewire\AreaLegal;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Área Legal · Ingresos (18/12/2026): pantalla vacía. Será parte de la caja
 * propia del área, independiente de la caja del sistema.
 */
class Ingresos extends Component
{
    public function render(): View
    {
        return view('livewire.area-legal.ingresos');
    }
}
