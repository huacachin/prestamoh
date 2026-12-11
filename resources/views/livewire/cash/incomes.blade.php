<div class="container-fluid"
     x-data="{
        open: false, idx: 0, items: [], manageUrl: '',
        // Fila 'congelada' (02/10, Antony, igual que egresos): al abrir las fotos, la
        // fila conserva el color de hover aunque el visor se cierre; se suelta con un
        // clic en cualquier otro lado (fuera del visor y de la cámara).
        selectedId: null,
        openLightbox(items, manageUrl, rowId = null) {
            if (! items || ! items.length) return;
            this.items = items;
            this.manageUrl = manageUrl || '';
            this.idx = 0;
            this.open = true;
            if (rowId !== null) this.selectedId = rowId;
        },
        deselect(e) {
            if (this.selectedId === null) return;
            if (e.target.closest('.huac-lb') || e.target.closest('[data-foto-fila]')) return;
            this.selectedId = null;
        },
        close() { this.open = false; },
        next() { this.idx = (this.idx + 1) % this.items.length; },
        prev() { this.idx = (this.idx - 1 + this.items.length) % this.items.length; },
     }"
     @click.window="deselect($event)">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">INGRESOS</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-home-dollar f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Caja</span>
                    </a>
                </li>
                <li class="d-flex active">
                    <a href="#" class="f-s-14">Ingresos</a>
                </li>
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
                            <div class="col-12 col-md-6 col-xl-5">
                                <label class="form-label mb-0 small"><b>BUSCAR X</b></label>
                                <div class="d-flex flex-wrap column-gap-3 row-gap-1 mb-1">
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model.defer="tipo" value="1" id="tipoA">
                                        <label class="form-check-label small" for="tipoA">A</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model.defer="tipo" value="2" id="tipoMotivo">
                                        <label class="form-check-label small" for="tipoMotivo">Motivo</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model.defer="tipo" value="3" id="tipoAsesor">
                                        <label class="form-check-label small" for="tipoAsesor">Asesor</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input me-1" type="radio" wire:model.defer="tipo" value="4" id="tipoUsuario">
                                        <label class="form-check-label small" for="tipoUsuario">Usuario</label>
                                    </div>
                                </div>
                                {{-- Historial propio (datalist + localStorage via data-search-history
                                     en custom.js): Chrome no guarda autofill de cajas de búsqueda. --}}
                                <input type="text" name="compra" autocomplete="on" class="form-control form-control-sm"
                                       wire:model.defer="compra"
                                       list="incomes_search_hist"
                                       data-search-history="cash_incomes"
                                       placeholder="Ingrese el texto a buscar">
                                <datalist id="incomes_search_hist" wire:ignore></datalist>
                            </div>

                            <div class="col-6 col-md-3 col-xl-2">
                                <label class="form-label mb-0 small"><b>Fecha Inicio</b></label>
                                <input type="text" name="fei" autocomplete="off" class="form-control form-control-sm dates" wire:model.defer="fei">
                            </div>

                            <div class="col-6 col-md-3 col-xl-2">
                                <label class="form-label mb-0 small"><b>Fecha Fin</b></label>
                                <input type="text" name="fef" autocomplete="off" class="form-control form-control-sm dates" wire:model.defer="fef">
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="ti ti-search f-s-12"></i> Buscar
                            </button>
                            @can('caja.ingresos')
                                <a href="{{ route('cash.incomes.create') }}" class="btn btn-sm btn-danger">
                                    <i class="ti ti-plus f-s-12"></i> Agregar Nuevo
                                </a>
                            @endcan
                            <a href="{{ route('exports.incomes', ['tipo' => $tipo, 'compra' => $compra, 'fei' => $fei, 'fef' => $fef]) }}"
                               target="_blank"
                               class="btn btn-sm btn-success">
                                <i class="ti ti-file-spreadsheet f-s-12"></i> Excel
                            </a>
                            {{-- 18/09 (Antony): dos botones explícitos para recorrer la tabla,
                                 que tiene su propio scroll (max-height 70vh). Antes era uno
                                 flotante que alternaba y caía sobre el menú lateral. --}}
                            <x-scroll-bottom-btn scrollable="#incomesTable" dir="down" />
                            <x-scroll-bottom-btn scrollable="#incomesTable" dir="up" />
                        </div>
                    </form>

                    @php
                        $puedeEditarHistorico = auth()->user()->can('caja.editar-historico');
                        $puedeEliminar       = auth()->user()->can('caja.eliminar');
                        $hoy = now()->format('Y-m-d');
                    @endphp

                    {{-- Tabla en todos los anchos (11/12, responsive): en celular se desplaza dentro
                         de su caja con la primera columna fija (tabla-fija-1). Desde el 18/09 el
                         contenedor había perdido su </div> de cierre y las tarjetas de celular quedaban
                         dentro de este d-none: en el celular no se veía ningún ingreso. --}}
                    <div class="position-relative">
                    @include('livewire.partials._tope-filas')
                        <div id="incomesTable" class="table-responsive" style="max-height: 70vh; overflow: auto;">
                        <table class="table table-bordered table-hover table-autofit incomes-legacy tabla-fija-1">
                            <thead style="position: sticky; top: 0; z-index: 2;">
                                <tr>
                                    <th class="text-center" style="background:#949696;">Op</th>
                                    <th class="text-center" style="background:#005F8C;">N°</th>
                                    <th class="text-center" style="background:#949696;"><i class="ti ti-camera"></i></th>
                                    <th class="text-center col-fecha" style="background:#005F8C;">Fecha</th>
                                    <th class="text-center" style="background:#949696;">Usuario</th>
                                    <th class="text-center" style="background:#005F8C;">Asesor</th>
                                    <th class="text-center" style="background:#949696;">A</th>
                                    <th class="col-wrap" style="background:#005F8C;">Motivo</th>
                                    <th class="text-end" style="background:#949696;">S/.</th>
                                </tr>
                            </thead>
                            <tbody>
                            @forelse($rows as $row)
                                @php
                                    // Legacy: striping $color = ["#ffffff", "#F2F2EC"], $contador++ ANTES de pintar
                                    // → 1ª fila (iteration=1) => #F2F2EC, 2ª => #ffffff
                                    $rowBg = ($loop->iteration % 2 === 0) ? '#ffffff' : '#F2F2EC';
                                    // Legacy: solo modo='Otros' en rojo. CREDITO no recibe color especial.
                                    $rowColor = ($row['modo'] === 'Otros') ? 'color: red;' : '';
                                    // Regla 04/09: solo el director edita lo de todos; el resto,
                                    // SOLO sus propios movimientos del día (ver-todo ya no da edición).
                                    $canEdit = $row['editable'] && ($puedeEditarHistorico || (
                                        $row['date']?->format('Y-m-d') === $hoy
                                        && (int) $row['user_id'] === (int) auth()->id()
                                    ));
                                @endphp
                                <tr style="background-color: {{ $rowBg }}; {{ $rowColor }}"
                                    data-bg="{{ $rowBg }}"
                                    :class="{ 'fila-sel': selectedId === {{ $row['id'] }} }"
                                    onmouseover="this.style.backgroundColor='#CCFF66'"
                                    onmouseout="this.style.backgroundColor=this.getAttribute('data-bg')">
                                    <td class="text-center">
                                        @if($canEdit)
                                            <a href="{{ route('cash.incomes.edit', $row['id']) }}" title="Editar">
                                                <i class="ti ti-edit f-s-16 text-primary"></i>
                                            </a>
                                        @endif
                                    </td>
                                    <td class="text-center">{{ $loop->iteration }}</td>
                                    <td class="text-center">
                                        @if($row['kind'] === 'income')
                                            @if(isset($galleries[$row['id']]))
                                                {{-- Tiene fotos → abre el lightbox inline. Items inline
                                                     (no mapa x-data) para que Livewire los regenere
                                                     frescos en cada render/filtro. --}}
                                                <a href="#" data-foto-fila
                                                   @click.prevent="openLightbox({{ \Illuminate\Support\Js::from($galleries[$row['id']]['items']) }}, {{ \Illuminate\Support\Js::from($galleries[$row['id']]['manageUrl']) }}, {{ $row['id'] }})"
                                                   title="Ver adjuntos ({{ $row['attachments_count'] ?? 0 }})"
                                                   style="cursor: zoom-in;">
                                                    <i class="ti ti-camera f-s-16 text-info"></i>
                                                    @if(($row['attachments_count'] ?? 0) > 0)
                                                        <span class="badge bg-info" style="font-size:9px; padding:1px 4px;">
                                                            {{ $row['attachments_count'] }}
                                                        </span>
                                                    @endif
                                                </a>
                                            @else
                                                {{-- Sin fotos → va a la galería para subir --}}
                                                <a href="{{ route('cash.incomes.gallery', $row['id']) }}"
                                                   title="Subir adjuntos">
                                                    <i class="ti ti-camera f-s-16 text-muted"></i>
                                                </a>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-center col-fecha">{{ $row['date']?->format('d/m/Y') }}</td>
                                    <td>{{ $row['usuario'] }}</td>
                                    <td>{{ $row['asesor'] }}</td>
                                    <td class="text-center">{{ $row['reason'] }}</td>
                                    <td class="col-wrap">{{ $row['detail'] }}</td>
                                    <td class="text-end fw-bold">{{ number_format($row['total'], 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="9" class="py-4 text-muted text-center">No se encontraron resultados</td>
                                </tr>
                            @endforelse
                            </tbody>
                            <tfoot class="incomes-foot">
                                {{-- 11/12: con Excedente el pie tiene 7 filas; con rowspan fijo en 6 la fila Mora
                                     se corría a la izquierda (debajo de «Total»). --}}
                                <tr>
                                    <td colspan="5" rowspan="{{ $toexce > 0 ? 7 : 6 }}" class="text-center align-middle fw-bold" style="font-size: 14px;">Total</td>
                                    <td></td>
                                    <td></td>
                                    <td class="text-end fw-bold">{{ number_format($totalGeneral, 2) }}</td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td class="text-center"><b>Fijos</b></td>
                                    <td class="text-end fw-bold">{{ number_format($tofijo, 2) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    {{-- Legacy: solo el rótulo "Otros" va en rojo (<font color=red>), el monto no --}}
                                    <td class="text-center"><b><font color="red">Otros</font></b></td>
                                    <td class="text-end fw-bold">{{ number_format($totros, 2) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td class="text-center"><b>Capital</b></td>
                                    <td class="text-end fw-bold">{{ number_format($tocapi, 2) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                <tr>
                                    <td class="text-center"><b>Interes</b></td>
                                    <td class="text-end fw-bold">{{ number_format($totinte, 2) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                                @if($toexce > 0)
                                    <tr>
                                        <td class="text-center"><b>Excedente</b></td>
                                        <td class="text-end fw-bold">{{ number_format($toexce, 2) }}</td>
                                        <td></td>
                                        <td></td>
                                    </tr>
                                @endif
                                <tr>
                                    <td class="text-center"><b>Mora</b></td>
                                    <td class="text-end fw-bold">{{ number_format($totmora, 2) }}</td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                        </div>{{-- /#incomesTable --}}

                        {{-- 18/09: el botón flotante se movió a la barra de filtros, junto a
                             Excel: en left:24px caía ENCIMA del menú lateral (17rem) y
                             nadie lo veía. Ahora son dos, y están donde en las otras 22
                             pantallas. --}}
                    </div>{{-- /position-relative --}}

                    <style>
                        /* Colores legacy (ingresos.php): cabecera azul/gris, filas blanco/#F2F2EC */
                        .incomes-legacy thead th { color: #fff; }
                        /* Fila con las fotos abiertas (02/10): se queda con el color de hover
                           (!important gana al background inline que restaura el mouseout). */
                        .incomes-legacy tbody tr.fila-sel { background-color: #CCFF66 !important; }
                        /* Homologado al legacy (ingresos.php + ideasweb.css .texto/.tableM): fuente
                           Tahoma compacta — filas 12px, cabecera 10px mayúsculas. Con los anchos en %
                           reproduce el ancho de texto del sistema viejo y evita el salto a 2 líneas
                           que provoca la fuente (más ancha) del tema. A y Motivo van sin ancho
                           (absorben el sobrante), igual que el legacy. */
                        .incomes-legacy { font-family: Tahoma, Verdana, Geneva, sans-serif; }
                        /* La tabla ocupa el 100% (lo que ya hace table-autofit), pero el
                           sobrante NO se reparte entre todas: se lo lleva entero Motivo.
                           Lo consigue el width:100% de .col-wrap mas abajo; el resto de
                           columnas, al ir en nowrap, se quedan en el ancho de su texto. */
                        /* Cada columna se dimensiona a su contenido (tbody) en una sola línea; si la
                           tabla excede el ancho, el contenedor .table-responsive da scroll horizontal
                           (igual que el .table-scroll del legacy). Sin anchos en % que aprieten. */
                        /* El !important es obligado: _custom.scss define un global
                           `th, td { white-space: normal !important }` que gana a cualquier
                           selector por especifico que sea. Sin esto las columnas parten
                           a dos lineas aunque se les fije nowrap. */
                        .incomes-legacy th, .incomes-legacy td {
                            padding: 3px 6px; vertical-align: top;
                            white-space: nowrap !important;
                        }
                        /* Motivo/Detalle: ancho FIJO — el texto largo envuelve hacia abajo
                           en vez de ensanchar la tabla (width+min+max iguales para que el
                           layout auto no lo estire; break-word por si hay tokens largos). */
                        .incomes-legacy th.col-wrap, .incomes-legacy td.col-wrap {
                            white-space: normal !important;
                            /* width:100% sobre una sola columna es el modo de que absorba
                               todo el espacio libre: las demas ya no pueden encogerse mas
                               porque van en nowrap. El min-width es el suelo cuando la
                               tabla se estrecha; sin max-width, para poder crecer. */
                            width: 100%;
                            min-width: 260px;
                            max-width: none;
                            overflow-wrap: break-word;
                        }
                        /* Fecha: un poco más de aire. */
                        .incomes-legacy th.col-fecha, .incomes-legacy td.col-fecha { min-width: 92px; }
                        /* tfoot legacy: texto negro sobre fondo claro */
                        .incomes-legacy tfoot.incomes-foot td {
                            color: #000;
                            background-color: #F2F2EC;
                            position: -webkit-sticky;
                            position: sticky;
                            bottom: 0;
                            z-index: 3;
                        }
                        /* 11/12 (responsive): el pie queda fijo abajo de la caja con sus filas una sobre
                           otra. Antes todas las celdas iban a bottom:0 y las 6-7 filas se encimaban en la
                           última línea: el bloque «Total» (cinco columnas de ancho y seis filas de alto)
                           tapaba las primeras columnas de las últimas filas y los totales se leían
                           encimados. Cada fila sube lo que miden las de abajo (21 px: interlineado y
                           relleno fijos aquí para que el cálculo no dependa de la regla global de
                           celdas). Con border-collapse, Chrome deja rendijas de 1 px entre las celdas
                           fijas por donde se ve el texto de las filas de abajo (también si se fija el
                           <tfoot> entero): el contorno del color de la grilla las tapa y se ve como el
                           borde de siempre. */
                        .incomes-legacy tfoot.incomes-foot td {
                            line-height: 18px;
                            padding-top: 1px !important;
                            padding-bottom: 1px !important;
                            outline: 1px solid var(--bs-table-border-color, #dee2e6);
                            left: auto; /* «Total» no se fija a la izquierda con tabla-fija-1 */
                        }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(2) > td { bottom: 21px; }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(3) > td { bottom: 42px; }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(4) > td { bottom: 63px; }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(5) > td { bottom: 84px; }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(6) > td { bottom: 105px; }
                        .incomes-legacy tfoot.incomes-foot tr:nth-last-child(7) > td { bottom: 126px; }
                        .incomes-legacy tfoot.incomes-foot tr:first-child > td[rowspan] { bottom: 0; }
                                            </style>

                </div>
            </div>
        </div>
    </div>
<span id="final"></span>

    {{-- Lightbox compartido (visor de adjuntos al hacer clic en la cámara) --}}
    @include('livewire.cash.partials._lightbox')
</div>
