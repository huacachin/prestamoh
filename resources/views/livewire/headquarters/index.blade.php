<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">LISTADO DE SUCURSALES</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-settings f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Configuración</span>
                    </a>
                </li>
                <li class="d-flex active">
                    <a href="#" class="f-s-14">Sucursales</a>
                </li>
            </ul>
        </div>
    </div>

    @if(session('headquarter_success'))
        <div class="alert alert-success alert-dismissible fade show py-2 mb-2" role="alert">
            {{ session('headquarter_success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('headquarter_error'))
        <div class="alert alert-danger alert-dismissible fade show py-2 mb-2" role="alert">
            {{ session('headquarter_error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se
                         dice qué lleva; cuánto mide cada cosa y cómo se acomoda lo decide la pieza (antes:
                         row my-2 > col-12 > d-flex… con la caja a width: 260px). Buscar va con el campo y
                         «Nuevo», a la derecha. --}}
                    <x-filtros>
                        <x-filtros.busqueda etiqueta="Buscar" para="sucursales-buscar">
                            <input type="search" id="sucursales-buscar" name="search" autocomplete="off"
                                   class="form-control form-control-sm"
                                   placeholder="Buscar por nombre"
                                   wire:model="search"
                                   list="hist_headquarters" data-search-history="headquarters">
                            <datalist id="hist_headquarters" wire:ignore></datalist>
                        </x-filtros.busqueda>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="$refresh" />
                        </x-filtros.acciones>

                        @can('configuracion.sucursales')
                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="nuevo" target="_blank" :href="route('settings.headquarters.create')">Nuevo</x-boton>
                            </x-filtros.acciones>
                        @endcan
                    </x-filtros>

                    <div class="table-responsive tableFixHead">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas" >
                            <thead class="bg-primary">
                            <tr>
                                <th>#</th>
                                <th>Orden</th>
                                <th>Nombre</th>
                                <th>Usuarios</th>
                                <th>Estado</th>
                                @can('configuracion.sucursales')
                                <th></th>
                                @endcan
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($headquarters as $hq)
                                <tr>
                                    <td class="celda-indice">{{ $loop->iteration }}</td>
                                    <td data-label="Orden">{{ $hq->sort_order }}</td>
                                    <td class="celda-titulo">{{ $hq->name }}</td>
                                    <td class="celda-ancha" data-label="Usuarios">{{ $hq->activeUsers->pluck('username')->implode(', ') ?: '—' }}</td>
                                    <td data-label="Estado">
                                        <span class="badge {{ $hq->status === 'active' ? 'bg-success' : 'bg-secondary' }}">
                                            {{ $hq->status === 'active' ? 'Activo' : 'Inactivo' }}
                                        </span>
                                    </td>
                                    @can('configuracion.sucursales')
                                    <td class="celda-acciones">
                                        <a href="{{ route('settings.headquarters.edit', $hq->id) }}">
                                            <i class="ti ti-edit f-s-18 text-success" style="cursor:pointer"></i>
                                        </a>
                                    </td>
                                    @endcan
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-4 text-muted">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                            <tr>
                                <td></td>
                                <td></td>
                                <td class="text-start">TOTAL</td>
                                <td></td>
                                <td colspan="2" class="num">{{ $headquarters->count() }}</td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
