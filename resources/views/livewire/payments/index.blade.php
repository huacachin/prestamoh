<div class="container-fluid" x-data x-init="if (window.matchMedia('(max-width: 767.98px)').matches) $wire.set('movil', true)">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">PAGO/CREDITO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-file-text f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Registro</span></a>
                </li>
                <li class="d-flex active"><a href="#" class="f-s-14">Pagos/Crédito</a></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice
                         qué campos y botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo
                         decide la pieza según el espacio (antes: row g-2 con tres col-12 col-sm-4 col-md-3 y
                         los botones en una fila aparte). Buscar va con los campos; lo que actúa sobre la
                         tabla (Excel, recorrerla), a la derecha. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.campo etiqueta="DNI" tipo="corto" para="pagocredito-dni">
                                <input type="text" id="pagocredito-dni" name="nombre" autocomplete="off" class="form-control form-control-sm"
                                       wire:model.live.debounce.500ms="nombre" placeholder="DNI">
                            </x-filtros.campo>

                            <x-filtros.busqueda etiqueta="Nombre" para="pagocredito-nombre">
                                <input type="text" id="pagocredito-nombre" name="nombre1" autocomplete="off" class="form-control form-control-sm"
                                       wire:model.live.debounce.500ms="nombre1" placeholder="Nombre">
                            </x-filtros.busqueda>

                            <x-filtros.campo etiqueta="Código" tipo="corto" para="pagocredito-codigo">
                                <input type="text" id="pagocredito-codigo" name="codigo1" autocomplete="off" class="form-control form-control-sm"
                                       wire:model.live.debounce.500ms="codigo1" placeholder="Código">
                            </x-filtros.campo>

                            <x-filtros.acciones>
                                <x-boton accion="buscar" type="submit" />
                            </x-filtros.acciones>

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank"
                                         :href="route('exports.payments', ['nombre' => $nombre, 'nombre1' => $nombre1, 'codigo1' => $codigo1])" />
                                <x-scroll-bottom-btn />
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    {{-- Tabla Desktop / Cards Mobile: solo se renderiza la que se ve
                         ($movil lo fija Alpine al cargar). El paginador va arriba Y abajo,
                         y al cambiar de página se vuelve al inicio de la lista (data-lista),
                         no de la página entera. --}}
                    <div data-lista>
                    @if($credits->hasPages())
                        <div class="mb-2">
                            {{ $credits->links() }}
                        </div>
                    @endif
                    @unless($movil)
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-bordered table-striped table-hover table-autofit" style="font-size: 11px;">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center" width="40">N°</th>
                                    <th class="text-center" width="60">Exp.</th>
                                    <th class="text-center" width="80">Código</th>
                                    <th class="celda-texto">Nombre</th>
                                    <th class="text-center" width="80">Moneda</th>
                                    <th class="text-end" width="100">Capital</th>
                                    <th class="text-center" width="50">%</th>
                                    <th class="text-center" width="50">C.</th>
                                    <th class="text-center" width="200">Op.</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($credits as $credit)
                                <tr onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=''">
                                    {{-- Correlativo continuo entre páginas (pág. 2 arranca en 101) --}}
                                    <td class="text-center">{{ $credits->firstItem() + $loop->index }}</td>
                                    <td class="text-center">
                                        @if($credit->client?->id)
                                            <a href="{{ route('clients.show', $credit->client->id) }}" target="_blank" style="color:inherit; text-decoration:none;">{{ $credit->client?->expediente }}</a>
                                        @else
                                            {{ $credit->client?->expediente }}
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('credits.show', $credit->id) }}" style="color: black;">
                                            {{ $credit->id }}
                                        </a>
                                    </td>
                                    <td class="celda-texto">{{ trim($credit->client?->apellido_pat . ' ' . $credit->client?->apellido_mat . ' ' . $credit->client?->nombre) }}</td>
                                    <td class="text-center">{{ $credit->moneda }}</td>
                                    <td class="text-end">{{ number_format($credit->importe, 2) }}</td>
                                    <td class="text-center">{{ round($credit->interes, 0) }}</td>
                                    <td class="text-center">{{ $credit->cuotas }}</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('payments.create', $credit->id) }}" target="_blank" rel="noopener"
                                           class="btn btn-xs btn-danger" style="padding: 2px 8px; font-size: 10px;">
                                            Masivo
                                        </a>
                                        @if($credit->tipo_planilla == 3 && $credit->cuotas == 1)
                                            <a href="{{ route('payments.refinance', $credit->id) }}" target="_blank" rel="noopener"
                                               class="btn btn-xs btn-danger" style="padding: 2px 8px; font-size: 10px;">
                                                Refinanciar
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="5" class="text-end fw-bold">Totales:</td>
                                    <td class="text-end fw-bold">{{ number_format($totalCapital, 2) }}</td>
                                    <td colspan="3" class="text-end">{{ $totalFiltrados }} créditos</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @endunless

                    {{-- Cards Mobile --}}
                    @if($movil)
                    {{-- lista-tarjetas (base): las .card de abajo toman el marco de TaxiVan sin cambiar su marcado. --}}
                    <div class="d-md-none lista-tarjetas">
                        @forelse($credits as $credit)
                            <div class="card mb-2 shadow-sm">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h6 class="mb-0">
                                            <a href="{{ route('credits.show', $credit->id) }}" style="color: black;">
                                                #{{ $credit->id }} - {{ trim($credit->client?->apellido_pat . ' ' . $credit->client?->apellido_mat . ' ' . $credit->client?->nombre) }}
                                            </a>
                                        </h6>
                                        <span class="badge bg-primary">S/ {{ number_format($credit->importe, 2) }}</span>
                                    </div>
                                    <div class="row g-1" style="font-size: 12px;">
                                        <div class="col-6"><b>Exp.:</b> {{ $credit->client?->expediente }}</div>
                                        <div class="col-6"><b>Moneda:</b> {{ $credit->moneda }}</div>
                                        <div class="col-6"><b>%:</b> {{ round($credit->interes, 0) }}</div>
                                        <div class="col-6"><b>Cuotas:</b> {{ $credit->cuotas }}</div>
                                    </div>
                                    {{-- En la tarjeta del celular los botones van del tamaño táctil (btn-sm, sin el padding chico en línea). --}}
                                    <div class="d-flex flex-wrap gap-2 mt-2">
                                        <a href="{{ route('payments.create', $credit->id) }}" target="_blank" rel="noopener"
                                           class="btn btn-sm btn-danger">
                                            Masivo
                                        </a>
                                        @if($credit->tipo_planilla == 3 && $credit->cuotas == 1)
                                            <a href="{{ route('payments.refinance', $credit->id) }}" target="_blank" rel="noopener"
                                               class="btn btn-sm btn-danger">
                                                Refinanciar
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No se encontraron resultados</div>
                        @endforelse
                        <div class="text-center mt-2">
                            <span class="badge bg-primary">Total Capital: S/ {{ number_format($totalCapital, 2) }} | {{ $totalFiltrados }} créditos</span>
                        </div>
                    </div>
                    @endif

                    {{-- Paginación (LIMIT en SQL: solo viaja la página visible) --}}
                    <div class="mt-3">
                        {{ $credits->links() }}
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
<span id="final"></span>
</div>
