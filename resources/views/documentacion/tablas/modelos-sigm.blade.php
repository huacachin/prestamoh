{{-- Tabla de la documentación: los textos del botón SIGM —correo previo, resumen de constitución o resumen de
     cancelación—, un renglón por cada caso que cambia lo que dicen y un «Ver» por texto. Los casos salen de
     la lista de modelos de contrato y de la misma regla con la que el sistema elige el texto
     (App\Support\Documentacion\ModeloDeSigm): un modelo de contrato nuevo aparece aquí solo.

     En el celular el caso va entero en la primera columna (las de Garantía y Vehículos se ocultan) y los
     «Ver» le siguen, para que queden a la vista sin deslizar la tabla; «Contratos» va al final.
     Quién firma, garantía y vehículos llevan delante un punto de color, uno por opción (documentacion._opcion).
     Recibe: $textos (los textos que lleva la tabla, una columna de «Ver» por cada uno). --}}
@php
    $porTexto = [];
    $casos = [];
    foreach ($textos as $texto) {
        $porTexto[$texto] = \App\Support\Documentacion\ModeloDeSigm::modelos($texto);
        $casos += $porTexto[$texto];
    }
    $conGarantia = (bool) array_filter(array_column($casos, 'garantia'));
@endphp
<div class="table-responsive" x-data>
    <table class="table table-sm table-bordered table-striped doc-tabla doc-tabla-casos">
        <thead>
            <tr>
                <th>Quién firma</th>
                @if ($conGarantia)
                    <th class="d-none d-md-table-cell">Garantía</th>
                @endif
                <th class="d-none d-md-table-cell">Vehículos</th>
                @foreach ($textos as $texto)
                    <th>{{ \App\Support\Documentacion\ModeloDeSigm::TEXTOS[$texto] }}</th>
                @endforeach
                <th>Contratos</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($casos as $clave => $caso)
                <tr>
                    <td>
                        <div class="d-flex flex-column gap-1">
                            @include('documentacion._opcion', ['opcion' => $caso['quien']])
                            @foreach (array_filter([$caso['garantia'], $caso['vehiculos']]) as $opcion)
                                <span class="d-md-none">@include('documentacion._opcion', ['opcion' => $opcion])</span>
                            @endforeach
                        </div>
                    </td>
                    @if ($conGarantia)
                        <td class="d-none d-md-table-cell">@include('documentacion._opcion', ['opcion' => $caso['garantia']])</td>
                    @endif
                    <td class="d-none d-md-table-cell">@include('documentacion._opcion', ['opcion' => $caso['vehiculos']])</td>
                    @foreach ($textos as $texto)
                        <td class="linea-unica">
                            @if (isset($porTexto[$texto][$clave]))
                                @include('documentacion._ver-modelo', [
                                    'nombre' => \App\Support\Documentacion\ModeloDeSigm::TEXTOS[$texto].' · '.$caso['nombre'],
                                    'direccion' => route('documentacion.modelo-sigm', [$texto, $clave]),
                                ])
                            @else
                                —
                            @endif
                        </td>
                    @endforeach
                    <td>{{ implode(' · ', $caso['contratos']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
