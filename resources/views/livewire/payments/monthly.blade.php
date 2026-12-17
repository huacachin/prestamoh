<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules texto-rojo">REPORTE CREDITO MENSUAL</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-cash f-s-16"></i>
                    <a href="{{ route('payments.index') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Pagos</span>
                    </a>
                </li>
                <li class="breadcrumb-item active"><span>Mensual</span></li>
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
                        <x-filtros.campo etiqueta="Ejecutivo" tipo="medio" para="mensual-ejecutivo">
                            <select id="mensual-ejecutivo" class="form-select form-select-sm" wire:model="ejecutivo">
                                <option value="Todos">Todos</option>
                                @foreach($asesores as $a)
                                    <option value="{{ $a->id }}">{{ $a->name }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Estado" tipo="corto" para="mensual-estado">
                            <select id="mensual-estado" class="form-select form-select-sm" wire:model="eestado">
                                <option value="Vigente">Vigentes</option>
                                <option value="Cancelado">Cancelados</option>
                                <option value="Vencida">Vencida</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.campo etiqueta="Codigo" tipo="corto" para="mensual-codigo">
                            <input type="text" id="mensual-codigo" name="codio1" autocomplete="off" class="form-control form-control-sm" wire:model="codio1" wire:keydown.enter="search">
                        </x-filtros.campo>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="search" wire:loading.attr="disabled" />
                        </x-filtros.acciones>

                        <x-filtros.acciones lado="derecha">
                            <x-boton accion="excel" target="_blank"
                                     :href="route('exports.payments.monthly', ['ejecutivo' => $ejecutivo, 'eestado' => $eestado, 'codio1' => $codio1])" />
                            <x-scroll-bottom-btn scrollable="#tabla-pagos" />
                        </x-filtros.acciones>
                    </x-filtros>

                    @include('livewire.partials._tope-filas')
                    <div id="tabla-pagos" class="table-responsive alto-max-650 overflow-auto">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-cobranza letra-11">
                            <thead class="bg-primary position-sticky top-0 z-2">
                                <tr>
                                    <th class="ancho-40">N.</th>
                                    <th class="ancho-90">F.Cr.</th>
                                    <th class="ancho-90">F.Ve.</th>
                                    <th class="ancho-60">EXP.</th>
                                    <th class="ancho-70">COD.</th>
                                    <th class="ancho-40">N.C</th>
                                    <th class="ancho-90">DNI</th>
                                    <th class="celda-texto ancho-200">CLIENTE</th>
                                    <th class="ancho-80">CAPITAL</th>
                                    <th class="ancho-40">%</th>
                                    <th class="ancho-80">INT.</th>
                                    <th class="ancho-90">T.P</th>
                                    <th class="ancho-80">C.</th>
                                    @for($d = 1; $d <= 12; $d++)
                                        <th class="ancho-90">{{ $d }}</th>
                                    @endfor
                                    <th class="ancho-90">TOTAL</th>
                                    <th class="ancho-80">MORA</th>
                                    <th class="ancho-80">OTROS</th>
                                    <th class="ancho-90">SALDOS</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        <td>{{ $row['n'] }}</td>
                                        <td>{{ $row['fecha_pres'] }}</td>
                                        <td>{{ $row['fecha_venc'] }}</td>
                                        <td style="{{ !$row['has_imagen'] ? 'background-color:yellow;' : '' }}">
                                            @if($row['client_id'])
                                                <a href="{{ route('clients.show', $row['client_id']) }}" target="_blank" class="texto-heredado text-decoration-none">{{ $row['expediente'] }}</a>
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
                                        @foreach($row['cuotas_cols'] as $cuota)
                                            @php
                                                $style = 'white-space:nowrap; text-align:center;';
                                                if ($cuota['bg']) $style .= 'background-color:'.$cuota['bg'].';';
                                                if ($cuota['color']) $style .= 'color:'.$cuota['color'].';';
                                            @endphp
                                            <td style="{{ $style }}">
                                                @if($cuota['fecha'])
                                                    <small class="letra-9">{{ $cuota['fecha'] }}</small><br>
                                                    {{ number_format($cuota['monto'], 2) }}
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-end">{{ number_format($row['pagado'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['mora'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['otros'], 2) }}</td>
                                        <td class="text-end">{{ number_format($row['saldo'], 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="29" class="text-center text-muted relleno-8">No se encontraron créditos</td>
                                    </tr>
                                @endforelse

                                @if(count($rows) > 0)
                                    {{-- Total --}}
                                    <tr class="fondo-gris fw-medium">
                                        <td colspan="8">Total</td>
                                        <td class="text-end">{{ number_format($tot['capital'], 2) }}</td>
                                        <td></td>
                                        <td class="text-end">{{ number_format($tot['interes'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['apagar'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['cuota'], 2) }}</td>
                                        <td colspan="12"></td>
                                        <td class="text-end">{{ number_format($tot['pagado'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['mora'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['otros'], 2) }}</td>
                                        <td class="text-end">{{ number_format($tot['saldo'], 2) }}</td>
                                    </tr>

                                    {{-- MORA --}}
                                    <tr>
                                        <td colspan="3" class="texto-rojo text-center"><b>{{ number_format($morosidadPct, 2) }}%</b></td>
                                        <td class="fondo-rojo texto-blanco">MORA</td>
                                        <td class="fondo-petroleo texto-blanco">{{ $sub['mora']['n'] }}</td>
                                        <td colspan="3" class="fondo-petroleo texto-blanco">TOTAL MORA</td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['mora']['capital'], 2) }}</b></td>
                                        <td class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['mora']['interes'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['mora']['apagar'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['mora']['cuota'], 2) }}</b></td>
                                        <td colspan="12" class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['mora']['pagado'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['mora']['mora'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['mora']['otros'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['mora']['saldo'], 2) }}</b></td>
                                    </tr>

                                    {{-- ACTIVOS --}}
                                    <tr>
                                        <td colspan="3" class="texto-verde text-center"><b>{{ number_format($activosPct, 2) }}%</b></td>
                                        <td class="fondo-verde texto-blanco">ACTIVOS</td>
                                        <td class="fondo-petroleo texto-blanco">{{ $sub['activo']['n'] }}</td>
                                        <td colspan="3" class="fondo-petroleo texto-blanco">TOTAL ACTIVOS</td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['activo']['capital'], 2) }}</b></td>
                                        <td class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['activo']['interes'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['activo']['apagar'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['activo']['cuota'], 2) }}</b></td>
                                        <td colspan="12" class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['activo']['pagado'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['activo']['mora'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($sub['activo']['otros'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($sub['activo']['saldo'], 2) }}</b></td>
                                    </tr>

                                    {{-- TOTAL --}}
                                    <tr>
                                        <td colspan="3" class="texto-azul text-center"><b>100.00%</b></td>
                                        <td class="fondo-petroleo texto-blanco">TOTAL</td>
                                        <td class="fondo-petroleo texto-blanco">{{ $sub['mora']['n'] + $sub['activo']['n'] }}</td>
                                        <td colspan="3" class="fondo-petroleo texto-blanco">TOTAL</td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($tot['capital'], 2) }}</b></td>
                                        <td class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($tot['interes'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($tot['apagar'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($tot['cuota'], 2) }}</b></td>
                                        <td colspan="12" class="fondo-amarillo"></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($tot['pagado'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($tot['mora'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo"><b>{{ number_format($tot['otros'], 2) }}</b></td>
                                        <td class="text-end fondo-amarillo texto-rojo"><b>{{ number_format($tot['saldo'], 2) }}</b></td>
                                    </tr>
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
