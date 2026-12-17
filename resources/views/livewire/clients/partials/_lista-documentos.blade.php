{{-- Lista de documentos del préstamo en curso (20/11/2026, ruta del expediente): en el orden en que se
     emiten —Contrato → Anexo 1 → Anexo 2 → DJ de propiedad → DJ de publicidad— y al final el SIGM, cada uno
     emitido o por emitir, y cuál sigue. Solo orienta: cada botón abre el mismo modal que el de la cabecera,
     ya con el préstamo de la lista elegido. Las DJ y el SIGM salen del contrato: hasta que exista, esperan.
     Recibe: $lista (Documentos::listaDocumentos). Usa $inscripcionesSigm, $embebido y $client de la pestaña. --}}
@if($lista['mostrar'])
    @php
        $credito = $lista['credito'];
        $sigmInscrito = $credito !== null ? ($inscripcionesSigm[$credito] ?? null) : null;
        $documentosListos = $lista['emitidos'] === $lista['total'];
        // El SIGM "sigue" cuando ya están todos los documentos y falta constituirlo.
        $sigueSigm = $credito !== null && $sigmInscrito === null && $documentosListos;
    @endphp
    <div class="lista-documentos mb-3">
        {{-- Los estilos de esta vista están en public/assets/scss/app/vistas/_clientes.scss --}}

        <div class="lista-doc-cabecera">
            <span class="lista-doc-titulo">
                <i class="ti ti-list-check f-s-14"></i>
                @if(! $embebido && count($lista['opciones']) > 1)
                    {{-- Varios préstamos activos: se elige de cuál se ve la lista (en la ficha se elige en la ruta). --}}
                    <label for="lista-doc-prestamo" class="mb-0">Documentos del préstamo</label>
                    <select id="lista-doc-prestamo" class="form-select form-select-sm d-inline-block w-auto ms-1 py-0" wire:model.live="listaCreditoId">
                        @foreach($lista['opciones'] as $opcion)
                            <option value="{{ $opcion['id'] }}">#{{ $opcion['id'] }} · {{ $opcion['fecha'] }} · {{ $opcion['emitidos'] }} de {{ $lista['total'] }}</option>
                        @endforeach
                    </select>
                @else
                    Documentos del préstamo{{ $credito !== null ? ' #'.$credito : '' }}
                @endif
            </span>
            <span class="lista-doc-avance">{{ $lista['emitidos'] }} de {{ $lista['total'] }} emitidos</span>
        </div>

        @if($credito === null)
            <div class="lista-doc-aviso">
                <span>Los documentos se emiten sobre un préstamo activo: primero crea el préstamo.</span>
                @if($embebido)
                    <button type="button" class="btn btn-sm btn-primary py-1" wire:click="$parent.$set('tab', 'prestamos')">
                        Ir a Préstamos <i class="ti ti-arrow-right"></i>
                    </button>
                @else
                    <a class="btn btn-sm btn-primary py-1" href="{{ route('clients.edit', ['id' => $client->id, 'tab' => 'prestamos']) }}">
                        Ir a Préstamos <i class="ti ti-arrow-right"></i>
                    </a>
                @endif
            </div>
        @endif

        <div class="lista-doc-filas">
            @foreach($lista['filas'] as $fila)
                <div @class(['lista-doc', 'es-emitido' => $fila['emitido'], 'es-sigue' => $fila['sigue']]) wire:key="lista-doc-{{ $fila['tipo'] }}"
                     title="{{ $fila['nombre'] }}">
                    <span class="lista-doc-num">
                        @if($fila['emitido'])
                            <i class="ti ti-check" aria-hidden="true"></i>
                        @else
                            {{ $fila['num'] }}
                        @endif
                    </span>
                    <span class="lista-doc-textos">
                        <span class="lista-doc-nombre">{{ $fila['corto'] }}</span>
                        <span class="lista-doc-estado">
                            @if($fila['emitido'])
                                Emitido
                            @elseif($fila['espera_contrato'])
                                Después del contrato
                            @else
                                {{ $fila['sigue'] ? 'Sigue este' : 'Por emitir' }}
                            @endif
                        </span>
                    </span>
                    @if($fila['puede_emitir'])
                        <button type="button" class="btn btn-sm btn-doc btn-doc-{{ $fila['tipo'] }}" wire:click="emitirDeLaLista('{{ $fila['tipo'] }}')"
                                aria-label="Emitir {{ $fila['nombre'] }}">
                            Emitir
                        </button>
                    @endif
                </div>
            @endforeach

            <div @class(['lista-doc', 'es-emitido' => $sigmInscrito !== null, 'es-sigue' => $sigueSigm]) wire:key="lista-doc-sigm"
                 title="Constitución de la garantía mobiliaria (SIGM)">
                <span class="lista-doc-num">
                    @if($sigmInscrito !== null)
                        <i class="ti ti-check" aria-hidden="true"></i>
                    @else
                        {{ $lista['total'] + 1 }}
                    @endif
                </span>
                <span class="lista-doc-textos">
                    <span class="lista-doc-nombre">SIGM</span>
                    <span class="lista-doc-estado">
                        @if($sigmInscrito !== null)
                            Constituido
                        @elseif(! $lista['tiene_contrato'])
                            Después del contrato
                        @else
                            {{ $sigueSigm ? 'Sigue este' : 'Sin constituir' }}
                        @endif
                    </span>
                </span>
                @if($sigmInscrito === null && $lista['tiene_contrato'])
                    <button type="button" class="btn btn-sm btn-doc btn-doc-sigm" wire:click="abrirModalSigm({{ $credito }})"
                            aria-label="Registrar la constitución del SIGM">
                        Registrar
                    </button>
                @endif
            </div>
        </div>
    </div>
@endif
