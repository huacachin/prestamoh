<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">ELIMINAR MASIVO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-file-text f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Registro</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Eliminar Masivo</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>, la misma de
                         Ingresos. Aquí solo se dice qué campos y botones lleva; cuánto mide cada uno, cómo se
                         acomodan y cómo se ven lo decide la pieza según el espacio (antes: row g-2 con col-12
                         col-md-5 y col-6 col-md-2, los radios «BUSCAR X» escritos uno por uno y los botones en
                         una fila aparte). Buscar va con los campos; el Excel, a la derecha. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.buscar-por id="masivo-tipo" wire:model="tipo"
                                                  :opciones="[1 => 'Código', 2 => 'Asesor', 3 => 'Usuario']">
                                <input type="text" name="compra" autocomplete="off" class="form-control form-control-sm"
                                       wire:model="compra"
                                       placeholder="Ingrese el texto a buscar"
                                       list="hist_mass_delete" data-search-history="mass_delete">
                                <datalist id="hist_mass_delete" wire:ignore></datalist>
                            </x-filtros.buscar-por>

                            <x-filtros.rango para="masivo-fei">
                                <x-slot:desde>
                                    <input type="text" id="masivo-fei" name="fei" autocomplete="off" aria-label="Desde" placeholder="Desde" class="form-control form-control-sm dates" wire:model="fei">
                                </x-slot:desde>
                                <x-slot:hasta>
                                    <input type="text" id="masivo-fef" name="fef" autocomplete="off" aria-label="Hasta" placeholder="Hasta" class="form-control form-control-sm dates" wire:model="fef">
                                </x-slot:hasta>
                            </x-filtros.rango>

                            <x-filtros.acciones>
                                <x-boton accion="buscar" type="submit" />
                            </x-filtros.acciones>

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel"
                                         :href="route('exports.credits.mass-deletions', ['tipo' => $tipo, 'buscar' => $compra, 'desde' => $fei, 'hasta' => $fef])" />
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    @php
                        $hoy = now()->format('Y-m-d');
                        $puedeEditarHistorico = auth()->user()->can('caja.editar-historico');
                    @endphp

                    {{-- Una sola tabla: por debajo de 768 px cada fila es una tarjeta (tabla-tarjetas, estilos de la base) --}}
                    @include('livewire.partials._tope-filas')
                    <div class="table-responsive">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas" style="font-size: 11px;">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center" width="50">Op</th>
                                    <th class="text-center" width="50">N°</th>
                                    <th class="text-center" width="100">Fecha</th>
                                    <th class="text-center" width="80">Hora</th>
                                    <th class="text-center">Usuario</th>
                                    <th class="text-center">Asesor</th>
                                    <th class="text-center" width="220">Cliente</th>
                                    <th class="text-center" width="100">Código</th>
                                    <th class="text-end" width="100">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($records as $record)
                                @php
                                    $canEdit = $puedeEditarHistorico || ($record->date && $record->date->format('Y-m-d') === $hoy);
                                @endphp
                                <tr onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=''">
                                    {{-- Sin permiso de editar la celda queda vacía del todo (:empty), sin un renglón de acciones en blanco en la tarjeta --}}
                                    <td class="text-center celda-acciones" data-label="Op">@if($canEdit)<a href="{{ route('credits.mass-delete.edit', $record->id) }}" title="Ver detalle y modificar"><i class="ti ti-edit f-s-16 text-primary"></i></a>@endif</td>
                                    <td class="text-center celda-indice" data-label="N°">{{ $loop->iteration }}</td>
                                    <td class="text-center" data-label="Fecha">{{ $record->date?->format('d/m/Y') }}</td>
                                    <td class="text-center" data-label="Hora">{{ $record->time }}</td>
                                    <td data-label="Usuario">{{ \App\Support\Usernames::de($record->performed_by ?? $record->user) }}</td>
                                    <td data-label="Asesor">{{ \App\Support\Usernames::de($record->advisor) }}</td>
                                    <td class="celda-texto celda-titulo" data-label="Cliente">{{ trim($record->credit?->client?->apellido_pat . ' ' . $record->credit?->client?->apellido_mat . ' ' . $record->credit?->client?->nombre) }}</td>
                                    <td class="text-center" data-label="Código">
                                        @if($record->credit_id)
                                            <a href="{{ route('credits.show', $record->credit_id) }}">
                                                #{{ $record->credit_id }}
                                            </a>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold celda-monto" data-label="Total">{{ number_format($record->amount, 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-4 text-muted text-center celda-vacia">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="8" class="text-end fw-bold">TOTAL:</td>
                                    <td class="text-end fw-bold">{{ number_format($totalSum, 2) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
