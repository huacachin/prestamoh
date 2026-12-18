{{-- GPS · Ingreso (18/12/2026): lo cobrado en el mes por la caja propia del GPS. Una sola tabla para
     todos los anchos: en el celular cada renglón es una tarjeta. --}}
<div class="container-fluid"
     x-data
     x-on:gps-formulario.window="setTimeout(() => document.getElementById('gps-formulario')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)">
    @include('livewire.caja-gps._cabecera', ['titulo' => 'GPS · INGRESOS', 'miga' => 'Ingreso'])

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            @include('livewire.caja-gps._filtros')

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank" :href="route('gps.excel', ['anio' => $anio, 'mes' => $mes])" />
                                <x-scroll-bottom-btn />
                                @can('gps.ingresos')
                                    <x-boton accion="nuevo" wire:click="nuevo">Agregar ingreso</x-boton>
                                @endcan
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    @if($formularioAbierto)
                        @include('livewire.caja-gps._formulario')
                    @endif

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-tarjetas letra-11">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">Op</th>
                                    <th class="text-center">N°</th>
                                    <th class="text-center">Fecha</th>
                                    <th class="text-center">Usuario</th>
                                    <th class="text-center">Placa</th>
                                    <th>Descripción</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center">Cód.</th>
                                    <th>Nombre</th>
                                    <th class="text-end">Préstamo S/</th>
                                    <th class="text-center">Forma de pago</th>
                                    <th class="text-end">Ingreso S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($renglones as $renglon)
                                    <tr wire:key="renglon-{{ $renglon->id }}">
                                        <td class="text-center celda-acciones">
                                            @can('gps.ingresos')
                                                <button type="button" class="btn btn-xs btn-outline-primary" title="Editar" aria-label="Editar" wire:click="editar({{ $renglon->id }})">
                                                    <i class="ti ti-edit" aria-hidden="true"></i>
                                                </button>
                                            @endcan
                                        </td>
                                        <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                        <td class="text-center" data-label="Fecha">{{ $renglon->fecha->format('d/m/Y') }}</td>
                                        <td class="text-center" data-label="Usuario">{{ $renglon->usuario }}</td>
                                        <td class="text-center text-wrap" data-label="Placa">{{ $renglon->placa }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => ! $renglon->cliente_nombre, 'celda-ancha' => (bool) $renglon->cliente_nombre]) data-label="Descripción">{{ $renglon->descripcion }}</td>
                                        <td class="text-center" data-label="Exp.">{{ $renglon->expediente }}</td>
                                        <td class="text-center" data-label="Cód.">{{ $renglon->codigo }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => (bool) $renglon->cliente_nombre]) data-label="Nombre">{{ $renglon->cliente_nombre }}</td>
                                        <td class="text-end" data-label="Préstamo S/">{{ $renglon->monto_prestamo !== null ? number_format((float) $renglon->monto_prestamo, 2) : '' }}</td>
                                        <td class="text-center" data-label="Forma de pago">{{ $renglon->forma_pago }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="Ingreso S/">{{ number_format((float) $renglon->ingreso, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="12" class="py-4 text-muted text-center celda-vacia">No hay ingresos en {{ $nombreDelMes }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="11" class="text-end fw-bold">Total de {{ $nombreDelMes }}</td>
                                    <td class="text-end fw-bold">{{ number_format($total, 2) }}</td>
                                </tr>
                                @foreach($porFormaDePago as $forma => $monto)
                                    <tr>
                                        <td colspan="11" class="text-end">{{ $forma }}</td>
                                        <td class="text-end">{{ number_format($monto, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <span id="final"></span>
</div>
