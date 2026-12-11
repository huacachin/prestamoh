{{-- El alta vive oculta desde que se abre la pestaña; "Nuevo préstamo" solo la
     muestra (Alpine, fade in), sin pedir nada al servidor. Se cierra con
     Cancelar (evento del botón) o al guardar (evento Livewire `prestamo-creado`). --}}
<div x-data="{ abierto: false }"
     x-on:prestamo-creado.window="abierto = false"
     x-on:prestamo-cancelado="abierto = false">
    <style>
        .alta-prestamo { background: #fffdf5; }
        /* 20/11 (Antony): el préstamo cuyos pasos muestra la ruta va sombreado en amarillo Huacachin (el mismo de
           la fila con recibos abiertos del reporte de pagos y de las cuotas vencidas en Morosos). Bootstrap pinta
           la cebra y el hover con un box-shadow interior sobre la celda, que teñiría el amarillo; se apaga igual. */
        .tabla-prestamos tbody tr.fila-en-ruta > td {
            background-color: #ffff00 !important;
            --bs-table-bg-type: transparent; --bs-table-accent-bg: transparent; --bs-table-bg-state: transparent; box-shadow: none;
        }
        /* 11/12 (responsive): las celdas ya no se parten («Cód/igo», «6,800/.00»), así que la tabla mide lo que su
           contenido y se desplaza dentro de su caja. Al desplazarla, el Código queda fijo a la izquierda (el N° pasa
           por debajo) y, desde 992 px, la columna Op. a la derecha: cronograma, cobrar, pasos y editar siguen a la
           vista. En el celular Op. no se fija (se comería media pantalla). Fondo propio en las celdas fijas para que
           no se transparenten las columnas que pasan por debajo: el azul de la cabecera (lo pinta el thead), blanco
           en las filas sin color; la cebra gris, el amarillo de la ruta, el verde del recién creado y el hover
           conservan el suyo. Por debajo de 768 px cada fila es una tarjeta (.tabla-tarjetas de la capa adaptable;
           lo propio de esta tabla, en adaptable/_expediente.scss). */
        @media (min-width: 768px) {
            .tabla-prestamos > thead > tr,
            .tabla-prestamos > thead > tr > th:nth-child(2) { background-color: inherit; }
            .tabla-prestamos > thead > tr > th:nth-child(2),
            .tabla-prestamos > tbody > tr > td:nth-child(2) { position: sticky; left: -1px; z-index: 1; }
            .tabla-prestamos > thead > tr > th:nth-child(2) { z-index: 3; }
            .tabla-prestamos > tbody > tr:not([class*="table-"]) > td:nth-child(2) { --bs-table-bg: #fff; }
            .tabla-prestamos > thead > tr > th:nth-child(2)::after,
            .tabla-prestamos > tbody > tr > td:nth-child(2)::after {
                content: ""; position: absolute; top: 0; bottom: 0; right: -1px; width: 1px; background: rgba(0, 0, 0, .18); pointer-events: none;
            }
            /* Para que a 1440 quepa sin desplazarse: relleno lateral de 3 px (era 8; el sistema viejo usaba 1) y los
               botones de Op. de dos en dos (cronograma · cobrar arriba, pasos · editar abajo) en vez de una fila de 140 px. */
            .tabla-prestamos.table-sm > :not(caption) > * > * { padding-left: 3px !important; padding-right: 3px !important; }
            .acciones-prestamo { display: flex; flex-wrap: wrap; justify-content: center; gap: 3px; width: 5.25rem; margin: 0 auto; }
        }
        /* En pantallas anchas sobra sitio: los botones de Op. vuelven a ir en una sola fila, como antes. */
        @media (min-width: 1600px) {
            .acciones-prestamo { flex-wrap: nowrap; width: auto; }
        }
        @media (min-width: 992px) {
            .tabla-prestamos > thead > tr > th:last-child,
            .tabla-prestamos > tbody > tr > td:last-child { position: sticky; right: -1px; z-index: 1; }
            .tabla-prestamos > thead > tr > th:last-child { background-color: inherit; z-index: 3; }
            .tabla-prestamos > tbody > tr:not([class*="table-"]) > td:last-child { --bs-table-bg: #fff; }
            .tabla-prestamos > thead > tr > th:last-child::before,
            .tabla-prestamos > tbody > tr > td:last-child::before {
                content: ""; position: absolute; top: 0; bottom: 0; left: -1px; width: 1px; background: rgba(0, 0, 0, .18); pointer-events: none;
            }
        }
    </style>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
        <h6 class="mb-0" style="color:red;">
            Préstamos <span class="text-muted small fw-normal">({{ $conteo }})</span>
        </h6>
        @if($puedeCrear && $bloqueoPrestamo)
            {{-- 06/11 (Antony): a un cliente cesado no se le presta; primero hay que darlo de alta. --}}
            <div class="small rounded px-2 py-1" style="background:#fdecea; color:#a1271b;">
                <i class="ti ti-ban"></i> {{ $bloqueoPrestamo }}
                @can('registro.cesados')
                    <a href="{{ route('clients.ceased', ['documento' => $client->documento]) }}" class="ms-1">Ir a Cliente Cesados</a>
                @endcan
            </div>
        @elseif($puedeCrear)
            <button type="button" class="btn btn-sm btn-success" x-show="! abierto"
                    x-on:click="abierto = true; setTimeout(() => $refs.alta.querySelector('input[name=impopres]')?.focus(), 320)">
                <i class="ti ti-plus"></i> Nuevo préstamo
            </button>
        @endif
    </div>

    {{-- ════════ Alta de crédito, aquí mismo (el formulario de /credits/create/{id}) ════════ --}}
    @if($puedeCrear && ! $bloqueoPrestamo)
        <div class="border rounded p-2 mb-3 alta-prestamo" x-ref="alta" style="display:none;"
             x-show="abierto" x-transition.opacity.duration.300ms>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="fw-semibold small" style="color:red;"><i class="ti ti-plus"></i> Nuevo préstamo para {{ $client->fullName() }}</span>
            </div>
            <livewire:credits.create :clientId="$clientId" :embebido="true" :key="'alta-'.$clientId" />
        </div>
    @endif

    {{-- ════════ Tabla ════════ --}}
    @if($credits->isEmpty())
        <p class="text-muted small mb-0">Este cliente aún no tiene préstamos.</p>
    @else
        <div class="table-responsive" style="max-height: 60vh; overflow: auto;">
            <table class="table table-bordered table-striped table-hover table-sm mb-0 tabla-prestamos tabla-tarjetas" style="font-size: 11px;">
                <thead class="bg-primary" style="position: sticky; top: 0; z-index: 2;">
                    <tr>
                        <th class="text-center">N°</th>
                        <th class="text-center">Código</th>
                        <th class="text-center">Fecha</th>
                        <th class="text-center">Vence</th>
                        <th class="text-end">Capital</th>
                        <th class="text-center">%</th>
                        <th class="text-center">C.</th>
                        <th class="text-center">T.C.</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Pagado</th>
                        {{-- 04/12 (Antony): como en el historial de la ficha. La primera "Mora A." = mora acumulada
                             pagada; la de título rojo = la acumulada pendiente, ya descontado lo pagado. --}}
                        <th class="text-end">Mora</th>
                        <th class="text-end">Mora A.</th>
                        <th class="text-end">Exce.</th>
                        <th class="text-end">Saldo</th>
                        <th class="text-end" style="color:red;">Mora A.</th>
                        <th class="text-center">Situación</th>
                        <th class="text-center">Asesor</th>
                        <th class="text-center">Usuario</th>
                        <th class="text-center">Op.</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($credits as $credit)
                        @php
                            $interes = round((float) $credit->importe * (float) $credit->interes / 100, 2);
                            if ((int) $credit->tipo_planilla === 3) {
                                $interes = round($interes * max(1, (int) $credit->cuotas), 2);
                            }
                            $total = (float) $credit->importe + $interes;
                            $pagado = $resumen[$credit->id]['pagado'] ?? 0.0;
                            // Solo un crédito activo debe algo: el cancelado o refinanciado
                            // puede dejar cuotas sin aplicar en el cronograma (refi legacy), pero su deuda ya no está aquí.
                            $saldo = $credit->situacion === 'Activo' ? ($resumen[$credit->id]['saldo'] ?? max(0.0, $total - $pagado)) : 0.0;
                            $badge = match ($credit->situacion) {
                                'Activo' => 'bg-success',
                                'Refinanciado' => 'bg-warning text-dark',
                                default => 'bg-secondary',
                            };
                            $esNuevo = $recienCreado === $credit->id;
                            // 20/11: el préstamo cuyos pasos muestra la ruta de arriba (fila en amarillo).
                            $enRuta = $prestamoDeLaRuta === $credit->id;
                        @endphp
                        <tr @class(['table-success fila-nueva' => $esNuevo, 'fila-en-ruta' => $enRuta]) wire:key="prestamo-{{ $credit->id }}"
                            @if($enRuta) aria-current="true" title="La ruta de arriba muestra los pasos de este préstamo" @endif>
                            <td class="text-center celda-indice" data-label="N°">{{ $loop->iteration }}</td>
                            <td class="text-center fw-bold celda-titulo" data-label="Código">
                                @if($puedeVerCreditos)
                                    <a href="{{ route('credits.show', $credit->id) }}" style="color: black;">{{ $credit->id }}</a>
                                @else
                                    {{ $credit->id }}
                                @endif
                                @if($esNuevo)<span class="badge bg-success ms-1" style="font-size:9px;">nuevo</span>@endif
                            </td>
                            <td class="text-center" data-label="Fecha">{{ $credit->fecha_prestamo?->format('d/m/Y') }}</td>
                            <td class="text-center" data-label="Vence">{{ $credit->fecha_vencimiento?->format('d/m/Y') }}</td>
                            <td class="text-end" data-label="Capital">{{ number_format((float) $credit->importe, 2) }}</td>
                            <td class="text-center" data-label="%">{{ (int) $credit->interes == (float) $credit->interes ? (int) $credit->interes : number_format((float) $credit->interes, 2) }}</td>
                            <td class="text-center" data-label="C.">{{ $credit->cuotas }}</td>
                            <td class="text-center" data-label="T.C.">{{ $credit->tipoPlanillaLabel() }}</td>
                            <td class="text-end" data-label="Total">{{ number_format($total, 2) }}</td>
                            <td class="text-end" data-label="Pagado">{{ number_format($pagado, 2) }}</td>
                            @php $m = $mora[$credit->id] ?? ['mora' => 0.0, 'mora_acum' => 0.0, 'excedente' => 0.0, 'mora_sin_cobrar' => 0.0, 'mora_acum_total' => 0.0]; @endphp
                            <td class="text-end text-nowrap" data-label="Mora">{{ number_format($m['mora'], 2) }}</td>
                            <td class="text-end text-nowrap" data-label="Mora A.">{{ number_format($m['mora_acum'], 2) }}</td>
                            <td class="text-end text-nowrap" data-label="Exce.">{{ number_format($m['excedente'], 2) }}</td>
                            <td class="text-end {{ $saldo > 0 ? 'fw-bold text-danger' : '' }}" data-label="Saldo">{{ number_format($saldo, 2) }}</td>
                            {{-- La pendiente en la celda; el total acumulado (pagada + pendiente) en el tooltip de Bootstrap. --}}
                            <td class="text-end text-nowrap celda-mora-pendiente" data-label="Mora A." @if($m['mora_acum_total'] > 0) data-bs-toggle="tooltip" title="Total acumulado: S/ {{ number_format($m['mora_acum_total'], 2) }}" style="cursor:help;" @endif>{{ $m['mora_sin_cobrar'] > 0 ? number_format($m['mora_sin_cobrar'], 2) : '' }}</td>
                            <td class="text-center celda-situacion" data-label="Situación"><span class="badge {{ $badge }}" style="font-size:9px;">{{ $credit->situacion }}</span></td>
                            <td class="text-center" data-label="Asesor">{{ $credit->asesor ?: '-' }}</td>
                            <td class="text-center" data-label="Usuario">{{ $credit->user?->username ?? $credit->usuario ?? '-' }}</td>
                            <td class="text-center text-nowrap celda-acciones">
                                <div class="acciones-prestamo">
                                {{-- 27/11 (Antony, ficha 1493): el cronograma y el cobro llevan de dónde se vino, para que su
                                     "Regresar" vuelva a esta pestaña (con el préstamo abierto en la ruta, si lo había). --}}
                                @php $regreso = ['desde' => 'expediente'] + ($prestamo ? ['prestamo' => $prestamo] : []); @endphp
                                @if($puedeVerCreditos)
                                    <a href="{{ route('credits.schedule', ['id' => $credit->id] + $regreso) }}" class="btn btn-xs btn-outline-primary" style="padding: 1px 6px; font-size: 10px;" title="Cronograma">
                                        <i class="ti ti-calendar"></i>
                                    </a>
                                @endif
                                @if($credit->situacion === 'Activo')
                                    @can('pagos')
                                        <a href="{{ route('payments.create', ['creditId' => $credit->id] + $regreso) }}" class="btn btn-xs btn-outline-success" style="padding: 1px 6px; font-size: 10px;" title="Cobrar">
                                            <i class="ti ti-currency-dollar"></i>
                                        </a>
                                    @endcan
                                    {{-- 20/11: ver en la ruta los pasos de este préstamo. --}}
                                    @if(! $enRuta)
                                        <button type="button" class="btn btn-xs btn-outline-primary" style="padding: 1px 6px; font-size: 10px;"
                                                wire:click="$parent.$set('prestamo', '{{ $credit->id }}')" title="Ver en la ruta los pasos de este préstamo">
                                            <i class="ti ti-route"></i> Pasos
                                        </button>
                                    @endif
                                    {{-- 20/11: se edita mientras no tenga el contrato emitido (y, como siempre, el día del registro). --}}
                                    @if($puedeVerCreditos && ($edicion[$credit->id]['editable'] ?? false))
                                        <a href="{{ route('credits.edit', ['id' => $credit->id, 'desde' => 'expediente']) }}" class="btn btn-xs btn-outline-warning"
                                           style="padding: 1px 6px; font-size: 10px;" title="Editar el préstamo">
                                            <i class="ti ti-edit"></i>
                                        </a>
                                    @elseif($puedeVerCreditos && ($edicion[$credit->id]['contrato'] ?? false))
                                        <span class="text-muted" style="padding: 1px 4px; font-size: 12px;" title="{{ \App\Support\EdicionCredito::MOTIVO_CONTRATO }}">
                                            <i class="ti ti-lock" aria-hidden="true"></i><span class="visually-hidden">Edición bloqueada: contrato emitido</span>
                                        </span>
                                    @endif
                                @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
