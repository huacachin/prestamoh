{{-- GPS · Egreso (18/12/2026): lo gastado en el mes por la caja propia del GPS. Arriba, los renglones con
     sus dos rubros (Ruhavik y Penalidad); debajo, el tercer rubro: las recargas de SIM, equipo por equipo,
     como la hoja «Recarga» del Excel. En el celular cada renglón y cada equipo es una tarjeta. --}}
<div class="container-fluid"
     x-data
     x-on:gps-formulario.window="setTimeout(() => document.getElementById('gps-formulario')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)"
     x-on:gps-equipo.window="setTimeout(() => document.getElementById('gps-equipo')?.scrollIntoView({ behavior: 'smooth', block: 'center' }), 60)">
    @include('livewire.caja-gps._cabecera', ['titulo' => 'GPS · EGRESOS', 'miga' => 'Egreso'])

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            @include('livewire.caja-gps._filtros')

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank" :href="route('gps.excel', ['anio' => $anio, 'mes' => $mes])" />
                                <x-scroll-bottom-btn />
                                @can('gps.egresos')
                                    <x-boton accion="nuevo" wire:click="nuevo">Agregar egreso</x-boton>
                                @endcan
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    {{-- El egreso del mes de un vistazo: sus tres rubros y el total. --}}
                    <div class="row g-2 mb-3 letra-13">
                        @foreach(['Ruhavik' => $totales['ruhavik'], 'Penalidad' => $totales['penalidad'], 'Recargas de SIM' => $totales['recarga']] as $rotulo => $monto)
                            <div class="col-6 col-md-3">
                                <div class="border rounded px-2 py-1 d-flex justify-content-between">
                                    <span>{{ $rotulo }}</span>
                                    <span class="fw-bold">{{ number_format($monto, 2) }}</span>
                                </div>
                            </div>
                        @endforeach
                        <div class="col-6 col-md-3">
                            <div class="border rounded px-2 py-1 d-flex justify-content-between fondo-crema">
                                <span class="fw-bold">Egreso de {{ $nombreDelMes }}</span>
                                <span class="fw-bold">{{ number_format($total, 2) }}</span>
                            </div>
                        </div>
                    </div>

                    @if($formularioAbierto)
                        @include('livewire.caja-gps._formulario')
                    @endif

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-tarjetas letra-11">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">Op</th>
                                    <th class="text-center">N°</th>
                                    <th class="text-center">Fecha</th>
                                    <th class="text-center">Usuario</th>
                                    <th class="text-center">Placa</th>
                                    <th>Descripción</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center">Cód.</th>
                                    <th>Nombre</th>
                                    <th class="text-end">Ruhavik</th>
                                    <th class="text-end">Penalidad</th>
                                    <th class="text-end">Egreso S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($renglones as $renglon)
                                    <tr wire:key="renglon-{{ $renglon->id }}">
                                        <td class="text-center celda-acciones">
                                            @can('gps.egresos')
                                                <button type="button" class="btn btn-xs btn-outline-primary" title="Editar" aria-label="Editar" wire:click="editar({{ $renglon->id }})">
                                                    <i class="ti ti-edit" aria-hidden="true"></i>
                                                </button>
                                            @endcan
                                        </td>
                                        <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                        <td class="text-center" data-label="Fecha">{{ $renglon->fecha->format('d/m/Y') }}</td>
                                        <td class="text-center" data-label="Usuario">{{ $renglon->usuario }}</td>
                                        <td class="text-center text-wrap" data-label="Placa">{{ $renglon->placa }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => ! $renglon->cliente_nombre, 'celda-ancha' => (bool) $renglon->cliente_nombre]) data-label="Descripción">{{ $renglon->descripcion }}</td>
                                        <td class="text-center" data-label="Exp.">{{ $renglon->expediente }}</td>
                                        <td class="text-center" data-label="Cód.">{{ $renglon->codigo }}</td>
                                        <td @class(['celda-texto', 'celda-titulo' => (bool) $renglon->cliente_nombre]) data-label="Nombre">{{ $renglon->cliente_nombre }}</td>
                                        <td class="text-end" data-label="Ruhavik">{{ (float) $renglon->egreso_ruhavik > 0 ? number_format((float) $renglon->egreso_ruhavik, 2) : '' }}</td>
                                        <td class="text-end" data-label="Penalidad">{{ (float) $renglon->egreso_penalidad > 0 ? number_format((float) $renglon->egreso_penalidad, 2) : '' }}</td>
                                        <td class="text-end fw-bold celda-monto" data-label="Egreso S/">{{ number_format($renglon->totalEgreso(), 2) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="12" class="py-4 text-muted text-center celda-vacia">No hay egresos anotados por renglón en {{ $nombreDelMes }}.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                            {{-- En la tabla, una fila con el total de cada rubro; en el celular (tarjetas), un renglón por rubro con su rótulo. --}}
                            <tfoot class="bg-primary">
                                @foreach(['Ruhavik' => $totales['ruhavik'], 'Penalidad' => $totales['penalidad'], 'Renglones de '.$nombreDelMes => $totales['ruhavik'] + $totales['penalidad']] as $rotulo => $monto)
                                    <tr class="d-md-none">
                                        <td class="fw-bold">{{ $rotulo }}</td>
                                        <td class="text-end fw-bold">{{ number_format($monto, 2) }}</td>
                                    </tr>
                                @endforeach
                                <tr class="d-none d-md-table-row">
                                    <td colspan="9" class="text-end fw-bold">Renglones de {{ $nombreDelMes }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['ruhavik'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['penalidad'], 2) }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['ruhavik'] + $totales['penalidad'], 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                        <div>
                            <h6 class="fw-bold mb-0">Recargas de SIM de {{ $nombreDelMes }}</h6>
                            <div class="text-muted letra-12">Lo recargado a cada equipo en el mes. Escribe el monto en su fila; en blanco, el equipo no se recargó.</div>
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            @if($deBaja > 0)
                                <div class="form-check mb-0 letra-12">
                                    <input type="checkbox" class="form-check-input" id="gps-ver-bajas" wire:model.live="verBajas">
                                    <label class="form-check-label" for="gps-ver-bajas">Ver los dados de baja ({{ $deBaja }})</label>
                                </div>
                            @endif
                            @can('gps.egresos')
                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="nuevoEquipo">
                                    <i class="ti ti-plus f-s-12" aria-hidden="true"></i> Agregar equipo
                                </button>
                            @endcan
                        </div>
                    </div>

                    @if($equipoAbierto)
                        <form wire:submit.prevent="guardarEquipo" class="border rounded p-3 mb-3" id="gps-equipo">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h6 class="mb-0 fw-bold">{{ $equipoEditando ? 'Editar equipo' : 'Nuevo equipo' }}</h6>
                                <button type="button" class="btn-close" aria-label="Cerrar" wire:click="cerrarEquipo"></button>
                            </div>

                            @if ($errors->hasAny(['equipoPlaca', 'equipoExpediente', 'equipoInstalacion', 'equipoOperador', 'equipoNumero', 'equipoModalidad']))
                                <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
                                    <ul class="mb-0 ps-3">
                                        @foreach (['equipoPlaca', 'equipoExpediente', 'equipoInstalacion', 'equipoOperador', 'equipoNumero', 'equipoModalidad'] as $campo)
                                            @error($campo) <li>{{ $message }}</li> @enderror
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="row g-2">
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-placa">Placa</label>
                                    <input type="text" id="gps-e-placa" autocomplete="off" maxlength="40" class="form-control form-control-sm text-uppercase @error('equipoPlaca') is-invalid @enderror" wire:model="equipoPlaca">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-expediente">Exp.</label>
                                    <input type="text" id="gps-e-expediente" autocomplete="off" maxlength="20" class="form-control form-control-sm" wire:model="equipoExpediente">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-instalacion">F. instalación</label>
                                    <input type="text" id="gps-e-instalacion" autocomplete="off" class="form-control form-control-sm dates @error('equipoInstalacion') is-invalid @enderror" wire:model="equipoInstalacion">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-operador">SIM</label>
                                    <input type="text" id="gps-e-operador" autocomplete="off" maxlength="30" list="gps-operadores" placeholder="CLARO, ENTEL…" class="form-control form-control-sm text-uppercase" wire:model="equipoOperador">
                                    <datalist id="gps-operadores">
                                        @foreach($operadores as $operador)
                                            <option value="{{ $operador }}"></option>
                                        @endforeach
                                    </datalist>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-numero">Número</label>
                                    <input type="text" id="gps-e-numero" autocomplete="off" maxlength="30" class="form-control form-control-sm" wire:model="equipoNumero">
                                </div>
                                <div class="col-6 col-md-2">
                                    <label class="form-label mb-1 letra-12" for="gps-e-modalidad">Lista de recarga</label>
                                    <select id="gps-e-modalidad" class="form-select form-select-sm" wire:model="equipoModalidad">
                                        @foreach($modalidades as $clave => $nombre)
                                            <option value="{{ $clave }}">{{ $nombre }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-3 mt-2 letra-13">
                                <div class="form-check mb-0">
                                    <input type="checkbox" class="form-check-input" id="gps-e-activo" wire:model="equipoActivo">
                                    <label class="form-check-label" for="gps-e-activo">Activo (se sigue recargando)</label>
                                </div>
                                <div class="form-check mb-0">
                                    <input type="checkbox" class="form-check-input" id="gps-e-cuenta" wire:model="equipoCuentaEnCaja">
                                    <label class="form-check-label" for="gps-e-cuenta">Sus recargas salen de esta caja</label>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mt-3">
                                <button type="submit" class="btn btn-sm btn-primary">
                                    <i class="ti ti-device-floppy f-s-12" aria-hidden="true"></i> Guardar
                                </button>
                                <button type="button" class="btn btn-sm btn-secondary" wire:click="cerrarEquipo">Cancelar</button>
                                @if($equipoEditando)
                                    <button type="button" class="btn btn-sm btn-outline-danger ms-auto" wire:click="eliminarEquipo({{ $equipoEditando }})"
                                            data-confirmar="¿Eliminar este equipo de la lista de recargas? Solo se puede si no tiene recargas anotadas.">
                                        <i class="ti ti-trash" aria-hidden="true"></i> Eliminar
                                    </button>
                                @endif
                            </div>
                        </form>
                    @endif

                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-fija-1 tabla-tarjetas letra-11">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">Op</th>
                                    <th class="text-center">N°</th>
                                    <th class="text-center">Placa</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center">F. instalación</th>
                                    <th class="text-center">SIM</th>
                                    <th class="text-center">Número</th>
                                    <th class="text-center">Recarga S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($modalidades as $clave => $nombre)
                                    @continue(! $equipos->has($clave))
                                    @php $delGrupo = $equipos->get($clave); @endphp
                                    <tr wire:key="grupo-{{ $clave }}" class="table-warning">
                                        <td colspan="8" class="fw-bold celda-ancha">
                                            <span class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                <span>Recarga {{ mb_strtolower($nombre) }} · {{ $delGrupo->count() }} equipo(s) · S/ {{ number_format((float) $delGrupo->where('cuenta_en_caja', true)->sum('recargado'), 2) }}</span>
                                                @can('gps.egresos')
                                                    @if($clave !== 'semanal')
                                                        <button type="button" class="btn btn-xs btn-outline-primary" wire:click="recargarLosQueFaltan('{{ $clave }}')"
                                                                data-confirmar="¿Anotar S/ {{ number_format($montoUsual, 2) }} a cada equipo activo de la lista {{ mb_strtolower($nombre) }} que todavía no tiene recarga en {{ $nombreDelMes }}?">
                                                            <i class="ti ti-checks" aria-hidden="true"></i> Anotar S/ {{ number_format($montoUsual, 2) }} a los que faltan
                                                        </button>
                                                    @endif
                                                @endcan
                                            </span>
                                        </td>
                                    </tr>
                                    @foreach($delGrupo as $equipo)
                                        <tr wire:key="equipo-{{ $equipo->id }}">
                                            <td class="text-center celda-acciones">
                                                @can('gps.egresos')
                                                    <button type="button" class="btn btn-xs btn-outline-primary" title="Editar" aria-label="Editar" wire:click="editarEquipo({{ $equipo->id }})">
                                                        <i class="ti ti-edit" aria-hidden="true"></i>
                                                    </button>
                                                @endcan
                                            </td>
                                            <td class="text-center celda-indice">{{ $loop->iteration }}</td>
                                            <td class="text-center celda-titulo">
                                                {{ $equipo->placa }}
                                                @unless($equipo->activo) <span class="badge text-bg-secondary">de baja</span> @endunless
                                                @unless($equipo->cuenta_en_caja) <span class="badge text-bg-warning">no sale de la caja</span> @endunless
                                            </td>
                                            <td class="text-center" data-label="Exp.">{{ $equipo->expediente }}</td>
                                            <td class="text-center" data-label="F. instalación">{{ $equipo->fecha_instalacion?->format('d/m/Y') }}</td>
                                            <td class="text-center" data-label="SIM">{{ $equipo->operador }}</td>
                                            <td class="text-center" data-label="Número">{{ $equipo->numero }}</td>
                                            <td class="text-center celda-monto" data-label="Recarga S/">
                                                @can('gps.egresos')
                                                    <input type="number" step="0.01" min="0" autocomplete="off" placeholder="—" aria-label="Recarga de {{ $equipo->placa }}"
                                                           class="form-control form-control-sm text-end ancho-100 d-inline-block"
                                                           value="{{ (float) $equipo->recargado > 0 ? number_format((float) $equipo->recargado, 2, '.', '') : '' }}"
                                                           x-on:change="$wire.anotarRecarga({{ $equipo->id }}, $event.target.value)">
                                                @else
                                                    {{ (float) $equipo->recargado > 0 ? number_format((float) $equipo->recargado, 2) : '' }}
                                                @endcan
                                            </td>
                                        </tr>
                                    @endforeach
                                @endforeach
                                @unless($hayEquipos)
                                    <tr>
                                        <td colspan="8" class="py-4 text-muted text-center celda-vacia">No hay equipos para recargar en {{ $nombreDelMes }}.</td>
                                    </tr>
                                @endunless
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="7" class="text-end fw-bold">Recargas de {{ $nombreDelMes }}</td>
                                    <td class="text-end fw-bold">{{ number_format($totales['recarga'], 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <span id="final"></span>
</div>
