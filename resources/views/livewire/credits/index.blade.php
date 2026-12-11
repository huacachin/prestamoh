<div class="container-fluid" x-data x-init="if (window.matchMedia('(max-width: 767.98px)').matches) $wire.set('movil', true)">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">PRESTAMOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-file-text f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Registro</span></a>
                </li>
                <li class="d-flex active"><a href="#" class="f-s-14">Prestamo</a></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice
                         qué campos y botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo
                         decide la pieza según el espacio (antes: row g-2 con col-8 col-md-3, col-4 col-md-2,
                         col-7 col-md-3, col-5 col-md-2 y los botones en una fila aparte). Buscar va con los
                         campos; lo que actúa sobre la tabla (Excel, recorrerla, «Nuevo»), a la derecha. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.busqueda etiqueta="Nombre" para="creditos-nombre">
                                {{-- Historial propio (data-search-history en custom.js). --}}
                                <input type="text" id="creditos-nombre" name="nombre" autocomplete="on" class="form-control form-control-sm"
                                       wire:model.live.debounce.300ms="nombre" placeholder="Nombres"
                                       list="credits_nombre_hist" data-search-history="credits_nombre">
                                <datalist id="credits_nombre_hist" wire:ignore></datalist>
                            </x-filtros.busqueda>

                            <x-filtros.campo etiqueta="Código" tipo="corto" para="creditos-codigo">
                                <input type="text" id="creditos-codigo" name="codigo" autocomplete="on" class="form-control form-control-sm"
                                       wire:model.live.debounce.300ms="codigo" placeholder="Código"
                                       list="credits_codigo_hist" data-search-history="credits_codigo">
                                <datalist id="credits_codigo_hist" wire:ignore></datalist>
                            </x-filtros.campo>

                            <x-filtros.campo etiqueta="Asesor" tipo="medio" para="creditos-asesor">
                                <select id="creditos-asesor" class="form-select form-select-sm" wire:model.live="ejecutivo">
                                    <option value="">Todos</option>
                                    @foreach($asesores as $asesor)
                                        <option value="{{ $asesor->id }}">{{ $asesor->name }}</option>
                                    @endforeach
                                </select>
                            </x-filtros.campo>

                            <x-filtros.campo etiqueta="Tipo" tipo="corto" para="creditos-tipo">
                                <select id="creditos-tipo" class="form-select form-select-sm" wire:model.live="seletipl">
                                    <option value="0000">Todos</option>
                                    <option value="1">Semanal</option>
                                    <option value="3">Mensual</option>
                                    <option value="4">Diario</option>
                                </select>
                            </x-filtros.campo>

                            <x-filtros.acciones>
                                <x-boton accion="buscar" type="submit" />
                            </x-filtros.acciones>

                            <x-filtros.acciones lado="derecha">
                                {{-- La misma dirección de antes (la ruta y, pegados a mano, los cuatro filtros):
                                     va como :href porque <x-boton> escapa el href una vez al pintarlo. --}}
                                <x-boton accion="excel" target="_blank"
                                         :href="route('exports.credits').'?nombre='.$nombre.'&codigo='.$codigo.'&ejecutivo='.$ejecutivo.'&seletipl='.$seletipl" />
                                <x-scroll-bottom-btn scrollable="#tabla-creditos" />
                                @unless(auth()->user()->can('clientes.scope-propio'))
                                    <x-boton accion="nuevo" :href="route('credits.create')">Nuevo</x-boton>
                                @endunless
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    @php
                        $puedeEliminar = auth()->user()->can('creditos.eliminar');
                        $puedeEditarHistorico = auth()->user()->can('caja.editar-historico');
                        $hoy = now()->format('Y-m-d');
                        $tcLabels = [1 => 'S.', 3 => 'M.', 4 => 'D.'];
                    @endphp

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
                    <div id="tabla-creditos" class="table-responsive d-none d-md-block" style="max-height: 70vh; overflow: auto;">
                        {{-- data-captura="fila" (23/10): la foto de auditoría de Eliminar lleva la cabecera y SOLO esa fila,
                             no las 100 del listado (html2canvas congelaba el navegador de la oficina). --}}
                        <table class="table table-bordered table-striped table-hover table-autofit" style="font-size: 11px;" data-captura="fila">
                            <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th class="text-center" width="40">N°</th>
                                    <th class="text-center" width="80">Fecha</th>
                                    <th class="text-center" width="80">Usuario</th>
                                    <th class="text-center" width="60">Código</th>
                                    <th class="text-center" width="220">Nombre</th>
                                    <th class="text-end" width="80">Capital</th>
                                    <th class="text-center" width="40">%</th>
                                    <th class="text-end" width="80">S/</th>
                                    <th class="text-center" width="40">C.</th>
                                    <th class="text-end" width="80">Total</th>
                                    <th class="text-end" width="80">Pago</th>
                                    <th class="text-end" width="80">Saldo</th>
                                    <th class="text-center" width="80">Asesor</th>
                                    <th class="text-center" width="40">T.C.</th>
                                    <th class="text-center" width="80">Op.</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($credits as $credit)
                                @php
                                    $iapli  = $pagosMap[$credit->id]['iapli'] ?? 0;
                                    $aplido = $pagosMap[$credit->id]['aplido'] ?? 0;
                                    $interS = round(($credit->importe * $credit->interes) / 100, 2);
                                    $totalC = $credit->importe + $interS;
                                    $pago   = $iapli + $aplido;
                                    $saldo  = $credit->importe - $iapli - $aplido + $interS;
                                    $tcLabel = $tcLabels[$credit->tipo_planilla] ?? '?';
                                    // Propio Y del día (05/09): el administrador solo
                                    // borra lo que él mismo registró; el director, todo.
                                    $canDelete = $puedeEliminar && ($iapli <= 0) && ($puedeEditarHistorico || (
                                        $credit->fecha_prestamo?->format('Y-m-d') === $hoy
                                        && ! $credit->refinanciado
                                        && (int) $credit->user_id === (int) auth()->id()
                                    ));
                                @endphp
                                <tr onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=''">
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td class="text-center">{{ $credit->fecha_prestamo?->format('d/m/Y') }}</td>
                                    <td class="text-center">{{ $credit->user?->username ?? $credit->user?->name }}</td>
                                    <td class="text-center">
                                        <a href="{{ route('credits.show', $credit->id) }}" style="color: black;">
                                            {{ $credit->id }}
                                        </a>
                                    </td>
                                    <td class="celda-texto">{{ trim($credit->client?->apellido_pat . ' ' . $credit->client?->apellido_mat . ' ' . $credit->client?->nombre) }}</td>
                                    <td class="text-end">{{ number_format($credit->importe, 2) }}</td>
                                    <td class="text-center">
                                        @if((int)$credit->interes == (float)$credit->interes)
                                            {{ (int) $credit->interes }}
                                        @else
                                            {{ number_format($credit->interes, 2) }}
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format($interS, 2) }}</td>
                                    <td class="text-center">{{ $credit->cuotas }}</td>
                                    <td class="text-end">{{ number_format($totalC, 2) }}</td>
                                    <td class="text-end">{{ number_format($pago, 2) }}</td>
                                    <td class="text-end">{{ number_format($saldo, 2) }}</td>
                                    <td class="text-center">{{ $credit->client?->asesor?->username ?? $credit->client?->asesor?->name ?? '-' }}</td>
                                    <td class="text-center fw-bold">{{ $tcLabel }}</td>
                                    <td class="text-center">
                                        @if($canDelete)
                                            <button class="btn btn-xs btn-danger" style="padding: 2px 8px; font-size: 10px;"
                                                    data-confirmar="¿Está seguro de eliminar este Préstamo? Este proceso no es reversible."
                                                    x-on:click="$captura('delete', {{ $credit->id }})" @creadoEl($credit)>
                                                Eliminar
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="15" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="5" class="text-end fw-bold">TOTALES:</td>
                                    <td class="text-end fw-bold">{{ number_format($sumtotal, 2) }}</td>
                                    <td></td>
                                    <td class="text-end fw-bold">{{ number_format($suminter, 2) }}</td>
                                    <td></td>
                                    <td class="text-end fw-bold">{{ number_format($sumtotax, 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($sumpagos, 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($sumsaldo, 2) }}</td>
                                    <td colspan="3" class="text-center">{{ $credits->count() }} créditos</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @endunless

                    {{-- Cards Mobile --}}
                    @if($movil)
                    <div class="d-md-none lista-tarjetas">
                        @forelse($credits as $credit)
                            @php
                                $iapli  = $pagosMap[$credit->id]['iapli'] ?? 0;
                                $aplido = $pagosMap[$credit->id]['aplido'] ?? 0;
                                $interS = round(($credit->importe * $credit->interes) / 100, 2);
                                $totalC = $credit->importe + $interS;
                                $pago   = $iapli + $aplido;
                                $saldo  = $credit->importe - $iapli - $aplido + $interS;
                                $tcLabel = $tcLabels[$credit->tipo_planilla] ?? '?';
                                $canDelete = $puedeEliminar && ($iapli <= 0) && ($puedeEditarHistorico || (
                                    $credit->fecha_prestamo?->format('Y-m-d') === $hoy
                                    && ! $credit->refinanciado
                                    && (int) $credit->user_id === (int) auth()->id()
                                ));
                            @endphp
                            <div class="card mb-2 shadow-sm" data-captura>
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h6 class="mb-0">
                                            <a href="{{ route('credits.show', $credit->id) }}" style="color: black;">
                                                #{{ $credit->id }} - {{ trim($credit->client?->apellido_pat . ' ' . $credit->client?->apellido_mat . ' ' . $credit->client?->nombre) }}
                                            </a>
                                        </h6>
                                        <span class="badge bg-primary">{{ $tcLabel }}</span>
                                    </div>
                                    <div class="row g-1" style="font-size: 12px;">
                                        <div class="col-6"><b>Capital:</b> {{ number_format($credit->importe, 2) }}</div>
                                        <div class="col-6"><b>%:</b> {{ $credit->interes }}</div>
                                        <div class="col-6"><b>Cuotas:</b> {{ $credit->cuotas }}</div>
                                        <div class="col-6"><b>Total:</b> {{ number_format($totalC, 2) }}</div>
                                        <div class="col-6"><b>Pago:</b> {{ number_format($pago, 2) }}</div>
                                        <div class="col-6 text-danger fw-bold"><b>Saldo:</b> {{ number_format($saldo, 2) }}</div>
                                        <div class="col-6"><b>Fecha:</b> {{ $credit->fecha_prestamo?->format('d/m/Y') }}</div>
                                        <div class="col-6"><b>Asesor:</b> {{ $credit->client?->asesor?->username ?? '-' }}</div>
                                    </div>
                                    @if($canDelete)
                                        <button class="btn btn-xs btn-danger w-100 mt-2" style="font-size: 10px;"
                                                data-confirmar="¿Está seguro de eliminar este Préstamo?"
                                                x-on:click="$captura('delete', {{ $credit->id }})" @creadoEl($credit)>
                                            <i class="ti ti-trash"></i> Eliminar
                                        </button>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No se encontraron resultados</div>
                        @endforelse
                        <div class="text-center mt-2">
                            <span class="badge bg-primary">Total: {{ number_format($sumtotal, 2) }} | Saldo: {{ number_format($sumsaldo, 2) }} | {{ $credits->total() }} créditos</span>
                        </div>
                    </div>
                    @endif

                    <div class="mt-2">
                        {{ $credits->links() }}
                    </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
<span id="final"></span>
</div>
