<?php

namespace App\Livewire\AreaLegal;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Área Legal · Apertura de Caja (18/12/2026): pantalla vacía. Será parte de la caja
 * propia del área, independiente de la caja del sistema.
 */
class Apertura extends Component
{
    public function render(): View
    {
        return view('livewire.area-legal.apertura');
    }
}
