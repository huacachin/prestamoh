<?php

namespace App\Http\Controllers;

use App\Support\Documentacion\Manual;
use App\Support\Documentacion\ModeloDeContrato;
use App\Support\Documentacion\ModeloDeDocumento;
use App\Support\Documentacion\ModeloDeSigm;
use App\Support\Documentos\ModelosContrato;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/** Documentación (18/12/2026): qué significa cada cosa del sistema. La abre cualquier usuario. */
class DocumentacionController extends Controller
{
    /** Un capítulo y, si se elige, la página de uno de sus botones (se abre debajo de ellos). */
    public function index(?string $capitulo = null, ?string $boton = null): View|RedirectResponse
    {
        if ($capitulo === null) {
            return redirect()->route('documentacion.index', Manual::primero());
        }

        abort_unless(Manual::existe($capitulo), 404);
        abort_unless($boton === null || Manual::tieneBoton($capitulo, $boton), 404);

        $indice = Manual::indice();
        $posicion = array_search($capitulo, array_column($indice, 'clave'), true);

        return view('documentacion.index', [
            'capitulo' => $indice[$posicion],
            'boton' => $boton === null ? null : $indice[$posicion]['botones'][$boton],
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

    /** Lo mismo para los demás documentos: un modelo de Anexo 1, de Anexo 2 o de una declaración jurada. */
    public function modeloDocumento(string $documento, string $modelo): Response
    {
        abort_unless(ModeloDeDocumento::existe($documento, $modelo), 404);

        return response(ModeloDeDocumento::html($documento, $modelo));
    }

    /** Y para los textos del botón SIGM: el correo previo o un resumen, del caso que se pide. */
    public function modeloSigm(string $texto, string $modelo): Response
    {
        abort_unless(ModeloDeSigm::existe($texto, $modelo), 404);

        return response(ModeloDeSigm::html($texto, $modelo));
    }
}
