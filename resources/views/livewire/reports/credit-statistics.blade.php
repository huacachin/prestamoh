<div class="container-fluid reporte-adaptable">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">REPORTE ESTADISTICO DE CREDITO MENSUAL - SEMANAL - DIARIO - DEL MES SIGUIENTE</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-report-analytics f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Reportes</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Estadistico de Credito</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice qué
                         campos y botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo decide la
                         pieza (antes: un d-flex con «width: calc(50% - .25rem); max-width: 140px / 110px / 130px /
                         200px» en cada campo —la mitad de la fila en el celular y su ancho de siempre desde que
                         cabía— y Consultar en negro). Consultar va con los campos; lo que actúa sobre la tabla, a
                         la derecha. --}}
                    <x-filtros>
                        <x-filtros.campo etiqueta="Mes" tipo="corto" para="estadistico-mes">
                            <select id="estadistico-mes" class="form-select form-select-sm" wire:model.live="selemes">
                                <option value="0000">Seleccione</option>
                                <option value="01">Enero</option>
                                <option value="02">Febrero</option>
                                <option value="03">Marzo</option>
                                <option value="04">Abril</option>
                                <option value="05">Mayo</option>
                                <option value="06">Junio</option>
                                <option value="07">Julio</option>
                                <option value="08">Agosto</option>
                                <option value="09">Septiembre</option>
                                <option value="10">Octubre</option>
                                <option value="11">Noviembre</option>
                                <option value="12">Diciembre</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Año" tipo="corto" para="estadistico-anio">
                            <select id="estadistico-anio" class="form-select form-select-sm" wire:model.live="selecano">
                                <option value="0000">Seleccione</option>
                                @for($y = 2015; $y <= 2028; $y++)
                                    <option value="{{ $y }}">{{ $y }}</option>
                                @endfor
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Tipo" tipo="corto" para="estadistico-tipo">
                            <select id="estadistico-tipo" class="form-select form-select-sm" wire:model.live="seletipl">
                                <option value="0000">Todos</option>
                                <option value="1">Semanal</option>
                                <option value="3">Mensual</option>
                                <option value="4">Diario</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Asesor" tipo="medio" para="estadistico-asesor">
                            <select id="estadistico-asesor" class="form-select form-select-sm" wire:model.live="nomasesores">
                                <option value="Todos">Todos</option>
                                @foreach($asesores as $key => $nombre)
                                    <option value="{{ $key }}">{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="search">Consultar</x-boton>
                        </x-filtros.acciones>

                        <x-filtros.acciones lado="derecha">
                            <x-boton accion="excel"
                                     :href="route('exports.reports.credit-statistics', ['mes' => $selemes, 'anio' => $selecano, 'tipo' => $seletipl, 'asesor' => $nomasesores])" />
                            <x-boton accion="imprimir" solo-icono onclick="window.print()" />
                            <x-scroll-bottom-btn scrollable="#tabla-cred-1" />
                        </x-filtros.acciones>
                    </x-filtros>

                    {{-- TABLA DIARIA del mes seleccionado. 11/12 (responsive), en las dos tablas: la Fecha queda fija al
                         desplazar (tabla-fija-1); la 2.ª fila de la cabecera (Cap./Int.) no se fija. --}}
                    <div id="tabla-cred-1" class="table-responsive" style="max-height: 650px; overflow:auto;">
                        <table class="table table-bordered table-striped table-hover table-nowrap tabla-fija-1">
                            <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th rowspan="2" class="text-center align-middle">Fecha</th>
                                    <th rowspan="2" class="text-center align-middle" style="white-space: normal; padding: 4px 12px;">Ingresos<br>Créditos</th>
                                    <th rowspan="2" class="text-center align-middle" style="white-space: normal; padding: 4px 12px;">Egresos<br>Capital</th>
                                    @foreach($dailyRates as $rate)
                                        <th colspan="2" class="text-center">{{ $rate }}%</th>
                                    @endforeach
                                    <th rowspan="2" class="text-center align-middle">TOTAL</th>
                                </tr>
                                <tr>
                                    @foreach($dailyRates as $rate)
                                        <th class="text-center">Cap.</th>
                                        <th class="text-center">Int.</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dailyRows as $row)
                                    <tr>
                                        <td style="{{ $row['is_sunday'] ? 'background-color:red; color:white;' : '' }}">
                                            {{ $row['fecha'] }}
                                        </td>
                                        <td class="text-end">{{ $row['ingresos'] != 0 ? rtrim(rtrim(number_format($row['ingresos'], 2, '.', ''), '0'), '.') : '' }}</td>
                                        <td class="text-end">{{ $row['egresos'] != 0 ? rtrim(rtrim(number_format($row['egresos'], 2, '.', ''), '0'), '.') : '' }}</td>
                                        @foreach($dailyRates as $rate)
                                            @php
                                                $cell = $row['rates'][(string) $rate];
                                            @endphp
                                            <td class="text-end">{{ $cell['cap'] != 0 ? rtrim(rtrim(number_format($cell['cap'], 2, '.', ''), '0'), '.') : '' }}</td>
                                            <td class="text-end" style="color:red; font-weight:bold;">
                                                {{ $cell['int'] != 0 ? number_format($cell['int'], 2) : '' }}
                                            </td>
                                        @endforeach
                                        <td class="text-end" style="color:red; font-weight:bold;">
                                            {{ number_format($row['total_int'], 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                                {{-- Totales --}}
                                <tr style="background-color:#f0f0f0; font-weight:500;">
                                    <td>Total</td>
                                    <td class="text-end">{{ number_format($dailyTotals['ingresos'], 2) }}</td>
                                    <td class="text-end">{{ number_format($dailyTotals['egresos'], 2) }}</td>
                                    @foreach($dailyRates as $rate)
                                        <td class="text-end">{{ number_format($dailyTotals['rates_cap'][(string) $rate], 2) }}</td>
                                        <td class="text-end" style="color:red; font-weight:bold;">{{ number_format($dailyTotals['rates_int'][(string) $rate], 2) }}</td>
                                    @endforeach
                                    <td class="text-end" style="color:red; font-weight:bold;">{{ number_format($dailyTotals['total_inter'], 2) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <br>

                    {{-- TABLA MENSUAL del año --}}
                    <div class="table-responsive" style="max-height: 650px; overflow:auto;">
                        <table class="table table-bordered table-striped table-hover table-nowrap tabla-fija-1">
                            <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th rowspan="2" class="text-center align-middle">Fecha</th>
                                    <th rowspan="2" class="text-center align-middle" style="white-space: normal; padding: 4px 12px;">Ingresos<br>Créditos</th>
                                    <th rowspan="2" class="text-center align-middle" style="white-space: normal; padding: 4px 12px;">Egresos<br>Capital</th>
                                    @foreach($monthlyRates as $rate)
                                        <th colspan="2" class="text-center">{{ $rate }}%</th>
                                    @endforeach
                                    <th rowspan="2" class="text-center align-middle">TOTAL</th>
                                </tr>
                                <tr>
                                    @foreach($monthlyRates as $rate)
                                        <th class="text-center">Cap.</th>
                                        <th class="text-center">Int.</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($monthlyRows as $row)
                                    <tr>
                                        <td>{{ $row['mes_label'] }}</td>
                                        <td class="text-end">{{ $row['ingresos'] != 0 ? rtrim(rtrim(number_format($row['ingresos'], 2, '.', ''), '0'), '.') : '' }}</td>
                                        <td class="text-end">{{ $row['egresos'] != 0 ? rtrim(rtrim(number_format($row['egresos'], 2, '.', ''), '0'), '.') : '' }}</td>
                                        @foreach($monthlyRates as $rate)
                                            @php
                                                $cell = $row['rates'][(string) $rate];
                                            @endphp
                                            <td class="text-end">{{ $cell['cap'] != 0 ? rtrim(rtrim(number_format($cell['cap'], 2, '.', ''), '0'), '.') : '' }}</td>
                                            <td class="text-end" style="color:red; font-weight:bold;">
                                                {{ $cell['int'] != 0 ? number_format($cell['int'], 2) : '' }}
                                            </td>
                                        @endforeach
                                        <td class="text-end" style="color:red; font-weight:bold;">
                                            {{ number_format($row['total_int'], 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                                <tr style="background-color:#f0f0f0; font-weight:500;">
                                    <td>Total</td>
                                    <td class="text-end">{{ number_format($monthlyTotals['ingresos'], 2) }}</td>
                                    <td class="text-end">{{ number_format($monthlyTotals['egresos'], 2) }}</td>
                                    @foreach($monthlyRates as $rate)
                                        <td class="text-end">{{ number_format($monthlyTotals['rates_cap'][(string) $rate], 2) }}</td>
                                        <td class="text-end" style="color:red; font-weight:bold;">{{ number_format($monthlyTotals['rates_int'][(string) $rate], 2) }}</td>
                                    @endforeach
                                    <td class="text-end" style="color:red; font-weight:bold;">{{ number_format($monthlyTotals['total_inter'], 2) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
