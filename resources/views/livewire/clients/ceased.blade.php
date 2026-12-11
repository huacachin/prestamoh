<div class="container-fluid" x-data x-init="if (window.matchMedia('(max-width: 767.98px)').matches) $wire.set('movil', true)">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">CLIENTES CESADOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-file-text f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Registro</span></a>
                </li>
                <li class="d-flex active"><a href="#" class="f-s-14">Cliente Cesados</a></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>, con la misma
                         estructura que el listado de clientes (clients/index). Aquí solo se dice qué campos y
                         botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo decide la pieza
                         (antes: row g-2 con cinco col-6 col-md-4 col-lg y, debajo, un d-flex flex-wrap gap-2
                         con los botones). Buscar va con los campos; lo que actúa sobre la tabla (Excel, ir al
                         final), a la derecha. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.campo etiqueta="Expediente" tipo="medio" para="cesados-expediente">
                                <input type="text" id="cesados-expediente" class="form-control form-control-sm"
                                       wire:model="nexpediente" name="nexpediente" autocomplete="off" placeholder="Numero Expediente">
                            </x-filtros.campo>
                            <x-filtros.campo etiqueta="DNI" tipo="medio" para="cesados-documento">
                                <input type="text" id="cesados-documento" class="form-control form-control-sm"
                                       wire:model="documento" name="documento" autocomplete="off" placeholder="DNI">
                            </x-filtros.campo>
                            <x-filtros.busqueda etiqueta="Nombre" para="cesados-nombre">
                                <input type="text" id="cesados-nombre" class="form-control form-control-sm"
                                       wire:model="nombre" name="nombre" autocomplete="off" placeholder="Nombres">
                            </x-filtros.busqueda>
                            <x-filtros.campo etiqueta="T.Credito" tipo="medio" para="cesados-ruta">
                                <input type="text" id="cesados-ruta" class="form-control form-control-sm"
                                       wire:model="ruta" name="ruta" autocomplete="off" placeholder="Ruta">
                            </x-filtros.campo>
                            <x-filtros.campo etiqueta="Asesor" tipo="medio" para="cesados-asesor">
                                <select id="cesados-asesor" class="form-select form-select-sm" wire:model="ejecutivo">
                                    <option value="">Todos</option>
                                    <option value="Ninguno">Sin Asesor</option>
                                    @foreach($asesores as $asesor)
                                        <option value="{{ $asesor->id }}">{{ $asesor->name }}</option>
                                    @endforeach
                                </select>
                            </x-filtros.campo>

                            <x-filtros.acciones>
                                <x-boton accion="buscar" type="submit" />
                            </x-filtros.acciones>

                            <x-filtros.acciones lado="derecha">
                                <x-boton accion="excel" target="_blank"
                                         :href="route('exports.clients').'?nexpediente='.$nexpediente.'&documento='.$documento.'&nombre='.$nombre.'&ruta='.$ruta.'&ejecutivo='.$ejecutivo.'&status=inactive'" />
                                <x-scroll-bottom-btn />
                            </x-filtros.acciones>
                        </x-filtros>
                    </form>

                    {{-- Tabla Desktop / Cards Mobile: solo se renderiza la que se ve
                         ($movil lo fija Alpine al cargar). El paginador va arriba Y abajo,
                         y al cambiar de página se vuelve al inicio de la lista (data-lista),
                         no de la página entera. --}}
                    <div data-lista>
                    @if($clients->hasPages())
                        <div class="mb-2">
                            {{ $clients->links() }}
                        </div>
                    @endif
                    @unless($movil)
                    <div class="table-responsive d-none d-md-block">
                        <table class="table table-bordered table-striped table-hover table-autofit tabla-cesados" style="font-size: 11px; --celda-texto-min: 8.5rem;">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N&deg;</th>
                                    <th class="text-center">Fecha</th>
                                    <th class="text-center">Usuario</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center celda-texto cesados-nombre">Apellidos y Nombres</th>
                                    <th class="text-center">DNI</th>
                                    <th class="text-center">Movil</th>
                                    <th class="text-center">T.Credito</th>
                                    <th class="text-center">Giro</th>
                                    <th class="text-center">Asesor</th>
                                    <th class="text-center" colspan="3">Opciones</th>
                                    <th class="text-center">C.</th>
                                    <th class="text-center">N.</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($clients as $client)
                                @php
                                    $hasCredit = isset($clientsWithCredit[$client->id]);
                                    $textColor = $hasCredit ? 'inherit' : '#dc3545';
                                @endphp
                                <tr style="color: {{ $textColor }};"
                                    onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=''">
                                    <td class="text-center" style="color: inherit;">{{ $loop->iteration }}</td>
                                    <td class="text-center" style="color: inherit;">{{ $client->fecha_registro?->format('Y-m-d') }}</td>
                                    <td class="text-center" style="color: inherit;">{{ $client->usuario }}</td>
                                    <td class="text-center" style="color: inherit;">{{ $client->expediente }}</td>
                                    <td class="celda-texto cesados-nombre" style="color: inherit;">
                                        <a href="{{ route('clients.edit', $client->id) }}" style="color: black; text-decoration: none;">
                                            {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                        </a>
                                    </td>
                                    <td style="color: inherit;">
                                        <a href="{{ route('credits.create', $client->id) }}" style="color: inherit; text-decoration: none;">
                                            {{ $client->documento }}
                                        </a>
                                    </td>
                                    <td style="color: inherit;">{{ $client->celular1 }}</td>
                                    <td class="text-center celda-texto texto-balanceado" style="color: inherit;">{{ $client->zona }}</td>
                                    <td class="text-center" style="color: inherit;">{{ $client->giro }}</td>
                                    <td class="text-center" style="color: inherit;">{{ $client->asesor?->username ?? $client->asesor?->name }}</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('clients.show', $client->id) }}" target="_blank"
                                           class="btn btn-xs btn-primary" style="padding: 2px 8px; font-size: 10px;">
                                            Prestamo
                                        </a>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('clients.show', $client->id) }}"
                                           class="btn btn-xs {{ ($client->avales_count ?? 0) > 0 ? 'btn-primary' : 'btn-danger' }}" style="padding: 2px 8px; font-size: 10px;">
                                            Aval
                                        </a>
                                    </td>
                                    <td class="text-center">
                                        <a href="{{ route('clients.show', $client->id) }}"
                                           class="btn btn-xs {{ ($client->attachments_count ?? 0) > 0 ? 'btn-info' : 'btn-danger' }}" style="padding: 2px 8px; font-size: 10px;">
                                            Adjuntos
                                        </a>
                                    </td>
                                    <td class="text-center">
                                        @if($casaUrl = $client->ubicacionFija('casa')?->url())
                                            <a href="{{ $casaUrl }}" target="_blank">
                                                <i class="ti ti-map-pin f-s-18 text-success"></i>
                                            </a>
                                        @else
                                            <i class="ti ti-map-pin-off f-s-18 text-danger"></i>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($negocioUrl = $client->ubicacionFija('negocio')?->url())
                                            <a href="{{ $negocioUrl }}" target="_blank">
                                                <i class="ti ti-map-pin f-s-18 text-success"></i>
                                            </a>
                                        @else
                                            <i class="ti ti-map-pin-off f-s-18 text-danger"></i>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="15" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="2">TOTAL</td>
                                    <td colspan="12"></td>
                                    <td class="text-center fw-bold">{{ $clients->count() }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @endunless

                    {{-- Cards Mobile --}}
                    @if($movil)
                    <div class="d-md-none lista-tarjetas">
                        @forelse($clients as $client)
                            @php
                                $hasCredit = isset($clientsWithCredit[$client->id]);
                            @endphp
                            <div class="card mb-2 shadow-sm {{ !$hasCredit ? 'border-danger' : 'border-warning' }}">
                                <div class="card-body p-3" style="{{ !$hasCredit ? 'color: red;' : '' }}">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h6 class="mb-0">
                                            <a href="{{ route('clients.edit', $client->id) }}" style="{{ !$hasCredit ? 'color: red;' : 'color: black;' }}">
                                                {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                            </a>
                                        </h6>
                                        <span class="badge bg-secondary">#{{ $loop->iteration }}</span>
                                    </div>
                                    <div class="row g-1" style="font-size: 12px;">
                                        <div class="col-6"><b>DNI:</b>
                                            <a href="{{ route('credits.create', $client->id) }}">{{ $client->documento }}</a>
                                        </div>
                                        <div class="col-6"><b>Exp.:</b> {{ $client->expediente }}</div>
                                        {{-- 11/12 (responsive): un T.Crédito largo (notas como «Demandado Plan.-Descuento») no cabe en media
                                             tarjeta y se partía por el guion: ese renglón y el del móvil van a todo el ancho. --}}
                                        @php $colTcredito = mb_strlen(trim((string) $client->zona)) > 16 ? 'col-12' : 'col-6'; @endphp
                                        <div class="{{ $colTcredito }}"><b>Movil:</b> {{ $client->celular1 }}</div>
                                        <div class="{{ $colTcredito }}"><b>T.Credito:</b> <span class="d-inline-block">{{ $client->zona }}</span></div>
                                        <div class="col-6"><b>Giro:</b> <span class="d-inline-block">{{ $client->giro }}</span></div>
                                        <div class="col-6"><b>Asesor:</b> {{ $client->asesor?->username ?? $client->asesor?->name }}</div>
                                        <div class="col-6"><b>Fecha:</b> {{ $client->fecha_registro?->format('Y-m-d') }}</div>
                                        <div class="col-6"><b>Usuario:</b> {{ $client->usuario }}</div>
                                        <div class="col-6">
                                            @if($casaUrl = $client->ubicacionFija('casa')?->url())
                                                <a href="{{ $casaUrl }}" target="_blank">
                                                    <i class="ti ti-map-pin f-s-14 text-success"></i> Casa
                                                </a>
                                            @else
                                                <i class="ti ti-map-pin-off f-s-14 text-danger"></i> Casa
                                            @endif
                                        </div>
                                        <div class="col-6">
                                            @if($negocioUrl = $client->ubicacionFija('negocio')?->url())
                                                <a href="{{ $negocioUrl }}" target="_blank">
                                                    <i class="ti ti-map-pin f-s-14 text-success"></i> Trabajo
                                                </a>
                                            @else
                                                <i class="ti ti-map-pin-off f-s-14 text-danger"></i> Trabajo
                                            @endif
                                        </div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <a href="{{ route('clients.show', $client->id) }}" target="_blank" class="btn btn-sm btn-primary">Prestamo</a>
                                        <a href="{{ route('clients.show', $client->id) }}" class="btn btn-sm {{ ($client->avales_count ?? 0) > 0 ? 'btn-primary' : 'btn-danger' }}">Aval</a>
                                        <a href="{{ route('clients.show', $client->id) }}" class="btn btn-sm {{ ($client->attachments_count ?? 0) > 0 ? 'btn-info' : 'btn-danger' }}">Adjuntos</a>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No se encontraron resultados</div>
                        @endforelse
                        <div class="text-center mt-2">
                            <span class="badge bg-warning text-dark">Total: {{ $clients->total() }}</span>
                        </div>
                    </div>
                    @endif

                    {{ $clients->links() }}
                    </div>
                </div>
            </div>
        </div>
    </div>
<span id="final"></span>
</div>
