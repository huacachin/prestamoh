{{-- 10/10 (Antony): botón Copiar bajo cada columna del Detalle de Pago. Copia al portapapeles
     "24 Cuotas semanales de 379.20": la cuota redondeada hacia ARRIBA a 0.10 (379.18 → 379.20),
     el mismo redondeo de la cuota uniforme con el que se arma el cronograma real.
     OJO: dentro de x-data solo comillas simples (una doble rompe el atributo). --}}
{{-- 10/10 (Antony): los Detalles de Pago son VENTANITAS movibles y se pueden abrir varias a la
     vez (una por mes), sin fondo, para comparar sin perder la anterior. Salen en cascada, la
     que se toca pasa al frente, Esc cierra la de arriba, "Cerrar ventanas" las quita todas y
     una simulación nueva (Procesar) las cierra. El arrastre es `ventanaLibre`
     (assets/js/ventanas-flotantes.js). --}}
<div class="container-fluid reporte-adaptable" x-data="{
        ventanas: [], seq: 0, topZ: 1080, copiado: '',
        abrir(m, n, s, d, c) {
            const monto = parseFloat(m) || 0, meses = parseInt(n) || 0, semanal = parseFloat(s) || 0, diario = parseFloat(d) || 0, capital = parseFloat(c) || 0;
            const ya = this.ventanas.find(v => v.meses === meses);
            if (ya) { this.alFrente(ya); return; }
            const k = this.ventanas.length % 8;
            this.ventanas.push({ id: ++this.seq, capital: capital, monto: monto, semanal: semanal, diario: diario, meses: meses, x: 90 + k * 30, y: 90 + k * 30, z: ++this.topZ });
        },
        cerrar(id) { this.ventanas = this.ventanas.filter(v => v.id !== id); },
        cerrarTodas() { this.ventanas = []; },
        cerrarUltima() { if (!this.ventanas.length) return; const top = this.ventanas.reduce((a, b) => a.z >= b.z ? a : b); this.cerrar(top.id); },
        alFrente(v) { if (v.z !== this.topZ) v.z = ++this.topZ; },
        fmt(v) { return Number(v).toLocaleString('es-PE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        cuotas(v, tipo) {
            const n = tipo === 'mensual' ? v.meses : (tipo === 'semanal' ? 4 * v.meses : 4 * v.meses * 6);
            const c = tipo === 'mensual' ? v.monto : (tipo === 'semanal' ? v.semanal : v.diario);
            const adj = tipo === 'mensual' ? (n === 1 ? 'mensual' : 'mensuales') : (tipo === 'semanal' ? (n === 1 ? 'semanal' : 'semanales') : (n === 1 ? 'diaria' : 'diarias'));
            return '*Capital S/ ' + this.fmt(v.capital) + '*\n' + n + ' ' + (n === 1 ? 'Cuota' : 'Cuotas') + ' ' + adj + ' de S/ ' + this.fmt(c);
        },
        async copiar(v, tipo) {
            const t = this.cuotas(v, tipo), clave = v.id + ':' + tipo;
            try { await navigator.clipboard.writeText(t); }
            catch (e) { const ta = document.createElement('textarea'); ta.value = t; document.body.appendChild(ta); ta.select(); document.execCommand('copy'); ta.remove(); }
            this.copiado = clave;
            setTimeout(() => { if (this.copiado === clave) this.copiado = ''; }, 1500);
        }
     }"
     x-on:keydown.escape.window="cerrarUltima()"
     x-on:simulacion-nueva.window="cerrarTodas()">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">SIMULACRO DE CREDITO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-report-analytics f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Reportes</span></a>
                </li>
                <li class="d-flex active">
                    <a href="#" class="f-s-14">Simulador</a>
                </li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm">
                <div class="card-body">
                    {{-- Form --}}
                    <form wire:submit.prevent="simulate">
                        {{-- 11/12 (responsive): en el celular el nombre ocupa la fila y Capital y % van lado a lado; los
                             botones toman el ancho que necesitan (antes, con Excel a la vista, Imprimir caía a otra fila). --}}
                        <div class="row g-2 align-items-end mb-3">
                            <div class="col-12 col-md-5 col-lg">
                                <label class="form-label mb-1"><b>Nombre</b></label>
                                <input type="text" name="nombre" autocomplete="name" class="form-control"
                                       wire:model="nombre" placeholder="Nombres"
                                       style="background-color: yellow; font-weight: 600;">
                                @error('nombre') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="col-6 col-md-4 col-lg-3">
                                <label class="form-label mb-1"><b>Capital</b></label>
                                <input type="number" step="0.01" min="1" name="capital" autocomplete="off" class="form-control"
                                       wire:model="capital" placeholder="Capital"
                                       style="background-color: yellow; font-weight: 600;">
                                @error('capital') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="col-6 col-md-3 col-lg-2">
                                <label class="form-label mb-1"><b>%</b></label>
                                <input type="number" step="0.01" min="0" name="interes" autocomplete="off" class="form-control"
                                       wire:model="interes" placeholder="%"
                                       style="background-color: yellow; font-weight: 600;">
                                @error('interes') <small class="text-danger">{{ $message }}</small> @enderror
                            </div>
                            <div class="col-12 col-lg-auto">
                                <div class="d-flex flex-wrap gap-2 sim-acciones">
                                    <button type="submit" class="btn btn-primary">
                                        <i class="ti ti-calculator f-s-14"></i> Procesar
                                    </button>
                                    @if($hasResult)
                                        <a href="{{ route('exports.reports.simulator', ['capital' => $capital, 'tasa' => $interes, 'nombre' => $nombre, 'meses' => 60]) }}"
                                           target="_blank"
                                           class="btn btn-success">
                                            <i class="ti ti-file-spreadsheet f-s-14"></i> Excel
                                        </a>
                                    @endif
                                    <button type="button" class="btn btn-secondary" onclick="window.print()">
                                        <i class="ti ti-printer f-s-14"></i> Imprimir
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>

                    @if($hasResult && count($mensual) > 0)
                        <div id="printme" class="sim-resultado">
                            {{-- Header info --}}
                            <div class="row mb-2 px-2">
                                <div class="col-md-4"><b>Nombre:</b> {{ $nombre ?: '-' }}</div>
                                <div class="col-md-4"><b>Importe:</b> S/ {{ number_format((float)$capital, 2) }}</div>
                                <div class="col-md-4"><b>Interés:</b> {{ $interes }}%
                                    <button type="button" class="btn btn-xs btn-outline-secondary ms-2" style="padding: 2px 8px; font-size: 10px;"
                                            x-show="ventanas.length > 0" x-cloak @click="cerrarTodas()">
                                        <i class="ti ti-x"></i> Cerrar ventanas (<span x-text="ventanas.length"></span>)
                                    </button>
                                </div>
                            </div>

                            {{-- INTERES MENSUAL. 11/12 (responsive, Antony: «se sigue viendo mal»): los 60 meses ya no van en
                                 tablas de 12 columnas —en el celular, la tablet y las pantallas de menos de 1900 px no
                                 cabían: o se partían los números o había que deslizar cada tabla de costado—. Cada año
                                 (bloque de 12) es una rejilla de casillas de mes iguales, y cuántas van por fila sale del
                                 ancho que hay de verdad: 12 donde caben (la pantalla de siempre), si no 6, 4, 3 o 2. --}}
                            <h5 style="color:red; text-align:center;"><b>INTERES MENSUAL</b></h5>

                            @foreach($bloques as $bloque)
                                @php [$from, $to] = $bloque; @endphp
                                <div class="sim-bloque">
                                    <div class="sim-monto">
                                        <div class="sim-celda sim-cab">Monto</div>
                                        <div class="sim-celda sim-monto-valor">{{ number_format((float)$capital, 2) }}</div>
                                    </div>
                                    <div class="sim-meses">
                                        @for($i = $from; $i <= $to; $i++)
                                            <div class="sim-mes">
                                                <div class="sim-celda sim-cab">Mes {{ $i }}</div>
                                                <div class="sim-celda text-center">Pagar</div>
                                                <div class="sim-celda text-center sim-mora">Mora</div>
                                                <div class="sim-celda sim-val text-end">
                                                    <a href="#" class="text-primary fw-semibold text-decoration-underline"
                                                       @click.prevent="abrir({{ $mensual[$i]['pagar'] }}, {{ $i }}, {{ $mensual[$i]['semanal'] }}, {{ $mensual[$i]['diario'] }}, {{ (float) $capital }})"
                                                       title="Ver detalle (se abre en una ventanita; puedes abrir varias)">{{ number_format($mensual[$i]['pagar'], 2) }}</a>
                                                </div>
                                                <div class="sim-celda sim-num sim-mora">{{ number_format($mensual[$i]['mora'], 2) }}</div>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                            @endforeach

                            {{-- INTERES SEMANAL --}}
                            <h5 style="color:red; text-align:center; margin-top:20px;"><b>INTERES SEMANAL</b></h5>

                            @foreach($bloques as $bloque)
                                @php [$from, $to] = $bloque; @endphp
                                <div class="sim-bloque">
                                    <div class="sim-monto">
                                        <div class="sim-celda sim-cab">Monto</div>
                                        <div class="sim-celda sim-monto-valor">{{ number_format((float)$capital, 2) }}</div>
                                    </div>
                                    <div class="sim-meses">
                                        @for($i = $from; $i <= $to; $i++)
                                            <div class="sim-mes">
                                                <div class="sim-celda sim-cab">Mes {{ $i }}</div>
                                                <div class="sim-celda text-center">Pagar</div>
                                                <div class="sim-celda text-center sim-mora">Mora</div>
                                                <div class="sim-celda sim-num">{{ number_format($semanal[$i]['pagar'], 2) }}</div>
                                                <div class="sim-celda sim-num sim-mora">{{ number_format($semanal[$i]['mora'], 2) }}</div>
                                            </div>
                                        @endfor
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Ventanitas de Detalle de Pago (réplica del popup legacy cuenta_por_cobrar_pagado.php),
         una por mes abierto. Teletransportadas al <body> para que position:fixed se ancle al
         viewport aunque algún ancestro del layout tenga transform. --}}
    <template x-teleport="body">
        <div class="sim-ventanas">
            <template x-for="v in ventanas" :key="v.id">
                <div x-data="ventanaLibre({ x: v.x, y: v.y, w: 440 })" class="card shadow sim-ventana"
                     :style="{ zIndex: v.z }" x-on:pointerdown="alFrente(v)">
                    <div class="card-header d-flex justify-content-between align-items-center py-2 sim-ventana-cabecera"
                         style="background:#009bdc; color:#fff;"
                         x-on:pointerdown="iniciarArrastre($event)" x-on:pointermove="arrastrar($event)"
                         x-on:pointerup="soltar($event)" x-on:pointercancel="soltar($event)">
                        {{-- 04/12 (Antony): el título destaca el capital simulado y el plazo. --}}
                        <b style="font-size:13px;">Capital <span style="font-size:15px;">S/ <span x-text="fmt(v.capital)"></span></span> · <span x-text="v.meses"></span> <span x-text="v.meses === 1 ? 'mes' : 'meses'"></span></b>
                        <a href="#" x-on:click.prevent="cerrar(v.id)" title="Cerrar (Esc cierra la de arriba)" style="color:#fff; text-decoration:none; font-size:20px; line-height:1;">&times;</a>
                    </div>
                    <div class="card-body p-2">
                        <table class="table table-bordered table-sm mb-0 text-center sim-table" style="font-size:12px;">
                            <thead>
                                <tr>
                                    <th colspan="2" style="background:#009bdc;color:#fff;">MENSUAL</th>
                                    <th colspan="2" style="background:#999191;color:#fff;">SEMANAL</th>
                                    <th colspan="2" style="background:#009bdc;color:#fff;">DIARIO</th>
                                </tr>
                                <tr>
                                    <th style="background:#009bdc;color:#fff;">Nº</th><th style="background:#009bdc;color:#fff;">S/</th>
                                    <th style="background:#999191;color:#fff;">Nº</th><th style="background:#999191;color:#fff;">S/</th>
                                    <th style="background:#009bdc;color:#fff;">Nº</th><th style="background:#009bdc;color:#fff;">S/</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td><b style="color:red;" x-text="v.meses"></b></td>
                                    <td><b x-text="fmt(v.monto)"></b></td>
                                    <td><b style="color:red;" x-text="4*v.meses"></b></td>
                                    <td><b x-text="fmt(v.semanal)"></b></td>
                                    <td><b style="color:red;" x-text="4*v.meses*6"></b></td>
                                    <td><b x-text="fmt(v.diario)"></b></td>
                                </tr>
                                {{-- 04/12: cada total es la cuota que se ve por el número de cuotas (lo que cobra el cajero). --}}
                                <tr>
                                    <td colspan="2"><b x-text="fmt(v.monto*v.meses)"></b></td>
                                    <td colspan="2"><b x-text="fmt(v.semanal*(4*v.meses))"></b></td>
                                    <td colspan="2"><b x-text="fmt(v.diario*(4*v.meses*6))"></b></td>
                                </tr>
                                {{-- Copiar "N Cuotas … de S/" al portapapeles, una por columna --}}
                                <tr>
                                    @foreach(['mensual', 'semanal', 'diario'] as $tipo)
                                        <td colspan="2">
                                            <button type="button" class="btn btn-xs btn-outline-primary copiar-cuotas" style="padding: 2px 8px; font-size: 10px;"
                                                    x-on:click="copiar(v, '{{ $tipo }}')" :title="cuotas(v, '{{ $tipo }}')">
                                                <i class="ti" :class="copiado === v.id + ':{{ $tipo }}' ? 'ti-check' : 'ti-copy'"></i>
                                                <span x-text="copiado === v.id + ':{{ $tipo }}' ? 'Copiado' : 'Copiar'"></span>
                                            </button>
                                        </td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </template>
</div>

<style>
    [x-cloak] { display: none !important; }
    /* Celdas compactas (el legacy usa celdas chicas) */
    .sim-table > :not(caption) > * > * { padding: 2px 6px !important; }
    /* Ventanitas de detalle: fijas, varias a la vez, arrastrables desde la cabecera */
    /* transition: none → el tema anima toda .card (--app-transition) y la ventana iba detrás del mouse */
    .sim-ventana { position: fixed; width: 440px; max-width: 95vw; margin: 0; transition: none !important; }
    .sim-ventana-cabecera { cursor: grab; user-select: none; -webkit-user-select: none; touch-action: none; }
    .sim-ventana-cabecera:active { cursor: grabbing; }

    /* Rejilla de meses (11/12, responsive). El bloque de un año: [Monto][casillas de mes]. Los bordes se
       solapan 1 px (margen negativo) para que se vea como la tabla de antes. Base = celular: 2 por fila,
       sin la columna Monto (el importe ya está arriba) y con la casilla del monto a pagar cómoda para el dedo. */
    .sim-resultado { container-type: inline-size; container-name: sim; }
    /* overflow-x: último recurso; si un importe enorme no cabe ni así, ese bloque se desliza en vez de cortarse. */
    .sim-bloque { --sim-por-fila: 2; display: flex; align-items: stretch; margin-bottom: .5rem; padding: 0 1px 1px 0; overflow-x: auto; break-inside: avoid; }
    .sim-monto { display: none; flex: 0 0 76px; flex-direction: column; font-weight: 700; text-align: center; }
    .sim-monto-valor { flex: 1 1 auto; display: flex; align-items: center; justify-content: center; }
    /* 1fr (y no minmax(0, 1fr)): las casillas son iguales, pero si un importe no cabe —un capital de seis
       cifras en el primer mes— esa columna se ensancha sola, como hacía la tabla, en vez de montarse. */
    .sim-meses { flex: 1 1 0; min-width: 0; display: grid; grid-template-columns: repeat(var(--sim-por-fila), 1fr); }
    .sim-mes { display: grid; grid-template-columns: 5fr 4fr; }
    .sim-celda { margin: 0 -1px -1px 0; padding: 2px 4px; border: 1px solid var(--bs-border-color, #dee2e6); font-size: 13px; line-height: 18px; white-space: nowrap; }
    .sim-cab { grid-column: 1 / -1; background-color: #5bc0de; color: #212529; font-weight: 700; text-align: center; }
    .sim-mora { color: red; }
    /* Importes a la derecha y centrados en alto (la casilla del monto a pagar es más alta en el celular). */
    .sim-num { display: flex; align-items: center; justify-content: flex-end; }
    .sim-val { padding: 0; }
    .sim-val a { display: block; padding: 7px 4px; }
    /* Cuántos meses por fila, según el ancho real del resultado (no el de la ventana: el menú lateral
       puede estar abierto o cerrado). Una casilla necesita ~115 px (importes de cinco cifras) o ~126 (seis). */
    @container sim (min-width: 378px) { .sim-bloque { --sim-por-fila: 3; } }
    @container sim (min-width: 580px) {
        .sim-bloque { --sim-por-fila: 4; }
        .sim-monto { display: flex; }
        .sim-celda { padding: 2px 4px; font-size: 12px; }
        .sim-val { padding: 0; }
        .sim-val a { padding: 2px 4px; }
    }
    @container sim (min-width: 832px) { .sim-bloque { --sim-por-fila: 6; } }
    @container sim (min-width: 1500px) {
        .sim-bloque { --sim-por-fila: 12; }
        .sim-celda, .sim-val a { padding-left: 3px; padding-right: 3px; }
        .sim-val { padding: 0; }
    }
    /* Con el dedo (celular o tablet), la casilla del monto a pagar —la que abre el detalle— va alta. */
    @media (pointer: coarse) { .sim-val a { padding-top: 7px; padding-bottom: 7px; } }
    /* Navegadores sin @container (iPad o iPhone con iOS 15 o anterior): lo mismo, por el ancho de la ventana. */
    @supports not (container-type: inline-size) {
        @media (min-width: 700px) {
            .sim-bloque { --sim-por-fila: 4; }
            .sim-monto { display: flex; }
            .sim-celda { padding: 2px 4px; font-size: 12px; }
            .sim-val { padding: 0; }
            .sim-val a { padding: 2px 4px; }
        }
        @media (min-width: 1200px) { .sim-bloque { --sim-por-fila: 6; } }
    }
    /* Botones del formulario: en el celular comparten la fila en vez de partirse en dos. */
    @media (max-width: 575.98px) {
        .sim-acciones .btn { flex: 1 1 auto; padding-left: 12px; padding-right: 12px; }
    }
    @media print {
        .breadcrumb, .btn, form, .sim-ventanas { display: none !important; }
        #printme { width: 100%; }
        /* En la hoja: 6 meses por fila con letra chica (antes eran 12 y los importes salían partidos en dos líneas). */
        .sim-bloque { --sim-por-fila: 6 !important; }
        .sim-monto { display: flex !important; flex-basis: 60px; }
        .sim-celda { padding: 1px 3px !important; font-size: 10px !important; line-height: 14px !important; }
        .sim-val { padding: 0 !important; }
        .sim-val a { padding: 1px 3px !important; }
    }
</style>
