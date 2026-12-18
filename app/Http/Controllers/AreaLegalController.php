<?php

namespace App\Http\Controllers;

use App\Exports\AreaLegalMesExport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Área Legal (18/12/2026): su propia caja, independiente de la del sistema —Apertura (el balance del
 * año con su arqueo), Ingreso y Egreso—, que de clientes y préstamos solo lee. El módulo anterior
 * (LegalController) sigue oculto con config legal.activo.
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

    /** Excel de un mes, con los tres bloques de la hoja que el área llevaba a mano. */
    public function excel(Request $request): BinaryFileResponse
    {
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'between:2000,2100'],
            'mes' => ['required', 'integer', 'between:1,12'],
        ]);

        return Excel::download(
            new AreaLegalMesExport((int) $datos['anio'], (int) $datos['mes']),
            sprintf('area-legal-%d-%02d.xlsx', $datos['anio'], $datos['mes']),
        );
    }
}
