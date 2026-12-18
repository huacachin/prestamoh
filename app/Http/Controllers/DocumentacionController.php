<?php

namespace App\Http\Controllers;

use App\Support\Documentacion\Manual;
use App\Support\Documentacion\ModeloDeContrato;
use App\Support\Documentos\ModelosContrato;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** Documentación (18/12/2026): qué significa cada cosa del sistema. La abre cualquier usuario. */
class DocumentacionController extends Controller
{
    public function index(?string $capitulo = null): View|RedirectResponse
    {
        if ($capitulo === null) {
            return redirect()->route('documentacion.index', Manual::primero());
        }

        abort_unless(Manual::existe($capitulo), 404);

        $indice = Manual::indice();
        $posicion = array_search($capitulo, array_column($indice, 'clave'), true);

        return view('documentacion.index', [
            'capitulo' => $indice[$posicion],
            'indice' => $indice,
            'buscables' => Manual::buscables($indice),
            'anterior' => $indice[$posicion - 1] ?? null,
            'siguiente' => $indice[$posicion + 1] ?? null,
        ]);
    }

    /**
     * Un modelo de contrato para leer: el documento que abre el botón «Ver» de
     * la lista de modelos. Es de muestra (sin datos de nadie) y de solo lectura.
     */
    public function modeloContrato(string $modelo): Response
    {
        abort_unless(array_key_exists($modelo, ModelosContrato::todos()), 404);

        return response(ModeloDeContrato::html($modelo));
    }
}
