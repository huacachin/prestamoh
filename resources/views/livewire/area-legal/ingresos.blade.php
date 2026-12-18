{{-- Área Legal · Ingreso (18/12/2026): lo cobrado en el mes por la caja propia del área. Arriba, las
     constituciones ya registradas en Documentos → SIGM que faltan cobrar aquí; abajo, los ingresos del
     mes. Una sola tabla para todos los anchos: en el celular cada renglón es una tarjeta. --}}
<div class="container-fluid"
     x-data
     x-on:legal-formulario.window="setTimeout(() => document.getElementById('legal-formulario')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)">
    @include('livewire.area-legal._cabecera', ['titulo' => 'ÁREA LEGAL · INGRESOS', 'miga' => 'Ingreso'])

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
                                @can('legal.ingresos')
                                    <x-boton accion="nuevo" wire:click="nuevo('varios')">Agregar ingreso</x-boton>
                                @endcan
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    @if($formularioAbierto)
                        @include('livewire.area-legal._formulario')
                    @endif

                    @can('legal.ingresos')
                        @if($pendientes->isNotEmpty())
                            <div class="border rounded p-2 mb-3 fondo-crema">
                                <div class="fw-bold mb-1">
                                    <i class="ti ti-alert-circle" aria-hidden="true"></i>
                                    Constituciones SIGM por cobrar en {{ $nombreDelMes }} ({{ $pendientes->count() }})
                                </div>
                                <div class="text-muted letra-12 mb-2">
                                    Ya están registradas en Documentos → SIGM y todavía no tienen renglón en la caja. Escribe lo cobrado y la forma de pago; lo demás sale solo.
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-autofit tabla-tarjetas letra-11 mb-0 fondo-blanco">
                                        <thead class="bg-primary">
                                            <tr>
                                                <th class="text-center">Fecha</th>
                                                <th class="text-center">Formulario</th>
                                                <th class="text-center">Exp.</th>
                                                <th class="text-center">Cód.</th>
                                                <th>Nombre</th>
                                                <th class="text-end">Préstamo S/</th>
                                                <th class="text-center">Cobrado S/</th>
                                                <th class="text-center">Forma de pago</th>
                                                <th class="text-center">Op</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($pendientes as $aviso)
                                                @php
                                                    $credito = $aviso->garantia?->credit;
                                                    $cliente = $credito?->client;
                                                @endphp
                                                <tr wire:key="pendiente-{{ $aviso->id }}" x-data="{ monto: '', forma: 'Efectivo' }">
                                                    <td class="text-center" data-label="Fecha">{{ ($aviso->fecha_presentacion ?? $aviso->created_at)->format('d/m/Y') }}</td>
                                                    <td class="text-center" data-label="Formulario">{{ $aviso->nro_formulario }}</td>
                                                    <td class="text-center" data-label="Exp.">{{ $cliente?->expediente }}</td>
                                                    <td class="text-center" data-label="Cód.">{{ $credito?->id }}</td>
                                                    <td class="celda-titulo">{{ $cliente?->fullName() ?? '—' }}</td>
                                                    <td class="text-end" data-label="Préstamo S/">{{ $credito ? number_format((float) $credito->importe, 2) : '' }}</td>
                                                    <td class="text-center" data-label="Cobrado S/">
                                                        <input type="number" step="0.01" min="0" autocomplete="off" placeholder="0.00" aria-label="Monto cobrado"
                                                               class="form-control form-control-sm text-end ancho-100 d-inline-block" x-model="monto">
                                                    </td>
                                                    <td class="text-center" data-label="Forma de pago">
                                                        <select class="form-select form-select-sm ancho-140 d-inline-block" aria-label="Forma de pago" x-model="forma">
                                                            @foreach($formasDePago as $forma)
                                                                <option value="{{ $forma }}">{{ $forma }}</option>
                                                            @endforeach
                                                        </select>
                                                    </td>
                                                    <td class="text-center celda-acciones">
                                                        <button type="button" class="btn btn-sm btn-success" x-on:click="$wire.cobrarConstitucion({{ $aviso->id }}, monto, forma)">
                                                            <i class="ti ti-check f-s-12" aria-hidden="true"></i> Registrar
                                                        </button>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endcan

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
                                    <th class="text-center">Formulario SIGM</th>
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
                                            @can('legal.ingresos')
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
                                        <td class="text-center" data-label="Formulario SIGM">{{ $renglon->sigm_constitucion }}</td>
                                        <td class="text-center" data-label="Exp.">{{ $renglon->expediente }}</td>
                                        <td class="text-center" data-label="Cód.">{{ $renglon->codigo }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => (bool) $renglon->cliente_nombre]) data-label="Nombre">{{ $renglon->cliente_nombre }}</td>
                                        <td class="text-end" data-label="Préstamo S/">{{ $renglon->monto_prestamo !== null ? number_format((float) $renglon->monto_prestamo, 2) : '' }}</td>
                                        <td class="text-center" data-label="Forma de pago">{{ $renglon->forma_pago }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="Ingreso S/">{{ number_format((float) $renglon->ingreso, 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="13" class="py-4 text-muted text-center celda-vacia">No hay ingresos en {{ $nombreDelMes }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="12" class="text-end fw-bold">Total de {{ $nombreDelMes }}</td>
                                    <td class="text-end fw-bold">{{ number_format($total, 2) }}</td>
                                </tr>
                                @foreach($porFormaDePago as $forma => $monto)
                                    <tr>
                                        <td colspan="12" class="text-end">{{ $forma }}</td>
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
