<div class="container-fluid reporte-adaptable">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">REPORTE GENERAL CAJA 3</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-report-analytics f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Reportes</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Rep. General Caja 3</span></li>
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
                                <x-scroll-bottom-btn scrollable="#tabla-caja-3" />
                                <a href="{{ route('exports.reports.cash-general-3', ['month' => $month, 'year' => $year]) }}"
                                   class="btn btn-sm btn-success flex-shrink-0" target="_blank">
                                    <i class="ti ti-file-spreadsheet f-s-12"></i> Excel
                                </a>
                                <button class="btn btn-sm btn-secondary flex-shrink-0" onclick="window.print()">
                                    <i class="ti ti-printer f-s-12"></i> Imprimir
                                </button>
                            </div>
                        </div>
                    </div>

                    <div id="printme">
                        {{-- Daily detail table --}}
                        <div id="tabla-caja-3" class="table-responsive" style="max-height: 650px; overflow: auto;">
                            {{-- Azul de ingresos/TOTAL/SALDO (#0000FF) y rojo de egresos y rótulos (#FF0000): los <font color=blue|red> del legacy, no el celeste/rojo del tema. 25/09 --}}
                            {{-- 11/12 (responsive): el N° queda fijo al desplazar (tabla-fija-1); el total general, con
                                 colspan="4", se desplaza con la tabla (fila-sin-fija). --}}
                            <table class="table table-bordered table-striped table-hover table-sm caja3-legacy tabla-fija-1" style="min-width: 900px;">
                                <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                    <tr>
                                        <th class="text-center text-nowrap">N&deg;</th>
                                        <th class="text-center text-nowrap">FECHA</th>
                                        <th class="text-center text-nowrap">DESCRIP.</th>
                                        <th class="text-center col-wrap">DETALLES</th>
                                        <th class="text-center text-nowrap">INGRESO</th>
                                        <th class="text-center text-nowrap">EGRESO</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($report['days'] as $day)
                                        @foreach($day['items'] as $item)
                                            <tr>
                                                <td><strong>{{ $item['n'] }}</strong></td>
                                                <td><strong>{{ $item['fecha'] }}</strong></td>
                                                <td class="text-start">{{ $item['cliente'] }}</td>
                                                <td class="text-start col-wrap">{{ $item['detalle'] }}</td>
                                                <td class="text-end">
                                                    @if($item['ingreso'] > 0)
                                                        <span style="color:#0000FF;">{{ number_format($item['ingreso'], 2) }}</span>
                                                    @endif
                                                </td>
                                                <td class="text-end">
                                                    @if($item['egreso'] > 0)
                                                        <span style="color:#FF0000;">{{ number_format($item['egreso'], 2) }}</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                        {{-- Daily total --}}
                                        <tr style="background-color:#f0f0f0;">
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td><strong>TOTAL</strong></td>
                                            <td class="text-end" style="color:#0000FF;">
                                                <strong>{{ number_format($day['total_ingreso'], 2) }}</strong>
                                            </td>
                                            <td class="text-end" style="color:#FF0000;">
                                                <strong>{{ number_format($day['total_egreso'], 2) }}</strong>
                                            </td>
                                        </tr>
                                        <tr style="background-color:#CEE7FF;">
                                            <td></td>
                                            <td></td>
                                            <td></td>
                                            <td><strong>SALDO <span style="color:#FF0000;">FINAL-INICIAL</span></strong></td>
                                            <td class="text-end" style="color:#0000FF;">
                                                <strong>{{ number_format($day['saldo'], 2) }}</strong>
                                            </td>
                                            <td></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="6" class="py-3 text-muted text-center">Sin movimientos para el periodo seleccionado</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                                @if(count($report['days']) > 0)
                                    <tfoot>
                                        <tr class="fila-sin-fija" style="background-color:#ffffff;">
                                            <td colspan="4" style="color:#000;">
                                                <strong>REPORTE GENERAL <span style="color:#FF0000;">CAJA 3 - </span>TOTAL <span style="color:#FF0000;">GENERAL</span></strong>
                                            </td>
                                            <td class="text-end" style="color:#0000FF;">
                                                <strong>{{ number_format($report['total_ingresos'], 2) }}</strong>
                                            </td>
                                            <td class="text-end" style="color:#FF0000;">
                                                <strong>{{ number_format($report['total_egresos'], 2) }}</strong>
                                            </td>
                                        </tr>
                                    </tfoot>
                                @endif
                            </table>
                        </div>

                        {{-- Monthly summary table --}}
                        @if(count($report['days']) > 0)
                            <div class="mt-4">
                                <h6 class="text-center fw-bold">RESUMEN DE INGRESOS</h6>
                                <div class="row justify-content-center">
                                    <div class="col-md-8">
                                        {{-- 11/12 (responsive): en su caja, para que en el celular se desplace ella y no la página. --}}
                                        <div class="table-responsive">
                                        <table class="table table-bordered table-striped table-hover table-sm">
                                            <thead class="bg-primary">
                                                <tr>
                                                    <th class="text-center">N&deg;</th>
                                                    <th class="text-center" colspan="2">Conceptos</th>
                                                    <th class="text-center" colspan="2">Monto</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @php $sCount = 0; @endphp
                                                {{-- Interés --}}
                                                @php $sCount++; @endphp
                                                <tr>
                                                    <td><strong>{{ $sCount }}</strong></td>
                                                    <td><strong>INTERES</strong></td>
                                                    <td class="text-end" style="color:#0000FF;">0.00</td>
                                                    <td class="text-end" style="color:#0000FF;">{{ number_format($report['total_interes'], 2) }}</td>
                                                    <td class="text-end align-middle" rowspan="4">
                                                        {{ number_format($report['total_interes'] + $report['total_mora'] + $report['total_mora_acum'] + $report['total_excedente'], 2) }}
                                                    </td>
                                                </tr>
                                                {{-- Mora (vigente) --}}
                                                @php $sCount++; @endphp
                                                <tr>
                                                    <td><strong>{{ $sCount }}</strong></td>
                                                    <td><strong>MORA</strong></td>
                                                    <td class="text-end" style="color:#0000FF;">0.00</td>
                                                    <td class="text-end" style="color:#0000FF;">{{ number_format($report['total_mora'], 2) }}</td>
                                                </tr>
                                                {{-- Mora acumulada (cobrada al cancelar) --}}
                                                @php $sCount++; @endphp
                                                <tr>
                                                    <td><strong>{{ $sCount }}</strong></td>
                                                    <td><strong>MORA ACUMULADA</strong></td>
                                                    <td class="text-end" style="color:#b8860b;">0.00</td>
                                                    <td class="text-end" style="color:#b8860b;">{{ number_format($report['total_mora_acum'], 2) }}</td>
                                                </tr>
                                                {{-- Excedente de redondeo de la cuota (04/12/2026: cuenta como utilidad) --}}
                                                @php $sCount++; @endphp
                                                <tr>
                                                    <td><strong>{{ $sCount }}</strong></td>
                                                    <td><strong>EXCEDENTE</strong></td>
                                                    <td class="text-end" style="color:#0000FF;">0.00</td>
                                                    <td class="text-end" style="color:#0000FF;">{{ number_format($report['total_excedente'], 2) }}</td>
                                                </tr>
                                                {{-- Por asesor (huaca_ingreso3) --}}
                                                @php
                                                    $advisorCount = count($report['by_advisor']);
                                                    $advisorIdx   = 0;
                                                @endphp
                                                @foreach($report['by_advisor'] as $row)
                                                    @php $sCount++; $advisorIdx++; @endphp
                                                    <tr>
                                                        <td><strong>{{ $sCount }}</strong></td>
                                                        <td><strong>{{ trim(($row->aa ?? '') . ' ' . ($row->asesores ?? '')) }}</strong></td>
                                                        <td class="text-end" style="color:#0000FF;">{{ number_format($row->tm ?? 0, 2) }}</td>
                                                        <td class="text-end" style="color:#0000FF;">{{ number_format($row->gm, 2) }}</td>
                                                        @if($advisorIdx === 1)
                                                            <td class="text-end align-middle" rowspan="{{ $advisorCount }}">
                                                                {{ number_format($report['total_advisor'], 2) }}
                                                            </td>
                                                        @endif
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                            <tfoot style="background-color: #CEE7FF;">
                                                <tr>
                                                    <td></td>
                                                    <td><strong>Total General</strong></td>
                                                    <td class="text-end" style="color:#0000FF;"><strong>0.00</strong></td>
                                                    <td class="text-center" colspan="2" style="color:#0000FF;">
                                                        <strong>{{ number_format($report['total_resumen'], 2) }}</strong>
                                                    </td>
                                                </tr>
                                            </tfoot>
                                        </table>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
<style>
    /* Mismo criterio que las tablas de caja (ingresos/egresos): cada columna
       al ancho de su texto, en una sola linea, y DETALLES es la unica que
       envuelve y la que absorbe todo el espacio sobrante.

       El !important es obligado: _custom.scss define un global
       `th, td { white-space: normal !important }` que gana a cualquier
       selector por especifico que sea. */
    .caja3-legacy th, .caja3-legacy td {
        white-space: nowrap !important;
    }
    /* width:100% sobre una sola columna es el modo de que absorba el sobrante:
       las demas van en nowrap y no pueden encogerse por debajo de su texto.
       Sin max-width, para poder crecer; min-width como suelo al estrecharse. */
    .caja3-legacy th.col-wrap, .caja3-legacy td.col-wrap {
        white-space: normal !important;
        width: 100%;
        min-width: 260px;
        max-width: none;
        overflow-wrap: break-word;
    }
</style>

<span id="final"></span>
</div>
