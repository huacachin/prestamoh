{{-- Tabla de la documentación: todos los modelos de contrato, con las decisiones que definen a cada uno.
     Sale del catálogo que usa «Generar Contrato» (App\Support\Documentos\ModelosContrato): un modelo
     nuevo aparece aquí solo. Va en el orden del nombre —a, b y c—, no en el del catálogo, que trae la
     custodia (c) dentro de la serie a.

     Al costado de cada modelo, «Ver» lo abre para leerlo (18/12, Antony: «un botón que levante los
     modelos con un visualizador, pero solo lectura»): el visor de la página (documentacion._visor-modelo)
     muestra el documento de muestra que arma App\Support\Documentacion\ModeloDeContrato. --}}
@php
    $quienFirma = fn (array $modelo): string => match (true) {
        $modelo['personas'] === 'empresa' => 'Empresa',
        $modelo['personas'] === 2 => 'Dos deudores',
        $modelo['sexo'] === 'F' => 'Una deudora',
        default => 'Un deudor',
    };
    $garantia = fn (array $modelo): string => match (true) {
        $modelo['custodia'] => 'Custodia',
        $modelo['gps'] => 'Con GPS',
        default => 'Sin GPS',
    };
    $vehiculos = [
        'presente' => 'Uno presente',
        'futuro' => 'Uno futuro',
        '2presentes' => 'Dos presentes',
        '2futuros' => 'Dos futuros',
        'futuro_presente' => 'Uno futuro y uno presente',
    ];
    $deposito = fn (array $modelo): string => match ($modelo['destino']) {
        'tercero' => 'Cuenta de un tercero',
        'gerente' => 'Cuenta del gerente',
        default => match (true) {
            $modelo['personas'] === 'empresa' => 'Cuenta de la empresa',
            $modelo['personas'] === 2 => 'Cuenta de los deudores',
            $modelo['sexo'] === 'F' => 'Cuenta de la deudora',
            default => 'Cuenta del deudor',
        },
    };
@endphp
<div class="table-responsive" x-data>
    <table class="table table-sm table-bordered table-striped doc-tabla doc-tabla-ancha">
        <thead>
            <tr>
                <th>Modelo</th>
                <th>Quién firma</th>
                <th>Garantía</th>
                <th>Vehículos</th>
                <th>Depósito</th>
            </tr>
        </thead>
        <tbody>
            @foreach (\App\Support\Documentos\ModelosContrato::porNombre() as $clave => $modelo)
                @php($codigo = \App\Support\Documentos\ModelosContrato::codigo($modelo))
                <tr>
                    <td class="linea-unica">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <strong>{{ $codigo }}</strong>
                            @include('documentacion._ver-modelo', ['nombre' => $modelo['nombre'], 'direccion' => route('documentacion.modelo-contrato', $clave)])
                        </div>
                    </td>
                    <td>{{ $quienFirma($modelo) }}</td>
                    <td>{{ $garantia($modelo) }}</td>
                    <td>{{ $vehiculos[$modelo['bienes']] }}</td>
                    <td>{{ $deposito($modelo) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
