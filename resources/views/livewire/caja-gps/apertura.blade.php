{{-- GPS · Apertura de Caja (18/12/2026): el balance del año de la caja propia del GPS, como la hoja
     «Balance» del Excel que se llevaba a mano; debajo, el arqueo de caja chica con las entregas de
     efectivo y las cuentas por cobrar. En el celular cada tabla pasa a tarjetas. --}}
<div class="container-fluid">
    @include('livewire.caja-gps._cabecera', ['titulo' => 'GPS · BALANCE DE CAJA', 'miga' => 'Apertura'])

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <x-filtros>
                        <x-filtros.campo etiqueta="Año" tipo="corto" para="gps-balance-anio">
                            <select id="gps-balance-anio" class="form-select form-select-sm" wire:model.live="anio">
                                @foreach($anios as $opcion)
                                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>
                        <x-filtros.nota>Lo cobrado y lo gastado cada mes en Ingreso y Egreso. «Ruhavik» incluye las penalidades. Toca un monto para ver su detalle.</x-filtros.nota>
                    </x-filtros>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas letra-12">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N°</th>
                                    <th>Mes</th>
                                    <th class="text-end">Ingreso S/</th>
                                    <th class="text-end">Egreso Ruhavik S/</th>
                                    <th class="text-end">Egreso Recarga S/</th>
                                    <th class="text-end">Total S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($meses as $fila)
                                    <tr wire:key="mes-{{ $fila['mes'] }}">
                                        <td class="text-center celda-indice">{{ $fila['mes'] }}</td>
                                        <td class="celda-titulo">{{ $fila['nombre'] }}</td>
                                        <td class="text-end" data-label="Ingreso S/">
                                            @can('gps.ingresos')
                                                <a href="{{ route('gps.ingresos', ['anio' => $anioVisto, 'mes' => $fila['mes']]) }}">{{ number_format($fila['ingreso'], 2) }}</a>
                                            @else
                                                {{ number_format($fila['ingreso'], 2) }}
                                            @endcan
                                        </td>
                                        @foreach(['ruhavik' => 'Egreso Ruhavik S/', 'recarga' => 'Egreso Recarga S/'] as $clave => $rotulo)
                                            <td class="text-end" data-label="{{ $rotulo }}">
                                                @can('gps.egresos')
                                                    <a href="{{ route('gps.egresos', ['anio' => $anioVisto, 'mes' => $fila['mes']]) }}">{{ number_format($fila[$clave], 2) }}</a>
                                                @else
                                                    {{ number_format($fila[$clave], 2) }}
                                                @endcan
                                            </td>
                                        @endforeach
                                        <td @class(['text-end fw-bold celda-monto', 'text-danger' => $fila['total'] < 0]) data-label="Total S/">{{ number_format($fila['total'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            {{-- En la tabla, una fila con los cuatro totales; en el celular (tarjetas), un renglón por total con su rótulo. --}}
                            <tfoot class="bg-primary">
                                @foreach(['ingreso' => 'Ingreso', 'ruhavik' => 'Egreso Ruhavik', 'recarga' => 'Egreso Recarga', 'total' => 'Total'] as $clave => $rotulo)
                                    <tr class="d-md-none">
                                        <td class="fw-bold">{{ $rotulo }} {{ $anioVisto }}</td>
                                        <td class="text-end fw-bold">{{ number_format($totales[$clave], 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="d-none d-md-table-row">
                                    <td colspan="2" class="text-end fw-bold">Total {{ $anioVisto }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['ingreso'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['ruhavik'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['recarga'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['total'], 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12 col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Arqueo de caja chica {{ $anioVisto }}</h6>

                    @if ($errors->hasAny(['arqueoFecha', 'efectivo', 'yape']))
                        <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
                            <ul class="mb-0 ps-3">
                                @foreach (['arqueoFecha', 'efectivo', 'yape'] as $campo)
                                    @error($campo) <li>{{ $message }}</li> @enderror
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form wire:submit.prevent="guardarArqueo">
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="gps-arqueo-fecha">Fecha del arqueo</label>
                            <div class="col-6">
                                <input type="text" id="gps-arqueo-fecha" autocomplete="off" class="form-control form-control-sm dates" wire:model="arqueoFecha" @disabled(! $puedeEditar)>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="gps-arqueo-efectivo">Efectivo</label>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" id="gps-arqueo-efectivo" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="efectivo" @disabled(! $puedeEditar)>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="gps-arqueo-yape">Yape</label>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" id="gps-arqueo-yape" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="yape" @disabled(! $puedeEditar)>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <span class="col-6 letra-13">Cuentas por cobrar</span>
                            <span class="col-6 text-end">{{ number_format($porCobrar, 2) }}</span>
                        </div>
                        <div class="row g-2 align-items-center mb-2 border-top pt-2">
                            <span class="col-6 fw-bold">Total de caja chica</span>
                            <span class="col-6 text-end fw-bold">{{ number_format($cajaChica, 2) }}</span>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <span class="col-6 letra-13">Utilidad acumulada {{ $anioVisto }}</span>
                            <span class="col-6 text-end">{{ number_format($totales['total'], 2) }}</span>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <span class="col-6 fw-bold">Diferencia</span>
                            <span @class(['col-6 text-end fw-bold', 'text-danger' => $diferencia < 0])>{{ number_format($diferencia, 2) }}</span>
                        </div>
                        <div class="row g-2 align-items-center mb-2 border-top pt-2">
                            <span class="col-6 letra-13">Entregas de efectivo</span>
                            <span class="col-6 text-end">{{ number_format($entregado, 2) }}</span>
                        </div>
                        <div class="row g-2 align-items-center mb-3">
                            <span class="col-6 fw-bold">Saldo disponible en caja chica</span>
                            <span @class(['col-6 text-end fw-bold', 'text-danger' => $saldoDisponible < 0])>{{ number_format($saldoDisponible, 2) }}</span>
                        </div>
                        @if($puedeEditar)
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="ti ti-device-floppy f-s-12" aria-hidden="true"></i> Guardar arqueo
                            </button>
                        @endif
                    </form>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-7">
            <div class="card shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Entregas de efectivo {{ $anioVisto }}</h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-autofit tabla-tarjetas letra-12">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N°</th>
                                    <th class="text-center">Fecha</th>
                                    <th>Entregado a</th>
                                    <th class="text-end">S/</th>
                                    <th class="text-center">Op</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($entregas as $entrega)
                                    <tr wire:key="entrega-{{ $entrega->id }}">
                                        <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                        <td class="text-center" data-label="Fecha">{{ $entrega->fecha?->format('d/m/Y') }}</td>
                                        <td class="celda-titulo celda-texto">{{ $entrega->entregado_a }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="S/">{{ number_format((float) $entrega->monto, 2) }}</td>
                                        <td class="text-center celda-acciones">
                                            @if($puedeEditar)
                                                <button type="button" class="btn btn-xs btn-outline-danger" title="Eliminar" aria-label="Eliminar" wire:click="eliminarEntrega({{ $entrega->id }})"
                                                        data-confirmar="¿Eliminar la entrega de efectivo de S/ {{ number_format((float) $entrega->monto, 2) }}?">
                                                    <i class="ti ti-trash" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="py-3 text-muted text-center celda-vacia">No hay entregas de efectivo.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Total</td>
                                    <td class="text-end fw-bold">{{ number_format($entregado, 2) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    @if($puedeEditar)
                        @if ($errors->hasAny(['entregaFecha', 'entregaA', 'entregaMonto']))
                            <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
                                <ul class="mb-0 ps-3">
                                    @foreach (['entregaFecha', 'entregaA', 'entregaMonto'] as $campo)
                                        @error($campo) <li>{{ $message }}</li> @enderror
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form wire:submit.prevent="agregarEntrega" class="row g-2 align-items-end">
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="gps-entrega-fecha">Fecha</label>
                                <input type="text" id="gps-entrega-fecha" autocomplete="off" class="form-control form-control-sm dates" wire:model="entregaFecha">
                            </div>
                            <div class="col-6 col-md-4">
                                <label class="form-label mb-1 letra-12" for="gps-entrega-a">Entregado a</label>
                                <input type="text" id="gps-entrega-a" autocomplete="off" maxlength="80" class="form-control form-control-sm" wire:model="entregaA">
                            </div>
                            <div class="col-6 col-md-2">
                                <label class="form-label mb-1 letra-12" for="gps-entrega-monto">Monto S/</label>
                                <input type="number" step="0.01" min="0" id="gps-entrega-monto" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="entregaMonto">
                            </div>
                            <div class="col-6 col-md-3">
                                <button type="submit" class="btn btn-sm btn-danger w-100">
                                    <i class="ti ti-plus f-s-12" aria-hidden="true"></i> Agregar
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>

            <div class="card shadow-sm">
                <div class="card-body">
                    <h6 class="fw-bold mb-3">Cuentas por cobrar {{ $anioVisto }}</h6>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-autofit tabla-tarjetas letra-12">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N°</th>
                                    <th>Responsable</th>
                                    <th>Descripción</th>
                                    <th class="text-center">Movimiento</th>
                                    <th class="text-center">Pago</th>
                                    <th class="text-end">S/</th>
                                    <th class="text-center">Op</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($cuentas as $cuenta)
                                    <tr wire:key="cuenta-{{ $cuenta->id }}">
                                        <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                        <td data-label="Responsable">{{ $cuenta->responsable }}</td>
                                        <td class="celda-titulo celda-texto">{{ $cuenta->descripcion }}</td>
                                        <td class="text-center" data-label="Movimiento">{{ $cuenta->fecha_movimiento?->format('d/m/Y') }}</td>
                                        <td class="text-center" data-label="Pago">{{ $cuenta->fecha_pago?->format('d/m/Y') }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="S/">{{ number_format((float) $cuenta->monto, 2) }}</td>
                                        <td class="text-center celda-acciones">
                                            @if($puedeEditar)
                                                <button type="button" class="btn btn-xs btn-outline-danger" title="Eliminar" aria-label="Eliminar" wire:click="eliminarCuenta({{ $cuenta->id }})"
                                                        data-confirmar="¿Eliminar la cuenta por cobrar «{{ $cuenta->descripcion }}» de S/ {{ number_format((float) $cuenta->monto, 2) }}?">
                                                    <i class="ti ti-trash" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="py-3 text-muted text-center celda-vacia">No hay cuentas por cobrar.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="5" class="text-end fw-bold">Total</td>
                                    <td class="text-end fw-bold">{{ number_format($porCobrar, 2) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    @if($puedeEditar)
                        @if ($errors->hasAny(['cuentaResponsable', 'cuentaDescripcion', 'cuentaFechaMovimiento', 'cuentaFechaPago', 'cuentaMonto']))
                            <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
                                <ul class="mb-0 ps-3">
                                    @foreach (['cuentaResponsable', 'cuentaDescripcion', 'cuentaFechaMovimiento', 'cuentaFechaPago', 'cuentaMonto'] as $campo)
                                        @error($campo) <li>{{ $message }}</li> @enderror
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form wire:submit.prevent="agregarCuenta" class="row g-2 align-items-end">
                            <div class="col-12 col-md-3">
                                <label class="form-label mb-1 letra-12" for="gps-cuenta-responsable">Responsable</label>
                                <input type="text" id="gps-cuenta-responsable" autocomplete="off" maxlength="80" class="form-control form-control-sm" wire:model="cuentaResponsable">
                            </div>
                            <div class="col-12 col-md-9">
                                <label class="form-label mb-1 letra-12" for="gps-cuenta-descripcion">Descripción</label>
                                <input type="text" id="gps-cuenta-descripcion" autocomplete="off" maxlength="255" class="form-control form-control-sm" wire:model="cuentaDescripcion">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="gps-cuenta-movimiento">Movimiento</label>
                                <input type="text" id="gps-cuenta-movimiento" autocomplete="off" class="form-control form-control-sm dates" wire:model="cuentaFechaMovimiento">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="gps-cuenta-pago">Pago</label>
                                <input type="text" id="gps-cuenta-pago" autocomplete="off" class="form-control form-control-sm dates" wire:model="cuentaFechaPago">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="gps-cuenta-monto">Monto S/</label>
                                <input type="number" step="0.01" min="0" id="gps-cuenta-monto" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="cuentaMonto">
                            </div>
                            <div class="col-6 col-md-3">
                                <button type="submit" class="btn btn-sm btn-danger w-100">
                                    <i class="ti ti-plus f-s-12" aria-hidden="true"></i> Agregar
                                </button>
                            </div>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
