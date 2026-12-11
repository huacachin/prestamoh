<div class="container-fluid" x-data x-init="if (window.matchMedia('(max-width: 767.98px)').matches) $wire.set('movil', true)">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">CLIENTES</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-file-text f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Registro</span></a>
                </li>
                <li class="d-flex active"><a href="#" class="f-s-14">Cliente</a></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body pb-2">
                    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice
                         qué campos y botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo
                         decide la pieza (antes: row g-2 con seis col-6 col-md-4 col-lg y, debajo, un d-flex
                         gap-2 con los botones). Buscar va con los campos; lo que actúa sobre la tabla (Excel,
                         ir al final, «Nuevo Cliente»), a la derecha. Los chips de morosidad no tienen pieza
                         (son enlaces que abren otra ventana): van debajo de la barra, en fila propia. --}}
                    <form wire:submit.prevent="$refresh">
                        <x-filtros>
                            <x-filtros.campo etiqueta="Expediente" tipo="medio" para="clientes-expediente">
                                <input type="text" id="clientes-expediente" class="form-control form-control-sm"
                                       wire:model="nexpediente" name="nexpediente" autocomplete="on" list="clients_expediente_hist" data-search-history="clients_expediente" placeholder="Numero Expediente">
                                <datalist id="clients_expediente_hist" wire:ignore></datalist>
                            </x-filtros.campo>
                            <x-filtros.campo etiqueta="DNI" tipo="medio" para="clientes-documento">
                                <input type="text" id="clientes-documento" class="form-control form-control-sm"
                                       wire:model="documento" name="documento" autocomplete="on" list="clients_documento_hist" data-search-history="clients_documento" placeholder="DNI">
                                <datalist id="clients_documento_hist" wire:ignore></datalist>
                            </x-filtros.campo>
                            <x-filtros.busqueda etiqueta="Nombre" para="clientes-nombre">
                                <input type="text" id="clientes-nombre" class="form-control form-control-sm"
                                       wire:model="nombre" name="nombre" autocomplete="on" list="clients_nombre_hist" data-search-history="clients_nombre" placeholder="Nombres">
                                <datalist id="clients_nombre_hist" wire:ignore></datalist>
                            </x-filtros.busqueda>
                            <x-filtros.campo etiqueta="T.Credito" tipo="medio" para="clientes-ruta">
                                <input type="text" id="clientes-ruta" class="form-control form-control-sm"
                                       wire:model="ruta" name="ruta" autocomplete="on" list="clients_ruta_hist" data-search-history="clients_ruta" placeholder="Ruta">
                                <datalist id="clients_ruta_hist" wire:ignore></datalist>
                            </x-filtros.campo>
                            <x-filtros.campo etiqueta="Giro" tipo="medio" para="clientes-giro">
                                <input type="text" id="clientes-giro" class="form-control form-control-sm"
                                       wire:model="giro" name="giro" autocomplete="on" list="clients_giro_hist" data-search-history="clients_giro" placeholder="Giro">
                                <datalist id="clients_giro_hist" wire:ignore></datalist>
                            </x-filtros.campo>
                            <x-filtros.campo etiqueta="Asesor" tipo="medio" para="clientes-asesor">
                                <select id="clientes-asesor" class="form-select form-select-sm" wire:model="ejecutivo">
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
                                {{-- estado = chip de morosidad activo: sin él, el Excel salía sin
                                     el filtro de al día / 2 / 3 / 4+ / ejecución. --}}
                                <x-boton accion="excel" target="_blank"
                                         :href="route('exports.clients').'?nexpediente='.$nexpediente.'&documento='.$documento.'&nombre='.$nombre.'&ruta='.$ruta.'&giro='.$giro.'&ejecutivo='.$ejecutivo.'&estado='.$morosidadFiltro" />
                                <x-scroll-bottom-btn />
                                @unless(auth()->user()->can('clientes.scope-propio'))
                                    <x-boton accion="nuevo" icono="user-plus" :href="route('clients.create')">Nuevo Cliente</x-boton>
                                @endunless
                            </x-filtros.acciones>
                        </x-filtros>

                        <div class="d-flex gap-2 mb-2 align-items-center flex-wrap">
                            {{-- Chips de morosidad: cada uno abre una ventana nueva ya filtrada,
                                 conservando los filtros de búsqueda que estén puestos. --}}
                            @php
                                $filtrosPuestos = array_filter([
                                    'expediente' => $nexpediente,
                                    'documento'  => $documento,
                                    'nombre'     => $nombre,
                                    'ruta'       => $ruta,
                                    'giro'       => $giro,
                                    'asesor'     => $ejecutivo,
                                ], fn ($v) => $v !== '' && $v !== null);

                                // Escala de mora: comparten la palabra "vencidas", que se pone una
                                // sola vez como rótulo del grupo para no repetirla en cada chip.
                                $chips = [
                                    ['aldia',   'verde',   'Al día', $countAldia,   'Sin cuotas vencidas relevantes (0 o 1)'],
                                    ['naranja', 'naranja', '2',      $countNaranja, 'Algún crédito activo con exactamente 2 cuotas vencidas'],
                                    ['rojo',    'rojo',    '3',      $countRojo,    'Algún crédito activo con exactamente 3 cuotas vencidas'],
                                    ['critico', 'critico', '4-7',    $countCritico, 'Algún crédito activo con entre 4 y 7 cuotas vencidas'],
                                    ['masde8',  'rojo',    '+8',     $countMasde8,  'Algún crédito activo con 8 o más cuotas vencidas'],
                                ];
                            @endphp
                            <div class="moros-chips" role="group" aria-label="Filtro de morosidad">
                                @foreach($chips as [$estado, $color, $etiqueta, $conteo, $ayuda])
                                    <a href="{{ route('clients.index', $filtrosPuestos + ['estado' => $estado]) }}"
                                       target="_blank" rel="noopener"
                                       class="moros-chip moros-chip--{{ $color }} {{ $morosidadFiltro === $estado ? 'is-active' : '' }}"
                                       title="{{ $ayuda }} — se abre en una ventana nueva">
                                        <span class="dot"></span> {{ $etiqueta }} <span class="n">{{ $conteo }}</span>
                                    </a>
                                @endforeach
                                <span class="moros-rotulo">vencidas</span>

                                {{-- Ejecución es otro eje, no un grado más de mora: va tras un
                                     separador y sin punto de color, para que no se lea como el
                                     siguiente escalón de la escala. --}}
                                <span class="moros-sep" aria-hidden="true"></span>
                                <a href="{{ route('clients.index', $filtrosPuestos + ['estado' => 'ejecucion']) }}"
                                   target="_blank" rel="noopener"
                                   class="moros-chip moros-chip--ejecucion {{ $morosidadFiltro === 'ejecucion' ? 'is-active' : '' }}"
                                   title="Expedientes en ejecución (manos legales). No cuentan en los niveles de mora — se abre en una ventana nueva">
                                    <i class="ti ti-gavel f-s-12"></i> Ejecución <span class="n">{{ $countEjecucion }}</span>
                                </a>

                                @if($morosidadFiltro !== '')
                                    <a href="{{ route('clients.index', $filtrosPuestos) }}"
                                       class="moros-chip moros-chip--limpiar"
                                       title="Quitar el filtro de morosidad en esta ventana">
                                        <i class="ti ti-x f-s-12"></i> Quitar filtro
                                    </a>
                                @endif
                            </div>
                        </div>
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
                        <table class="table table-bordered table-striped table-hover table-autofit clients-legacy">
                            <thead class="bg-primary">
                                <tr>
                                    <th class="text-center">N&deg;</th>
                                    <th class="text-center">Fecha</th>
                                    <th class="text-center">Usuario</th>
                                    <th class="text-center">Exp.</th>
                                    <th class="text-center col-wrap celda-texto">Apellidos y Nombres</th>
                                    <th class="text-center">DNI</th>
                                    <th class="text-center">Movil</th>
                                    <th class="text-center">T.Credito</th>
                                    <th class="text-center">Giro</th>
                                    <th class="text-center">Asesor</th>
                                    {{-- Adjuntos y Documentos viven ahora como pestañas en editar cliente (28/08) --}}
                                    <th class="text-center">Opciones</th>
                                    {{-- C. y N. (GPS casa/negocio) migraron a la pestaña GPS de editar cliente (28/08) --}}
                                    <th class="text-center" title="Recordatorio WhatsApp (morosos)"><i class="ti ti-brand-whatsapp"></i></th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($clients as $client)
                                @php
                                    // Rojo si NO tiene ningún crédito vigente, como el legacy (cliente.php):
                                    // el cliente nuevo que aún no tiene crédito y el que ya canceló todos.
                                    // (Hasta el 25/09 el nuevo no se marcaba.)
                                    $sinVigente = ($estadoCreditos[$client->id] ?? 'sin') !== 'activo';
                                    // Morosidad del peor crédito activo: 2 cuotas vencidas → naranja, 3+ → rojo
                                    $venc = $morosidad[$client->id] ?? 0;
                                    // Ejecución PREVALECE sobre la morosidad: el expediente ya está en
                                    // manos legales, así que se distingue en verde por mucha mora que
                                    // acumule. Se anota a mano en "zona" (ej. "SIGM.S-Ejecucion 08/04"),
                                    // por eso la búsqueda es laxa: sin distinguir mayúsculas ni tilde.
                                    // "ejecuc" es prefijo común de Ejecucion y Ejecución, con o sin tilde.
                                    $enEjecucion = mb_stripos((string) $client->zona, 'ejecuc') !== false;
                                    $rowBg = $enEjecucion
                                        ? '#8ce99a'
                                        : ($venc >= 3 ? '#ff6b6b' : ($venc === 2 ? '#ffc078' : ''));
                                @endphp
                                {{-- El color va por clase, no en el style de la fila: Bootstrap 5 pinta
                                     cada celda con .table > :not(caption) > * > *, y eso tapaba
                                     cualquier color puesto en el <tr>. --}}
                                <tr class="{{ $sinVigente ? 'sin-vigente' : '' }}"
                                    style="{{ $rowBg !== '' ? "background-color: {$rowBg};" : '' }}"
                                    data-bg="{{ $rowBg }}"
                                    onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=this.getAttribute('data-bg')">
                                    @php
                                        // 10/10: si el cliente tiene copropietarios (de sus vehículos), un icono de
                                        // varios usuarios al lado del nombre dice quiénes son al pasar el mouse.
                                        $copros = $client->copropietariosConPlacas();
                                    @endphp
                                    <td class="text-center">{{ $clients->firstItem() + $loop->index }}</td>
                                    <td class="text-center">{{ $client->fecha_registro?->format('Y-m-d') }}</td>
                                    <td class="text-center">{{ $client->usuario }}</td>
                                    <td class="text-center">{{ $client->expediente }}</td>
                                    <td class="col-wrap celda-texto">
                                        {{-- color: inherit, no black: si no, el nombre se queda negro
                                             y tapa el rojo de la fila, que es justo donde se mira. --}}
                                        @if($copros->isNotEmpty())
                                            {{-- El tooltip sale al pasar por el nombre o por el icono; el icono va del color del nombre. --}}
                                            <span class="copro-icono" data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="right" data-bs-custom-class="tip-copro"
                                                  title="{{ \App\Models\Client::textoCopropietarios($copros) }}">
                                                <a href="{{ route('clients.edit', $client->id) }}" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;">
                                                    {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                                </a>
                                                <i class="ti ti-users ms-1"></i>
                                            </span>
                                        @else
                                            <a href="{{ route('clients.edit', $client->id) }}" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;">
                                                {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                            </a>
                                        @endif
                                    </td>
                                    <td>
                                        {{-- 10/10: el DNI también lleva a la ficha (antes abría el alta de crédito);
                                             cae en la pestaña Préstamos, donde está "Nuevo préstamo".
                                             12/10 (Antony): nombre y DNI abren la ficha en otra pestaña. --}}
                                        <a href="{{ route('clients.edit', ['id' => $client->id, 'tab' => 'prestamos']) }}" target="_blank" rel="noopener" style="color: inherit; text-decoration: none;">
                                            {{ $client->documento }}
                                        </a>
                                    </td>
                                    <td>{{ $client->celular1 }}</td>
                                    <td class="text-center celda-texto texto-balanceado">{{ $client->zona }}</td>
                                    @php $placas = $client->textoVehiculos(); @endphp
                                    {{-- 10/10: al pasar el mouse por el giro, todas las placas de sus vehículos --}}
                                    <td class="text-center" @if($placas) data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" data-bs-custom-class="tip-copro" title="{{ $placas }}" style="cursor: help;" @endif>{{ $client->giro }}</td>
                                    <td class="text-center">{{ $client->asesor?->username ?? $client->asesor?->name }}</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('clients.show', $client->id) }}" target="_blank"
                                           class="btn btn-xs btn-primary" style="padding: 2px 8px; font-size: 10px;">
                                            Prestamo
                                        </a>
                                    </td>
                                    {{-- OCULTO 28/08 — pendiente de reestructurar los avales
                                         (ver docs/PENDIENTES.md § Avales). NO borrar: la ruta,
                                         el componente y los datos siguen intactos; esto se
                                         vuelve a mostrar quitando el @if(false).
                                    --}}
                                    @if(false)
                                    <td class="text-center">
                                        <a href="{{ route('clients.aval', $client->id) }}"
                                           class="btn btn-xs {{ ($client->avales_count ?? 0) > 0 ? 'btn-primary' : 'btn-danger' }}" style="padding: 2px 8px; font-size: 10px;">
                                            Aval
                                        </a>
                                    </td>
                                    @endif
                                    <td class="text-center">
                                        @php $waTel = preg_replace('/\D/', '', (string) $client->celular1); @endphp
                                        @if($venc >= 2 && $waTel !== '')
                                            <a href="#" wire:click.prevent="$dispatch('abrir-notifs', { clientId: {{ $client->id }} })"
                                               title="Notificaciones WhatsApp ({{ $venc }} cuotas vencidas)">
                                                <i class="ti ti-brand-whatsapp f-s-16 text-success"></i>
                                            </a>
                                            @if(isset($waEnviadosHoy[$client->id]))
                                                <i class="ti ti-checks f-s-14" style="color:#2eb85c;" title="Notificación ya enviada hoy"></i>
                                            @endif
                                        @else
                                            <i class="ti ti-brand-whatsapp f-s-16" style="color:#c9ced6;"
                                               title="{{ $venc < 2 ? 'Cliente al día — notificaciones deshabilitadas' : 'Sin número de celular' }}"></i>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="12" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="bg-primary">
                                <tr>
                                    <td colspan="2">TOTAL</td>
                                    {{-- 2 + 8 + 1 + 1 = 12 columnas (ver la cabecera) --}}
                                    <td colspan="8"></td>
                                    <td class="text-center fw-bold">{{ $totalFiltrados }}</td>
                                    <td></td>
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
                                // Mismo criterio que la tabla: sin crédito vigente (nuevo o todo cancelado) → rojo.
                                $sinVigente = ($estadoCreditos[$client->id] ?? 'sin') !== 'activo';
                            @endphp
                            <div class="card mb-2 shadow-sm {{ $sinVigente ? 'border-danger sin-vigente' : '' }}">
                                <div class="card-body p-3" style="{{ $sinVigente ? 'color: #FF0000;' : '' }}">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                        <h6 class="mb-0">
                                            @php $copros = $client->copropietariosConPlacas(); @endphp
                                            @if($copros->isNotEmpty())
                                                <span class="copro-icono" data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="bottom" data-bs-custom-class="tip-copro"
                                                      title="{{ \App\Models\Client::textoCopropietarios($copros) }}" style="{{ $sinVigente ? 'color: #FF0000;' : 'color: black;' }}">
                                                    <a href="{{ route('clients.edit', $client->id) }}" target="_blank" rel="noopener" style="color: inherit;">
                                                        {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                                    </a>
                                                    <i class="ti ti-users ms-1"></i>
                                                </span>
                                            @else
                                                <a href="{{ route('clients.edit', $client->id) }}" target="_blank" rel="noopener" style="{{ $sinVigente ? 'color: #FF0000;' : 'color: black;' }}">
                                                    {{ $client->apellido_pat }} {{ $client->apellido_mat }} {{ $client->nombre }}
                                                </a>
                                            @endif
                                        </h6>
                                        <span class="badge bg-secondary">#{{ $loop->iteration }}</span>
                                    </div>
                                    <div class="row g-1" style="font-size: 12px;">
                                        <div class="col-6"><b>DNI:</b>
                                            <a href="{{ route('clients.edit', ['id' => $client->id, 'tab' => 'prestamos']) }}" target="_blank" rel="noopener" style="color: inherit;">{{ $client->documento }}</a>
                                        </div>
                                        <div class="col-6"><b>Exp.:</b> {{ $client->expediente }}</div>
                                        {{-- 11/12 (responsive): un T.Crédito largo (notas como «Demandado Plan.-Descuento») no cabe en media
                                             tarjeta y se partía por el guion: ese renglón y el del móvil van a todo el ancho. --}}
                                        @php $colTcredito = mb_strlen(trim((string) $client->zona)) > 16 ? 'col-12' : 'col-6'; @endphp
                                        <div class="{{ $colTcredito }}"><b>Movil:</b> {{ $client->celular1 }}</div>
                                        <div class="{{ $colTcredito }}"><b>T.Credito:</b> <span class="d-inline-block">{{ $client->zona }}</span></div>
                                        @php $placas = $client->textoVehiculos(); @endphp
                                        <div class="col-6"><b>Giro:</b>
                                            <span class="d-inline-block" @if($placas) data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="bottom" data-bs-custom-class="tip-copro" title="{{ $placas }}" @endif>{{ $client->giro }}</span>
                                        </div>
                                        <div class="col-6"><b>Asesor:</b> {{ $client->asesor?->username ?? $client->asesor?->name }}</div>
                                        <div class="col-6"><b>Fecha:</b> {{ $client->fecha_registro?->format('Y-m-d') }}</div>
                                        <div class="col-6"><b>Usuario:</b> {{ $client->usuario }}</div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mt-2">
                                        <a href="{{ route('clients.show', $client->id) }}" target="_blank" class="btn btn-sm btn-primary">Prestamo</a>
                                        {{-- OCULTO 28/08 (ver docs/PENDIENTES.md § Avales) --}}
                                        @if(false)
                                        <a href="{{ route('clients.aval', $client->id) }}" class="btn btn-sm {{ ($client->avales_count ?? 0) > 0 ? 'btn-primary' : 'btn-danger' }}">Aval</a>
                                        @endif
                                        @php
                                            $vencM = $morosidad[$client->id] ?? 0;
                                            $waTelM = preg_replace('/\D/', '', (string) $client->celular1);
                                        @endphp
                                        @if($vencM >= 2 && $waTelM !== '')
                                            <button type="button" wire:click="$dispatch('abrir-notifs', { clientId: {{ $client->id }} })"
                                                    class="btn btn-sm btn-success">
                                                <i class="ti ti-brand-whatsapp"></i> WA
                                                @if(isset($waEnviadosHoy[$client->id]))<i class="ti ti-checks"></i>@endif
                                            </button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">No se encontraron resultados</div>
                        @endforelse
                        <div class="text-center mt-2">
                            <span class="badge bg-primary">Total: {{ $totalFiltrados }}</span>
                        </div>
                    </div>

                    @endif
                    {{-- Paginación (LIMIT en SQL: solo viaja la página visible) --}}
                    <div class="mt-3">
                        {{ $clients->links() }}
                    </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    {{-- Modal de notificaciones (componente hijo: sus clicks no re-renderizan la lista) --}}
    <livewire:clients.notifications-modal />

<span id="final"></span>



<style>
    /* Homologado al legacy (cliente.php + ideasweb.css .tableM): fuente Tahoma
       compacta, cabecera en mayúsculas, columnas ajustadas al contenido en una
       sola línea y scroll horizontal (.table-responsive) si excede el ancho.
       Se conserva el zebra (table-striped) que también usa el legacy. */
    .clients-legacy { font-family: Tahoma, Verdana, Geneva, sans-serif; }
    .clients-legacy th, .clients-legacy td {
        padding: 3px 6px; vertical-align: middle; white-space: nowrap;
    }
    /* El color de fila (morosidad/sin credito) se hereda en todas las celdas
       sin repetir style=color:inherit en cada td (aligera ~40KB por pagina). */
    .clients-legacy tbody td { color: inherit; }
    /* Apellidos y Nombres: puede ser largo → envuelve con tope, como el legacy. */
    .clients-legacy th.col-wrap, .clients-legacy td.col-wrap {
        white-space: normal; min-width: 180px; max-width: 300px;
    }
    /* Filas por estado (2 vencidas → naranja, 3+ → rojo, Ejecución → verde) y hover:
       el fondo inline del <tr> debe ganarle al zebra, que Bootstrap pinta con
       box-shadow inset EN CADA CELDA (se superpondría al color de la fila). */
    .clients-legacy tbody tr[style*="background-color"] > * {
        box-shadow: none !important;
        background-color: inherit !important;
    }

    /* Cliente sin credito vigente (nuevo sin credito aun, o que ya cancelo todos):
       toda la fila en el rojo del legacy (#FF0000). El rojo tiene que ir sobre las
       CELDAS. Bootstrap 5 les asigna color con `.table > :not(caption) > * > *`,
       asi que un color puesto en el <tr> nunca se ve. Esta regla tiene mas
       especificidad que la suya, por eso no hace falta !important.

       Se excluyen los .btn: llevan color propio sobre fondo de color, y
       pintarlos de rojo dejaba el boton "Aval" en rojo sobre rojo. */
    .table > tbody > tr.sin-vigente > td,
    .table > tbody > tr.sin-vigente > td a:not(.btn) {
        color: #FF0000;
    }

    /* ── Chips del filtro de morosidad ── */
    .moros-chips { display: inline-flex; gap: 6px; align-items: center; flex-wrap: wrap; }
    .moros-chip {
        display: inline-flex; align-items: center; gap: 6px;
        border: 1px solid #dee2e6; background: #fff; color: #495057;
        border-radius: 20px; padding: 3px 12px;
        font-size: 12px; font-weight: 600; line-height: 1.4;
        cursor: pointer; transition: all .15s ease;
    }
    .moros-chip:hover { transform: translateY(-1px); box-shadow: 0 2px 8px rgba(0, 0, 0, .14); }
    .moros-chip .dot { width: 9px; height: 9px; border-radius: 50%; flex: 0 0 auto; }
    .moros-chip .n {
        background: rgba(0, 0, 0, .08); border-radius: 10px;
        padding: 0 7px; font-size: 11px; font-weight: 700;
    }
    /* Son <a>, no <button>: hay que anular el subrayado y heredar el color. */
    .moros-chip, .moros-chip:hover, .moros-chip:focus { text-decoration: none; }
    .moros-chip--verde .dot { background: #2eb85c; }
    .moros-chip--naranja .dot { background: #fd7e14; }
    .moros-chip--rojo .dot { background: #dc3545; }
    .moros-chip--critico .dot { background: #7b1e2b; }
    .moros-chip--verde.is-active { background: #2eb85c; border-color: #2eb85c; color: #fff; }
    .moros-chip--naranja.is-active { background: #fd7e14; border-color: #fd7e14; color: #fff; }
    .moros-chip--rojo.is-active { background: #dc3545; border-color: #dc3545; color: #fff; }
    .moros-chip--critico.is-active { background: #7b1e2b; border-color: #7b1e2b; color: #fff; }
    /* Ejecucion: gris pizarra, fuera de la escala rojo/naranja/verde a proposito. */
    .moros-chip--ejecucion { color: #3b4a5a; border-color: #b9c2cc; }
    .moros-chip--ejecucion.is-active { background: #3b4a5a; border-color: #3b4a5a; color: #fff; }
    /* Rotulo del grupo: dice "vencidas" una vez en vez de repetirlo en 2, 3 y 4+. */
    .moros-rotulo {
        font-size: 11px; font-weight: 600; color: #868e96;
        margin-left: 1px; letter-spacing: .2px;
    }
    /* Separador entre los dos ejes (grado de mora | estado legal). */
    .moros-sep {
        width: 1px; height: 18px; background: #dee2e6;
        margin: 0 4px; display: inline-block;
    }
    .moros-chip--limpiar { color: #6c757d; border-style: dashed; }
    .moros-chip.is-active .dot { background: #fff; }
    .moros-chip.is-active .n { background: rgba(255, 255, 255, .25); }
</style>
<style>
    /* Tooltip Bootstrap del icono de copropietarios (10/10): texto a la izquierda, una persona por línea. */
    .tip-copro .tooltip-inner { text-align: left; max-width: 320px; padding: 6px 10px; }
    .tip-copro .tooltip-inner small { opacity: .8; }
</style>
<script>
    // Tooltip del icono de copropietarios, BAJO DEMANDA (mismo patrón que Caja General 1):
    // se instancia al pasar el mouse o enfocar, así sobrevive a los morphs de Livewire
    // (una fila nueva llega sin instancia y se crea al primer hover) y no cuesta nada al cargar.
    if (!window.__tooltipCoproListo) {
        window.__tooltipCoproListo = true;
        const tooltipCopro = (e) => {
            if (typeof bootstrap === 'undefined') return;
            const el = e.target.closest('[wire\\:name="clients"] [data-bs-toggle="tooltip"]');
            if (!el || el.dataset.tipListo) return;
            el.dataset.tipListo = '1';
            bootstrap.Tooltip.getOrCreateInstance(el).show();
        };
        document.addEventListener('mouseover', tooltipCopro, { passive: true });
        document.addEventListener('focusin', tooltipCopro, { passive: true });
    }
</script>
</div>
