{{-- Barra "Ruta del expediente" (20/11/2026): el paso a paso de un préstamo, con el estado de cada paso.
     · En la ficha del cliente (componente Clients\RutaExpediente) es la navegación: cada paso abre su
       pantalla, se recorre con Anterior / Siguiente y, si el cliente tiene varios préstamos activos, se
       elige de cuál se ven los pasos.
     · En el alta de cliente es el único indicador de pasos y sigue al wizard (RutaExpediente::enAlta trae
       'actual', el paso en el que se está, y 'aviso', qué se hace ahí).
     Recibe: $ruta (App\Support\RutaExpediente), $tab (pestaña abierta o null), $navegable (bool) y,
     opcional, $prestamos (RutaExpediente::prestamosActivos, para elegir préstamo). --}}
@use('App\Support\RutaExpediente', 'Ruta')
@php
    $siguiente = $ruta['siguiente'];
    $porcentaje = $ruta['total'] > 0 ? (int) round($ruta['hechos'] / $ruta['total'] * 100) : 0;
    $aviso = $ruta['aviso'] ?? null;
    $prestamos = $prestamos ?? [];
    $enAlta = ($ruta['actual'] ?? null) !== null;
    // Pasos de la pantalla abierta: en el alta lo dice la ruta; en la ficha, los de la pestaña (Documentos
    // y SIGM comparten pantalla).
    $actuales = $enAlta
        ? [$ruta['actual']]
        : array_column(array_filter($ruta['pasos'], fn (array $p) => $tab !== null && $p['tab'] === $tab), 'clave');
    // El paso resaltado: en el alta, donde se está ("Estás aquí"); en la ficha, el que falta ("Sigue este").
    $resaltado = $enAlta ? $ruta['actual'] : ($siguiente['clave'] ?? null);
    $etiqueta = $enAlta ? 'Estás aquí' : 'Sigue este';
    $enElQueToca = $siguiente !== null && $tab !== null && $siguiente['tab'] === $tab;
    // Anterior / Siguiente: las pantallas de la ruta en su orden, sin las de los pasos que no aplican.
    $pantallas = [];
    foreach ($ruta['pasos'] as $p) {
        if ($p['estado'] !== Ruta::NO_APLICA || $p['tab'] === $tab) {
            $pantallas[$p['tab']] ??= $p['nombre'];
        }
    }
    $orden = array_keys($pantallas);
    $posicion = $tab !== null ? array_search($tab, $orden, true) : false;
    $anterior = $posicion !== false && $posicion > 0 ? $orden[$posicion - 1] : null;
    $posterior = $posicion !== false && $posicion < count($orden) - 1 ? $orden[$posicion + 1] : null;
@endphp
<div class="ruta-expediente mb-3">
    <style>
        .ruta-expediente { border: 1px solid #e3e6ee; border-radius: 8px; padding: 10px 12px; background: #fff; }
        .ruta-cabecera { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-bottom: 6px; }
        .ruta-titulo { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; }
        /* 20/11 (Antony: "ese select de préstamos que sea más visible"… "algo más sutil"): sin recuadro; el
           selector lleva borde y fondo azul claro y la letra un punto más grande que el resto de la barra.
           !important: el tema fija la letra de todos los .form-select en 10px. */
        .ruta-prestamo { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; color: #3a4152; }
        .ruta-prestamo select.form-select { padding: 1px 24px 1px 7px; border: 1px solid #0a6fb0; background-color: #f1f7fc; color: #0a3f66;
                                            background-position: right 6px center; background-size: 12px 10px; line-height: 1.3;
                                            font-size: 11px !important; font-weight: 700; cursor: pointer; max-width: 100%; }
        .ruta-prestamo select.form-select:focus { box-shadow: 0 0 0 2px rgba(10, 111, 176, .2); }
        .ruta-prestamo-uno { color: #0a3f66; font-weight: 700; }
        .ruta-prestamo-cuantos { font-size: 11px; color: #5b6472; white-space: nowrap; }
        .ruta-avance { font-size: 12px; font-weight: 600; color: #3a4152; }
        .ruta-barra { height: 6px; border-radius: 3px; background: #e6e9f0; overflow: hidden; margin-bottom: 8px; }
        .ruta-barra > div { height: 6px; border-radius: 3px; background: #1a7a34; }
        /* Rejilla, no flex: si no caben en una fila, los que bajan conservan su ancho en vez de estirarse.
           11/12 (responsive): relleno y separación de 6 px para que «Documentos» quepa entero en la caja de 118 px
           (se partía en «Documento / s» en tablet y a 1024). */
        .ruta-pasos { display: grid; grid-template-columns: repeat(auto-fit, minmax(118px, 1fr)); gap: 6px; }
        .ruta-paso { min-width: 0; min-height: 46px; display: flex; align-items: center; gap: 6px; text-align: left; padding: 5px 6px;
                     border: 2px solid #d9dee8; border-radius: 8px; background: #fff; color: #1f2433; font-size: 12px; line-height: 1.2; }
        button.ruta-paso { cursor: pointer; }
        .ruta-paso.es-actual { border-color: #0a6fb0; background: #eaf4fb; }
        .ruta-num { flex: 0 0 22px; width: 22px; height: 22px; border-radius: 11px; display: flex; align-items: center; justify-content: center;
                    font-size: 11px; font-weight: 700; background: #e6e9f0; color: #3a4152; }
        .ruta-paso.es-hecho .ruta-num { background: #1a7a34; color: #fff; }
        .ruta-paso.es-sigue .ruta-num { background: #0a6fb0; color: #fff; }
        .ruta-paso.es-no-aplica { border-style: dashed; color: #5b6472; }
        .ruta-textos { display: flex; flex-direction: column; min-width: 0; }
        .ruta-nombre { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ruta-detalle { font-size: 11px; font-weight: 600; color: #5b6472; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .ruta-paso.es-hecho .ruta-detalle { color: #146c2e; }
        .ruta-paso.es-sigue .ruta-detalle { color: #0a5a8f; }
        .ruta-aviso { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; margin-top: 8px;
                      padding: 6px 10px; border-radius: 6px; background: #eef2f8; font-size: 12px; font-weight: 600; }
        .ruta-aviso.es-completa { background: #dff3e4; color: #146c2e; }
        .ruta-aviso .btn { font-size: 12px; }
        .ruta-mensaje { flex: 1 1 220px; text-align: center; }
        /* 11/12 (responsive), celular: los siete pasos van en una tira que se desliza de lado (como las pestañas de la
           persona relacionada) en vez de cuatro filas de dos; la pantalla abierta es la que se ve al cargar (donde el
           navegador lo sabe hacer). El selector de préstamo ocupa su renglón y a 16 px, para que el iPhone no acerque
           la página al tocarlo. */
        @media screen and (max-width: 575.98px) {
            .ruta-pasos { display: flex; overflow-x: auto; -webkit-overflow-scrolling: touch; scroll-snap-type: x proximity;
                          padding-bottom: 4px; }
            .ruta-paso { flex: 0 0 auto; width: 9.5rem; scroll-snap-align: start; }
            .ruta-paso.es-actual { scroll-initial-target: nearest; }
            .ruta-titulo { min-width: 0; }
            .ruta-prestamo { flex: 1 1 100%; min-width: 0; }
            .ruta-prestamo select.form-select { flex: 1 1 auto; min-width: 0; width: 100% !important; font-size: 16px !important;
                                                font-weight: 600; text-overflow: ellipsis; }
        }
    </style>

    <div class="ruta-cabecera">
        <span class="ruta-titulo">
            <span><i class="ti ti-route f-s-14"></i> Ruta del expediente</span>
            @if($navegable && $ruta['credito'] !== null)
                @if(count($prestamos) > 1)
                    {{-- Varios préstamos activos: se elige de cuál se ven los pasos. La clave rehace el
                         selector cuando el préstamo cambia desde fuera (uno recién creado). --}}
                    <span class="ruta-prestamo">
                        <label for="ruta-prestamo" class="mb-0">· Pasos del préstamo</label>
                        <select id="ruta-prestamo" class="form-select d-inline-block w-auto" wire:key="ruta-prestamo-{{ $ruta['credito'] }}"
                                wire:change="$parent.$set('prestamo', $event.target.value)" title="Elige de qué préstamo se ven los pasos">
                            @foreach($prestamos as $opcion)
                                <option value="{{ $opcion['id'] }}" @selected($opcion['id'] === $ruta['credito'])>
                                    #{{ $opcion['id'] }} · {{ $opcion['fecha'] }} · S/ {{ number_format($opcion['importe'], 2) }}{{ $opcion['refinanciacion'] ? ' · refinanciación' : '' }}
                                </option>
                            @endforeach
                        </select>
                        <span class="ruta-prestamo-cuantos">{{ count($prestamos) }} activos</span>
                    </span>
                @else
                    <span class="ruta-prestamo ruta-prestamo-uno">· Pasos del préstamo #{{ $ruta['credito'] }}</span>
                @endif
            @endif
        </span>
        <span class="ruta-avance">{{ $ruta['hechos'] }} de {{ $ruta['total'] }} pasos</span>
    </div>
    <div class="ruta-barra" role="progressbar" aria-valuemin="0" aria-valuemax="{{ $ruta['total'] }}" aria-valuenow="{{ $ruta['hechos'] }}"
         aria-label="Avance del expediente">
        <div style="width: {{ $porcentaje }}%"></div>
    </div>

    <div class="ruta-pasos">
        @foreach($ruta['pasos'] as $paso)
            @php
                $sigue = $resaltado === $paso['clave'];
                $clases = 'ruta-paso'
                    .($paso['estado'] === Ruta::HECHO ? ' es-hecho' : '')
                    .($paso['estado'] === Ruta::NO_APLICA ? ' es-no-aplica' : '')
                    .($sigue ? ' es-sigue' : '')
                    .(in_array($paso['clave'], $actuales, true) ? ' es-actual' : '');
                $detalle = $sigue ? $etiqueta.' · '.$paso['detalle'] : $paso['detalle'];
                $titulo = $paso['nombre'].': '.$paso['detalle'];
            @endphp
            @if($navegable)
                <button type="button" class="{{ $clases }}" title="{{ $titulo }}" wire:key="ruta-{{ $paso['clave'] }}"
                        wire:click="$parent.$set('tab', '{{ $paso['tab'] }}')">
            @else
                <div class="{{ $clases }}" title="{{ $titulo }}">
            @endif
                <span class="ruta-num">
                    @if($paso['estado'] === Ruta::HECHO)
                        <i class="ti ti-check" aria-hidden="true"></i>
                    @else
                        {{ $paso['num'] }}
                    @endif
                </span>
                <span class="ruta-textos">
                    <span class="ruta-nombre">{{ $paso['nombre'] }}</span>
                    <span class="ruta-detalle">{{ $detalle }}</span>
                </span>
            @if($navegable)
                </button>
            @else
                </div>
            @endif
        @endforeach
    </div>

    <div class="ruta-aviso {{ $ruta['completa'] && $aviso === null ? 'es-completa' : '' }}">
        @if($aviso !== null || ! $navegable)
            <span>{{ $aviso }}</span>
        @else
            {{-- Anterior / Siguiente recorren las pantallas en orden, estén completas o no. --}}
            <button type="button" class="btn btn-sm btn-outline-secondary py-1" @disabled($anterior === null)
                    @if($anterior !== null) wire:click="$parent.$set('tab', '{{ $anterior }}')" @endif>
                <i class="ti ti-arrow-left"></i> Anterior{{ $anterior !== null ? ': '.$pantallas[$anterior] : '' }}
            </button>
            <span class="ruta-mensaje">
                @if($ruta['completa'])
                    <i class="ti ti-circle-check"></i> Expediente completo.
                @elseif($enElQueToca)
                    Estás en el paso que falta: {{ $siguiente['accion'] }}.
                @else
                    Falta {{ $siguiente['accion'] }}.
                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline fw-bold" wire:click="$parent.$set('tab', '{{ $siguiente['tab'] }}')">Ir a ese paso</button>
                @endif
            </span>
            <button type="button" class="btn btn-sm btn-primary py-1" @disabled($posterior === null)
                    @if($posterior !== null) wire:click="$parent.$set('tab', '{{ $posterior }}')" @endif>
                Siguiente{{ $posterior !== null ? ': '.$pantallas[$posterior] : '' }} <i class="ti ti-arrow-right"></i>
            </button>
        @endif
    </div>
</div>
