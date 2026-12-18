{{-- Área Legal · Apertura de Caja (18/12/2026, Antony: «que sea balance»): el balance del año de la caja
     propia del área, como la hoja «Balance» del Excel que llevaban a mano; debajo, el arqueo de caja
     chica y las cuentas por cobrar. En el celular cada tabla pasa a tarjetas. --}}
<div class="container-fluid">
    @include('livewire.area-legal._cabecera', ['titulo' => 'ÁREA LEGAL · BALANCE DE CAJA', 'miga' => 'Apertura'])

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <x-filtros>
                        <x-filtros.campo etiqueta="Año" tipo="corto" para="legal-balance-anio">
                            <select id="legal-balance-anio" class="form-select form-select-sm" wire:model.live="anio">
                                @foreach($anios as $opcion)
                                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                                @endforeach
                            </select>
                        </x-filtros.campo>
                        <x-filtros.nota>Lo cobrado y lo gastado cada mes en Ingreso y Egreso. Toca un monto para ver sus renglones.</x-filtros.nota>
                    </x-filtros>

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas letra-12">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N°</th>
                                    <th>Mes</th>
                                    <th class="text-end">Ingreso S/</th>
                                    <th class="text-end">Egreso S/</th>
                                    <th class="text-end">Total S/</th>
                                    <th class="text-end">Garantías S/</th>
                                    <th class="text-end">Cancelados S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($meses as $fila)
                                    <tr wire:key="mes-{{ $fila['mes'] }}">
                                        <td class="text-center celda-indice">{{ $fila['mes'] }}</td>
                                        <td class="celda-titulo">{{ $fila['nombre'] }}</td>
                                        <td class="text-end" data-label="Ingreso S/">
                                            @can('legal.ingresos')
                                                <a href="{{ route('legal.ingresos', ['anio' => $anioVisto, 'mes' => $fila['mes']]) }}">{{ number_format($fila['ingreso'], 2) }}</a>
                                            @else
                                                {{ number_format($fila['ingreso'], 2) }}
                                            @endcan
                                        </td>
                                        <td class="text-end" data-label="Egreso S/">
                                            @can('legal.egresos')
                                                <a href="{{ route('legal.egresos', ['anio' => $anioVisto, 'mes' => $fila['mes']]) }}">{{ number_format($fila['egreso'], 2) }}</a>
                                            @else
                                                {{ number_format($fila['egreso'], 2) }}
                                            @endcan
                                        </td>
                                        <td @class(['text-end fw-bold celda-monto', 'text-danger' => $fila['total'] < 0]) data-label="Total S/">{{ number_format($fila['total'], 2) }}</td>
                                        <td class="text-end" data-label="Garantías S/">{{ number_format($fila['garantias'], 2) }}</td>
                                        <td class="text-end" data-label="Cancelados S/">{{ number_format($fila['cancelados'], 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            {{-- En la tabla, una fila con los cinco totales; en el celular (tarjetas), un renglón por total con su rótulo. --}}
                            <tfoot class="bg-primary">
                                @foreach(['ingreso' => 'Ingreso', 'egreso' => 'Egreso', 'total' => 'Total', 'garantias' => 'Garantías', 'cancelados' => 'Cancelados'] as $clave => $rotulo)
                                    <tr class="d-md-none">
                                        <td class="fw-bold">{{ $rotulo }} {{ $anioVisto }}</td>
                                        <td class="text-end fw-bold">{{ number_format($totales[$clave], 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="d-none d-md-table-row">
                                    <td colspan="2" class="text-end fw-bold">Total {{ $anioVisto }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['ingreso'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['egreso'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['total'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['garantias'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['cancelados'], 2) }}</td>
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

                    @if ($errors->hasAny(['arqueoFecha', 'efectivo', 'yape', 'pendienteEntregar']))
                        <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
                            <ul class="mb-0 ps-3">
                                @foreach (['arqueoFecha', 'efectivo', 'yape', 'pendienteEntregar'] as $campo)
                                    @error($campo) <li>{{ $message }}</li> @enderror
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form wire:submit.prevent="guardarArqueo">
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="legal-arqueo-fecha">Fecha del arqueo</label>
                            <div class="col-6">
                                <input type="text" id="legal-arqueo-fecha" autocomplete="off" class="form-control form-control-sm dates" wire:model="arqueoFecha" @disabled(! $puedeEditar)>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="legal-arqueo-efectivo">Efectivo</label>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" id="legal-arqueo-efectivo" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="efectivo" @disabled(! $puedeEditar)>
                            </div>
                        </div>
                        <div class="row g-2 align-items-center mb-2">
                            <label class="col-6 mb-0 fw-normal letra-13" for="legal-arqueo-yape">Yape</label>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" id="legal-arqueo-yape" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="yape" @disabled(! $puedeEditar)>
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
                        <div class="row g-2 align-items-center mb-3">
                            <label class="col-6 mb-0 fw-normal letra-13" for="legal-arqueo-pendiente">Pendiente de entregar</label>
                            <div class="col-6">
                                <input type="number" step="0.01" min="0" id="legal-arqueo-pendiente" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="pendienteEntregar" @disabled(! $puedeEditar)>
                            </div>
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
                                <label class="form-label mb-1 letra-12" for="legal-cuenta-responsable">Responsable</label>
                                <input type="text" id="legal-cuenta-responsable" autocomplete="off" maxlength="80" class="form-control form-control-sm" wire:model="cuentaResponsable">
                            </div>
                            <div class="col-12 col-md-9">
                                <label class="form-label mb-1 letra-12" for="legal-cuenta-descripcion">Descripción</label>
                                <input type="text" id="legal-cuenta-descripcion" autocomplete="off" maxlength="255" class="form-control form-control-sm" wire:model="cuentaDescripcion">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="legal-cuenta-movimiento">Movimiento</label>
                                <input type="text" id="legal-cuenta-movimiento" autocomplete="off" class="form-control form-control-sm dates" wire:model="cuentaFechaMovimiento">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="legal-cuenta-pago">Pago</label>
                                <input type="text" id="legal-cuenta-pago" autocomplete="off" class="form-control form-control-sm dates" wire:model="cuentaFechaPago">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label mb-1 letra-12" for="legal-cuenta-monto">Monto S/</label>
                                <input type="number" step="0.01" min="0" id="legal-cuenta-monto" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end" wire:model="cuentaMonto">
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
