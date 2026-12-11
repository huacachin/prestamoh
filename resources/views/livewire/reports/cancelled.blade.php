<div class="container-fluid reporte-adaptable">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">RESUMEN DE CANCELADOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-report-analytics f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Reportes</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Resumen de Cancelados</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice qué
                         campos y botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo decide la
                         pieza (antes: dos franjas d-flex, «Filtros principales» —Mes, Año, Tipo, Intereses % y los
                         botones— y «Filtros secundarios» —Exp, Codigo, Dni, Nombre, Asesor—, con «width: calc(50% -
                         .25rem); max-width: 110px…220px» en cada campo —la mitad de la fila en el celular y su
                         ancho de siempre desde que cabía— y Buscar en negro). Ahora es una sola barra: primero
                         todos los campos, Buscar con ellos y, a la derecha, lo que actúa sobre la tabla. --}}
                    <x-filtros>
                        <x-filtros.campo etiqueta="Mes" tipo="corto" para="cancelados-mes">
                            <select id="cancelados-mes" class="form-select form-select-sm" wire:model="selemes">
                                <option value="00">Seleccione</option>
                                @foreach($months as $key => $nombre)
                                    <option value="{{ $key }}">{{ $nombre }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Año" tipo="corto" para="cancelados-anio">
                            <select id="cancelados-anio" class="form-select form-select-sm" wire:model="selecano">
                                <option value="0000">Seleccione</option>
                                @for($y = 2015; $y <= 2028; $y++)
                                    <option value="{{ $y }}">{{ $y }}</option>
                                @endfor
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Tipo" tipo="corto" para="cancelados-tipo">
                            <select id="cancelados-tipo" class="form-select form-select-sm" wire:model="seletipl">
                                <option value="">Seleccione</option>
                                <option value="1">Semanal</option>
                                <option value="3">Mensual</option>
                                <option value="4">Diario</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Intereses %" tipo="corto" para="cancelados-intereses">
                            <select id="cancelados-intereses" class="form-select form-select-sm" wire:model="intereses">
                                <option value="">Seleccione</option>
                                <option value="0">0</option>
                                <option value="3">3</option>
                                <option value="5">5</option>
                                <option value="10">10</option>
                                <option value="12">12</option>
                                <option value="15">15</option>
                                <option value="20">20</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Exp" tipo="corto" para="cancelados-exp">
                            <input type="text" id="cancelados-exp" name="exp" autocomplete="off" class="form-control form-control-sm" wire:model="exp" wire:keydown.enter="search"
                                   list="hist_cancelled_exp" data-search-history="cancelled_exp">
                            <datalist id="hist_cancelled_exp" wire:ignore></datalist>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Codigo" tipo="corto" para="cancelados-codigo">
                            <input type="text" id="cancelados-codigo" name="codigo" autocomplete="off" class="form-control form-control-sm" wire:model="codigo" wire:keydown.enter="search"
                                   list="hist_cancelled_codigo" data-search-history="cancelled_codigo">
                            <datalist id="hist_cancelled_codigo" wire:ignore></datalist>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Dni" tipo="corto" para="cancelados-dni">
                            <input type="text" id="cancelados-dni" name="cdni" autocomplete="off" class="form-control form-control-sm" wire:model="cdni" wire:keydown.enter="search"
                                   list="hist_cancelled_cdni" data-search-history="cancelled_cdni">
                            <datalist id="hist_cancelled_cdni" wire:ignore></datalist>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Nombre" tipo="medio" para="cancelados-nombre">
                            <input type="text" id="cancelados-nombre" name="cnombre" autocomplete="off" class="form-control form-control-sm" wire:model="cnombre" wire:keydown.enter="search"
                                   list="hist_cancelled_cnombre" data-search-history="cancelled_cnombre">
                            <datalist id="hist_cancelled_cnombre" wire:ignore></datalist>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Asesor" tipo="medio" para="cancelados-asesor">
                            <input type="text" id="cancelados-asesor" name="casesor" autocomplete="off" class="form-control form-control-sm" wire:model="casesor" wire:keydown.enter="search"
                                   list="hist_cancelled_casesor" data-search-history="cancelled_casesor">
                            <datalist id="hist_cancelled_casesor" wire:ignore></datalist>
                        </x-filtros.campo>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="search" />
                        </x-filtros.acciones>

                        <x-filtros.acciones lado="derecha">
                            <x-boton accion="excel" target="_blank"
                                     :href="route('exports.reports.cancelled', ['selemes' => $selemes, 'selecano' => $selecano, 'seletipl' => $seletipl, 'exp' => $exp, 'codigo' => $codigo, 'cdni' => $cdni, 'cnombre' => $cnombre, 'casesor' => $casesor])" />
                            {{-- 30/10 (Antony): el Excel de la renta de 2da categoría del mes elegido (formato del
                                 "2-cat-prestamoh" manual; sale del cronograma, ver RentaSegundaCategoria). --}}
                            @if($selemes !== '00' && $selecano !== '0000')
                                <x-boton color="outline-success" icono="file-spreadsheet"
                                         :href="route('exports.reports.renta-2da-categoria', ['selemes' => $selemes, 'selecano' => $selecano])"
                                         title="Renta de 2da categoría del mes: cuotas que vencen en el mes de los créditos SIGM y con garantía hipotecaria, y el 5 % para la SUNAT">Excel 2da categoría</x-boton>
                            @else
                                <span title="Elige el mes y el año">
                                    <x-boton color="outline-success" icono="file-spreadsheet" disabled>Excel 2da categoría</x-boton>
                                </span>
                            @endif
                            <x-boton accion="imprimir" solo-icono onclick="window.print()" />
                            <x-scroll-bottom-btn scrollable="#tabla-cancelados" />
                        </x-filtros.acciones>
                    </x-filtros>

                    {{-- Tabla principal --}}
                    @include('livewire.partials._tope-filas')
                    <div id="tabla-cancelados" class="table-responsive" style="max-height: 650px; overflow:auto;">
                        {{-- Zebra en las filas limpias; las filas con estado (verde
                             refinanciado / amarillo pendiente / rojo capital pendiente) y los
                             totales imponen su background-color inline gracias al CSS de más
                             abajo, que anula el acento de zebra/hover en ellas. --}}
                        {{-- 11/12 (responsive): el N° queda fijo al desplazar (tabla-fija-1). No lo hacen la 2.ª fila de
                             la cabecera ni la 2.ª fila del Total General (empiezan en otra columna por los rowspan).
                             El N° de la cabecera abarca las dos columnas de numeración (colspan): esquina-fija lo fija
                             igual, para que no se vaya con el resto de la cabecera (adaptable/_reportes.scss). --}}
                        <table class="table table-striped table-bordered table-hover table-nowrap tabla-fija-1">
                            <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th rowspan="2" colspan="2" class="text-center esquina-fija">N°</th>
                                    <th rowspan="2" class="text-center">Exp</th>
                                    <th rowspan="2">Codigo</th>
                                    <th rowspan="2">Dni</th>
                                    <th rowspan="2" style="min-width: 200px;">Nombre</th>
                                    <th colspan="3" class="text-center">Capital</th>
                                    <th colspan="5" class="text-center">Interes Ganado</th>
                                    <th rowspan="2" class="text-center">Total</th>
                                    <th colspan="3" class="text-center">Mora x Cob.</th>
                                    <th rowspan="2">Fec/Cred</th>
                                    <th rowspan="2">Fec/Venc</th>
                                    <th rowspan="2">Fecha Cancelado</th>
                                    <th rowspan="2" class="text-center">Estado</th>
                                    <th rowspan="2" class="text-center">Ases.</th>
                                </tr>
                                <tr>
                                    <th>Capital</th>
                                    <th>R./ Capital</th>
                                    <th>Capital Neto</th>
                                    <th>Detalles</th>
                                    <th>%</th>
                                    <th>S/</th>
                                    <th>Mora</th>
                                    <th>Exce.</th>
                                    <th>S/</th>
                                    <th>MxD</th>
                                    <th>Dias</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr style="{{ $row['bg'] }} color: {{ $row['color_texto'] }};">
                                        <td class="text-center">{{ $row['n'] }}</td>
                                        <td class="text-center" style="color: {{ $row['st_color'] }};">{{ $row['tot2'] }}</td>
                                        <td>
                                            @if($row['client_id'])
                                                <a href="{{ route('clients.show', $row['client_id']) }}" target="_blank" style="color:inherit; text-decoration:none;">{{ $row['exp'] }}</a>
                                            @else
                                                {{ $row['exp'] }}
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <a href="{{ route('credits.show', $row['codigo']) }}" target="_blank" style="color: inherit;">{{ $row['codigo'] }}</a>
                                        </td>
                                        <td>{{ $row['dni'] }}</td>
                                        <td>
                                            {{ $row['nombre'] }}
                                            @if($row['cod_rem'])
                                                <font color="red">{{ $row['cod_rem'] }}</font>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ number_format($row['capital'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['r_capital'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['capital_neto'], 2) }}</td>
                                        <td>{!! $row['detalles'] !!}</td>
                                        <td class="text-end">
                                            @if(intval($row['interes_pct']) == floatval($row['interes_pct']))
                                                {{ intval($row['interes_pct']) }}
                                            @else
                                                {{ $row['interes_pct'] }}
                                            @endif
                                        </td>
                                        <td class="text-end">{{ $row['interes_s'] }}</td>
                                        <td class="text-end">{{ $row['mora'] }}</td>
                                        <td class="text-end">{{ $row['excedente'] > 0 ? number_format($row['excedente'], 2) : '' }}</td>
                                        <td class="text-end">{{ number_format($row['total'], 2) }}</td>
                                        <td class="text-end">{{ $row['mxd'] > 0 ? $row['mxd'] : '' }}</td>
                                        <td class="text-end">{{ $row['mora_s'] > 0 ? $row['mora_s'] : '' }}</td>
                                        <td class="text-end">{{ $row['dias'] }}</td>
                                        <td>{{ $row['fec_cred'] }}</td>
                                        <td>{{ $row['fec_venc'] }}</td>
                                        <td>{{ $row['fec_cancel'] }}</td>
                                        <td>{{ $row['estado'] }}</td>
                                        <td>{{ $row['asesor'] }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="23" class="text-center py-4 text-muted">
                                            No se encontraron creditos cancelados para el periodo seleccionado
                                        </td>
                                    </tr>
                                @endforelse

                                {{-- Total General --}}
                                <tr style="background-color: #f0f0f0; font-weight:500;">
                                    <td rowspan="2"></td>
                                    <td colspan="5" rowspan="2">Total General</td>
                                    <td class="text-end">{{ number_format($totals['cancecapi'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['canceinteg'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['todf1'], 2) }}</td>
                                    <td colspan="2"></td>
                                    <td class="text-end">{{ number_format($totals['canceinte'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['cancemora'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['canceexce'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['totGP'], 2) }}</td>
                                    <td class="text-end">{{ number_format($totals['montomorxdia'], 2) }}</td>
                                    <td colspan="7"></td>
                                </tr>
                                <tr style="background-color: #f0f0f0; font-weight:500;">
                                    <td colspan="5"></td>
                                    <td colspan="3" class="text-end">{{ number_format($totals['distribution_base'], 2) }}</td>
                                    <td colspan="10"></td>
                                </tr>

                                {{-- 18/09 (pedido de Antony): fuera el cuadro "Detalle / % / S/"
                                     de distribución que colgaba debajo del Total General. Mismo
                                     criterio que en /reports/cash-statistics el 05/09. Desde el
                                     02/10 tampoco va en el Excel (exports/cancelled); el cálculo
                                     sigue en el componente solo por `distribution_base`. --}}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<span id="final"></span>

{{-- Las filas con color de estado (las únicas que llevan background-color inline)
     imponen su color sobre el fondo por-celda de Bootstrap (var(--bs-table-bg)),
     que de otro modo lo taparía. El theme pinta zebra y hover con un box-shadow
     inset por celda (var(--bs-table-accent-bg)) que se dibuja ENCIMA del
     background, así que además se anula esa variable: ni la franja ni el hover
     tiñen las filas con color propio. La zebra corre solo por las filas limpias. --}}
<style>
    #tabla-cancelados tbody tr[style*="background-color"] > * {
        background-color: inherit !important;
        color: inherit !important;
        --bs-table-accent-bg: transparent;
    }
</style>
</div>
