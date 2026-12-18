{{-- Tabla de la documentación: todos los modelos de contrato, con las decisiones que definen a cada uno.
     Sale del catálogo que usa «Generar Contrato» (App\Support\Documentos\ModelosContrato): un modelo
     nuevo aparece aquí solo. --}}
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
<div class="table-responsive">
    <table class="table table-sm table-bordered doc-tabla doc-tabla-ancha">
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
            @foreach (\App\Support\Documentos\ModelosContrato::todos() as $modelo)
                <tr>
                    <td class="linea-unica"><strong>{{ \Illuminate\Support\Str::before($modelo['nombre'], ' ') }}</strong></td>
                    <td>{{ $quienFirma($modelo) }}</td>
                    <td>{{ $garantia($modelo) }}</td>
                    <td>{{ $vehiculos[$modelo['bienes']] }}</td>
                    <td>{{ $deposito($modelo) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
