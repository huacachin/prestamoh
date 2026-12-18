<?php

namespace App\Http\Controllers;

use App\Exports\CajaGpsMesExport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * GPS (18/12/2026): su propia caja, independiente de la del sistema y de la del Área Legal —Apertura
 * (el balance del año con su arqueo), Ingreso y Egreso (con el control de recargas de SIM)—, que de
 * clientes y préstamos solo lee.
 */
class CajaGpsController extends Controller
{
    public function apertura(): View
    {
        return view('caja-gps.apertura');
    }

    public function ingresos(): View
    {
        return view('caja-gps.ingresos');
    }

    public function egresos(): View
    {
        return view('caja-gps.egresos');
    }

    /** Excel de un mes: sus renglones, las recargas de SIM y la utilidad. */
    public function excel(Request $request): BinaryFileResponse
    {
        $datos = $request->validate([
            'anio' => ['required', 'integer', 'between:2000,2100'],
            'mes' => ['required', 'integer', 'between:1,12'],
        ]);

        return Excel::download(
            new CajaGpsMesExport((int) $datos['anio'], (int) $datos['mes']),
            sprintf('gps-%d-%02d.xlsx', $datos['anio'], $datos['mes']),
        );
    }
}
