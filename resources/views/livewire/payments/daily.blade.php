<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">REPORTE CREDITO DIARIO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-cash f-s-16"></i>
                    <a href="{{ route('payments.index') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Pagos</span>
                    </a>
                </li>
                <li class="breadcrumb-item active"><span>Diario</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>, igual en los tres
                         reportes de crédito (diario, semanal, mensual). Aquí solo se dice qué campos y botones
                         lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo decide la pieza según
                         el espacio (antes: width: 200px / 140px; max-width: 100% en cada campo, la clase
                         filtros-cobranza para el celular y Buscar en negro). Buscar va con los campos; lo que
                         actúa sobre la tabla (Excel, recorrerla), a la derecha. --}}
                    <x-filtros>
                        <x-filtros.campo etiqueta="Ejecutivo" tipo="medio" para="diario-ejecutivo">
                            <select id="diario-ejecutivo" class="form-select form-select-sm" wire:model="ejecutivo">
                                <option value="Todos">Todos</option>
                                @foreach($asesores as $a)
                                    <option value="{{ $a->id }}">{{ $a->name }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Estado" tipo="corto" para="diario-estado">
                            <select id="diario-estado" class="form-select form-select-sm" wire:model="eestado">
                                <option value="Vigente">Vigentes</option>
                                <option value="Cancelado">Cancelados</option>
                                <option value="Vencida">Vencida</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Codigo" tipo="corto" para="diario-codigo">
                            <input type="text" id="diario-codigo" name="codio1" autocomplete="off" class="form-control form-control-sm" wire:model="codio1" wire:keydown.enter="search">
                        </x-filtros.campo>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="search" wire:loading.attr="disabled" />
                        </x-filtros.acciones>

                        <x-filtros.acciones lado="derecha">
                            <x-boton accion="excel" target="_blank"
                                     :href="route('exports.payments.daily', ['ejecutivo' => $ejecutivo, 'eestado' => $eestado, 'codio1' => $codio1])" />
                            <x-scroll-bottom-btn scrollable="#tabla-pagos" />
                        </x-filtros.acciones>
                    </x-filtros>

                    @include('livewire.partials._tope-filas')
                    <div id="tabla-pagos" class="table-responsive" style="max-height: 650px; overflow:auto;">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-cobranza" style="font-size: 11px;">
                            <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th style="width:40px;">N.</th>
                                    <th style="width:90px;">FECHA</th>
                                    <th style="width:60px;">EXP.</th>
                                    <th style="width:70px;">COD.</th>
                                    <th style="width:40px;">N.C</th>
                                    <th style="width:90px;">DNI</th>
                                    <th class="celda-texto" style="width:200px;">CLIENTE</th>
                                    <th style="width:80px;">CAPITAL</th>
                                    <th style="width:40px;">%</th>
                                    <th style="width:70px;">INT.</th>
                                    <th style="width:80px;">T.P</th>
                                    <th style="width:70px;">C.</th>
                                    @for($d = 1; $d <= 32; $d++)
                                        <th style="width:80px;">{{ $d }}</th>
                                    @endfor
                                    <th style="width:90px;">TOTAL</th>
                                    <th style="width:80px;">MORA</th>
                                    <th style="width:80px;">OTROS</th>
                                    <th style="width:90px;">SALDOS</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        <td>{{ $row['n'] }}</td>
                                        <td>{{ $row['fecha'] }}</td>
                                        <td style="{{ !$row['has_imagen'] ? 'background-color:yellow;' : '' }}">
                                            @if($row['client_id'])
                                                <a href="{{ route('clients.show', $row['client_id']) }}" target="_blank" style="color:inherit; text-decoration:none;">{{ $row['expediente'] }}</a>
                                            @else
                                                {{ $row['expediente'] }}
                                            @endif
                                        </td>
                                        <td>
                                            <a href="{{ route('credits.show', $row['codigo']) }}" target="_blank">{{ $row['codigo'] }}</a>
                                        </td>
                                        <td>{{ $row['cuotas'] }}</td>
                                        <td>{{ $row['dni'] }}</td>
                                        <td class="celda-texto">{{ $row['cliente'] }}</td>
                                        <td class="text-end">{{ number_format($row['capital'], 2) }}</td>
                                        <td class="text-end">{{ $row['interes_pct'] }}</td>
                                        <td class="text-end">{{ number_format($row['interes'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['apagar'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['cuota'], 2) }}</td>
                                        @foreach($row['days'] as $day)
                                            @php
                                                $style = 'white-space:nowrap; text-align:center;';
                                                if ($day['bg']) $style .= 'background-color:'.$day['bg'].';';
                                                if ($day['color']) $style .= 'color:'.$day['color'].';';
                                                if ($day['weight']) $style .= 'font-weight:'.$day['weight'].';';
                                            @endphp
                                            <td style="{{ $style }}">
                                                <small style="font-size:9px;">{{ substr($day['fecha'], 5) }}</small><br>
                                                {{ number_format($day['monto'], 2) }}
                                            </td>
                                        @endforeach
                                        <td class="text-end">{{ number_format($row['pagado'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['mora'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['otros'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['saldo'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="48" class="text-center text-muted" style="padding:8px;">No se encontraron créditos</td>
                                    </tr>
                                @endforelse

                                @if(count($rows) > 0)
                                    {{-- Totales --}}
                                    <tr style="background-color:#f0f0f0; font-weight:500;">
                                        <td colspan="7">Total</td>
                                        <td class="text-end">{{ number_format($tot['capital'], 2) }}</td>
                                        <td></td>
                                        <td class="text-end">{{ number_format($tot['interes'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['apagar'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['cuota'], 2) }}</td>
                                        <td colspan="32"></td>
                                        <td class="text-end">{{ number_format($tot['pagado'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['mora'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['otros'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['saldo'], 2) }}</td>
                                    </tr>

                                    @php
                                        $morBlocks = [
                                            ['pct' => $morosidadPct, 'pctColor' => 'red', 'lbl' => 'MORA', 'lblBg' => 'red', 'tot' => 'TOTAL MORA', 'd' => $sub['mora']],
                                            ['pct' => $activosPct, 'pctColor' => 'green', 'lbl' => 'ACTIVOS', 'lblBg' => 'green', 'tot' => 'TOTAL ACTIVOS', 'd' => $sub['activo']],
                                            ['pct' => 100, 'pctColor' => 'blue', 'lbl' => 'TOTAL', 'lblBg' => '#005F8C', 'tot' => 'TOTAL', 'd' => $tot + ['n' => $sub['mora']['n'] + $sub['activo']['n']]],
                                        ];
                                    @endphp
                                    @foreach($morBlocks as $b)
                                        <tr>
                                            <td colspan="3" style="color:{{ $b['pctColor'] }}; text-align:center;"><b>{{ number_format($b['pct'], 2) }}%</b></td>
                                            <td style="background-color:{{ $b['lblBg'] }}; color:white;">{{ $b['lbl'] }}</td>
                                            <td style="background-color:#005F8C; color:white;">{{ $b['d']['n'] ?? 0 }}</td>
                                            <td colspan="2" style="background-color:#005F8C; color:white;">{{ $b['tot'] }}</td>
                                            <td class="text-end" style="background-color:yellow; color:red;"><b>{{ number_format($b['d']['capital'], 2) }}</b></td>
                                            <td style="background-color:yellow;"></td>
                                            <td class="text-end" style="background-color:yellow;"><b>{{ number_format($b['d']['interes'], 2) }}</b></td>
                                            <td class="text-end" style="background-color:yellow; color:red;"><b>{{ number_format($b['d']['apagar'], 2) }}</b></td>
                                            <td class="text-end" style="background-color:yellow;"><b>{{ number_format($b['d']['cuota'], 2) }}</b></td>
                                            <td colspan="32" style="background-color:yellow;"></td>
                                            <td class="text-end" style="background-color:yellow;"><b>{{ number_format($b['d']['pagado'], 2) }}</b></td>
                                            <td class="text-end" style="background-color:yellow;"><b>{{ number_format($b['d']['mora'], 2) }}</b></td>
                                            <td class="text-end" style="background-color:yellow;"><b>{{ number_format($b['d']['otros'], 2) }}</b></td>
                                            <td class="text-end" style="background-color:yellow; color:red;"><b>{{ number_format($b['d']['saldo'], 2) }}</b></td>
                                        </tr>
                                    @endforeach
                                @endif

                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
<span id="final"></span>
</div>
