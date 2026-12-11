<div>
    {{-- Campos traídos por la consulta de placa: en rojo. --}}
    <style>
        .campo-api {
            color: #c0392b !important;
            font-weight: 600;
            border-color: #e6a6a0 !important;
            background-color: #fff7f6 !important;
        }
        /* 16/10 (Antony): en amarillo lo que la consulta de placa NO rellena y hay que escribir a mano. */
        .campo-obligatorio, select.campo-obligatorio + .select2 .select2-selection { background-color: #fff8c5 !important; }
        .campo-obligatorio.campo-api { background-color: #ffeccc !important; }
    </style>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h6 class="mb-0" style="color:red;">
            Vehículos <span class="text-muted small fw-normal">({{ $listado->count() }})</span>
        </h6>
        @if($puedeEditar && ! $creando && ! $editandoId)
            <button type="button" class="btn btn-sm btn-success" wire:click="nuevo">
                <i class="ti ti-plus"></i> Agregar vehículo
            </button>
        @endif
    </div>

    @if($msg)
        @php
            $cls = match($msgType) { 'ok' => 'alert-success', 'warn' => 'alert-warning', default => 'alert-danger' };
            $ico = match($msgType) { 'ok' => 'ti-circle-check', 'warn' => 'ti-alert-triangle', default => 'ti-alert-circle' };
        @endphp
        {{-- wire:key por mensaje: cada aviso nuevo es un nodo nuevo y x-init lo trae a la vista
             (los del panel de copropietarios se armaban aquí arriba, fuera de pantalla). --}}
        <div class="alert {{ $cls }} py-2 mb-2 d-flex align-items-center gap-2"
             wire:key="aviso-{{ md5($msgType.'|'.$msg) }}"
             x-data x-init="$el.scrollIntoView({ block: 'nearest', behavior: 'smooth' })">
            <i class="ti {{ $ico }} f-s-16"></i><span class="small">{{ $msg }}</span>
        </div>
    @endif

    {{-- ── Formulario de alta / edición ── --}}
    @if($creando || $editandoId)
        <div class="border rounded p-2 mb-3" style="background:#fcfcfa;">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="badge bg-dark">
                    {{ $editandoId ? 'Editando vehículo' : 'Nuevo vehículo' }}
                </span>
            </div>

            @if ($errors->any())
                <div class="alert alert-danger py-2 mb-2">
                    <ul class="mb-0 small">
                        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                </div>
            @endif

            <div class="row g-2">
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Placa</label>
                    <div class="input-group input-group-sm">
                        <input type="text" class="form-control form-control-sm text-uppercase @error('placa') is-invalid @enderror"
                               wire:model.defer="placa" maxlength="10" placeholder="ABC-123">
                        <button type="button" class="btn btn-danger" wire:click="consultarPlaca"
                                wire:loading.attr="disabled" wire:target="consultarPlaca" title="Buscar datos de la placa">
                            <span wire:loading.remove wire:target="consultarPlaca"><i class="ti ti-search"></i></span>
                            <span wire:loading wire:target="consultarPlaca" class="small">…</span>
                        </button>
                    </div>
                    {{-- 30/10 (Antony): la placa ya registrada dice en qué cliente está, con enlace a su ficha. --}}
                    @error('placa')
                        <div class="text-danger small mt-1">
                            {{ $message }}
                            @if($placaRegistrada && $placaRegistrada['client_id'] !== $clientId)
                                <a href="{{ $placaRegistrada['url'] }}" target="_blank" rel="noopener" class="fw-semibold text-nowrap">
                                    <i class="ti ti-external-link"></i> Ver cliente
                                </a>
                            @endif
                        </div>
                    @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Marca <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm @error('marca') is-invalid @enderror @if(in_array('marca', $autoCampos)) campo-api @endif" wire:model.defer="marca" placeholder="Toyota">
                    @error('marca') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Modelo <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm @error('modelo') is-invalid @enderror @if(in_array('modelo', $autoCampos)) campo-api @endif" wire:model.defer="modelo" placeholder="Hiace">
                    @error('modelo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Valor del vehículo (S/) <span class="text-danger">*</span></label>
                    <input type="number" step="0.01" min="0"
                           class="form-control form-control-sm campo-obligatorio @error('valor') is-invalid @enderror"
                           wire:model.defer="valor" placeholder="0.00">
                    @error('valor') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">N° de Motor <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm text-uppercase @error('nro_motor') is-invalid @enderror @if(in_array('nro_motor', $autoCampos)) campo-api @endif" wire:model.defer="nro_motor">
                    @error('nro_motor') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">N° de Serie <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm text-uppercase @error('nro_serie') is-invalid @enderror @if(in_array('nro_serie', $autoCampos)) campo-api @endif" wire:model.defer="nro_serie">
                    @error('nro_serie') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Categoría <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm select2-tags campo-obligatorio @error('categoria') is-invalid @enderror @if(in_array('categoria', $autoCampos)) campo-api @endif" wire:model.defer="categoria"
                            data-placeholder="— Seleccione —">
                        <option value=""></option>
                        @foreach(\App\Support\VehiculoCatalogos::paraValor('categoria', $categoria) as $opcion)
                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                        @endforeach
                    </select>
                    @error('categoria') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Año de Modelo <span class="text-danger">*</span></label>
                    <input type="text" class="form-control form-control-sm campo-obligatorio @error('anio_modelo') is-invalid @enderror @if(in_array('anio_modelo', $autoCampos)) campo-api @endif" wire:model.defer="anio_modelo" placeholder="2018">
                    @error('anio_modelo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>

                <div class="col-12 col-sm-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Carrocería <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm select2-tags campo-obligatorio @error('carroceria') is-invalid @enderror @if(in_array('carroceria', $autoCampos)) campo-api @endif" wire:model.defer="carroceria"
                            data-placeholder="— Seleccione —">
                        <option value=""></option>
                        @foreach(\App\Support\VehiculoCatalogos::paraValor('carroceria', $carroceria) as $opcion)
                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                        @endforeach
                    </select>
                    @error('carroceria') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Color <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm select2-tags campo-obligatorio @error('color') is-invalid @enderror @if(in_array('color', $autoCampos)) campo-api @endif" wire:model.defer="color"
                            data-placeholder="— Seleccione —">
                        <option value=""></option>
                        @foreach(\App\Support\VehiculoCatalogos::paraValor('color', $color) as $opcion)
                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                        @endforeach
                    </select>
                    @error('color') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-6 col-lg-3">
                    <label class="form-label mb-0 small fw-semibold">Combustible <span class="text-danger">*</span></label>
                    <select class="form-select form-select-sm select2-tags campo-obligatorio @error('combustible') is-invalid @enderror @if(in_array('combustible', $autoCampos)) campo-api @endif" wire:model.defer="combustible"
                            data-placeholder="— Seleccione —">
                        <option value=""></option>
                        @foreach(\App\Support\VehiculoCatalogos::paraValor('combustible', $combustible) as $comb)
                            <option value="{{ $comb }}">{{ $comb }}</option>
                        @endforeach
                    </select>
                    @error('combustible') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                </div>
                <div class="col-12">
                    <small class="text-muted"><i class="ti ti-info-circle"></i> Todos los campos son obligatorios; en amarillo los que la consulta de placa no rellena y van a mano.</small>
                </div>
            </div>

            <div class="d-flex gap-2 mt-2">
                <button type="button" class="btn btn-sm btn-dark" wire:click="guardar"
                        wire:loading.attr="disabled" wire:target="guardar">
                    <i class="ti ti-device-floppy"></i>
                    <span wire:loading.remove wire:target="guardar">{{ $editandoId ? 'Guardar cambios' : 'Agregar' }}</span>
                    <span wire:loading wire:target="guardar">Guardando…</span>
                </button>
                <button type="button" class="btn btn-sm btn-secondary" wire:click="cancelar">Cancelar</button>
            </div>
        </div>
    @endif

    {{-- ── Listado ── --}}
    @if($listado->isEmpty())
        <div class="text-center text-muted py-4 border rounded" style="border-style:dashed !important;">
            <i class="ti ti-car f-s-32 d-block mb-2"></i>
            <div class="small">Este cliente no tiene vehículos registrados.</div>
        </div>
    @else
        {{-- 20/11 (Antony): con un préstamo nuevo el vehículo se vuelve a pedir; el mismo se puede volver a prendar. --}}
        @php
            $prestamoRuta = $ruta['abre'] ? $ruta['credito'] : null;
            $delPrestamo = count(array_filter($ruta['vehiculos'], fn (array $v) => $v['del_prestamo']));
        @endphp
        @if($prestamoRuta !== null && $delPrestamo === 0)
            <div class="alert alert-warning py-2 px-3 mb-2 small" role="status">
                <i class="ti ti-alert-triangle"></i>
                El préstamo <b>#{{ $prestamoRuta }}</b> todavía no tiene vehículo. Si vuelve a prendar uno de estos, pulsa
                <b>Usar en el préstamo</b>; si es otro, agrégalo con <b>Agregar vehículo</b>.
            </div>
        @elseif($ruta['credito'] === null && $delPrestamo === 0)
            <div class="alert alert-light border py-2 px-3 mb-2 small" role="status">
                <i class="ti ti-info-circle"></i>
                Estos vehículos son de préstamos anteriores. Para volver a prendar uno, primero crea el préstamo y luego elígelo aquí.
            </div>
        @endif
        <style>
            /* 04/12: el vehículo vendido, en gris (queda como historial). */
            .vehiculo-vendido > td:not(:last-child) { color: #8a8f98 !important; }
            /* 11/12 (responsive): los botones de Op. bajan de renglón entre ellos, nunca por dentro. Por debajo de
               768 px cada vehículo es una tarjeta (.tabla-tarjetas; lo propio, en adaptable/_expediente.scss). */
            .acciones-vehiculo { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px; white-space: nowrap; }
            /* Los paneles que se abren en una fila (Vendido, Copropietarios) ocupan todo el ancho de la tabla, que en el
               celular y la tablet se desplaza de lado: el panel se queda pegado a la vista con el ancho de la caja
               (unidades del contenedor) en vez de estirarse a lo ancho de la tabla. Su texto envuelve. */
            .tabla-vehiculos-caja { container-type: inline-size; }
            .panel-en-fila { position: sticky; left: .75rem; width: min(100%, calc(100cqi - 1.5rem)); white-space: normal; }
            /* Con la letra de 16 px del celular, «DNI» no cabía en el tipo de documento de 4.8rem. */
            @media screen and (max-width: 575.98px) { .panel-en-fila .input-group > select.form-select { max-width: 6.5rem !important; } }
        </style>
        <div class="table-responsive tabla-vehiculos-caja">
            <table class="table table-bordered table-striped table-hover table-autofit mb-0 tabla-vehiculos tabla-tarjetas" style="font-size: 12px;">
                <thead class="bg-primary">
                    {{-- Motor y serie son códigos largos (hasta 30 car.): van sin
                         cortar y con ancho propio; marca/modelo y color ceden espacio. --}}
                    <tr>
                        <th class="text-center" width="80">Placa</th>
                        <th width="190">Marca / Modelo</th>
                        <th class="text-center" width="180">N° Motor</th>
                        <th class="text-center" width="180">N° Serie</th>
                        <th class="text-center" width="60">Año</th>
                        <th width="120">Color</th>
                        <th class="text-end" width="95">Valor (S/)</th>
                        @if($puedeEditar)<th class="text-center" style="min-width:300px;">Op.</th>@endif
                    </tr>
                </thead>
                <tbody>
                    @foreach($listado as $v)
                        @php
                            $enRuta = $ruta['vehiculos'][$v->id] ?? ['del_prestamo' => false, 'prendado' => false];
                            // 04/12 (Antony, 1270): el vendido queda como historial, en gris y al final.
                            $vendido = $v->esVendido();
                        @endphp
                        <tr wire:key="veh-{{ $v->id }}" @class(['vehiculo-vendido' => $vendido])>
                            <td class="text-center fw-bold celda-titulo" data-label="Placa">
                                {{ $v->placa }}
                                @if($vendido)
                                    <div><span class="badge bg-secondary" style="font-size:9px;">Vendido{{ $v->vendido_el ? ' el '.$v->vendido_el->format('d/m/Y') : '' }}</span></div>
                                @elseif($prestamoRuta !== null && $enRuta['del_prestamo'])
                                    <div><span class="badge bg-primary" style="font-size:9px;" title="Este vehículo garantiza el préstamo #{{ $prestamoRuta }}">préstamo #{{ $prestamoRuta }}</span></div>
                                @endif
                            </td>
                            <td class="celda-texto" style="--celda-texto-min: 7rem;" data-label="Marca / Modelo">{{ trim($v->marca.' '.$v->modelo) ?: '—' }}</td>
                            <td class="text-center" style="white-space:nowrap;" data-label="N° Motor">{{ $v->nro_motor ?: '—' }}</td>
                            <td class="text-center" style="white-space:nowrap;" data-label="N° Serie">{{ $v->nro_serie ?: '—' }}</td>
                            <td class="text-center" data-label="Año">{{ $v->anio_modelo ?: '—' }}</td>
                            <td class="celda-texto" style="--celda-texto-min: 6rem;" data-label="Color">{{ $v->color ?: '—' }}</td>
                            <td class="text-end" data-label="Valor (S/)">{{ $v->valor !== null ? number_format((float) $v->valor, 2) : '—' }}</td>
                            @if($puedeEditar)
                                <td class="text-center celda-acciones">
                                    <div class="acciones-vehiculo">
                                    @if($vendido)
                                        {{-- Vendido: solo deshacer la venta (si la placa no se registró en otra ficha) o eliminar. --}}
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0"
                                                wire:click="deshacerVenta({{ $v->id }})"
                                                data-confirmar="¿Deshacer la venta del vehículo {{ $v->placa }}? Volverá a quedar disponible en esta ficha."
                                                title="Deshacer la venta">
                                            <i class="ti ti-arrow-back-up"></i> Deshacer venta
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger py-0"
                                                wire:click="eliminar({{ $v->id }})" @creadoEl($v)
                                                data-confirmar="¿Eliminar el vehículo {{ $v->placa }}? Esta acción no se puede deshacer."
                                                title="Eliminar vehículo">
                                            <i class="ti ti-trash"></i> Eliminar
                                        </button>
                                    @else
                                    {{-- 20/11: prendar el mismo vehículo para el préstamo de la ruta, o deshacerlo. --}}
                                    @if($prestamoRuta !== null && ! $enRuta['del_prestamo'])
                                        <button type="button" class="btn btn-sm btn-primary py-0" wire:click="prendar({{ $v->id }})"
                                                title="Este vehículo garantiza también el préstamo #{{ $prestamoRuta }}">
                                            <i class="ti ti-link"></i> Usar en el préstamo
                                        </button>
                                    @elseif($prestamoRuta !== null && $enRuta['prendado'])
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0" wire:click="quitarPrenda({{ $v->id }})"
                                                title="Deja de garantizar el préstamo #{{ $prestamoRuta }}">
                                            <i class="ti ti-unlink"></i> Quitar del préstamo
                                        </button>
                                    @endif
                                    {{-- 25/09: botones con texto y tamaño normal (los iconos de 12 px no se veían). --}}
                                    <button type="button" class="btn btn-sm btn-outline-primary py-0"
                                            wire:click="editar({{ $v->id }})" title="Editar vehículo">
                                        <i class="ti ti-edit"></i> Editar
                                    </button>
                                    <button type="button" class="btn btn-sm {{ $v->copropietarios->isNotEmpty() ? 'btn-dark' : 'btn-outline-dark' }} py-0"
                                            wire:click="abrirCopro({{ $v->id }})"
                                            title="{{ $coproVehiculoId === $v->id ? 'Cerrar' : 'Ver' }} los copropietarios de {{ $v->placa }}">
                                        <i class="ti {{ $coproVehiculoId === $v->id ? 'ti-chevron-up' : 'ti-users' }}"></i> Copropietarios ({{ $v->copropietarios->count() }})
                                    </button>
                                    {{-- 04/12 (Antony, 1270): el cliente vendió el vehículo. --}}
                                    <button type="button" class="btn btn-sm {{ $vendiendoId === $v->id ? 'btn-secondary' : 'btn-outline-secondary' }} py-0"
                                            wire:click="abrirVenta({{ $v->id }})" title="El cliente vendió este vehículo">
                                        <i class="ti ti-tag"></i> Vendido
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0"
                                            wire:click="eliminar({{ $v->id }})" @creadoEl($v)
                                            data-confirmar="¿Eliminar el vehículo {{ $v->placa }}? Esta acción no se puede deshacer."
                                            title="Eliminar vehículo">
                                        <i class="ti ti-trash"></i> Eliminar
                                    </button>
                                    @endif
                                    </div>
                                </td>
                            @endif
                        </tr>

                        {{-- 04/12: formulario "Vendido": el día de la venta y confirmar. --}}
                        @if($puedeEditar && $vendiendoId === $v->id)
                            <tr wire:key="veh-venta-{{ $v->id }}" class="table-light fila-panel-vehiculo">
                                <td colspan="8" class="py-2 px-3 text-wrap celda-ancha">
                                    <div class="d-flex flex-wrap align-items-center gap-2 small panel-en-fila">
                                        <span><i class="ti ti-tag"></i> Marcar <b>{{ $v->placa }}</b> como vendido. Queda en esta ficha como historial,
                                            ya no se puede usar en sus préstamos y la placa se podrá registrar en la ficha del comprador.</span>
                                        <label class="mb-0 fw-semibold" for="fecha-venta-{{ $v->id }}">Día de la venta</label>
                                        <input type="date" id="fecha-venta-{{ $v->id }}" class="form-control form-control-sm @error('fechaVenta') is-invalid @enderror"
                                               style="width:100%; max-width:150px;" max="{{ now()->toDateString() }}" wire:model="fechaVenta">
                                        <button type="button" class="btn btn-sm btn-secondary py-0" wire:click="confirmarVenta">
                                            <i class="ti ti-check"></i> Confirmar venta
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary py-0" wire:click="cancelarVenta">Cancelar</button>
                                        @error('fechaVenta') <span class="text-danger">{{ $message }}</span> @enderror
                                    </div>
                                </td>
                            </tr>
                        @endif

                        {{-- Copropietarios: habilitan el contrato de DOS deudores
                             (a.3.x) con este mismo vehículo compartido. Panel desplegable
                             (25/09): tabla con celular y correo a la vista, botones con
                             texto; quien no puede editar lo ve abierto si hay alguien. --}}
                        @if($coproVehiculoId === $v->id || (! $puedeEditar && $v->copropietarios->isNotEmpty()))
                            <tr wire:key="veh-copro-{{ $v->id }}" class="table-light fila-panel-vehiculo">
                                <td colspan="{{ $puedeEditar ? 8 : 7 }}" class="py-2 px-3 text-wrap celda-ancha">
                                    <div class="panel-en-fila">
                                    <div class="fw-semibold mb-1"><i class="ti ti-users"></i> Copropietarios de {{ $v->placa }}</div>
                                    @if($v->copropietarios->isEmpty())
                                        <div class="text-muted fst-italic mb-2">Ninguno todavía.</div>
                                    @else
                                        <div class="table-responsive mb-2">
                                        <table class="table table-sm table-bordered bg-white mb-0" style="max-width: 980px;">
                                            <thead class="table-secondary">
                                                <tr>
                                                    <th>Nombre</th>
                                                    <th class="text-center" width="95">DNI</th>
                                                    <th class="text-center" width="120">Celular</th>
                                                    <th width="220">Correo</th>
                                                    @if($puedeEditar)<th class="text-center" width="170"></th>@endif
                                                </tr>
                                            </thead>
                                            <tbody>
                                            @foreach($v->copropietarios as $cop)
                                                <tr wire:key="copro-{{ $v->id }}-{{ $cop->id }}">
                                                    <td class="text-start celda-texto">{{ $cop->fullName() }}</td>
                                                    <td class="text-center">{{ $cop->documento }}</td>
                                                    <td class="text-center">
                                                        @if($cop->celular1)
                                                            {{ $cop->celular1 }}
                                                        @else
                                                            <span class="text-danger fw-semibold" title="El anexo 1 imprime el celular de cada deudor">Sin celular</span>
                                                        @endif
                                                    </td>
                                                    <td class="text-start">{{ $cop->email ?: '—' }}</td>
                                                    @if($puedeEditar)
                                                        <td class="text-center" style="white-space:nowrap;">
                                                            {{-- Editar sus datos sin pasar por el listado; el analista
                                                                 solo si la persona es de su cartera (la ficha lo exige). --}}
                                                            @if(! auth()->user()->can('clientes.scope-propio') || (int) $cop->asesor_id === (int) auth()->id())
                                                                <a href="{{ route('clients.edit', $cop->id) }}" class="btn btn-sm btn-outline-primary py-0"
                                                                   target="_blank" rel="noopener" title="Editar datos de {{ $cop->fullName() }} (celular, correo, dirección)">
                                                                    <i class="ti ti-pencil"></i> Editar
                                                                </a>
                                                            @endif
                                                            <button type="button" class="btn btn-sm btn-outline-danger py-0"
                                                                    wire:click="eliminarCopro({{ $v->id }}, {{ $cop->id }})" @creadoEl($cop->pivot)
                                                                    data-confirmar="¿Quitar a {{ $cop->fullName() }} como copropietario de {{ $v->placa }}?">
                                                                <i class="ti ti-x"></i> Quitar
                                                            </button>
                                                        </td>
                                                    @endif
                                                </tr>
                                            @endforeach
                                            </tbody>
                                        </table>
                                        </div>
                                    @endif

                                    @if($puedeEditar && ! $coproAgregando)
                                        <button type="button" class="btn btn-sm btn-success py-0" wire:click="agregarCopro">
                                            <i class="ti ti-user-plus"></i> Agregar copropietario
                                        </button>
                                    @endif

                                    @if($puedeEditar && $coproAgregando)
                                        {{-- Resultados EN FLUJO NORMAL (la fila crece), nunca
                                             position-absolute: el overflow del .table-responsive
                                             recortaba el desplegable al escribir. --}}
                                        <div class="mt-1" style="max-width: 420px;">
                                            <input type="text" class="form-control form-control-sm"
                                                   placeholder="Buscar cliente por nombre o DNI (mín. 2 caracteres)…"
                                                   wire:model.live.debounce.300ms="buscarCopro">
                                            @if($coproCandidatos->isNotEmpty())
                                                <div class="list-group mt-1 shadow-sm"
                                                     style="max-height:200px; overflow:auto;">
                                                    @foreach($coproCandidatos as $cand)
                                                        <button type="button" class="list-group-item list-group-item-action py-1 small"
                                                                wire:key="copro-cand-{{ $v->id }}-{{ $cand->id }}"
                                                                wire:click="vincularCopro({{ $v->id }}, {{ $cand->id }})">
                                                            {{ $cand->fullName() }} — {{ $cand->documento }}
                                                        </button>
                                                    @endforeach
                                                </div>
                                            @elseif($coproAvisoTitular)
                                                <div class="alert alert-warning py-1 px-2 mt-1 mb-1 small d-flex align-items-center gap-1">
                                                    <i class="ti ti-alert-triangle"></i><span>{{ $coproAvisoTitular }}</span>
                                                </div>
                                            @elseif(mb_strlen(trim($buscarCopro)) >= 2)
                                                <div class="small text-muted mt-1">Sin resultados para "{{ $buscarCopro }}".</div>
                                            @endif

                                            @unless($coproCreando)
                                                @unless($coproAvisoTitular)
                                                <button type="button" class="btn btn-sm btn-outline-success mt-1"
                                                        wire:click="abrirCrearCopro">
                                                    <i class="ti ti-user-plus"></i> No está registrado: crear persona
                                                </button>
                                                @endunless
                                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" wire:click="cancelarAgregarCopro">
                                                    Cancelar
                                                </button>
                                            @endunless
                                        </div>

                                        {{-- Alta rápida de PERSONA RELACIONADA: solo los datos que el
                                             contrato exige. No aparece en el listado de clientes ni en
                                             reportes (es_relacionado) hasta que pida su propio crédito. --}}
                                        @if($coproCreando)
                                            <div class="border rounded p-2 mt-2" style="background:#f6fbf7; max-width: 900px;">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <span class="badge bg-success">Nueva persona relacionada</span>
                                                    <span class="small text-muted">No aparece en la lista de clientes; solo firma contratos.</span>
                                                </div>

                                                @if($coproDocMsg)
                                                    <div class="alert {{ $coproDocMsgType === 'err' ? 'alert-danger' : 'alert-info' }} py-1 px-2 mb-2 small">{{ $coproDocMsg }}</div>
                                                @endif

                                                <div class="row g-2">
                                                    <div class="col-12 col-sm-6 col-md-3">
                                                        <label class="form-label mb-0 small fw-semibold">Documento *</label>
                                                        <div class="input-group input-group-sm">
                                                            <select class="form-select form-select-sm campo-obligatorio" style="max-width:4.8rem;"
                                                                    wire:model.live="nuevoCopro.tipo_documento">
                                                                <option value="DNI">DNI</option>
                                                                <option value="CE">CE</option>
                                                            </select>
                                                            <input type="text" class="form-control form-control-sm campo-obligatorio @error('nuevoCopro.documento') is-invalid @enderror"
                                                                   wire:model.blur="nuevoCopro.documento">
                                                            <button type="button" class="btn btn-danger" wire:click="consultarDocCopro"
                                                                    wire:loading.attr="disabled" wire:target="consultarDocCopro" title="Consultar documento">
                                                                <span wire:loading.remove wire:target="consultarDocCopro"><i class="ti ti-search"></i></span>
                                                                <span wire:loading wire:target="consultarDocCopro" class="small">…</span>
                                                            </button>
                                                        </div>
                                                        @error('nuevoCopro.documento') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label mb-0 small fw-semibold">Ap. paterno *</label>
                                                        <input type="text" class="form-control form-control-sm campo-obligatorio @error('nuevoCopro.apellido_pat') is-invalid @enderror @if(in_array('apellido_pat', $autoCopro)) campo-api @endif"
                                                               wire:model.blur="nuevoCopro.apellido_pat">
                                                        @error('nuevoCopro.apellido_pat') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label mb-0 small fw-semibold">Ap. materno</label>
                                                        <input type="text" class="form-control form-control-sm @if(in_array('apellido_mat', $autoCopro)) campo-api @endif" wire:model.blur="nuevoCopro.apellido_mat">
                                                    </div>
                                                    <div class="col-6 col-md-3">
                                                        <label class="form-label mb-0 small fw-semibold">Nombres *</label>
                                                        <input type="text" class="form-control form-control-sm campo-obligatorio @error('nuevoCopro.nombre') is-invalid @enderror @if(in_array('nombre', $autoCopro)) campo-api @endif"
                                                               wire:model.blur="nuevoCopro.nombre">
                                                        @error('nuevoCopro.nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>

                                                    <div class="col-6 col-md-2">
                                                        <label class="form-label mb-0 small fw-semibold">Sexo *</label>
                                                        {{-- 25/11 (Antony): sexo, nacionalidad y estado civil nacen en blanco; los elige quien registra. --}}
                                                        <select class="form-select form-select-sm campo-obligatorio @error('nuevoCopro.sexo') is-invalid @enderror" wire:model.blur="nuevoCopro.sexo">
                                                            <option value="">— Seleccione —</option>
                                                            <option value="M">Masculino</option>
                                                            <option value="F">Femenino</option>
                                                        </select>
                                                        @error('nuevoCopro.sexo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-6 col-md-2">
                                                        <label class="form-label mb-0 small fw-semibold">Nacionalidad *</label>
                                                        <select class="form-select form-select-sm campo-obligatorio @error('nuevoCopro.nacionalidad') is-invalid @enderror" wire:model.blur="nuevoCopro.nacionalidad">
                                                            <option value="">— Seleccione —</option>
                                                            @foreach(\App\Support\Documentos\Nacionalidades::OPCIONES as $op)
                                                                <option value="{{ $op }}">{{ $op }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('nuevoCopro.nacionalidad') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-6 col-md-2">
                                                        <label class="form-label mb-0 small fw-semibold">Ocupación *</label>
                                                        <select class="form-select form-select-sm campo-obligatorio" wire:model.blur="nuevoCopro.ocupacion">
                                                            @foreach(\App\Livewire\Clients\Create::OCUPACIONES as $v => $et)
                                                                <option value="{{ $v }}">{{ $et }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-6 col-md-2">
                                                        <label class="form-label mb-0 small fw-semibold">Estado civil *</label>
                                                        <select class="form-select form-select-sm campo-obligatorio @error('nuevoCopro.estado_civil') is-invalid @enderror" wire:model.blur="nuevoCopro.estado_civil">
                                                            <option value="">— Seleccione —</option>
                                                            @foreach(\App\Livewire\Clients\Create::ESTADOS_CIVILES as $v => $et)
                                                                <option value="{{ $v }}">{{ $et }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('nuevoCopro.estado_civil') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-6 col-md-2">
                                                        <label class="form-label mb-0 small fw-semibold">Celular / WhatsApp *</label>
                                                        <input type="text" inputmode="tel" maxlength="20"
                                                               class="form-control form-control-sm campo-obligatorio @error('nuevoCopro.celular1') is-invalid @enderror"
                                                               wire:model.blur="nuevoCopro.celular1" placeholder="987654321">
                                                        @error('nuevoCopro.celular1') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    @include('livewire.clients.partials._correo-en-partes', ['prop' => 'nuevoCopro', 'datos' => $nuevoCopro])

                                                    <div class="col-12 col-md-4">
                                                        <label class="form-label mb-0 small fw-semibold">Dirección *</label>
                                                        <input type="text" class="form-control form-control-sm campo-obligatorio @error('nuevoCopro.direccion') is-invalid @enderror @if(in_array('direccion', $autoCopro)) campo-api @endif"
                                                               wire:model.blur="nuevoCopro.direccion">
                                                        @error('nuevoCopro.direccion') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    @include('livewire.clients.partials._ubigeo-cascada', ['prop' => 'nuevoCopro', 'datos' => $nuevoCopro, 'auto' => $autoCopro, 'col' => 'col-6 col-md-4'])
                                                </div>

                                                <div class="d-flex gap-2 mt-2">
                                                    <button type="button" class="btn btn-sm btn-success" wire:click="crearYVincularCopro"
                                                            wire:loading.attr="disabled" wire:target="crearYVincularCopro">
                                                        <i class="ti ti-user-plus"></i>
                                                        <span wire:loading.remove wire:target="crearYVincularCopro">Crear y vincular</span>
                                                        <span wire:loading wire:target="crearYVincularCopro">Creando…</span>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-secondary" wire:click="cancelarCrearCopro">Cancelar</button>
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
