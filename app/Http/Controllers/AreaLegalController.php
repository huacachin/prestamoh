<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Área Legal (18/12/2026): su propia caja —Apertura, Ingreso y Egreso—,
 * independiente de la del sistema. Por ahora las tres pantallas están vacías.
 * El módulo anterior (LegalController) sigue oculto con config legal.activo.
 */
class AreaLegalController extends Controller
{
    public function apertura(): View
    {
        return view('area-legal.apertura');
    }

    public function ingresos(): View
    {
        return view('area-legal.ingresos');
    }

    public function egresos(): View
    {
        return view('area-legal.egresos');
    }
}
