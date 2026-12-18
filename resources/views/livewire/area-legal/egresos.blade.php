{{-- Área Legal · Egreso (18/12/2026): lo gastado en el mes por la caja propia del área, en los tres
     rubros del Excel que llevaban a mano (SIGM, Notaría, Otros). Las cancelaciones SIGM se registran
     aquí con su propio botón. Una sola tabla para todos los anchos: en el celular, tarjetas. --}}
<div class="container-fluid"
     x-data
     x-on:legal-formulario.window="setTimeout(() => document.getElementById('legal-formulario')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)">
    @include('livewire.area-legal._cabecera', ['titulo' => 'ÁREA LEGAL · EGRESOS', 'miga' => 'Egreso'])

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            @include('livewire.area-legal._filtros')

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank" :href="route('legal.excel', ['anio' => $anio, 'mes' => $mes])" />
                                <x-scroll-bottom-btn />
                                @can('legal.egresos')
                                    <x-boton color="outline-danger" icono="circle-x" wire:click="nuevo('cancelacion')">Cancelación SIGM</x-boton>
                                    <x-boton accion="nuevo" wire:click="nuevo('varios')">Agregar egreso</x-boton>
                                @endcan
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    @if($formularioAbierto)
                        @include('livewire.area-legal._formulario')
                    @endif

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-tarjetas letra-11">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">Op</th>
                                    <th class="text-center">N°</th>
                                    <th class="text-center">Fecha</th>
                                    <th class="text-center d-md-none d-xxl-table-cell">Usuario</th>
                                    <th class="text-center">Placa</th>
                                    <th>Descripción</th>
                                    <th class="text-center">Formulario SIGM</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center">Cód.</th>
                                    <th>Nombre</th>
                                    <th class="text-end">Préstamo S/</th>
                                    <th class="text-end">SIGM</th>
                                    <th class="text-end">Notaría</th>
                                    <th class="text-end">Otros</th>
                                    <th class="text-end">Egreso S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($renglones as $renglon)
                                    <tr wire:key="renglon-{{ $renglon->id }}">
                                        <td class="text-center celda-acciones">
                                            @can('legal.egresos')
                                                <button type="button" class="btn btn-xs btn-outline-primary" title="Editar" aria-label="Editar" wire:click="editar({{ $renglon->id }})">
                                                    <i class="ti ti-edit" aria-hidden="true"></i>
                                                </button>
                                            @endcan
                                        </td>
                                        <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                        <td class="text-center" data-label="Fecha">{{ $renglon->fecha->format('d/m/Y') }}</td>
                                        <td class="text-center d-md-none d-xxl-table-cell" data-label="Usuario">{{ $renglon->usuario }}</td>
                                        <td class="text-center text-wrap" data-label="Placa">{{ $renglon->placa }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => ! $renglon->cliente_nombre, 'celda-ancha' => (bool) $renglon->cliente_nombre]) data-label="Descripción">{{ $renglon->descripcion }}</td>
                                        {{-- Los dos formularios en una columna: el de constitución y, debajo, el de cancelación. --}}
                                        <td class="text-center" data-label="Formulario SIGM">@if($renglon->sigm_constitucion){{ $renglon->sigm_constitucion }}@endif @if($renglon->sigm_cancelacion)<span class="d-block text-nowrap">canc. {{ $renglon->sigm_cancelacion }}</span>@endif</td>
                                        <td class="text-center" data-label="Exp.">{{ $renglon->expediente }}</td>
                                        <td class="text-center" data-label="Cód.">{{ $renglon->codigo }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => (bool) $renglon->cliente_nombre]) data-label="Nombre">{{ $renglon->cliente_nombre }}</td>
                                        <td class="text-end" data-label="Préstamo S/">{{ $renglon->monto_prestamo !== null ? number_format((float) $renglon->monto_prestamo, 2) : '' }}</td>
                                        <td class="text-end" data-label="SIGM">{{ (float) $renglon->egreso_sigm > 0 ? number_format((float) $renglon->egreso_sigm, 2) : '' }}</td>
                                        <td class="text-end" data-label="Notaría">{{ (float) $renglon->egreso_notaria > 0 ? number_format((float) $renglon->egreso_notaria, 2) : '' }}</td>
                                        <td class="text-end" data-label="Otros">{{ (float) $renglon->egreso_otros > 0 ? number_format((float) $renglon->egreso_otros, 2) : '' }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="Egreso S/">{{ number_format($renglon->totalEgreso(), 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="15" class="py-4 text-muted text-center celda-vacia">No hay egresos en {{ $nombreDelMes }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            {{-- En la tabla, una fila con el total de cada rubro; en el celular (tarjetas), un renglón por rubro con su rótulo. --}}
                            <tfoot class="bg-primary">
                                @foreach(['SIGM' => $totales['sigm'], 'Notaría' => $totales['notaria'], 'Otros' => $totales['otros'], 'Total de '.$nombreDelMes => $total] as $rotulo => $monto)
                                    <tr class="d-md-none">
                                        <td class="fw-bold">{{ $rotulo }}</td>
                                        <td class="text-end fw-bold">{{ number_format($monto, 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="d-none d-md-table-row">
                                    <td class="d-none d-xxl-table-cell"></td>
                                    <td colspan="10" class="text-end fw-bold">Total de {{ $nombreDelMes }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['sigm'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['notaria'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['otros'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($total, 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <span id="final"></span>
</div>
