<div class="container-fluid reporte-adaptable">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">REPORTE GENERAL CAJA 2</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-report-analytics f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Reportes</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Rep. General Caja 2</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <div class="row my-2">
                        <div class="col-12">
                            <div class="d-flex flex-wrap align-items-end gap-2 overflow-auto py-1">
                                {{-- 11/12 (responsive): cada filtro mide la mitad de la fila en el celular (dos por fila) y su ancho de siempre desde que cabe. --}}
                                <div class="flex-shrink-0" style="width: calc(50% - .25rem); max-width: 150px;">
                                    <label class="form-label mb-0 small">Mes</label>
                                    <select class="form-select form-select-sm" wire:model="month">
                                        <option value="1">Enero</option>
                                        <option value="2">Febrero</option>
                                        <option value="3">Marzo</option>
                                        <option value="4">Abril</option>
                                        <option value="5">Mayo</option>
                                        <option value="6">Junio</option>
                                        <option value="7">Julio</option>
                                        <option value="8">Agosto</option>
                                        <option value="9">Septiembre</option>
                                        <option value="10">Octubre</option>
                                        <option value="11">Noviembre</option>
                                        <option value="12">Diciembre</option>
                                    </select>
                                </div>
                                <div class="flex-shrink-0" style="width: calc(50% - .25rem); max-width: 120px;">
                                    <label class="form-label mb-0 small">Anio</label>
                                    <select class="form-select form-select-sm" wire:model="year">
                                        @for($y = date('Y') - 5; $y <= date('Y') + 2; $y++)
                                            <option value="{{ $y }}">{{ $y }}</option>
                                        @endfor
                                    </select>
                                </div>
                                <button class="btn btn-sm btn-dark flex-shrink-0" wire:click="search">
                                    <i class="ti ti-search f-s-12"></i> Buscar
                                </button>
                                <a href="{{ route('exports.reports.cash-general-2', ['month' => $month, 'year' => $year]) }}"
                                   target="_blank"
                                   class="btn btn-sm btn-success flex-shrink-0">
                                    <i class="ti ti-file-spreadsheet f-s-12"></i> Excel
                                </a>
                                <button type="button" class="btn btn-sm btn-secondary flex-shrink-0" onclick="window.print()">
                                    <i class="ti ti-printer f-s-12"></i> Imprimir
                                </button>
                                <x-scroll-bottom-btn scrollable="#tabla-caja-2" />
                            </div>
                        </div>
                    </div>

                    <div id="printme">
                        <div id="tabla-caja-2" class="table-responsive" style="max-height: 650px; overflow: auto;">
                            {{-- Azul de ingresos/TOTAL/SALDO (#0000FF) y rojo de egresos y rótulos (#FF0000): los <font color=blue|red> del legacy, no el celeste/rojo del tema. 25/09 --}}
                            {{-- 11/12 (responsive): el N° queda fijo al desplazar (tabla-fija-1); el total general, con
                                 colspan="4", se desplaza con la tabla. --}}
                            <table class="table table-bordered table-striped table-hover table-sm caja2-legacy tabla-fija-1">
                                <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                    <tr>
                                        <th class="text-center">N&deg;</th>
                                        <th class="text-center">FECHA</th>
                                        <th class="text-center">DESCRIP.</th>
                                        <th class="text-center col-wrap">DETALLES</th>
                                        <th class="text-center text-nowrap" style="min-width:120px;">INGRESO</th>
                                        <th class="text-center text-nowrap" style="min-width:120px;">EGRESO</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @php $runningIngreso = 0; $runningEgreso = 0; @endphp
                                    @forelse($report['days'] as $day)
                                        @foreach($day['items'] as $item)
                                            <tr>
                                                <td><strong>{{ $item['n'] }}</strong></td>
                                                <td><strong>{{ $item['fecha'] }}</strong></td>
                                                <td class="text-start">{{ $item['cliente'] }}</td>
                                                <td class="text-start col-wrap">
                                                    {{ trim($item['detalle'].' '.($item['nota'] ?? '')) }}
                                                    {{-- 11/12 (Antony): la apertura dice de qué mes viene y lleva a ese mes para comprobarlo
                                                         (otra pestaña: este mes queda abierto al lado). No se imprime. --}}
                                                    @isset($item['ver_mes'])
                                                        <a href="{{ route('reports.cash-general-2', ['mes' => $item['ver_mes']['mes'], 'anio' => $item['ver_mes']['anio']]) }}"
                                                           target="_blank" rel="noopener" class="d-print-none ms-1 text-nowrap text-primary text-decoration-underline"
                                                           title="Abrir Caja General 2 de {{ $item['ver_mes']['nombre'] }} {{ $item['ver_mes']['anio'] }} para ver de dónde sale este saldo">ver {{ $item['ver_mes']['nombre'] }}</a>
                                                    @endisset
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    @if($item['ingreso'] > 0)
                                                        <span style="color:#0000FF;">{{ number_format($item['ingreso'], 2) }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-end text-nowrap">
                                                    @if($item['egreso'] > 0)
                                                        <span style="color:#FF0000;">{{ number_format($item['egreso'], 2) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                        {{-- Daily total --}}
                                        <tr class="table-secondary">
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td><strong>TOTAL</strong></td>
                                            <td class="text-end text-nowrap">
                                                <strong><span style="color:#0000FF;">{{ number_format($day['total_ingreso'], 2) }}</span></strong>
                                            </td>
                                            <td class="text-end text-nowrap">
                                                <strong><span style="color:#FF0000;">{{ number_format($day['total_egreso'], 2) }}</span></strong>
                                            </td>
                                        </tr>
                                        <tr class="table-light">
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td><strong>SALDO <span style="color:#FF0000;">FINAL-INICIAL</span></strong></td>
                                            <td class="text-end text-nowrap">
                                                <strong><span style="color:#0000FF;">{{ number_format($day['saldo'], 2) }}</span></strong>
                                            </td>
                                            <td></td>
                                        </tr>
                                        @php
                                            $runningIngreso += $day['total_ingreso'];
                                            $runningEgreso  += $day['total_egreso'];
                                        @endphp
                                    @empty
                                        <tr>
                                            <td colspan="6" class="py-3 text-muted text-center">Sin movimientos para el periodo seleccionado</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if(count($report['days']) > 0)
                                    <tfoot>
                                        <tr style="background-color:#ffffff;">
                                            <td colspan="4" style="color:#000;">
                                                <strong>REPORTE GENERAL <span style="color:#FF0000;">CAJA 2 - </span>TOTAL <span style="color:#FF0000;">GENERAL</span></strong>
                                                {{-- 11/12 (Antony): este total es la apertura del mes siguiente. --}}
                                                <div class="small fw-normal text-muted">{{ $report['nota_cierre'] }}</div>
                                                {{-- 11/12 (Antony): cuánto excedente lleva ese saldo al mes siguiente. --}}
                                                @if($report['nota_excedente'])
                                                    <div class="small fw-normal text-muted">{{ $report['nota_excedente'] }}</div>
                                                @endif
                                            </td>
                                            <td class="text-end text-nowrap" colspan="2" style="color:#0000FF;">
                                                <strong>{{ number_format($report['balance_general'], 2) }}</strong>
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

<style>
    /* Mismo criterio que Caja 3 e ingresos/egresos: cada columna al ancho de
       su texto en una sola linea, y DETALLES es la unica que envuelve y la
       que absorbe todo el espacio sobrante.

       El !important es obligado: _custom.scss define un global
       `th, td { white-space: normal !important }` que gana a cualquier
       selector por especifico que sea. */
    .caja2-legacy th, .caja2-legacy td {
        white-space: nowrap !important;
    }
    /* width:100% sobre una sola columna es el modo de que absorba el sobrante:
       las demas van en nowrap y no pueden encogerse por debajo de su texto. */
    .caja2-legacy th.col-wrap, .caja2-legacy td.col-wrap {
        white-space: normal !important;
        width: 100%;
        min-width: 260px;
        max-width: none;
        overflow-wrap: break-word;
    }
</style>

<span id="final"></span>
</div>
