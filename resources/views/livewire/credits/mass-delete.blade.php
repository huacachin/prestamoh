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
                    {{-- Filtros --}}
                    <form wire:submit.prevent="$refresh">
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-12 col-md-5">
                                <label class="form-label mb-0 small"><b>BUSCAR X</b></label>
                                <div class="d-flex flex-wrap gap-3 mb-1">
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model="tipo" value="1" id="tipoCodigo">
                                        <label class="form-check-label small" for="tipoCodigo">Código</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model="tipo" value="2" id="tipoAsesor">
                                        <label class="form-check-label small" for="tipoAsesor">Asesor</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model="tipo" value="3" id="tipoUsuario">
                                        <label class="form-check-label small" for="tipoUsuario">Usuario</label>
                                    </div>
                                </div>
                                <input type="text" name="compra" autocomplete="off" class="form-control form-control-sm"
                                       wire:model="compra"
                                       placeholder="Ingrese el texto a buscar"
       list="hist_mass_delete" data-search-history="mass_delete">
<datalist id="hist_mass_delete" wire:ignore></datalist>
                            </div>

                            <div class="col-6 col-md-2">
                                <label class="form-label mb-0 small"><b>Fecha Inicio</b></label>
                                <input type="text" name="fei" autocomplete="off" class="form-control form-control-sm dates" wire:model="fei">
                            </div>

                            <div class="col-6 col-md-2">
                                <label class="form-label mb-0 small"><b>Fecha Fin</b></label>
                                <input type="text" name="fef" autocomplete="off" class="form-control form-control-sm dates" wire:model="fef">
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="ti ti-search f-s-12"></i> Buscar
                            </button>
                            <a href="{{ route('exports.credits.mass-deletions', ['tipo' => $tipo, 'buscar' => $compra, 'desde' => $fei, 'hasta' => $fef]) }}"
                               class="btn btn-sm btn-success">
                                <i class="ti ti-file-spreadsheet f-s-12"></i> Excel
                            </a>
                        </div>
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
