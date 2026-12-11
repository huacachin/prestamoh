<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">LISTADO GENERAL DE USUARIOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-settings f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Configuración</span></a>
                </li>
                <li class="d-flex active"><a href="#" class="f-s-14">Usuarios</a></li>
            </ul>
        </div>
    </div>

    @if(session('user_success'))
        <div class="alert alert-success alert-dismissible fade show py-2 mb-2" role="alert">
            {{ session('user_success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se
                         dice qué lleva; cuánto mide cada cosa y cómo se acomoda lo decide la pieza (antes:
                         row my-2 > col-12 > d-flex flex-wrap… con flex: 1 1 200px; max-width: 260px en la
                         caja y width: 140px en la lista). Buscar va con los campos y «Nuevo», a la derecha. --}}
                    {{-- 11/12/2026 (responsive): la barra envuelve en vez de desplazarse de
                         lado (en el celular el select quedaba cortado). --}}
                    <x-filtros>
                        <x-filtros.busqueda etiqueta="Buscar" para="usuarios-buscar">
                            <input type="search" id="usuarios-buscar" class="form-control form-control-sm"
                                   placeholder="Buscar..." wire:model="search" name="search" autocomplete="off"
                                   list="hist_users" data-search-history="users">
                            <datalist id="hist_users" wire:ignore></datalist>
                        </x-filtros.busqueda>

                        <x-filtros.campo etiqueta="Estado" tipo="corto" para="usuarios-estado">
                            <select id="usuarios-estado" class="form-select form-select-sm" wire:model.live="estado">
                                <option value="active">Activos</option>
                                <option value="inactive">Cesados</option>
                                <option value="all">Todos</option>
                            </select>
                        </x-filtros.campo>

                        <x-filtros.acciones>
                            <x-boton accion="buscar" wire:click="$refresh" />
                        </x-filtros.acciones>

                        @can('configuracion.usuarios')
                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="nuevo" target="_blank" :href="route('settings.users.create')">Nuevo</x-boton>
                            </x-filtros.acciones>
                        @endcan
                    </x-filtros>

                    <div class="table-responsive tableFixHead">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-tarjetas" >
                            <thead class="bg-primary">
                            <tr>
                                <th>#</th>
                                <th>Nombres</th>
                                <th>Usuario</th>
                                <th>Teléfono</th>
                                <th>Sede</th>
                                <th>Rol</th>
                                <th>Permisos</th>
                                <th>Estado</th>
                                <th></th>
                            </tr>
                            </thead>
                            <tbody>
                            @forelse($users as $user)
                                <tr>
                                    <td class="celda-indice">{{ $loop->iteration }}</td>
                                    <td class="celda-titulo">{{ $user->name }}</td>
                                    <td data-label="Usuario">{{ $user->username }}</td>
                                    <td data-label="Teléfono">{{ $user->phone ?: '—' }}</td>
                                    <td data-label="Sede">{{ $user->headquarter?->name ?: '—' }}</td>
                                    <td data-label="Rol">{{ optional($user->roles->first())->name ?: '—' }}</td>
                                    <td class="text-nowrap celda-ancha" data-label="Permisos">
                                        {{-- 16/10 (Antony): antes salía la cuenta de permisos DIRECTOS (los checks de módulos),
                                             igual para todos (27). Ahora: permisos efectivos del rol (+ directos finos) y,
                                             aparte, los módulos del menú que ve. --}}
                                        <span class="badge bg-dark" title="Permisos efectivos: los del rol más los directos">{{ $user->getAllPermissions()->count() }} permisos</span>
                                        <span class="badge bg-secondary" title="Módulos del menú que ve (checks de Permisos; el director los ve todos)">{{ \App\Support\PermisosVista::modulosQueVe($user) }} módulos</span>
                                    </td>
                                    <td data-label="Estado">
                                        @if($user->status === 'active')
                                            <span class="badge bg-success">Activo</span>
                                        @else
                                            <span class="badge bg-warning text-dark">Cesado</span>
                                        @endif
                                    </td>
                                    <td class="text-nowrap celda-acciones">
                                        @can('configuracion.usuarios')
                                        <a class="btn btn-sm btn-outline-success me-1" title="Editar datos"
                                           href="{{ route('settings.users.edit', $user->id) }}">
                                            <i class="ti ti-edit"></i>
                                        </a>
                                        <a class="btn btn-sm btn-outline-dark" title="Permisos"
                                           href="{{ route('settings.users.perms', $user->id) }}" target="_blank">
                                            <i class="ti ti-shield-lock"></i>
                                        </a>
                                        @if($user->status === 'active')
                                            @if(!$user->hasRole('director'))
                                            <button class="btn btn-sm btn-outline-danger ms-1" title="Desactivar"
                                                    wire:click="questionDelete({{ $user->id }})" @creadoEl($user)>
                                                <i class="ti ti-trash"></i>
                                            </button>
                                            @endif
                                        @else
                                            <button class="btn btn-sm btn-outline-success ms-1" title="Re-activar"
                                                    wire:click="reactivate({{ $user->id }})">
                                                <i class="ti ti-refresh"></i>
                                            </button>
                                        @endif
                                        @endcan
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-4 text-muted">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                            <tr>
                                <td></td>
                                <td>TOTAL USUARIOS</td>
                                <td colspan="5"></td>
                                <td>{{ $users->count() }}</td>
                                <td></td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
