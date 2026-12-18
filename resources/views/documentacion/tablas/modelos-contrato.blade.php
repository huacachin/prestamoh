{{-- Tabla de la documentación: todos los modelos de contrato, con las decisiones que definen a cada uno.
     Sale del catálogo que usa «Generar Contrato» (App\Support\Documentos\ModelosContrato): un modelo
     nuevo aparece aquí solo.

     Al costado de cada modelo, «Ver» lo abre para leerlo (18/12, Antony: «un botón que levante los
     modelos con un visualizador, pero solo lectura»): una ventana con el documento de muestra que arma
     App\Support\Documentacion\ModeloDeContrato. No hay nada que editar, guardar ni descargar. --}}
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
<div class="table-responsive" x-data="{ nombre: '', direccion: '' }">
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
            @foreach (\App\Support\Documentos\ModelosContrato::todos() as $clave => $modelo)
                @php($codigo = \Illuminate\Support\Str::before($modelo['nombre'], ' '))
                <tr>
                    <td class="linea-unica">
                        <div class="d-flex align-items-center justify-content-between gap-2">
                            <strong>{{ $codigo }}</strong>
                            <x-boton color="outline-primary" icono="eye" class="doc-ver-modelo"
                                     title="Ver el modelo {{ $codigo }}" aria-label="Ver el modelo {{ $codigo }}"
                                     data-bs-toggle="modal" data-bs-target="#doc-visor-modelo"
                                     x-on:click="nombre = {{ \Illuminate\Support\Js::from($modelo['nombre']) }}; direccion = {{ \Illuminate\Support\Js::from(route('documentacion.modelo-contrato', $clave)) }}">Ver</x-boton>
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

    {{-- El visor: una sola ventana para los 48. Se cuelga del <body> (no hereda la letra ni los anchos
         del capítulo) y carga el modelo recién al abrirlo; al cerrar lo suelta. --}}
    <template x-teleport="body">
        <div class="modal fade doc-visor" id="doc-visor-modelo" tabindex="-1" aria-labelledby="doc-visor-modelo-titulo" aria-hidden="true"
             x-on:hidden-bs-modal.dot="direccion = ''">
            <div class="modal-dialog modal-xl modal-fullscreen-md-down">
                <div class="modal-content">
                    <div class="modal-header py-2">
                        <h6 class="modal-title mb-0" id="doc-visor-modelo-titulo">
                            <i class="ti ti-file-certificate" aria-hidden="true"></i> <span x-text="nombre"></span>
                        </h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="doc-visor-leyenda">
                            <i class="ti ti-lock" aria-hidden="true"></i> Solo lectura.
                            En <b>rojo</b>, lo que cambia en cada contrato: los datos del cliente, del préstamo y del vehículo.
                            Los datos de la empresa (acreedor, apoderada, representantes) van entre corchetes y no se muestran aquí.
                        </p>
                        <template x-if="direccion !== ''">
                            <iframe class="doc-visor-hoja" x-bind:src="direccion" x-bind:title="'Modelo de contrato ' + nombre"></iframe>
                        </template>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
