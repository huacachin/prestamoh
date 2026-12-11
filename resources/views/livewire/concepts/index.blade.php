<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">CONCEPTOS FIJOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-settings f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Configuración</span>
                    </a>
                </li>
                <li class="d-flex active">
                    <a href="#" class="f-s-14">Conceptos</a>
                </li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se
                         dice qué campos y botones lleva; cuánto mide cada uno y cómo se acomodan lo decide la
                         pieza (antes: col-md-5 y col-md-2, con los botones en una fila aparte). Buscar va con
                         los campos; Excel, ir al final y «Nuevo Concepto», a la derecha. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.buscar-por id="conceptos-tipo" wire:model.live="tipo"
                                                  :opciones="[1 => 'Código', 2 => 'Nombre']">
                                <input type="text" name="compra" autocomplete="off" class="form-control form-control-sm"
                                       wire:model.live.debounce.300ms="compra"
                                       placeholder="Ingrese el texto a buscar"
                                       list="hist_concepts" data-search-history="concepts">
                                <datalist id="hist_concepts" wire:ignore></datalist>
                            </x-filtros.buscar-por>

                            <x-filtros.campo etiqueta="Estado" tipo="corto" para="conceptos-estado">
                                <select id="conceptos-estado" class="form-select form-select-sm" wire:model.live="estados">
                                    <option value="Activo">Activo</option>
                                    <option value="Cesado">Cesado</option>
                                </select>
                            </x-filtros.campo>

                            <x-filtros.acciones>
                                <x-boton accion="buscar" type="submit" />
                            </x-filtros.acciones>

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank"
                                         :href="route('exports.concepts', ['tipo' => $tipo, 'compra' => $compra, 'estados' => $estados])" />
                                <x-scroll-bottom-btn />
                                @can('configuracion.conceptos')
                                    <x-boton accion="nuevo" :href="route('settings.concepts.create')">Nuevo Concepto</x-boton>
                                @endcan
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    {{-- Tabla. 11/12/2026 (responsive): una sola versión. En celular la misma tabla se ve como tarjetas
                         (.tabla-tarjetas); antes había un bloque de tarjetas aparte (d-md-none) con los mismos datos. --}}
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas" style="font-size: 11px;">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center" width="40">Estado</th>
                                    <th class="text-center" width="50">N°</th>
                                    <th class="text-center" width="80">Código</th>
                                    <th>Nombre</th>
                                    <th class="text-center" width="100">Tipo</th>
                                    <th class="text-end" width="80">ING. S/</th>
                                    <th class="text-end" width="80">EGR. S/</th>
                                    <th class="text-center" width="100">Opciones</th>
                                </tr>
                            </thead>
                            <tbody>
                            @php
                                $ingo = 0;
                                $egrino = 0;
                            @endphp
                            @forelse($concepts as $concept)
                                @php
                                    $isIngreso = strtolower($concept->type) === 'ingreso';
                                    if ($isIngreso) { $ingo++; $num = $ingo; } else { $egrino++; $num = $egrino; }
                                @endphp
                                <tr class="{{ $isIngreso ? 'tarjeta-ok' : 'tarjeta-peligro' }}" onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=''">
                                    <td class="text-center" data-label="Estado">
                                        @if($concept->status === 'active')
                                            <i class="ti ti-circle-check f-s-16 text-success"></i>
                                        @else
                                            <i class="ti ti-circle-x f-s-16 text-danger"></i>
                                        @endif
                                    </td>
                                    <td class="text-center celda-indice">
                                        <span style="color: {{ $isIngreso ? 'black' : 'red' }}; font-weight: bold;">{{ $num }}</span>
                                    </td>
                                    <td class="text-center" data-label="Código">
                                        @can('configuracion.conceptos')
                                            <a href="{{ route('settings.concepts.edit', $concept->id) }}" style="color: black;">
                                                {{ $concept->code }}
                                            </a>
                                        @else
                                            {{ $concept->code }}
                                        @endcan
                                    </td>
                                    <td class="celda-titulo">{{ $concept->name }}</td>
                                    <td class="text-center" data-label="Tipo">
                                        @if($isIngreso)
                                            <b style="color: black;">INGRESO</b>
                                        @else
                                            <span style="color: red;">EGRESO</span>
                                        @endif
                                    </td>
                                    <td class="text-end" data-label="ING. S/">{{ number_format($concept->factor_ingreso, 2) }}</td>
                                    <td class="text-end" data-label="EGR. S/">{{ number_format($concept->factor_egreso, 2) }}</td>
                                    <td class="text-center celda-acciones">
                                        @can('configuracion.conceptos')
                                            <a href="{{ route('settings.concepts.edit', $concept->id) }}"
                                               class="btn btn-xs btn-success" style="padding: 2px 8px; font-size: 10px;">
                                                Editar
                                            </a>
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="7">TOTAL</td>
                                    <td class="text-center fw-bold">{{ $concepts->count() }}</td>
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
