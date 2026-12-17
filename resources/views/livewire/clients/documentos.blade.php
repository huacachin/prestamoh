{{-- $embebido: dentro de la pestaña de /clients/{id}/edit se omiten cabecera,
     breadcrumb y card (los pone la página padre). --}}
<div @class(['container-fluid' => ! $embebido])>
    {{-- Convención de la casa: lo que llena una consulta (API o ficha) va EN ROJO. --}}
    <style>
        .campo-api {
            color: #c0392b !important;
            font-weight: 600;
            border-color: #e6a6a0 !important;
            background-color: #fff7f6 !important;
        }
        /* Observaciones del Área Legal (29/09): lo que el asesor ELIGE o puede
           cambiar va en amarillo, para distinguirlo de lo que viene fijo. */
        .campo-elegir {
            background-color: #fff3cd !important;
            border-color: #ffd54f !important;
        }
        /* CCI del tercero (20 dígitos, se copia del voucher) en letra grande: le gana al
           "input { font-size: 10px !important }" del tema (_custom.scss) por ser una clase. */
        .campo-cci {
            font-size: 15px !important;
            font-weight: 600;
            letter-spacing: .02em;
            font-variant-numeric: tabular-nums;
        }
        /* Toggle "Bien futuro": rojo apagado, verde encendido (obs. 2.2). */
        .switch-futuro {
            background-color: #dc3545 !important;
            border-color: #dc3545 !important;
            --bs-form-switch-bg: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='-4 -4 8 8'%3e%3ccircle r='3' fill='%23fff'/%3e%3c/svg%3e");
        }
        .switch-futuro:checked {
            background-color: #198754 !important;
            border-color: #198754 !important;
        }
        /* Obs. 1.1: estado de cada crédito en el Anexo 1. */
        .credito-vigente { background-color: #fff3cd; }
        .credito-contratado { font-weight: 700; color: #000; } /* 06/11 (tarjeta 7): negrita negra */
        .credito-anterior { color: #c0392b; }
        /* Trello #145 (27/11, Área Legal): en la lista de créditos del contrato, negrita negra los registrados
           hoy y rojo los anteriores. El cuadro cerrado lleva el color del elegido; la opción vacía, el normal.
           En Mac y en el celular la lista la dibuja el sistema y sale sin colores. */
        .contrato-credito-hoy { font-weight: 700; color: #000; }
        .contrato-credito-anterior { font-weight: 400; color: #ff0000; }
        .contrato-credito-ninguno { font-weight: 400; color: #212529; }
        /* 30/10 (Antony, Trello "1. Colores en los botones de documentos"): opción 1 "Azul corporativo".
           Con las variables de Bootstrap (--bs-btn-*): el :hover de .btn pinta var(--bs-btn-hover-bg) y, sin ellas,
           el botón quedaba blanco al pasar el mouse. Al pasar el mouse, un tono más oscuro. */
        .btn-doc {
            --bs-btn-color: #fff; --bs-btn-hover-color: #fff; --bs-btn-active-color: #fff; --bs-btn-disabled-color: #fff;
            --bs-btn-border-color: transparent; --bs-btn-hover-border-color: transparent; --bs-btn-active-border-color: transparent;
        }
        /* 06/11 (Trello, tarjeta 5 "Cambio de colores de botones en Documentos", con la imagen de muestra): cada
           botón lleva el color de su tipo de documento, el mismo de la etiqueta en la tabla (.doc-tipo-*). Anexo 1 y
           Anexo 2 son claros, con letra oscura. Reemplaza el "Azul corporativo" del 30/10. */
        .btn-doc-contrato { --bs-btn-bg: #6D8BA0; --bs-btn-hover-bg: #5B778B; --bs-btn-active-bg: #4E687A; --bs-btn-disabled-bg: #6D8BA0; }
        .btn-doc-anexo1 { --bs-btn-bg: #DCEBD9; --bs-btn-hover-bg: #C8DFC4; --bs-btn-active-bg: #B8D5B3; --bs-btn-disabled-bg: #DCEBD9;
                          --bs-btn-color: #1E4D2B; --bs-btn-hover-color: #1E4D2B; --bs-btn-active-color: #1E4D2B; --bs-btn-disabled-color: #1E4D2B; }
        .btn-doc-anexo2 { --bs-btn-bg: #EEE1C7; --bs-btn-hover-bg: #E3D1AE; --bs-btn-active-bg: #D8C299; --bs-btn-disabled-bg: #EEE1C7;
                          --bs-btn-color: #5A3A12; --bs-btn-hover-color: #5A3A12; --bs-btn-active-color: #5A3A12; --bs-btn-disabled-color: #5A3A12; }
        .btn-doc-djprop { --bs-btn-bg: #2EB8A5; --bs-btn-hover-bg: #27A090; --bs-btn-active-bg: #218A7C; --bs-btn-disabled-bg: #2EB8A5; }
        .btn-doc-djpubli { --bs-btn-bg: #9BB7CD; --bs-btn-hover-bg: #86A5BE; --bs-btn-active-bg: #7394AF; --bs-btn-disabled-bg: #9BB7CD; }
        .doc-tipo-contrato { background-color: #6D8BA0; color: #fff; }
        .doc-tipo-anexo1 { background-color: #DCEBD9; color: #1E4D2B; }
        .doc-tipo-anexo2 { background-color: #EEE1C7; color: #5A3A12; }
        .doc-tipo-djprop { background-color: #2EB8A5; color: #fff; }
        .doc-tipo-djpubli { background-color: #9BB7CD; color: #fff; }
        /* 30/10 (Trello "2. Agregar botón SIGM en cada contrato"): SIGM por crédito y Anular solo con el ícono.
           06/11 (tarjeta 5): verde lima con el visto, como en la imagen de muestra (antes morado). */
        .btn-doc-sigm { --bs-btn-bg: #B4DC4E; --bs-btn-hover-bg: #A3CC3D; --bs-btn-active-bg: #93BB2F;
                        --bs-btn-color: #254F61; --bs-btn-hover-color: #254F61; --bs-btn-active-color: #254F61;
                        padding: 5px 14px; font-size: 12px; font-weight: 600; }
        .btn-doc-sigm .ti { color: #3F8F00; }
        .btn-anular-doc { padding: 1px 7px; font-size: 12px; line-height: 1.4; }
        /* 11/12 (responsive): las celdas ya no se parten y la tabla mide lo que su contenido; para que desde 992 px
           siga cabiendo sin desplazarse, Imprimir · PDF · Word bajan de renglón entre ellos (nunca por dentro) y la
           fecha pasa la hora abajo, solo cuando falta ancho. Más angosto la tabla se desplaza dentro de su caja y
           todo va en una línea (filas bajas). */
        .descargas-doc { display: flex; justify-content: center; gap: 3px; }
        @media (min-width: 992px) {
            .descargas-doc { flex-wrap: wrap; }
            .fecha-doc { white-space: normal !important; }
        }
    </style>
    @unless($embebido)
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">DOCUMENTOS DEL CLIENTE</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-users f-s-16"></i>
                    <a href="{{ route('clients.index') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Clientes</span>
                    </a>
                </li>
                <li class="d-flex active">
                    <span class="f-s-14">Documentos #{{ $client->expediente ?? $client->id }}</span>
                </li>
            </ul>
        </div>
    </div>
    @endunless

    <div @class(['card shadow-sm' => ! $embebido])>
        <div @class(['card-body' => ! $embebido])>

            {{-- Cabecera: cliente + acciones de generación --}}
            <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                <div>
                    @unless($embebido)
                        <h5 class="mb-0" style="color:red;">{{ $client->fullName() }}</h5>
                        <small class="text-muted">
                            Exp. {{ $client->expediente }} · DNI/RUC {{ $client->documento }}
                        </small>
                    @else
                        <h6 class="mb-0" style="color:red;">Documentos</h6>
                    @endunless
                </div>
                <div class="d-flex gap-2 flex-wrap">
                    {{-- 16/10 (Antony): el orden de trabajo es Contrato → Anexo 1 → Anexo 2. --}}
                    {{-- 30/10 (Antony): colores propios (.btn-doc-*; desde el 06/11, los de cada tipo). Las declaraciones juradas van al final
                         del orden de trabajo (Agregado 02), con el nombre completo al pasar el mouse. El SIGM se abre
                         desde la tabla, uno por crédito. --}}
                    <button type="button" class="btn btn-sm btn-doc btn-doc-contrato" wire:click="abrirModalContrato">
                        <i class="ti ti-file-plus"></i> Generar Contrato
                    </button>
                    <button type="button" class="btn btn-sm btn-doc btn-doc-anexo1" wire:click="abrirModalAnexo1">
                        <i class="ti ti-file-plus"></i> Generar Anexo 1
                    </button>
                    <button type="button" class="btn btn-sm btn-doc btn-doc-anexo2" wire:click="abrirModalAnexo2">
                        <i class="ti ti-file-plus"></i> Generar Anexo 2
                    </button>
                    <button type="button" class="btn btn-sm btn-doc btn-doc-djprop" wire:click="abrirModalDeclaracion('djprop')"
                            title="Generar declaración jurada de propiedad">
                        <i class="ti ti-file-certificate"></i> DJ Propiedad
                    </button>
                    <button type="button" class="btn btn-sm btn-doc btn-doc-djpubli" wire:click="abrirModalDeclaracion('djpubli')"
                            title="Generar declaración jurada de publicidad">
                        <i class="ti ti-speakerphone"></i> DJ Publicidad
                    </button>
                    @unless($embebido)
                        <a href="{{ route('clients.show', $client->id) }}" class="btn btn-sm btn-secondary">
                            <i class="ti ti-arrow-back"></i> Regresar al cliente
                        </a>
                    @endunless
                </div>
            </div>

            {{-- 20/11 (ruta del expediente): los documentos del préstamo en curso, en orden y con su estado. --}}
            @include('livewire.clients.partials._lista-documentos', ['lista' => $listaDocumentos])

            {{-- Historial de documentos emitidos. Los anulados van ocultos por
                 defecto (25/09): siguen existiendo y descargables, solo no estorban. --}}
            @if($documentosAnulados > 0)
                <div class="text-end mb-1">
                    <a href="#" class="small text-muted" wire:click.prevent="$toggle('verAnulados')">
                        <i class="ti {{ $verAnulados ? 'ti-eye-off' : 'ti-eye' }}"></i>
                        {{ $verAnulados ? 'Ocultar los anulados' : "Ver {$documentosAnulados} anulado".($documentosAnulados === 1 ? '' : 's') }}
                    </a>
                </div>
            @endif
            @if($documentos->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="ti ti-file-off" style="font-size:48px; opacity:.4;"></i>
                    @if($documentosAnulados > 0)
                        <p class="mt-2 mb-0">Este cliente no tiene documentos vigentes; los {{ $documentosAnulados }} que tuvo están anulados.</p>
                        <small>Puedes verlos con el enlace de arriba o generar uno nuevo.</small>
                    @else
                        <p class="mt-2 mb-0">Este cliente aún no tiene documentos generados.</p>
                        <small>Genera el primer Anexo 1 con el botón de arriba.</small>
                    @endif
                </div>
            @else
                <div class="table-responsive">
                    {{-- data-captura (23/10): la foto de auditoría de Anular es esta tabla (pocas filas), no toda la
                         ficha con los modales y sus previas en iframe. --}}
                    <table class="table table-sm table-bordered table-hover align-middle tabla-tarjetas" style="font-size:11px;" data-captura>
                        <thead class="bg-primary">
                            <tr>
                                <th class="text-center">N°</th>
                                <th class="text-center">#</th>
                                <th>Tipo</th>
                                <th class="text-center">Crédito</th>
                                <th class="text-center">Versión</th>
                                <th class="text-center">Fecha</th>
                                <th class="text-center">Generado por</th>
                                <th class="text-center">Estado</th>
                                <th class="text-center">Descargas</th>
                                <th class="text-center">SIGM</th>
                                <th class="text-center">Anular</th>
                            </tr>
                        </thead>
                        <tbody>
                        {{-- N° por CRÉDITO (02/10): contrato, anexo 1 y anexo 2 de un mismo crédito
                             comparten número y su celda N° va COMBINADA (rowspan), así que las
                             filas de cada crédito se agrupan. 10/10 (Antony): el crédito más
                             antiguo arriba (N° 1); la columna # numera los documentos de CADA
                             crédito desde 1 (se reinicia por préstamo). El zebra alterna por
                             crédito. 16/10 (Antony): dentro de cada crédito el orden es el de
                             trabajo —Contrato, Anexo 1, Anexo 2— y, dentro de cada tipo, del
                             más viejo al más nuevo. 06/11 (Trello, tarjeta 8): los créditos van del más
                             nuevo arriba al N° 1 abajo; el número sigue siendo el cronológico. --}}
                        @php
                            // 30/10 (Agregado 02): después del Anexo 2 van las declaraciones de propiedad y de publicidad.
                            $ordenTipo = ['contrato' => 1, 'anexo1' => 2, 'anexo2' => 3, 'djprop' => 4, 'djpubli' => 5];
                            // reverse() conserva las claves: $g + 1 sigue siendo el N° cronológico.
                            $grupos = $documentos->groupBy('credit_id')->sortBy(fn ($docs) => $docs->min('id'))->values()->reverse();
                            // 30/10: el botón SIGM sale solo en los créditos con contrato emitido (de ahí salen sus textos).
                            $conContratoSigm = $creditosConContrato->pluck('id')->all();
                        @endphp
                        @foreach($grupos as $g => $docsCredito)
                        @php
                            $numCredito = $g + 1;
                            $filasCredito = $docsCredito->sortBy(fn ($d) => [$ordenTipo[$d->tipo] ?? 9, $d->id])->values();
                        @endphp
                        @foreach($filasCredito as $k => $doc)
                            @php
                                $anulado = $doc->estado === 'anulado';
                                // 06/11 (tarjeta 5): el color del tipo es el de su botón de arriba.
                                $badgeTipo = in_array($doc->tipo, ['contrato', 'anexo1', 'anexo2', 'djprop', 'djpubli'], true)
                                    ? 'doc-tipo-'.$doc->tipo
                                    : 'bg-secondary';
                                $esDeclaracion = isset(\App\Services\Documentos\GeneradorDeclaracion::TIPOS[$doc->tipo]);
                            @endphp
                            {{-- Gris explícito para el grupo par: table-light casi no se distinguía del blanco.
                                 Bootstrap pinta las celdas con --bs-table-bg, así que se fija la variable en la fila. --}}
                            <tr style="{{ $numCredito % 2 === 0 ? '--bs-table-bg:#e9ecef; background-color:#e9ecef;' : '' }} {{ $anulado ? 'opacity:.55;' : '' }}">
                                @if($k === 0)
                                    <td class="text-center fw-bold align-middle d-none d-md-table-cell" rowspan="{{ $filasCredito->count() }}" data-label="N°">{{ $numCredito }}</td>
                                @endif
                                <td class="text-center text-muted celda-indice" data-label="#">{{ $k + 1 }}</td>
                                <td class="celda-texto celda-titulo" data-label="Tipo">
                                    <span class="badge {{ $badgeTipo }}"
                                          style="font-size:10px; {{ $anulado ? 'text-decoration: line-through;' : '' }}"
                                          @if($esDeclaracion) title="{{ \App\Services\Documentos\GeneradorDeclaracion::TIPOS[$doc->tipo] }}" @endif>
                                        {{ $doc->tipoLabel() }}
                                    </span>
                                    @if($esDeclaracion)
                                        {{-- Una declaración por vehículo: la placa y el modelo que se usó. --}}
                                        <br>
                                        <small class="text-muted" style="font-size:9px;">
                                            @php $placasDj = array_column($doc->snapshot['bienes'] ?? [$doc->snapshot['bien'] ?? []], 'placa'); @endphp
                                            {{ count($placasDj) > 1 ? 'Placas' : 'Placa' }} {{ $placasDj ? implode(' y ', $placasDj) : '—' }} · {{ \App\Services\Documentos\GeneradorDeclaracion::VARIANTES[$doc->modelo] ?? $doc->modelo }}
                                        </small>
                                    @elseif($doc->modelo)
                                        @php $nombreModelo = $this->nombreModelo($doc->modelo); @endphp
                                        <br>
                                        <small class="text-muted" style="font-size:9px;">
                                            {{ $nombreModelo === $doc->modelo ? $doc->modelo : "{$doc->modelo} — {$nombreModelo}" }}
                                        </small>
                                    @endif
                                </td>
                                <td class="text-center" data-label="Crédito">#{{ $doc->credit_id }}</td>
                                <td class="text-center fw-bold" data-label="Versión">v{{ $doc->version }}</td>
                                <td class="text-center fecha-doc" data-label="Fecha">{{ $doc->created_at?->format('d/m/Y H:i') }}</td>
                                <td class="text-center" data-label="Generado por">{{ $doc->generadoPor?->username ?? $doc->generadoPor?->name ?? '—' }}</td>
                                <td class="text-center" data-label="Estado">
                                    <span class="badge {{ $anulado ? 'bg-danger' : 'bg-success' }}" style="font-size:10px;">
                                        {{ \App\Models\DocumentoCliente::ESTADOS[$doc->estado] ?? $doc->estado }}
                                    </span>
                                </td>
                                <td class="text-center text-nowrap celda-acciones">
                                    <div class="descargas-doc">
                                    {{-- Las descargas de un anulado siguen disponibles: son la constancia de lo entregado --}}
                                    @if($doc->pdf_path)
                                        {{-- Copia para imprimir: hojas como imagen, lo único que la fotocopiadora saca rápido --}}
                                        <a href="{{ route('clients.documentos.imprimir', $doc->id) }}" target="_blank" rel="noopener"
                                           class="btn btn-xs btn-success" style="padding: 2px 8px; font-size: 10px;"
                                           title="Abrir la copia para imprimir (hojas como imagen: sale rápido en la fotocopiadora)">
                                            <i class="ti ti-printer"></i> Imprimir
                                        </a>
                                        <a href="{{ route('clients.documentos.pdf', $doc->id) }}"
                                           class="btn btn-xs btn-danger" style="padding: 2px 8px; font-size: 10px;"
                                           title="Descargar PDF">
                                            <i class="ti ti-file-description"></i> PDF
                                        </a>
                                    @else
                                        <button type="button" class="btn btn-xs btn-danger" disabled
                                                style="padding: 2px 8px; font-size: 10px;" title="Sin PDF guardado">
                                            <i class="ti ti-file-description"></i> PDF
                                        </button>
                                    @endif
                                    <a href="{{ route('clients.documentos.word', $doc->id) }}"
                                       class="btn btn-xs btn-primary" style="padding: 2px 8px; font-size: 10px;"
                                       title="Descargar Word (editable)">
                                        <i class="ti ti-file-text"></i> Word
                                    </a>
                                    </div>
                                </td>
                                {{-- 30/10 (Trello "2. Agregar botón SIGM en cada contrato"): un botón por crédito, en una
                                     celda combinada como la del N°; abre la ventana SIGM en ese crédito. --}}
                                @if($k === 0)
                                    <td class="text-center align-middle" rowspan="{{ $filasCredito->count() }}" data-label="SIGM">
                                        @if(in_array((int) $doc->credit_id, array_map('intval', $conContratoSigm), true))
                                            <button type="button" class="btn btn-sm btn-doc btn-doc-sigm" wire:click="abrirModalSigm({{ $doc->credit_id }})"
                                                    title="SIGM del crédito #{{ $doc->credit_id }}: correo previo, resumen de constitución, registro de constitución de GM y resumen de cancelación">
                                                <i class="ti ti-circle-check-filled"></i> SIGM
                                            </button>
                                        @else
                                            <span class="text-muted" title="Primero genera el contrato del crédito">—</span>
                                        @endif
                                    </td>
                                @endif
                                <td class="text-center celda-acciones" data-label="Anular">
                                    @if(! $anulado)
                                        <button type="button" class="btn btn-xs btn-outline-danger btn-anular-doc"
                                                x-on:click="$captura('anular', {{ $doc->id }})" @creadoEl($doc)
                                                data-confirmar="¿Anular {{ $doc->tipoLabel() }} v{{ $doc->version }} del crédito #{{ $doc->credit_id }}? Quedará tachado, pero sus descargas seguirán disponibles."
                                                title="Anular documento" aria-label="Anular documento">
                                            <i class="ti ti-ban"></i>
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- ═══ Modal "Generar Anexo 1" (cronograma) ═══ --}}
    <div class="modal fade" id="anexo1Modal" tabindex="-1" aria-hidden="true" wire:ignore.self
         x-data="{ modal: null }"
         x-init="modal = bootstrap.Modal.getOrCreateInstance($el);"
         x-on:anexo1-modal-open.window="modal.show()"
         x-on:anexo1-modal-close.window="modal.hide()">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">
                        <i class="ti ti-file-plus text-success"></i>
                        Generar Anexo 1 — Cronograma · {{ $client->fullName() }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">

                    @if($creditosActivos->isEmpty())
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            El cliente no tiene créditos activos: no hay cronograma que emitir.
                        </div>
                    @else
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Crédito *</label>
                                {{-- Obs. 1.1 (Área Legal, 29/09): un <select> no pinta sus opciones en
                                     Mac/Safari, así que es una lista: amarillo = creado hoy sin contrato
                                     (06/11), negrita = ya con contrato, rojo = anteriores sin contrato. --}}
                                <div class="border rounded p-1 @error('creditoId') border-danger @enderror" style="background:#fcfcfa; max-height:150px; overflow:auto;">
                                    @foreach($creditosConEstado as $item)
                                        @php $c = $item['credit']; @endphp
                                        <label class="d-flex align-items-center gap-2 small px-2 py-1 rounded credito-{{ $item['estado'] }}"
                                               style="cursor:pointer;" wire:key="anx-cred-{{ $c->id }}">
                                            <input class="form-check-input mt-0" type="radio" name="creditoAnexo1"
                                                   value="{{ $c->id }}" wire:model.live="creditoId">
                                            <span>#{{ $c->id }} — S/ {{ number_format((float) $c->importe, 2) }} — {{ $c->cuotas }} cuotas ({{ $c->tipoPlanillaLabel() }})</span>
                                            <span class="badge ms-auto {{ ['vigente' => 'bg-warning text-dark', 'contratado' => 'bg-dark', 'anterior' => 'bg-danger'][$item['estado']] }}" style="font-size:9px;">
                                                {{ ['vigente' => 'Vigente del día', 'contratado' => 'Con contrato', 'anterior' => 'Anterior'][$item['estado']] }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('creditoId') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Fecha del documento</label>
                                {{-- Obs. 1.2 (Área Legal, 29/09): siempre la fecha del día en que se genera; ya no se edita. --}}
                                <input type="text" class="form-control form-control-sm bg-light" readonly
                                       value="{{ $fechaDoc ? \Carbon\Carbon::parse($fechaDoc)->format('d/m/Y') : now()->format('d/m/Y') }}">
                                <div class="form-text" style="font-size:10px;">Siempre la fecha del día.</div>
                                @error('fechaDoc') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                            {{-- Varios vehículos por anexo (28/08): uno por fila, con su
                                 valor. Sin marcar ninguno el anexo sale sin vehículos. --}}
                            <div class="col-12">
                                <label class="form-label small fw-semibold mb-1">
                                    Vehículos (garantía)
                                    <span class="text-muted fw-normal">— marca los que van en el anexo</span>
                                </label>
                                @if($vehiculos->isEmpty())
                                    <div class="alert alert-light border py-2 small mb-0">
                                        El cliente no tiene vehículos registrados. El anexo se emitirá sin ellos.
                                    </div>
                                @else
                                    <div class="border rounded p-2" style="background:#fcfcfa;">
                                        @foreach($vehiculos as $v)
                                            <div class="row g-2 align-items-center {{ ! $loop->last ? 'mb-2 pb-2 border-bottom' : '' }}"
                                                 wire:key="anx-veh-{{ $v->id }}">
                                                <div class="col-12 col-sm-7">
                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox"
                                                               id="anx-veh-{{ $v->id }}"
                                                               value="{{ $v->id }}"
                                                               wire:model.live="anexoVehiculos">
                                                        {{-- ps-2: sin él la etiqueta queda pegada al checkbox --}}
                                                        <label class="form-check-label small ps-2" for="anx-veh-{{ $v->id }}">
                                                            {{ $v->descripcion() }}
                                                        </label>
                                                    </div>
                                                </div>
                                                <div class="col-12 col-sm-5">
                                                    {{-- Obs. 1.3 (Área Legal, 29/09): el valor viene de la ficha del
                                                         vehículo y ya no se edita aquí (evita borrados por error). --}}
                                                    <div class="input-group input-group-sm">
                                                        <span class="input-group-text" style="font-size:11px;">Valor S/</span>
                                                        <input type="text" class="form-control form-control-sm bg-light" readonly
                                                               value="{{ ($anexoValores[$v->id] ?? '') !== '' ? number_format((float) $anexoValores[$v->id], 2) : '' }}"
                                                               placeholder="sin valor en la ficha">
                                                    </div>
                                                    @if(in_array($v->id, $anexoVehiculos) && ($anexoValores[$v->id] ?? '') === '')
                                                        <div class="text-danger" style="font-size:10px;">
                                                            <i class="ti ti-alert-triangle"></i> Sin valor: cárgalo en la pestaña Vehículos.
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="form-text" style="font-size:10px;">
                                        El valor es el de la ficha de cada vehículo; se corrige en la pestaña Vehículos.
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- ── Codeudores (18/09) ──────────────────────────────────
                             Los copropietarios de los vehículos MARCADOS salen en el
                             documento con su propia columna (nombre, DNI, dirección,
                             celular y correo), como el maestro del área. Se detectan
                             solos —misma regla que el contrato— y se pueden dejar
                             fuera con el interruptor. --}}
                        @if($codeudoresAnexo1->isNotEmpty())
                            <div class="mt-3">
                                <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">
                                    Codeudores del anexo
                                </div>
                                <div class="alert alert-light border py-2 small mb-2">
                                    <i class="ti ti-users"></i>
                                    {{ $codeudoresAnexo1->count() === 1 ? 'Copropietario' : 'Copropietarios' }} de
                                    {{ $codeudoresAnexo1->count() === 1 ? 'un vehículo anexado' : 'los vehículos anexados' }}:
                                    <b>{{ $codeudoresAnexo1->map(fn ($c) => $c->fullName())->implode(' · ') }}</b>
                                    <div class="form-text" style="font-size:10px;">
                                        El documento sale con una columna por cada uno. Si a alguno le falta el
                                        celular o el correo, se corrige en su ficha y se vuelve a generar.
                                    </div>
                                </div>
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="anexoSinCodeudores"
                                           wire:model.live="anexoSinCodeudores">
                                    <label class="form-check-label small" for="anexoSinCodeudores">
                                        Emitir solo con el titular (sin {{ $codeudoresAnexo1->count() === 1 ? 'el codeudor' : 'los codeudores' }})
                                    </label>
                                </div>
                            </div>
                        @endif

                        {{-- Vista previa (render 'previa' del snapshot congelado) --}}
                        @if($htmlPreview !== '')
                            <div class="border rounded mt-3 p-2 bg-light" style="max-height:65vh; overflow:auto;"
                                 data-captura-omitido="Vista previa del documento: no se incluye en la foto de auditoría (el documento emitido queda guardado).">
                                {{-- Proporción A4 VERTICAL: el iframe al 100% del modal hacía
                                     ver el documento apaisado aunque el PDF sale parado. --}}
                                <iframe srcdoc="{{ $htmlPreview }}"
                                        style="width:21cm; height:29.7cm; max-width:100%; border:1px solid #ccc;
                                               background:#fff; display:block; margin:0 auto;"
                                        title="Vista previa del Anexo 1"></iframe>
                                {{-- 17/10: como en el contrato, $dato() envuelve en .variable cada dato variable (solo en la previa) --}}
                                <div class="text-center mt-1" style="font-size:11px;color:#555;">
                                    En <span style="color:#ff0000;font-weight:700;">rojo</span>: los datos variables (ficha, crédito, vehículos y cronograma). El PDF sale todo en negro.
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-outline-dark"
                            wire:click="previsualizar" wire:loading.attr="disabled" wire:target="previsualizar,generar"
                            @disabled($creditosActivos->isEmpty())>
                        <i class="ti ti-eye"></i>
                        <span wire:loading.remove wire:target="previsualizar">Vista previa</span>
                        <span wire:loading wire:target="previsualizar">Generando previa…</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-success"
                            x-on:click="$captura('generar')" wire:loading.attr="disabled" wire:target="previsualizar,generar"
                            @disabled($creditosActivos->isEmpty())>
                        <i class="ti ti-file-check"></i>
                        <span wire:loading.remove wire:target="generar">Generar</span>
                        <span wire:loading wire:target="generar">Generando…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ Modal "DJ Propiedad" / "DJ Publicidad" (30/10/2026, Agregado 01 del Área Legal) ═══
         Todo sale del contrato emitido del crédito: aquí solo se elige el crédito y, si el contrato
         tiene dos vehículos, la placa (una declaración por vehículo). --}}
    <div class="modal fade" id="declaracionModal" tabindex="-1" aria-hidden="true" wire:ignore.self
         x-data="{ modal: null }"
         x-init="modal = bootstrap.Modal.getOrCreateInstance($el);"
         x-on:declaracion-modal-open.window="modal.show()"
         x-on:declaracion-modal-close.window="modal.hide()">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">
                        <i class="ti {{ $djTipo === 'djprop' ? 'ti-file-certificate' : 'ti-speakerphone' }} text-secondary"></i>
                        {{ \App\Services\Documentos\GeneradorDeclaracion::TIPOS[$djTipo] }} · {{ $client->fullName() }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if($creditosConContrato->isEmpty())
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            Primero genera el contrato del crédito: la declaración toma de ahí los nombres, documentos, domicilios, la placa y la fecha.
                        </div>
                    @else
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Crédito (con contrato) *</label>
                                <div class="border rounded p-1 @error('djCreditoId') border-danger @enderror" style="background:#fcfcfa; max-height:150px; overflow:auto;">
                                    @foreach($creditosConContrato as $c)
                                        <label class="d-flex align-items-center gap-2 small px-2 py-1 rounded" style="cursor:pointer;" wire:key="dj-cred-{{ $c->id }}">
                                            <input class="form-check-input mt-0" type="radio" name="creditoDeclaracion"
                                                   value="{{ $c->id }}" wire:model.live="djCreditoId">
                                            <span>#{{ $c->id }} — S/ {{ number_format((float) $c->importe, 2) }} — {{ $c->cuotas }} cuotas ({{ $c->tipoPlanillaLabel() }})</span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('djCreditoId') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold mb-1">Vehículo</label>
                                @if($djEligePlaca)
                                    <select class="form-select form-select-sm campo-obligatorio" wire:model.live="djPlaca">
                                        @foreach($placasDeclaracion as $placa)
                                            <option value="{{ $placa }}">{{ $placa }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text" style="font-size:10px;">La empresa tiene modelo de un vehículo: una declaración por cada uno.</div>
                                @else
                                    {{-- 06/11 (tarjeta 2): la persona natural declara todos los vehículos del contrato juntos. --}}
                                    <input type="text" class="form-control form-control-sm bg-light" readonly value="{{ $placasDeclaracion ? implode(' y ', $placasDeclaracion) : '—' }}">
                                @endif
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold mb-1">Fecha del documento</label>
                                <input type="text" class="form-control form-control-sm bg-light" readonly value="{{ now()->format('d/m/Y') }}">
                                <div class="form-text" style="font-size:10px;">Siempre la fecha del día.</div>
                            </div>
                        </div>

                        @if($djPreview !== '')
                            <div class="border rounded mt-3 p-2 bg-light" style="max-height:65vh; overflow:auto;"
                                 data-captura-omitido="Vista previa del documento: no se incluye en la foto de auditoría (el documento emitido queda guardado).">
                                <iframe srcdoc="{{ $djPreview }}"
                                        style="width:21cm; height:29.7cm; max-width:100%; border:1px solid #ccc;
                                               background:#fff; display:block; margin:0 auto;"
                                        title="Vista previa de la declaración jurada"></iframe>
                                <div class="text-center mt-1" style="font-size:11px;color:#555;">
                                    En <span style="color:#ff0000;font-weight:700;">rojo</span>: los datos que vienen del contrato. El PDF sale todo en negro.
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-outline-dark"
                            wire:click="previsualizarDeclaracion" wire:loading.attr="disabled" wire:target="previsualizarDeclaracion,generarDeclaracion"
                            @disabled($creditosConContrato->isEmpty())>
                        <i class="ti ti-eye"></i>
                        <span wire:loading.remove wire:target="previsualizarDeclaracion">Vista previa</span>
                        <span wire:loading wire:target="previsualizarDeclaracion">Generando previa…</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-success"
                            x-on:click="$captura('generarDeclaracion')" wire:loading.attr="disabled" wire:target="previsualizarDeclaracion,generarDeclaracion"
                            @disabled($creditosConContrato->isEmpty())>
                        <i class="ti ti-file-check"></i>
                        <span wire:loading.remove wire:target="generarDeclaracion">Generar</span>
                        <span wire:loading wire:target="generarDeclaracion">Generando…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ Modal "SIGM" (30/10/2026, Agregado 03 del Área Legal) ═══
         Correo previo (se abre en Gmail listo para enviar), resumen de constitución (Copiar), registro de la
         inscripción (formulario, folio y fecha) y resumen de cancelación (Copiar). Todo sale del contrato
         emitido del crédito (GeneradorSigm); solo el registro se guarda. --}}
    <div class="modal fade" id="sigmModal" tabindex="-1" aria-hidden="true" wire:ignore.self
         x-data="{ modal: null }"
         x-init="modal = bootstrap.Modal.getOrCreateInstance($el);"
         x-on:sigm-modal-open.window="modal.show()">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            {{-- copiarCorreo(): el enlace de Gmail no admite formato, así que el cuerpo (con sus negritas y la firma
                 centrada) se copia como HTML y se pega en Gmail. Se copia en el mismo clic, antes de abrir Gmail
                 (execCommand + evento copy: síncrono; el portapapeles asíncrono falla si la pestaña pierde el foco);
                 si el navegador no deja copiar, Gmail se abre con el texto sin formato ya puesto. --}}
            <div class="modal-content" x-data="{ tab: 'correo', copiado: null, pegar: false,
                    copiar(ref, clave) { navigator.clipboard.writeText(this.$refs[ref].value).then(() => { this.copiado = clave; setTimeout(() => this.copiado = null, 1800); }); },
                    copiarCorreo() {
                        const html = this.$refs.correoHtml.innerHTML, texto = this.$refs.correoTexto.value;
                        const alCopiar = (e) => { e.clipboardData.setData('text/html', html); e.clipboardData.setData('text/plain', texto); e.preventDefault(); };
                        this.$refs.correoTexto.select();
                        document.addEventListener('copy', alCopiar);
                        let ok = false;
                        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
                        document.removeEventListener('copy', alCopiar);
                        if (ok) { this.copiado = 'correo'; setTimeout(() => this.copiado = null, 1800); }
                        return ok;
                    },
                    abrirGmail(sinCuerpo, conCuerpo) {
                        this.pegar = this.copiarCorreo();
                        window.open(this.pegar ? sinCuerpo : conCuerpo, '_blank', 'noopener');
                    },
                    subirFormulario(archivo) {
                        if (! archivo || ! this.$refs.imagenSigm || ! (archivo.type || '').startsWith('image/')) { return; }
                        const dt = new DataTransfer();
                        dt.items.add(archivo);
                        this.$refs.imagenSigm.files = dt.files;
                        this.$refs.imagenSigm.dispatchEvent(new Event('change', { bubbles: true }));
                    },
                    pegarFormulario(evento) {
                        if (this.tab !== 'registro' || ! this.$root.closest('.modal').classList.contains('show')) { return; }
                        const item = [...((evento.clipboardData || {}).items || [])].find(i => (i.type || '').startsWith('image/'));
                        if (! item) { return; }
                        evento.preventDefault();
                        this.subirFormulario(item.getAsFile());
                    } }"
                 x-on:paste.window="pegarFormulario($event)">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">
                        <i class="ti ti-shield-check text-secondary"></i> SIGM · {{ $client->fullName() }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    @if($creditosConContrato->isEmpty())
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            Primero genera el contrato del crédito: el correo y los resúmenes toman de ahí sus datos.
                        </div>
                    @else
                        <label class="form-label small fw-semibold mb-1">Crédito (con contrato)</label>
                        <div class="border rounded p-1 mb-2" style="background:#fcfcfa; max-height:120px; overflow:auto;">
                            @foreach($creditosConContrato as $c)
                                @php $insc = $inscripcionesSigm[$c->id] ?? null; @endphp
                                <label class="d-flex align-items-center gap-2 small px-2 py-1 rounded" style="cursor:pointer;" wire:key="sigm-cred-{{ $c->id }}">
                                    <input class="form-check-input mt-0" type="radio" name="creditoSigm" value="{{ $c->id }}" wire:model.live="sigmCreditoId">
                                    <span>#{{ $c->id }} — S/ {{ number_format((float) $c->importe, 2) }} — {{ $c->cuotas }} cuotas ({{ $c->tipoPlanillaLabel() }})</span>
                                    <span class="badge ms-auto {{ $insc ? 'bg-success' : 'bg-danger' }}" style="font-size:9px;"
                                          @if($insc) title="Inscrita el {{ $insc->fecha_presentacion?->format('d/m/Y') }}" @endif>
                                        {{ $insc ? 'CONSTITUIDO' : 'NO CONSTITUIDO' }}
                                    </span>
                                </label>
                            @endforeach
                        </div>

                        @if($sigm && $sigm['error'])
                            <div class="alert alert-warning py-2 small mb-0">{{ $sigm['error'] }}</div>
                        @elseif($sigm)
                            <ul class="nav nav-tabs small mb-2">
                                @foreach(['correo' => '1. Correo previo', 'resumen' => '2. Resumen de constitución', 'registro' => '3. Registro de Constitución de GM', 'cancelacion' => '4. Resumen de cancelación'] as $clave => $titulo)
                                    <li class="nav-item">
                                        <a href="#" class="nav-link py-1 px-2" style="font-size:12px;" :class="{ 'active': tab === '{{ $clave }}' }" x-on:click.prevent="tab = '{{ $clave }}'">{{ $titulo }}</a>
                                    </li>
                                @endforeach
                            </ul>

                            {{-- 1. Correo previo --}}
                            <div x-show="tab === 'correo'">
                                @if($sigm['correo'])
                                    @if(! $sigm['correo']['para'])
                                        <div class="text-danger small mb-1"><i class="ti ti-alert-triangle"></i> El contrato no tiene el correo del cliente: escríbelo en Gmail.</div>
                                    @endif
                                    {{-- Como en el modelo del área: Destinatario, Asunto y Contenido; la letra es la de Gmail. --}}
                                    <div class="border rounded p-3" style="background:#fff; max-height:340px; overflow:auto; font-family:Arial, Helvetica, sans-serif; font-size:13px; color:#222; line-height:1.45;">
                                        <div><b>Destinatario: {{ $sigm['correo']['para'] ? implode(', ', $sigm['correo']['para']) : '—' }}</b></div>
                                        <div><b>Asunto: {{ $sigm['correo']['asunto'] }}</b></div>
                                        <div class="mb-2"><b>Contenido:</b></div>
                                        <div x-ref="correoHtml">{!! $sigm['correo']['html'] !!}</div>
                                    </div>
                                    <textarea class="visually-hidden" tabindex="-1" aria-hidden="true" readonly x-ref="correoTexto">{{ $sigm['correo']['cuerpo'] }}</textarea>
                                    <div class="d-flex gap-2 mt-2">
                                        <button type="button" class="btn btn-sm btn-danger"
                                                x-on:click="abrirGmail(@js($sigm['correo']['gmailSinCuerpo']), @js($sigm['correo']['gmail']))">
                                            <i class="ti ti-brand-gmail"></i> Abrir en Gmail
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="copiarCorreo()">
                                            <i class="ti ti-copy"></i> <span x-text="copiado === 'correo' ? 'Copiado' : 'Copiar con formato'"></span>
                                        </button>
                                    </div>
                                    <div class="alert alert-info py-1 px-2 small mt-2 mb-0" x-show="pegar" x-cloak>
                                        <i class="ti ti-clipboard-check"></i>
                                        El contenido ya está copiado con su formato: en Gmail haz clic en el cuerpo del mensaje, pega (<b>Ctrl+V</b>; en Mac <b>Cmd+V</b>) y envía.
                                    </div>
                                    <div class="form-text" style="font-size:10px;">Gmail se abre con el destinatario y el asunto puestos, en la cuenta {{ config('documentos.usuaria_sigm.correo') }} si está abierta en este navegador.</div>
                                @else
                                    <div class="alert alert-light border py-2 small mb-0">{{ $sigm['sinCorreo'] }}</div>
                                @endif
                            </div>

                            {{-- 2. Resumen de constitución --}}
                            <div x-show="tab === 'resumen'" style="display:none;">
                                @if($sigm['resumen'])
                                    <div class="form-text mb-1" style="font-size:10px;">Para pegar en "Descripción de cláusula del contrato" del formulario de constitución del SIGM.</div>
                                    <textarea class="form-control form-control-sm" rows="14" readonly x-ref="txtResumen">{{ $sigm['resumen'] }}</textarea>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" x-on:click="copiar('txtResumen', 'resumen')">
                                        <i class="ti ti-copy"></i> <span x-text="copiado === 'resumen' ? 'Copiado' : 'Copiar'"></span>
                                    </button>
                                @else
                                    <div class="alert alert-light border py-2 small mb-0">{{ $sigm['sinResumen'] }}</div>
                                @endif
                            </div>

                            {{-- 3. Registro de Constitución de GM --}}
                            <div x-show="tab === 'registro'" style="display:none;">
                                @if($sigm['registro'])
                                    <div class="alert alert-success py-2 small mb-2">
                                        <i class="ti ti-circle-check"></i>
                                        Inscrita el <b>{{ $sigm['registro']->fecha_presentacion?->format('d/m/Y') }}</b> ·
                                        formulario <b>{{ $sigm['registro']->nro_formulario }}</b> · folio <b>{{ $sigm['registro']->folio }}</b>
                                    </div>
                                @endif
                                @php $sigmBloqueado = $sigm['registroBloqueado'] ?? null; @endphp
                                {{-- Trello #137, punto 4 (13/11): la captura del formulario de constitución se pega (Ctrl+V con esta
                                     pestaña abierta), se arrastra o se elige; Claude lee formulario, folio y fecha y los deja en los
                                     campos para revisarlos. Mismo camino que el voucher del Anexo 2: <input wire:model> → updatedSigmImagen. --}}
                                @if(! $sigmBloqueado && config('services.anthropic.habilitado'))
                                    <div class="border rounded p-2 mb-2 text-center small @error('sigmImagen') border-danger @enderror"
                                         style="border-style: dashed !important; border-width: 2px !important; border-color: #6D28D9 !important; background: #f5f3ff; cursor: pointer;"
                                         x-on:click="$refs.imagenSigm.click()"
                                         x-on:dragover.prevent
                                         x-on:drop.prevent="subirFormulario(($event.dataTransfer.files || [])[0])">
                                        <input type="file" accept="image/*" class="d-none" x-ref="imagenSigm" x-on:click.stop wire:model="sigmImagen">
                                        <div wire:loading.remove wire:target="sigmImagen">
                                            <i class="ti ti-clipboard-plus"></i>
                                            <b>Pega la captura del formulario de constitución (Ctrl+V)</b>, arrástrala o haz clic para elegirla:
                                            se llenan solos el N° de formulario, el folio y la fecha.
                                        </div>
                                        <div wire:loading wire:target="sigmImagen" class="text-muted">
                                            <i class="ti ti-loader"></i> Leyendo el formulario…
                                        </div>
                                    </div>
                                    @error('sigmImagen') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
                                    @if($sigmAvisoLectura !== '')
                                        <div class="alert alert-warning py-1 px-2 small mb-2"><i class="ti ti-alert-triangle"></i> {{ $sigmAvisoLectura }}</div>
                                    @endif
                                @endif
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold mb-1">N° de formulario *</label>
                                        <input type="text" class="form-control form-control-sm campo-obligatorio @error('sigmFormulario') is-invalid @enderror" wire:model="sigmFormulario" placeholder="2026-905021" @disabled($sigmBloqueado)>
                                        @error('sigmFormulario') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-5">
                                        <label class="form-label small fw-semibold mb-1">N° de folio electrónico *</label>
                                        <input type="text" class="form-control form-control-sm campo-obligatorio @error('sigmFolio') is-invalid @enderror" wire:model="sigmFolio" placeholder="20261027002239830" @disabled($sigmBloqueado)>
                                        @error('sigmFolio') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small fw-semibold mb-1">Fecha de constitución *</label>
                                        <input type="date" class="form-control form-control-sm campo-obligatorio @error('sigmFecha') is-invalid @enderror" wire:model="sigmFecha" max="{{ now()->toDateString() }}" @disabled($sigmBloqueado)>
                                        @error('sigmFecha') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                                @if($sigmBloqueado)
                                    <div class="alert alert-secondary py-2 small mt-2 mb-0">
                                        <i class="ti ti-lock"></i> {{ $sigmBloqueado }}
                                    </div>
                                @else
                                    <div class="d-flex gap-2 mt-2">
                                        <button type="button" class="btn btn-sm btn-success" wire:click="guardarRegistroSigm" wire:loading.attr="disabled" wire:target="guardarRegistroSigm">
                                            <i class="ti ti-device-floppy"></i> {{ $sigm['registro'] ? 'Guardar corrección' : 'Registrar constitución' }}
                                        </button>
                                        @if($sigm['registro'])
                                            <button type="button" class="btn btn-sm btn-outline-danger" wire:click="quitarRegistroSigm"
                                                    data-confirmar="¿Quitar la inscripción SIGM registrada de este crédito? Solo se borra del sistema, no del SIGM.">
                                                <i class="ti ti-trash"></i> Quitar registro
                                            </button>
                                        @endif
                                    </div>
                                @endif
                                <div class="form-text" style="font-size:10px;">Los datos están en el formulario de constitución que entrega el SIGM (número de formulario, folio causal electrónico y fecha de inscripción).</div>
                            </div>

                            {{-- 4. Resumen de cancelación --}}
                            <div x-show="tab === 'cancelacion'" style="display:none;">
                                @if($sigm['cancelacion'])
                                    <div class="form-text mb-1" style="font-size:10px;">Para pegar en "Descripción de otros" del formulario de cancelación del SIGM.</div>
                                    <textarea class="form-control form-control-sm" rows="6" readonly x-ref="txtCancelacion">{{ $sigm['cancelacion'] }}</textarea>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" x-on:click="copiar('txtCancelacion', 'cancelacion')">
                                        <i class="ti ti-copy"></i> <span x-text="copiado === 'cancelacion' ? 'Copiado' : 'Copiar'"></span>
                                    </button>
                                @else
                                    <div class="alert alert-light border py-2 small mb-0">{{ $sigm['sinCancelacion'] }}</div>
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ Modal "Generar Contrato" (garantía mobiliaria — wizard de modelos) ═══ --}}
    <div class="modal fade" id="contratoModal" tabindex="-1" aria-hidden="true" wire:ignore.self
         x-data="{ modal: null }"
         x-init="modal = bootstrap.Modal.getOrCreateInstance($el);"
         x-on:contrato-modal-open.window="modal.show()"
         x-on:contrato-modal-close.window="modal.hide()">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">
                        <i class="ti ti-file-plus text-dark"></i>
                        Generar Contrato — Garantía mobiliaria · {{ $client->fullName() }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">

                    @if($creditosActivos->isEmpty())
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            El cliente no tiene créditos activos: no hay obligación que garantizar.
                        </div>
                    @elseif(empty($modelosAgrupados))
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            El catálogo de modelos del contrato no está disponible.
                        </div>
                    @else

                        {{-- ── 1 · Modelo (RESUELTO desde las decisiones — Guía §5) ──
                             El asesor no elige entre los 48 nombres: responde
                             garantía y destino, agrega vehículos y marca cuál es
                             bien futuro; el modelo se deduce solo. Sexo de la
                             ficha; personas del codeudor/empresa.
                             Trello #146 (Área Legal, 16/12): garantía y destino abren en
                             blanco, para elegirlos; el resto del modal aparece al elegirlos. --}}
                        @php $sinElegirContrato = $errors->has('modeloContrato'); @endphp
                        <div class="mb-3">
                            <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">1 · Modelo de contrato</div>
                            <div class="row g-2 align-items-end">
                                <div class="col-md-3">
                                    <label class="form-label small fw-semibold mb-1">Garantía *</label>
                                    <select class="form-select form-select-sm campo-elegir @if($garantiaContrato === '' && $sinElegirContrato) is-invalid @endif"
                                            wire:model.live="garantiaContrato"
                                            @if($esEmpresaContrato) disabled title="La empresa solo tiene modelos con GPS" @endif>
                                        <option value="">— Selecciona la garantía —</option>
                                        <option value="gps">Con GPS</option>
                                        <option value="sin_gps">Sin GPS</option>
                                        <option value="custodia">Custodia</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold mb-1">Destino del depósito *</label>
                                    <select class="form-select form-select-sm campo-elegir @if($destinoContrato === '' && $sinElegirContrato) is-invalid @endif"
                                            wire:model.live="destinoContrato"
                                            @if($garantiaContrato === 'custodia') disabled title="La custodia solo existe con depósito al deudor" @endif>
                                        <option value="">— Selecciona el destino —</option>
                                        @if($esEmpresaContrato)
                                            <option value="propio">Cuenta de la empresa</option>
                                            <option value="gerente">Cuenta personal del gerente</option>
                                        @else
                                            <option value="propio">Cuenta {{ ($deudores[0]['sexo'] ?? 'M') === 'F' ? 'de la deudora' : 'del deudor' }}</option>
                                            @if($puedeTerceroContrato)
                                                <option value="tercero">Cuenta de un tercero</option>
                                            @endif
                                        @endif
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    @if($modeloContrato !== '')
                                        <div class="small pb-1">
                                            <span class="badge bg-dark" style="font-size:10px;">{{ $modeloContrato }}</span>
                                            <span class="fw-semibold">{{ $this->nombreModelo($modeloContrato) }}</span>
                                        </div>
                                    @elseif($porElegirContrato === '')
                                        <div class="alert alert-warning py-1 px-2 mb-1 small">
                                            <i class="ti ti-alert-triangle"></i>
                                            Esta combinación no corresponde a ningún modelo del área
                                            @if(($deudores[0]['sexo'] ?? null) === null) (¿la ficha tiene sexo?)@endif.
                                        </div>
                                    @endif
                                    @error('modeloContrato') <div class="text-danger small">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    @if($presetContrato)
                                        <div class="d-flex gap-1 flex-wrap pb-1">
                                            @if($presetContrato['custodia'])
                                                <span class="badge bg-warning text-dark" style="font-size:10px;">Custodia</span>
                                            @elseif($presetContrato['gps'])
                                                <span class="badge bg-success" style="font-size:10px;">Con GPS</span>
                                            @else
                                                <span class="badge bg-secondary" style="font-size:10px;">Sin GPS</span>
                                            @endif
                                            <span class="badge bg-light text-dark border" style="font-size:10px;">
                                                {{ $presetContrato['personas'] === 'empresa' ? 'Persona jurídica' : ($presetContrato['personas'] === 2 ? '2 deudores' : '1 deudor') }}
                                            </span>
                                            <span class="badge bg-light text-dark border" style="font-size:10px;">
                                                {{ count($presetContrato['slots']) }} {{ count($presetContrato['slots']) === 1 ? 'bien' : 'bienes' }}
                                            </span>
                                            @if($presetContrato['destino'] === 'tercero')
                                                <span class="badge bg-info text-dark" style="font-size:10px;">Depósito a tercero</span>
                                            @elseif($presetContrato['destino'] === 'gerente')
                                                <span class="badge bg-info text-dark" style="font-size:10px;">Depósito al gerente</span>
                                            @endif
                                        </div>
                                    @elseif($porElegirContrato !== '')
                                        <div class="text-muted small pb-1">Elige {{ $porElegirContrato }} para armar el contrato.</div>
                                    @else
                                        <div class="text-muted small pb-1">Completa las decisiones para armar el contrato.</div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        @if($presetContrato)
                            {{-- ── 2 · Crédito y vehículo(s) ── --}}
                            <div class="mb-3">
                                <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">2 · Crédito y vehículo(s)</div>
                                <div class="row g-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-semibold mb-1">Crédito *</label>
                                        <select class="form-select form-select-sm campo-elegir {{ $claseCreditoContrato }} @error('contratoCreditoId') is-invalid @enderror"
                                                wire:model.live="contratoCreditoId">
                                            <option value="" class="contrato-credito-ninguno">— Selecciona el crédito —</option>
                                            @foreach($creditosDelContrato as $item)
                                                @php $c = $item['credit']; @endphp
                                                <option value="{{ $c->id }}" class="{{ $item['clase'] }}">
                                                    #{{ $c->id }} — S/ {{ number_format((float) $c->importe, 2) }} — {{ $c->cuotas }} cuotas ({{ $c->tipoPlanillaLabel() }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('contratoCreditoId') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>

                                @if($vehiculos->isEmpty())
                                    <div class="alert alert-warning py-2 small mt-2 mb-0">
                                        <i class="ti ti-alert-triangle"></i>
                                        El cliente no tiene vehículos registrados: registra el vehículo (con placa) en su ficha antes de emitir el contrato.
                                    </div>
                                @else
                                    <div class="row g-2 mt-0">
                                        @foreach($contratoVehiculos as $i => $slot)
                                            <div class="col-md-6" wire:key="contrato-slot-{{ $i }}">
                                                <div class="d-flex justify-content-between align-items-center">
                                                <label class="form-label small fw-semibold mb-1">
                                                    Vehículo {{ $i + 1 }} (garantía) *
                                                    @if($slot['es_futuro'])
                                                        <span class="badge bg-warning text-dark" style="font-size:9px;">Bien futuro</span>
                                                    @endif
                                                </label>
                                                <div class="d-flex align-items-center gap-2">
                                                    @if($garantiaContrato === 'gps')
                                                        {{-- ¿Ya está inscrito a nombre del deudor? (Guía §5, decisión 4).
                                                             En el mixto el vehículo 1 pasa a ser el futuro solo. La
                                                             empresa también lo tiene desde las maestras a.4.3 – a.4.5.1. --}}
                                                        <div class="form-check form-switch mb-0">
                                                            <input class="form-check-input switch-futuro" type="checkbox" role="switch"
                                                                   id="futuro-{{ $i }}" wire:model.live="contratoVehiculos.{{ $i }}.es_futuro">
                                                            <label class="form-check-label small fw-semibold" for="futuro-{{ $i }}"
                                                                   style="color: {{ $slot['es_futuro'] ? '#198754' : '#dc3545' }};">Bien futuro</label>
                                                        </div>
                                                    @endif
                                                    @if(count($contratoVehiculos) > 1)
                                                        <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1"
                                                                wire:click="quitarVehiculoContrato({{ $i }})" title="Quitar este vehículo">
                                                            <i class="ti ti-x"></i>
                                                        </button>
                                                    @endif
                                                </div>
                                                </div>
                                                <select class="form-select form-select-sm campo-elegir @error('contratoVehiculos.'.$i.'.vehiculo_id') is-invalid @enderror"
                                                        wire:model.live="contratoVehiculos.{{ $i }}.vehiculo_id">
                                                    <option value="">— Selecciona el vehículo —</option>
                                                    @foreach($vehiculos as $v)
                                                        <option value="{{ $v->id }}">{{ $v->descripcion() }}</option>
                                                    @endforeach
                                                </select>
                                                @error('contratoVehiculos.'.$i.'.vehiculo_id') <div class="invalid-feedback">{{ $message }}</div> @enderror

                                                @if($slot['es_futuro'])
                                                    {{-- Bien futuro: los tres datos del acta de transferencia que
                                                         cita la cláusula de declaración jurada. La FECHA es la
                                                         "fecha de transferencia" que exige la guía del área. --}}
                                                    <div class="row g-1 mt-1">
                                                        {{-- Obs. 3.1 (29/09): los tres van en amarillo (se eligen). --}}
                                                        <div class="col-3">
                                                            <input type="date" class="form-control form-control-sm campo-elegir @error('contratoVehiculos.'.$i.'.fecha_acta') is-invalid @enderror"
                                                                   title="Fecha de la transferencia vehicular"
                                                                   wire:model.blur="contratoVehiculos.{{ $i }}.fecha_acta">
                                                            @error('contratoVehiculos.'.$i.'.fecha_acta') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                        </div>
                                                        {{-- Obs. 3.2: solo se teclea el número; el año va fijo (del acta, o el de hoy)
                                                             y el valor impreso sigue siendo "0373-2026", como la maestra. --}}
                                                        <div class="col-3">
                                                            <div class="input-group input-group-sm">
                                                                <input type="text" class="form-control form-control-sm campo-elegir" placeholder="N° kardex"
                                                                       title="Número del kardex (el año se agrega solo)"
                                                                       wire:model.blur="contratoVehiculos.{{ $i }}.kardex_num">
                                                                <span class="input-group-text" style="font-size:11px;">-{{ \App\Livewire\Clients\Documentos::anioKardex($slot) }}</span>
                                                            </div>
                                                        </div>
                                                        {{-- Obs. 3.4: notario de catálogo (en el orden del área) u "Otro" con texto. --}}
                                                        <div class="col-6">
                                                            <div class="row g-1">
                                                                <div class="{{ ($slot['notario'] ?? '') === \App\Support\Documentos\Notarios::OTRO ? 'col-6' : 'col-12' }}">
                                                                    <select class="form-select form-select-sm campo-elegir"
                                                                            wire:model.live="contratoVehiculos.{{ $i }}.notario">
                                                                        <option value="">— Notario —</option>
                                                                        @foreach(\App\Support\Documentos\Notarios::LISTA as $notario)
                                                                            <option value="{{ $notario }}">{{ $notario }}</option>
                                                                        @endforeach
                                                                        <option value="{{ \App\Support\Documentos\Notarios::OTRO }}">Otro notario…</option>
                                                                    </select>
                                                                </div>
                                                                @if(($slot['notario'] ?? '') === \App\Support\Documentos\Notarios::OTRO)
                                                                    <div class="col-6">
                                                                        <input type="text" class="form-control form-control-sm campo-elegir" placeholder="Nombre del notario"
                                                                               wire:model.blur="contratoVehiculos.{{ $i }}.notario_otro">
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- La empresa también admite el segundo vehículo (a.4.2 / a.4.2.1, 18/11/2026). --}}
                                    @if(count($contratoVehiculos) < 2 && $garantiaContrato !== 'custodia')
                                        <button type="button" class="btn btn-sm btn-outline-success mt-2"
                                                wire:click="agregarVehiculoContrato">
                                            <i class="ti ti-plus"></i> Agregar segundo vehículo
                                        </button>
                                    @endif
                                @endif
                            </div>

                            {{-- ── 3 · Deudor(es) / Empresa ── --}}
                            <div class="mb-3">
                                <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">
                                    3 · {{ $presetContrato['personas'] === 'empresa' ? 'Deudora (persona jurídica)' : 'Deudor(es)' }}
                                </div>

                                @if($presetContrato['personas'] === 'empresa')
                                    {{-- 06/11 (Trello, tarjeta 6): razón social, RUC, correo y domicilio salen de la ficha y van
                                         bloqueados (se corrigen en Datos); en amarillo lo que se completa aquí. --}}
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Razón social *</label>
                                            <input type="text" class="form-control form-control-sm bg-light @error('empresa.razon_social') is-invalid @enderror"
                                                   wire:model="empresa.razon_social" readonly>
                                            @error('empresa.razon_social') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">RUC *</label>
                                            <input type="text" class="form-control form-control-sm bg-light @error('empresa.ruc') is-invalid @enderror"
                                                   wire:model="empresa.ruc" readonly>
                                            @error('empresa.ruc') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Partida registral</label>
                                            <input type="text" class="form-control form-control-sm campo-elegir" wire:model.blur="empresa.partida">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Oficina registral</label>
                                            <input type="text" class="form-control form-control-sm campo-elegir" wire:model.blur="empresa.oficina_registral">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Correo</label>
                                            <input type="email" class="form-control form-control-sm bg-light @error('empresa.correo') is-invalid @enderror"
                                                   wire:model="empresa.correo" readonly>
                                            @error('empresa.correo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Domicilio</label>
                                            <input type="text" class="form-control form-control-sm bg-light" wire:model="empresa.domicilio" readonly>
                                        </div>
                                        <div class="col-12 form-text mt-0" style="font-size:10px;">Razón social, RUC, correo y domicilio son los de la ficha; se corrigen en la pestaña Datos.</div>
                                    </div>

                                    <div class="d-flex align-items-center gap-2 mt-2 mb-1">
                                        <span class="small fw-semibold">Gerente general (firma en representación)</span>
                                        @if($gerenteDeFicha)
                                            <span class="small text-muted"><i class="ti ti-lock"></i> registrado en el alta del cliente</span>
                                            <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 ms-auto" style="font-size:11px;"
                                                    wire:click="cambiarGerente" title="El poder cambió de titular: escribe al gerente nuevo (el anterior queda en el historial)">
                                                <i class="ti ti-arrows-exchange"></i> Cambiar gerente
                                            </button>
                                        @endif
                                    </div>
                                    <div class="row g-2">
                                        <div class="col-md-6">
                                            <label class="form-label small mb-1">Nombre completo *</label>
                                            <input type="text" class="form-control form-control-sm {{ $gerenteDeFicha ? 'bg-light' : 'campo-elegir' }} @error('gerente.nombre') is-invalid @enderror @if(in_array('nombre', $autoGerente)) campo-api @endif"
                                                   wire:model.blur="gerente.nombre" @readonly($gerenteDeFicha)>
                                            @error('gerente.nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Documento *</label>
                                            <div class="input-group input-group-sm">
                                                <select class="form-select form-select-sm @error('gerente.tipo_documento') is-invalid @enderror"
                                                        style="max-width: 5.5rem;" wire:model.live="gerente.tipo_documento" @disabled($gerenteDeFicha)>
                                                    <option value="DNI">DNI</option>
                                                    <option value="CE">CE</option>
                                                </select>
                                                <input type="text" class="form-control form-control-sm {{ $gerenteDeFicha ? 'bg-light' : 'campo-elegir' }} @error('gerente.dni') is-invalid @enderror"
                                                       wire:model.blur="gerente.dni" @readonly($gerenteDeFicha)>
                                                @unless($gerenteDeFicha)
                                                <button type="button" class="btn btn-danger" wire:click="consultarDocGerente"
                                                        wire:loading.attr="disabled" wire:target="consultarDocGerente"
                                                        title="Consultar: hereda de la ficha si está registrado; si no, RENIEC/Migraciones">
                                                    <span wire:loading.remove wire:target="consultarDocGerente"><i class="ti ti-search"></i></span>
                                                    <span wire:loading wire:target="consultarDocGerente" class="small">…</span>
                                                </button>
                                                @endunless
                                            </div>
                                            @error('gerente.dni') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Género *</label>
                                            {{-- Trello #138 (13/11): género, nacionalidad, ocupación y estado civil del gerente de la ficha, bloqueados. --}}
                                            @php $deFicha = fn (string $campo) => in_array($campo, $gerenteCamposDeFicha, true); @endphp
                                            <select class="form-select form-select-sm {{ $deFicha('sexo') ? 'bg-light' : 'campo-elegir' }} @error('gerente.sexo') is-invalid @enderror @if(in_array('sexo', $autoGerente)) campo-api @endif"
                                                    wire:model.live="gerente.sexo" @disabled($deFicha('sexo'))>
                                                {{-- 25/11 (Antony): sin ficha de la que heredarlo, nace en blanco y se elige. --}}
                                                <option value="">— Seleccione —</option>
                                                <option value="M">Masculino</option>
                                                <option value="F">Femenino</option>
                                            </select>
                                            @error('gerente.sexo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label small mb-1">Nacionalidad *</label>
                                            {{-- No flexiona (misma regla que el deudor). --}}
                                            <select class="form-select form-select-sm {{ $deFicha('nacionalidad') ? 'bg-light' : 'campo-elegir' }} @error('gerente.nacionalidad') is-invalid @enderror @if(in_array('nacionalidad', $autoGerente)) campo-api @endif"
                                                    wire:model.blur="gerente.nacionalidad" @disabled($deFicha('nacionalidad'))>
                                                <option value="">— Seleccione —</option>
                                                @foreach(\App\Support\Documentos\Nacionalidades::paraValor($gerente['nacionalidad'] ?? null) as $opcion)
                                                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                                                @endforeach
                                            </select>
                                            @error('gerente.nacionalidad') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Ocupación</label>
                                            <input type="text" class="form-control form-control-sm {{ $deFicha('ocupacion') ? 'bg-light' : 'campo-elegir' }} @if(in_array('ocupacion', $autoGerente)) campo-api @endif" wire:model.blur="gerente.ocupacion" @readonly($deFicha('ocupacion'))>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small mb-1">Estado civil</label>
                                            <select class="form-select form-select-sm {{ $deFicha('estado_civil') ? 'bg-light' : 'campo-elegir' }} @if(in_array('estado_civil', $autoGerente)) campo-api @endif" wire:model.live="gerente.estado_civil" @disabled($deFicha('estado_civil'))>
                                                <option value="">—</option>
                                                @foreach($estadosCiviles as $valor => $etiqueta)
                                                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        @if($domicilioGerenteDeFicha)
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">Domicilio</label>
                                                <input type="text" class="form-control form-control-sm bg-light" wire:model="gerente.domicilio" readonly>
                                            </div>
                                        @else
                                            {{-- 06/11 (tarjeta 6): sin domicilio en la ficha, dirección + ubigeo para elegir. Selects simples:
                                                 el buscador de select2 no recibe el foco dentro de un modal de Bootstrap. --}}
                                            <div class="col-md-4">
                                                <label class="form-label small mb-1">Domicilio (dirección)</label>
                                                <input type="text" class="form-control form-control-sm campo-elegir @if(in_array('direccion', $autoGerente)) campo-api @endif"
                                                       wire:model.blur="gerente.direccion" placeholder="Av. Arequipa Nro. 3400">
                                            </div>
                                            @include('livewire.clients.partials._ubigeo-cascada', ['prop' => 'gerente', 'datos' => $gerente, 'auto' => $autoGerente, 'col' => 'col-md-4', 'conBuscador' => false, 'amarillo' => 'campo-elegir', 'obligatorio' => false])
                                        @endif
                                        {{-- 19/10 (Antony): el depósito va siempre a la cuenta personal del gerente; su banco es el
                                             "Banco del desembolso" de abajo y la plantilla no imprime el número de cuenta: no se pide. --}}
                                    </div>
                                @else
                                    @foreach($deudores as $i => $d)
                                        <div class="border rounded p-2 mb-2 {{ $i === 1 ? 'bg-light' : '' }}" wire:key="contrato-deudor-{{ $i }}">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <span class="small fw-semibold">
                                                    Deudor {{ $i + 1 }}
                                                    {{-- Obs. 2.3 (Área Legal, 29/09): sin edición; lo que falte se corrige en la ficha. --}}
                                                    <span class="text-muted fw-normal">(datos de la ficha — se corrigen en la ficha del cliente)</span>
                                                </span>
                                                @if($i === 1 && $codeudorClientId)
                                                    <span class="badge bg-primary d-inline-flex align-items-center gap-1" style="font-size:10px;">
                                                        {{ $codeudorNombre }}
                                                        <button type="button" class="btn btn-link btn-sm text-white p-0 text-decoration-none"
                                                                style="font-size:10px; line-height:1;"
                                                                wire:click="quitarCodeudorContrato" title="Quitar codeudor">
                                                            <i class="ti ti-x"></i> Quitar
                                                        </button>
                                                    </span>
                                                @endif
                                            </div>

                                            @if($i === 1 && ! $codeudorClientId)
                                                <div class="position-relative mb-2">
                                                    <input type="text" class="form-control form-control-sm"
                                                           placeholder="Buscar codeudor por nombre o DNI (mín. 2 caracteres)…"
                                                           wire:model.live.debounce.300ms="buscarCodeudor">
                                                    @if($codeudoresEncontrados->isNotEmpty())
                                                        <div class="list-group position-absolute w-100 shadow-sm"
                                                             style="z-index:1080; max-height:200px; overflow:auto;">
                                                            @foreach($codeudoresEncontrados as $cod)
                                                                <button type="button" class="list-group-item list-group-item-action py-1 small"
                                                                        wire:key="codeudor-{{ $cod->id }}"
                                                                        wire:click="seleccionarCodeudorContrato({{ $cod->id }})">
                                                                    {{ $cod->fullName() }} — {{ $cod->documento }}
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                    @endif
                                                    <div class="form-text" style="font-size:10px;">
                                                        Vincula un cliente registrado: sus datos salen de su ficha.
                                                    </div>
                                                </div>
                                            @endif

                                            <div class="row g-2">
                                                <div class="col-md-6">
                                                    <label class="form-label small mb-1">Nombre completo *</label>
                                                    <input type="text" class="form-control form-control-sm bg-light @error('deudores.'.$i.'.nombre') is-invalid @enderror"
                                                           wire:model.blur="deudores.{{ $i }}.nombre" readonly>
                                                    @error('deudores.'.$i.'.nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">DNI *</label>
                                                    <input type="text" class="form-control form-control-sm bg-light @error('deudores.'.$i.'.dni') is-invalid @enderror"
                                                           wire:model.blur="deudores.{{ $i }}.dni" readonly>
                                                    @error('deudores.'.$i.'.dni') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">Sexo *</label>
                                                    <select class="form-select form-select-sm bg-light @error('deudores.'.$i.'.sexo') is-invalid @enderror"
                                                            wire:model.live="deudores.{{ $i }}.sexo" disabled>
                                                        <option value="M">Masculino (EL DEUDOR)</option>
                                                        <option value="F">Femenino (LA DEUDORA)</option>
                                                    </select>
                                                    @error('deudores.'.$i.'.sexo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">Nacionalidad</label>
                                                    <input type="text" class="form-control form-control-sm bg-light" wire:model.blur="deudores.{{ $i }}.nacionalidad" readonly>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">Ocupación</label>
                                                    <input type="text" class="form-control form-control-sm bg-light" wire:model.blur="deudores.{{ $i }}.ocupacion" readonly>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">Estado civil</label>
                                                    <select class="form-select form-select-sm bg-light" wire:model.live="deudores.{{ $i }}.estado_civil" disabled>
                                                        <option value="">—</option>
                                                        @foreach($estadosCiviles as $valor => $etiqueta)
                                                            <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-3">
                                                    <label class="form-label small mb-1">Correo</label>
                                                    <input type="email" class="form-control form-control-sm bg-light @error('deudores.'.$i.'.correo') is-invalid @enderror"
                                                           wire:model.blur="deudores.{{ $i }}.correo" readonly>
                                                    @error('deudores.'.$i.'.correo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label small mb-1">Domicilio</label>
                                                    <input type="text" class="form-control form-control-sm bg-light" wire:model.blur="deudores.{{ $i }}.domicilio" readonly>
                                                </div>
                                                @php
                                                    // Lo que el contrato cita y la ficha no tiene: se avisa aquí, se corrige allá.
                                                    $etiquetasDeudor = ['nacionalidad' => 'nacionalidad', 'ocupacion' => 'ocupación', 'estado_civil' => 'estado civil', 'domicilio' => 'domicilio', 'correo' => 'correo'];
                                                    $faltanDeudor = collect($etiquetasDeudor)->filter(fn ($et, $campo) => trim((string) ($d[$campo] ?? '')) === '')->values();
                                                    $fichaDeudorId = $i === 0 ? $clientId : $codeudorClientId;
                                                @endphp
                                                @if($faltanDeudor->isNotEmpty() && $fichaDeudorId)
                                                    <div class="col-12">
                                                        <div class="alert alert-warning py-1 px-2 mb-0 small" style="color:#000;">
                                                            <i class="ti ti-alert-triangle"></i>
                                                            Faltan en la ficha: <b>{{ $faltanDeudor->implode(', ') }}</b>.
                                                            <a href="{{ route('clients.edit', $fichaDeudorId) }}" target="_blank" rel="noopener">Completar en la ficha</a>
                                                            y volver a abrir este contrato.
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                @endif
                            </div>

                            {{-- ── 4 · Montos y condiciones ── --}}
                            <div class="mb-2">
                                <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">4 · Montos y condiciones</div>

                                @if($contratoCreditoId && $totalCronograma === null)
                                    <div class="alert alert-warning py-1 small">
                                        <i class="ti ti-alert-triangle"></i>
                                        El crédito seleccionado no tiene cronograma con montos: el contrato no podrá emitirse.
                                    </div>
                                @endif

                                <div class="row g-2">
                                    {{-- Obs. 2.4 (Área Legal, 29/09): valor del bien, monto máximo, cuota y
                                         fecha ya no se editan: salen de la ficha de los vehículos, del
                                         cronograma y del día. El banco sí se elige (obs. 2.5: amarillo). --}}
                                    <div class="col-md-3">
                                        <label class="form-label small mb-1">Valor del bien (S/)</label>
                                        <input type="number" step="0.01" min="0"
                                               class="form-control form-control-sm bg-light @error('valorBien') is-invalid @enderror"
                                               wire:model.live="valorBien" placeholder="0.00" readonly>
                                        @error('valorBien') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        <div class="form-text" style="font-size:10px;">Valor en ficha del (los) vehículo(s); se corrige en la pestaña Vehículos.</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small mb-1">Monto máximo (S/)</label>
                                        <input type="number" step="0.01" min="0"
                                               class="form-control form-control-sm bg-light @error('montoMaximo') is-invalid @enderror"
                                               wire:model.live="montoMaximo" placeholder="0.00" readonly>
                                        @error('montoMaximo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        @if($totalCronograma !== null)
                                            <div class="form-text" style="font-size:10px;">
                                                Cuota × cuotas del cronograma (total real: S/ {{ number_format($totalCronograma, 2) }})
                                            </div>
                                        @endif
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small mb-1">Cuota (S/)</label>
                                        <input type="number" step="0.01" min="0"
                                               class="form-control form-control-sm bg-light @error('cuotaContrato') is-invalid @enderror"
                                               wire:model.live="cuotaContrato" readonly>
                                        @error('cuotaContrato') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                        <div class="form-text" style="font-size:10px;">Cuota del cronograma.</div>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label small mb-1">Fecha del contrato</label>
                                        <input type="text" class="form-control form-control-sm bg-light" readonly
                                               value="{{ $fechaContrato ? \Carbon\Carbon::parse($fechaContrato)->format('d/m/Y') : now()->format('d/m/Y') }}">
                                        @error('fechaContrato') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                        <div class="form-text" style="font-size:10px;">Siempre la fecha del día.</div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small mb-1">Banco del desembolso *</label>
                                        <select class="form-select form-select-sm campo-elegir @error('bancoDesembolso') is-invalid @enderror"
                                                wire:model.live="bancoDesembolso">
                                            <option value="">— Selecciona el banco —</option>
                                            @foreach($bancosDesembolso as $clave => $nombreLegal)
                                                <option value="{{ $clave }}">{{ $nombreLegal }}</option>
                                            @endforeach
                                        </select>
                                        @error('bancoDesembolso') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                        <div class="form-text" style="font-size:10px;">
                                            La cláusula de constancia lo menciona; el voucher va aparte, en el Anexo 2.
                                        </div>
                                    </div>
                                    <div class="col-md-6 d-flex align-items-end">
                                        @if($presetContrato['destino'] === 'gerente')
                                            <div class="alert alert-info py-1 small mb-0 w-100">
                                                <i class="ti ti-info-circle"></i>
                                                El modelo elegido consigna el desembolso al gerente general de la empresa deudora, a su cuenta personal en este banco.
                                            </div>
                                        @elseif($presetContrato['destino'] === 'propio')
                                            <div class="alert alert-light border py-1 small mb-0 w-100">
                                                <i class="ti ti-info-circle"></i>
                                                El modelo elegido consigna el desembolso a cuenta propia del deudor.
                                            </div>
                                        @endif
                                    </div>

                                    @if($presetContrato['destino'] === 'tercero')
                                        <div class="col-12">
                                            <div class="border rounded p-2">
                                                <div class="small fw-semibold mb-1">Tercero autorizado a recibir el desembolso</div>
                                                <div class="row g-2">
                                                    <div class="col-md-6">
                                                        <label class="form-label small mb-1">Nombre completo *</label>
                                                        <input type="text" class="form-control form-control-sm @error('tercero.nombre') is-invalid @enderror @if(in_array('nombre', $autoTercero)) campo-api @endif"
                                                               wire:model.blur="tercero.nombre">
                                                        @error('tercero.nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label small mb-1">Documento *</label>
                                                        <div class="input-group input-group-sm">
                                                            {{-- DNI o carné de extranjería: "[DNI O CE]" en las maestras del 18/11/2026. --}}
                                                            <select class="form-select form-select-sm campo-elegir @error('tercero.tipo_documento') is-invalid @enderror"
                                                                    style="max-width: 5.5rem;" wire:model.live="tercero.tipo_documento">
                                                                <option value="DNI">DNI</option>
                                                                <option value="CE">CE</option>
                                                            </select>
                                                            {{-- Obs. 4.1 (29/09): DNI y cuenta del tercero en amarillo. --}}
                                                            <input type="text" class="form-control form-control-sm campo-elegir @error('tercero.dni') is-invalid @enderror"
                                                                   wire:model.blur="tercero.dni">
                                                            <button type="button" class="btn btn-danger" wire:click="consultarDocTercero"
                                                                    wire:loading.attr="disabled" wire:target="consultarDocTercero"
                                                                    title="Consultar: hereda de la ficha si está registrado; si no, RENIEC/Migraciones">
                                                                <span wire:loading.remove wire:target="consultarDocTercero"><i class="ti ti-search"></i></span>
                                                                <span wire:loading wire:target="consultarDocTercero" class="small">…</span>
                                                            </button>
                                                        </div>
                                                        @error('tercero.dni') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                                    </div>
                                                    {{-- 18/09 (Antony): se quitó el "Banco *" del tercero. El banco
                                                         del depósito ya se pide arriba ("Banco del desembolso") y es
                                                         el único que cita la cláusula de constancia; este campo se
                                                         exigía y nunca llegaba al contrato: pedía el banco dos veces. --}}
                                                    <div class="col-md-3">
                                                        <label class="form-label small mb-1">N° de cuenta o CCI</label>
                                                        <input type="text" class="form-control form-control-sm campo-elegir campo-cci" wire:model.blur="tercero.cuenta">
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    @endif

                                    <div class="col-12">
                                        <label class="form-label small mb-1">Cláusulas adicionales (opcional)</label>
                                        <textarea rows="3" class="form-control form-control-sm @error('clausulasAdicionales') is-invalid @enderror"
                                                  wire:model.blur="clausulasAdicionales"
                                                  placeholder="Texto íntegro de cláusulas extra; se insertan antes del cierre del contrato."></textarea>
                                        @error('clausulasAdicionales') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>
                        @endif

                        {{-- Vista previa (mismo render 'previa' del snapshot que se emitirá) --}}
                        @if($htmlPreviewContrato !== '')
                            <div class="border rounded mt-3 p-2 bg-light" style="max-height:65vh; overflow:auto;"
                                 data-captura-omitido="Vista previa del documento: no se incluye en la foto de auditoría (el documento emitido queda guardado).">
                                {{-- Proporción A4 VERTICAL: el iframe al 100% del modal hacía
                                     ver el documento apaisado aunque el PDF sale parado. --}}
                                <iframe srcdoc="{{ $htmlPreviewContrato }}"
                                        style="width:21cm; height:29.7cm; max-width:100%; border:1px solid #ccc;
                                               background:#fff; display:block; margin:0 auto;"
                                        title="Vista previa del contrato"></iframe>
                                {{-- 16/10: ContratoVm::v() envuelve en .variable cada dato variable (solo en la previa) --}}
                                <div class="text-center mt-1" style="font-size:11px;color:#555;">
                                    En <span style="color:#ff0000;font-weight:700;">rojo</span>: los datos variables (ficha, crédito, vehículos y lo escrito en el wizard). El PDF sale todo en negro.
                                </div>
                            </div>
                        @endif
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-outline-dark"
                            wire:click="previsualizarContrato" wire:loading.attr="disabled"
                            wire:target="previsualizarContrato,generarContrato"
                            @disabled($creditosActivos->isEmpty() || empty($modelosAgrupados))>
                        <i class="ti ti-eye"></i>
                        <span wire:loading.remove wire:target="previsualizarContrato">Vista previa</span>
                        <span wire:loading wire:target="previsualizarContrato">Generando previa…</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-dark"
                            x-on:click="$captura('generarContrato')" wire:loading.attr="disabled"
                            wire:target="previsualizarContrato,generarContrato"
                            @disabled($creditosActivos->isEmpty() || empty($modelosAgrupados))>
                        <i class="ti ti-file-check"></i>
                        <span wire:loading.remove wire:target="generarContrato">Generar contrato</span>
                        <span wire:loading wire:target="generarContrato">Generando…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- ═══ Modal "Generar Anexo 2" (constancia de entrega del monto — FASE 3) ═══ --}}
    {{-- 18/09: la foto entra por tres caminos —pegada (Ctrl+V), arrastrada o
         elegida— y los tres desembocan en el mismo upload de Livewire
         ($wire.upload → wire:model comprobante → updatedComprobante), que lee
         el voucher solo. El pegado se escucha en la ventana pero solo mientras
         el modal está abierto. --}}
    <div class="modal fade" id="anexo2Modal" tabindex="-1" aria-hidden="true" wire:ignore.self
         x-data="{
             modal: null,
             abierto: false,
             aviso: '',
             // ref: 'archivoVoucher' (primero) o 'archivoVoucher2' (segundo, obs. 5.1).
             subir(archivo, ref = 'archivoVoucher') {
                 // Sin créditos activos el modal no tiene formulario (ni
                 // input): pegar ahí no debe hacer nada, y menos pagar una
                 // lectura que no se va a usar.
                 if (! archivo || ! this.$refs[ref]) { return; }
                 if (! (archivo.type || '').startsWith('image/')) {
                     this.aviso = 'Eso no es una imagen: pega o arrastra la foto del voucher (JPG o PNG).';
                     return;
                 }
                 this.aviso = '';
                 // Se encamina por el <input wire:model> —y no por
                 // $wire.upload()— para que Livewire emita sus eventos de
                 // carga: si no, pegar o arrastrar no encendía
                 // 'Subiendo y leyendo…' ni deshabilitaba los botones, y la
                 // pantalla se quedaba muda los segundos que tarda la lectura.
                 const dt = new DataTransfer();
                 dt.items.add(archivo);
                 const input = this.$refs[ref];
                 input.files = dt.files;
                 input.dispatchEvent(new Event('change', { bubbles: true }));
             },
             // Al pegar: la primera zona que aún no tenga foto; si las dos la
             // tienen, la última visible (se reemplaza).
             destinoPegado() {
                 for (const ref of ['archivoVoucher', 'archivoVoucher2']) {
                     // OJO: sin comillas dobles aquí dentro —el x-data va entre comillas dobles y el
                     // navegador cortaba el atributo— (03/10). El valor es un identificador CSS válido.
                     if (this.$refs[ref] && ! this.$root.querySelector('[data-preview=' + ref + ']')) { return ref; }
                 }
                 return this.$refs.archivoVoucher2 ? 'archivoVoucher2' : 'archivoVoucher';
             },
             pegar(evento) {
                 if (! this.abierto) { return; }
                 const datos = evento.clipboardData || {};
                 const item = [...(datos.items || [])].find(i => (i.type || '').startsWith('image/'));
                 if (! item) { return; }   // sin imagen no se toca nada: pegar TEXTO sigue igual
                 // Si el foco está en un campo de texto y el portapapeles
                 // TAMBIÉN trae texto, gana el texto: el operador está
                 // escribiendo, no subiendo una foto.
                 const enTexto = ['INPUT', 'TEXTAREA'].includes((document.activeElement || {}).tagName);
                 if (enTexto && (datos.getData ? datos.getData('text/plain') : '')) { return; }
                 evento.preventDefault();
                 this.subir(item.getAsFile(), this.destinoPegado());
             },
         }"
         x-init="modal = bootstrap.Modal.getOrCreateInstance($el);
                 $el.addEventListener('shown.bs.modal', () => abierto = true);
                 $el.addEventListener('hidden.bs.modal', () => { abierto = false; aviso = ''; });"
         x-on:anexo2-modal-open.window="modal.show()"
         x-on:anexo2-modal-close.window="modal.hide()"
         x-on:paste.window="pegar($event)"
         {{-- Soltar la foto FUERA del recuadro hacía que el navegador abriera
              la imagen y se perdiera el formulario a medio llenar. Mientras el
              modal está abierto, el navegador no se queda con lo soltado. --}}
         x-on:dragover.window="if (abierto) $event.preventDefault()"
         x-on:drop.window="if (abierto) $event.preventDefault()">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title mb-0">
                        <i class="ti ti-file-plus text-info"></i>
                        Generar Anexo 2 — Constancia de entrega del monto · {{ $client->fullName() }}
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">

                    @if($creditosActivos->isEmpty())
                        <div class="alert alert-warning py-2 small mb-0">
                            <i class="ti ti-alert-triangle"></i>
                            El cliente no tiene créditos activos: no hay desembolso que constatar.
                        </div>
                    @else
                        {{-- ── Crédito, fecha y combo banco × modalidad ── --}}
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Crédito desembolsado *</label>
                                {{-- 17/10 (Antony): misma lista con color que el Anexo 1 (obs. 1.1):
                                     amarillo = el más reciente sin contrato (el vigente del día),
                                     negrita = ya con contrato, rojo = créditos anteriores. --}}
                                <div class="border rounded p-1 @error('anexo2CreditoId') border-danger @enderror" style="background:#fcfcfa; max-height:150px; overflow:auto;">
                                    @foreach($creditosConEstado as $item)
                                        @php $c = $item['credit']; @endphp
                                        <label class="d-flex align-items-center gap-2 small px-2 py-1 rounded credito-{{ $item['estado'] }}"
                                               style="cursor:pointer;" wire:key="anx2-cred-{{ $c->id }}">
                                            <input class="form-check-input mt-0" type="radio" name="creditoAnexo2"
                                                   value="{{ $c->id }}" wire:model.live="anexo2CreditoId">
                                            <span>#{{ $c->id }} — S/ {{ number_format((float) $c->importe, 2) }} — {{ $c->cuotas }} cuotas ({{ $c->tipoPlanillaLabel() }})</span>
                                            <span class="badge ms-auto {{ ['vigente' => 'bg-warning text-dark', 'contratado' => 'bg-dark', 'anterior' => 'bg-danger'][$item['estado']] }}" style="font-size:9px;">
                                                {{ ['vigente' => 'Vigente del día', 'contratado' => 'Con contrato', 'anterior' => 'Anterior'][$item['estado']] }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                                @error('anexo2CreditoId') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold mb-1">Fecha del documento</label>
                                {{-- Como el Anexo 1 y el contrato (obs. 1.2 / 2.4): siempre la fecha del día. --}}
                                <input type="text" class="form-control form-control-sm bg-light" readonly
                                       value="{{ $fechaAnexo2 ? \Carbon\Carbon::parse($fechaAnexo2)->format('d/m/Y') : now()->format('d/m/Y') }}">
                                <div class="form-text" style="font-size:10px;">Siempre la fecha del día.</div>
                                @error('fechaAnexo2') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                            {{-- 21/09 (Antony): fuera los selectores de banco y modalidad.
                                 Los identifica la lectura del voucher y se muestran solo
                                 como resumen; si no los reconoce, se pide otra foto. --}}
                            <div class="col-12" wire:key="anexo2-formato-{{ $anexo2Banco }}-{{ $anexo2Modalidad }}">
                                @if($tituloVoucherAnexo2 !== '')
                                    <div class="small">
                                        <span class="text-muted">Formato del voucher:</span>
                                        <span class="badge bg-light text-dark border">{{ $tituloVoucherAnexo2 }}</span>
                                    </div>
                                @elseif($anexo2Transcripcion !== '' || $comprobante)
                                    <div class="alert alert-warning py-1 px-2 mb-0 small" style="color:#000;">
                                        <i class="ti ti-alert-triangle"></i> No reconocí el banco ni la modalidad del voucher: sube una foto más nítida o léelo de nuevo.
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- ── Transcripción LITERAL del voucher (15/09) ──────────────
                             Antes eran N inputs etiquetados y el documento salía
                             distinto al que el área firma: el maestro transcribe lo
                             que dice el voucher, en su orden. Los campos del catálogo
                             quedan como recordatorio de qué no debe faltar. --}}
                        <div class="mt-3" wire:key="anexo2-transcripcion-{{ $anexo2Banco }}-{{ $anexo2Modalidad }}">
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label small mb-1">Monto del voucher *</label>
                                    {{-- 17/10 (Antony): BLOQUEADO. Lo rellena la lectura del voucher y
                                         solo sirve para cuadrar contra el desembolso; no se edita. --}}
                                    <input type="text" class="form-control form-control-sm bg-light" readonly
                                           wire:model="anexo2Monto" placeholder="Lo rellena la lectura del voucher"
                                           title="Lo toma la lectura del voucher; no se edita.">
                                    @if($montoDesembolsoAnexo2 !== null)
                                        {{-- 18/09: el cotejo con el desembolso se ve ANTES de generar.
                                             Con dos vouchers (obs. 5.1) lo que cuadra es la SUMA de los dos. --}}
                                        @php
                                            $sumaTxt = $anexo2DosVouchers && ($chequeosAnexo2['suma'] ?? null) !== null
                                                ? ' (suma de los dos vouchers: S/ '.number_format($chequeosAnexo2['suma'], 2).')' : '';
                                            // 24/11: Caja Huancayo a otra plaza descuenta su comisión del depósito; cuadra lo que queda.
                                            $netoTxt = isset($chequeosAnexo2['comision'])
                                                ? 'la comisión del banco de S/ '.number_format($chequeosAnexo2['comision'], 2).': quedan S/ '.number_format($chequeosAnexo2['neto'], 2) : '';
                                        @endphp
                                        <div class="form-text" style="font-size:10px;">
                                            @if(($chequeosAnexo2['monto'] ?? null) === true)
                                                <span class="text-success"><i class="ti ti-check"></i> Coincide con el desembolso: S/ {{ number_format($montoDesembolsoAnexo2, 2) }}{{ $sumaTxt }}{{ ($chequeosAnexo2['porComision'] ?? false) ? ' (descontada '.$netoTxt.')' : '' }}</span>
                                            @elseif(($chequeosAnexo2['monto'] ?? null) === false)
                                                <span class="text-danger"><i class="ti ti-alert-triangle"></i> No coincide con el desembolso: S/ {{ number_format($montoDesembolsoAnexo2, 2) }}{{ $sumaTxt }}{{ $netoTxt !== '' ? ' (ni descontando '.$netoTxt.')' : '' }}</span>
                                            @else
                                                {{ $anexo2DosVouchers ? 'La suma de los dos vouchers debe coincidir' : 'Debe coincidir' }} con el desembolso: S/ {{ number_format($montoDesembolsoAnexo2, 2) }}
                                            @endif
                                        </div>
                                    @endif
                                    @error('anexo2Monto') <span class="title-modules small">{{ $message }}</span> @enderror
                                </div>
                                <div class="col-md-8">
                                    <label class="form-label small mb-1">
                                        Transcripción del voucher *
                                        @if(! empty($tituloVoucherAnexo2))
                                            <span class="text-muted fw-normal">— {{ $tituloVoucherAnexo2 }}</span>
                                        @endif
                                    </label>
                                    <textarea class="form-control form-control-sm" rows="5"
                                              wire:model.blur="anexo2Transcripcion"
                                              placeholder="Copia lo que dice el voucher, en su orden, separando cada dato con punto y coma. Ej.: ¡TRANSFERENCIA EXITOSA!; S/10,000.00; SÁBADO, 22 AGOSTO 2026 – 9:18 aM; ENVIADO A ...; NÚMERO DE OPERACIÓN 07365498"></textarea>
                                    @error('anexo2Transcripcion') <span class="title-modules small">{{ $message }}</span> @enderror
                                    @if($anexo2Dudas !== '')
                                        {{-- Lo que la lectura NO pudo distinguir: es donde hay que mirar. --}}
                                        <div class="alert alert-warning py-1 px-2 mt-2 mb-0 small" style="color:#000;">
                                            <i class="ti ti-alert-triangle"></i> <strong>Revisa estos datos:</strong>
                                            {{ $anexo2Dudas }}
                                        </div>
                                    @endif
                                    @if($anexo2Beneficiario !== '')
                                        {{-- 18/09: el beneficiario leído contra el nombre del cliente. --}}
                                        <div class="form-text" style="font-size:10px;">
                                            Beneficiario leído: <b>{{ $anexo2Beneficiario }}</b>
                                            @if(($chequeosAnexo2['beneficiario'] ?? null) === true)
                                                <span class="text-success"><i class="ti ti-check"></i> coincide con el cliente</span>
                                            @elseif(($chequeosAnexo2['beneficiario'] ?? null) === false)
                                                <span class="text-danger"><i class="ti ti-alert-triangle"></i> no parece ser {{ $client->fullName() }}: verifica que el voucher sea de este cliente</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if(! empty($camposAnexo2))
                                        <div class="form-text" style="font-size:10px;">
                                            No debe faltar:
                                            {{ collect($camposAnexo2)->filter(fn ($c) => $c[1])->map(fn ($c) => $c[0])->implode(' · ') }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- ── Foto del comprobante (opcional; se embebe en la constancia) ── --}}
                        <div class="mt-3">
                            <div class="fw-bold small text-uppercase border-bottom pb-1 mb-2">Foto del comprobante</div>
                            <div class="row g-2 align-items-start">
                                <div class="col-md-6">
                                    {{-- 18/09: zona única para pegar (Ctrl+V), arrastrar o elegir
                                         la foto. Cualquiera de los tres dispara el mismo upload y,
                                         con la lectura configurada, el voucher se lee solo. --}}
                                    <div class="border border-success rounded p-3 text-center small @error('comprobante') border-danger @enderror"
                                         style="border-style: dashed !important; cursor: pointer; border-width: 2px !important; background: #e6f7ea;"
                                         x-on:click="$refs.archivoVoucher.click()"
                                         x-on:dragover.prevent="$el.style.background = '#c8ecd2'"
                                         x-on:dragleave.prevent="$el.style.background = '#e6f7ea'"
                                         x-on:drop.prevent="$el.style.background = '#e6f7ea'; subir(($event.dataTransfer.files || [])[0])">
                                        {{-- click.stop: el input está DENTRO de la zona, cuyo click
                                             abre el selector. Sin esto, el click programático sobre el
                                             input burbujea a la zona y vuelve a abrirlo. --}}
                                        <input type="file" accept="image/*" class="d-none" x-ref="archivoVoucher"
                                               x-on:click.stop wire:model="comprobante">
                                        <div wire:loading.remove wire:target="comprobante,leerVoucher">
                                            <i class="ti ti-clipboard-plus"></i>
                                            <b>Pega la imagen (Ctrl+V)</b>, arrástrala aquí o haz clic para elegirla.
                                            <div class="text-muted" style="font-size:10px;">Máx. 4 MB. Sin foto, la constancia sale solo con la transcripción.</div>
                                        </div>
                                        <div wire:loading wire:target="comprobante,leerVoucher" class="text-muted">
                                            <i class="ti ti-loader"></i>
                                            @if(config('services.anthropic.habilitado'))
                                                Subiendo y leyendo el voucher…
                                            @else
                                                Subiendo imagen…
                                            @endif
                                        </div>
                                    </div>
                                    <div x-show="aviso" x-text="aviso" class="text-danger small mt-1" style="display:none;"></div>
                                    @error('comprobante') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                    @if(config('services.anthropic.habilitado') && $comprobante)
                                        {{-- La lectura ya corrió al subir; esto es para repetirla
                                             (p. ej. tras corregir el formato a mano). Nunca genera sola. --}}
                                        <button type="button" class="btn btn-sm btn-outline-dark mt-2"
                                                wire:click="leerVoucher"
                                                wire:loading.attr="disabled" wire:target="leerVoucher,comprobante">
                                            <span wire:loading.remove wire:target="leerVoucher"><i class="ti ti-scan"></i> Leer de nuevo</span>
                                            <span wire:loading wire:target="leerVoucher"><i class="ti ti-loader"></i> Leyendo…</span>
                                        </button>
                                        <div class="form-text" style="font-size:10px;">La transcripción se rellenó sola. Revísala siempre antes de generar.</div>
                                    @endif
                                </div>
                                @if($comprobante && ! $errors->has('comprobante'))
                                    <div class="col-md-6 text-center">
                                        <img src="{{ $comprobante->temporaryUrl() }}" alt="Comprobante subido" data-preview="archivoVoucher"
                                             class="border rounded" style="max-height:160px; max-width:100%;">
                                        <div class="form-text" style="font-size:10px;">Se embeberá al generar (la vista previa no la incluye).</div>
                                    </div>
                                @endif
                            </div>
                        </div>

                        {{-- ── Obs. 5.1 (Área Legal, 29/09): segundo voucher cuando el desembolso
                             salió en dos operaciones; entre los dos deben sumar el importe. ── --}}
                        @if(! $anexo2DosVouchers)
                            <button type="button" class="btn btn-sm btn-outline-success mt-3" wire:click="agregarSegundoVoucherAnexo2">
                                <i class="ti ti-plus"></i> Agregar segundo voucher (desembolso en dos operaciones)
                            </button>
                        @else
                            <div class="mt-3 border rounded p-2" style="background:#fcfcfa;" wire:key="anexo2-voucher-2">
                                <div class="d-flex justify-content-between align-items-center border-bottom pb-1 mb-2">
                                    <span class="fw-bold small text-uppercase">Voucher 2</span>
                                    <button type="button" class="btn btn-xs btn-outline-danger py-0 px-1"
                                            wire:click="quitarSegundoVoucherAnexo2" title="Quitar el segundo voucher">
                                        <i class="ti ti-x"></i> Quitar
                                    </button>
                                </div>
                                <div class="small mb-2" wire:key="anexo2-formato2-{{ $anexo2Banco2 }}-{{ $anexo2Modalidad2 }}">
                                    @if($tituloVoucherAnexo2b !== '')
                                        <span class="text-muted">Formato del voucher 2:</span>
                                        <span class="badge bg-light text-dark border">{{ $tituloVoucherAnexo2b }}</span>
                                    @elseif($anexo2Transcripcion2 !== '' || $comprobante2)
                                        <div class="alert alert-warning py-1 px-2 mb-0" style="color:#000;">
                                            <i class="ti ti-alert-triangle"></i> No reconocí el banco ni la modalidad del voucher 2: sube una foto más nítida o léelo de nuevo.
                                        </div>
                                    @endif
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small mb-1">Monto del voucher 2 *</label>
                                        {{-- 17/10 (Antony): bloqueado, lo rellena la lectura del voucher 2. --}}
                                        <input type="text" class="form-control form-control-sm bg-light" readonly
                                               wire:model="anexo2Monto2" placeholder="Lo rellena la lectura del voucher"
                                               title="Lo toma la lectura del voucher; no se edita.">
                                        @error('anexo2Monto2') <span class="title-modules small">{{ $message }}</span> @enderror
                                    </div>
                                    <div class="col-md-8">
                                        <label class="form-label small mb-1">Transcripción del voucher 2 *</label>
                                        <textarea class="form-control form-control-sm" rows="4" wire:model.blur="anexo2Transcripcion2"
                                                  placeholder="Copia lo que dice el segundo voucher, en su orden, separando cada dato con punto y coma."></textarea>
                                        @error('anexo2Transcripcion2') <span class="title-modules small">{{ $message }}</span> @enderror
                                        @if($anexo2Dudas2 !== '')
                                            <div class="alert alert-warning py-1 px-2 mt-2 mb-0 small" style="color:#000;">
                                                <i class="ti ti-alert-triangle"></i> <strong>Revisa estos datos:</strong> {{ $anexo2Dudas2 }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                                <div class="row g-2 align-items-start mt-1">
                                    <div class="col-md-6">
                                        <div class="border border-success rounded p-3 text-center small @error('comprobante2') border-danger @enderror"
                                             style="border-style: dashed !important; cursor: pointer; border-width: 2px !important; background: #e6f7ea;"
                                             x-on:click="$refs.archivoVoucher2.click()"
                                             x-on:dragover.prevent="$el.style.background = '#c8ecd2'"
                                             x-on:dragleave.prevent="$el.style.background = '#e6f7ea'"
                                             x-on:drop.prevent="$el.style.background = '#e6f7ea'; subir(($event.dataTransfer.files || [])[0], 'archivoVoucher2')">
                                            <input type="file" accept="image/*" class="d-none" x-ref="archivoVoucher2"
                                                   x-on:click.stop wire:model="comprobante2">
                                            <div wire:loading.remove wire:target="comprobante2,leerVoucher">
                                                <i class="ti ti-clipboard-plus"></i>
                                                <b>Pega la imagen (Ctrl+V)</b>, arrástrala aquí o haz clic para elegirla.
                                                <div class="text-muted" style="font-size:10px;">Foto del segundo voucher. Máx. 4 MB.</div>
                                            </div>
                                            <div wire:loading wire:target="comprobante2,leerVoucher" class="text-muted">
                                                <i class="ti ti-loader"></i> Subiendo y leyendo el voucher 2…
                                            </div>
                                        </div>
                                        @error('comprobante2') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                        @if(config('services.anthropic.habilitado') && $comprobante2)
                                            <button type="button" class="btn btn-sm btn-outline-dark mt-2" wire:click="leerVoucher(2)"
                                                    wire:loading.attr="disabled" wire:target="leerVoucher,comprobante2">
                                                <span wire:loading.remove wire:target="leerVoucher"><i class="ti ti-scan"></i> Leer de nuevo</span>
                                                <span wire:loading wire:target="leerVoucher"><i class="ti ti-loader"></i> Leyendo…</span>
                                            </button>
                                        @endif
                                    </div>
                                    @if($comprobante2 && ! $errors->has('comprobante2'))
                                        <div class="col-md-6 text-center">
                                            <img src="{{ $comprobante2->temporaryUrl() }}" alt="Comprobante 2 subido" data-preview="archivoVoucher2"
                                                 class="border rounded" style="max-height:160px; max-width:100%;">
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif

                        {{-- Vista previa (render 'previa' del snapshot; la foto sale como recuadro placeholder) --}}
                        @if($htmlPreviewAnexo2 !== '')
                            <div class="border rounded mt-3 p-2 bg-light" style="max-height:65vh; overflow:auto;"
                                 data-captura-omitido="Vista previa del documento: no se incluye en la foto de auditoría (el documento emitido queda guardado).">
                                {{-- Proporción A4 VERTICAL: el iframe al 100% del modal hacía
                                     ver el documento apaisado aunque el PDF sale parado. --}}
                                <iframe srcdoc="{{ $htmlPreviewAnexo2 }}"
                                        style="width:21cm; height:29.7cm; max-width:100%; border:1px solid #ccc;
                                               background:#fff; display:block; margin:0 auto;"
                                        title="Vista previa del Anexo 2"></iframe>
                            </div>
                        @endif
                    @endif
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-sm btn-outline-dark"
                            wire:click="previsualizarAnexo2" wire:loading.attr="disabled"
                            wire:target="previsualizarAnexo2,generarAnexo2,comprobante,comprobante2"
                            @disabled($creditosActivos->isEmpty())>
                        <i class="ti ti-eye"></i>
                        <span wire:loading.remove wire:target="previsualizarAnexo2">Vista previa</span>
                        <span wire:loading wire:target="previsualizarAnexo2">Generando previa…</span>
                    </button>
                    <button type="button" class="btn btn-sm btn-info"
                            x-on:click="$captura('generarAnexo2')" wire:loading.attr="disabled"
                            wire:target="previsualizarAnexo2,generarAnexo2,comprobante,comprobante2"
                            @disabled($creditosActivos->isEmpty())>
                        <i class="ti ti-file-check"></i>
                        <span wire:loading.remove wire:target="generarAnexo2">Generar</span>
                        <span wire:loading wire:target="generarAnexo2">Generando…</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
