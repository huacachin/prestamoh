<div class="container-fluid">
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">NUEVO CLIENTE</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-users f-s-16"></i>
                    <a href="{{ route('clients.index') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Clientes</span>
                    </a>
                </li>
                <li class="d-flex active"><span class="f-s-14">Nuevo</span></li>
            </ul>
        </div>
    </div>

    <form x-on:submit.prevent="$captura('save')" data-captura>
        <div class="card shadow-sm">
            <div class="card-body">
                {{-- Campos traídos por la API (RENIEC/SUNAT/placa): en rojo para
                     distinguirlos de lo tecleado a mano. --}}
                <style>
                    .campo-api {
                        color: #c0392b !important;
                        font-weight: 600;
                        border-color: #e6a6a0 !important;
                        background-color: #fff7f6 !important;
                    }
                    /* 16/10 (Antony): campos obligatorios resaltados en amarillo (también los select2). */
                    .campo-obligatorio, select.campo-obligatorio + .select2 .select2-selection { background-color: #fff8c5 !important; }
                    .campo-obligatorio.campo-api { background-color: #ffeccc !important; }
                </style>

                {{-- ════════ Pasos ════════
                     20/11 (Antony: "ya existe un wizard de vehículo… pide otra vez vehículo, es confuso"): los dos pasos
                     de este wizard —datos del cliente y vehículos— son los dos primeros de la ruta del expediente,
                     así que la barra de la ruta es el único indicador y avanza con el wizard. --}}
                @include('livewire.clients.partials._ruta-expediente', ['ruta' => $ruta, 'tab' => null, 'navegable' => false])

                {{-- Resumen de errores --}}
                @if ($errors->any())
                    <div class="alert alert-danger py-2 mb-2">
                        <ul class="mb-0 small">
                            @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                        </ul>
                    </div>
                @endif

                {{-- ══════════════════════════════════════════════════════ --}}
                {{-- PASO 1 · Datos del cliente                              --}}
                {{-- ══════════════════════════════════════════════════════ --}}
                <div @if($paso !== 1) style="display:none;" @endif>

                    {{-- ════════ Búsqueda por documento ════════ --}}
                    <div class="row g-2 align-items-end mb-2">
                        <div class="col-sm-6 col-md-3 col-lg-2">
                            <label class="form-label mb-0 small fw-semibold" style="color:red;">TIPO DE DOCUMENTO</label>
                            <select class="form-select form-select-sm select2-simple select2-sin-hint" wire:model.live="tipo_documento">
                                @foreach(\App\Livewire\Clients\Create::TIPOS_DOCUMENTO as $valor => $etiqueta)
                                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-6 col-md-5 col-lg-3">
                            <label class="form-label mb-0 small fw-semibold" style="color:red;">
                                {{ $tipo_documento === 'RUC' ? 'INGRESE RUC' : ($tipo_documento === 'CE' ? 'INGRESE CARNÉ' : 'INGRESE DNI') }}
                            </label>
                            <input type="text"
                                   class="form-control form-control-sm"
                                   style="border:2px solid #d9534f;"
                                   wire:model.defer="docBuscar"
                                   wire:keydown.enter.prevent="consultarDocumento"
                                   name="docBuscar" autocomplete="off" maxlength="12"
                                   placeholder="{{ $tipo_documento === 'RUC' ? '11 dígitos' : ($tipo_documento === 'CE' ? 'N° de carné' : '8 dígitos') }}">
                        </div>
                        <div class="col-12 col-md-4 col-lg-2">
                            <button type="button" class="btn btn-sm btn-danger w-100"
                                    wire:click="consultarDocumento"
                                    wire:loading.attr="disabled" wire:target="consultarDocumento">
                                <span wire:loading.remove wire:target="consultarDocumento"><i class="ti ti-search"></i> Consultar</span>
                                <span wire:loading wire:target="consultarDocumento">Buscando…</span>
                            </button>
                        </div>
                    </div>

                    @if($docMsg)
                        @php
                            $cls = match($docMsgType) { 'ok' => 'alert-success', 'warn' => 'alert-warning', default => 'alert-danger' };
                            $ico = match($docMsgType) { 'ok' => 'ti-circle-check', 'warn' => 'ti-alert-triangle', default => 'ti-alert-circle' };
                        @endphp
                        <div class="alert {{ $cls }} py-2 mb-2 d-flex align-items-center gap-2">
                            <i class="ti {{ $ico }} f-s-16"></i>
                            <span class="small">{{ $docMsg }}</span>
                        </div>
                    @endif

                    {{-- ════════ Datos Personales ════════ --}}
                    <h6 class="mb-1" style="color:red;">Datos Personales</h6>
                    <div class="row g-2 mb-2">
                        {{-- Trello #138 (13/11/2026): la EMPRESA no tiene apellidos; con RUC solo va la razón social. --}}
                        @unless($tipo_documento === 'RUC')
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label mb-0 small fw-semibold">Apellido Paterno</label>
                            <input type="text" class="form-control form-control-sm @error('apellido_pat') is-invalid @enderror @if(in_array('apellido_pat', $autoCliente)) campo-api @endif"
                                   wire:model.defer="apellido_pat" name="apellido_pat" autocomplete="family-name" placeholder="Apellido Paterno">
                        </div>
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label mb-0 small fw-semibold">
                                Apellido Materno <span class="text-muted small">(opcional)</span>
                            </label>
                            <input type="text" class="form-control form-control-sm @if(in_array('apellido_mat', $autoCliente)) campo-api @endif"
                                   wire:model.defer="apellido_mat" name="apellido_mat" autocomplete="off" placeholder="Apellido Materno">
                        </div>
                        @endunless
                        <div class="{{ $tipo_documento === 'RUC' ? 'col-md-8 col-lg-6' : 'col-md-4 col-lg-3' }}">
                            <label class="form-label mb-0 small fw-semibold">
                                {{ $tipo_documento === 'RUC' ? 'Razón social' : 'Nombres' }}
                            </label>
                            <input type="text" class="form-control form-control-sm @error('nombre') is-invalid @enderror @if(in_array('nombre', $autoCliente)) campo-api @endif"
                                   wire:model.defer="nombre" name="nombre" autocomplete="given-name"
                                   placeholder="{{ $tipo_documento === 'RUC' ? 'Razón social' : 'Nombres' }}">
                        </div>
                        {{-- La EMPRESA no tiene datos personales: con RUC estos
                             campos se ocultan y pasan al REPRESENTANTE LEGAL. --}}
                        @unless($tipo_documento === 'RUC')
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label mb-0 small fw-semibold">Nacionalidad <span class="text-danger">*</span></label>
                            {{-- No flexiona: el contrato dice PERUANO / VENEZOLANO
                                 tanto para deudor como para deudora. --}}
                            <select class="form-select form-select-sm select2-simple campo-obligatorio @error('nacionalidad') is-invalid @enderror"
                                    wire:model.defer="nacionalidad" name="nacionalidad">
                                {{-- 25/11 (Antony): sexo, nacionalidad y estado civil nacen en blanco; los elige quien registra. --}}
                                <option value="">— Seleccione —</option>
                                @foreach(\App\Support\Documentos\Nacionalidades::OPCIONES as $opcion)
                                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                                @endforeach
                            </select>
                            @error('nacionalidad') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-sm-6 col-md-4 col-lg-2">
                            <label class="form-label mb-0 small fw-semibold">Sexo <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm campo-obligatorio @error('sexo') is-invalid @enderror" wire:model.defer="sexo">
                                <option value="">— Seleccione —</option>
                                <option value="F">Femenino</option>
                                <option value="M">Masculino</option>
                            </select>
                            @error('sexo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-sm-6 col-md-4 col-lg-2">
                            <label class="form-label mb-0 small fw-semibold">Nacimiento <span class="text-danger">*</span></label>
                            <input type="text" autocomplete="off" name="fecha_nacimiento" class="form-control form-control-sm dates campo-obligatorio @error('fecha_nacimiento') is-invalid @enderror @if(in_array('fecha_nacimiento', $autoCliente)) campo-api @endif" wire:model.defer="fecha_nacimiento">
                            @error('fecha_nacimiento') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        @endunless
                        <div class="col-md-4 col-lg-3">
                            <label class="form-label mb-0 small fw-semibold">N° de documento</label>
                            <input type="text" class="form-control form-control-sm @error('documento') is-invalid @enderror @if(in_array('documento', $autoCliente)) campo-api @endif"
                                   wire:model.defer="documento" name="documento" autocomplete="off" placeholder="Número de documento" maxlength="12">
                        </div>
                        <div class="col-6 col-md-4 col-lg-2">
                            <label class="form-label mb-0 small fw-semibold">Expediente <span class="text-muted fw-normal">(automático)</span></label>
                            {{-- 16/10 (Antony): el N° de expediente no se edita; lo asigna el sistema. --}}
                            <input type="number" class="form-control form-control-sm bg-light @error('expediente') is-invalid @enderror"
                                   wire:model.defer="expediente" name="expediente" autocomplete="off" min="1" readonly tabindex="-1" title="Lo asigna el sistema">
                        </div>
                        <div class="col-6 col-md-4 col-lg-3 align-self-end align-self-md-auto">
                            <label class="form-label mb-0 small fw-semibold">Tipo</label>
                            <input type="text" class="form-control form-control-sm bg-light"
                                   value="{{ \App\Livewire\Clients\Create::TIPOS_DOCUMENTO[$tipo_documento] ?? $tipo_documento }}" readonly>
                        </div>

                        {{-- Campos obligatorios agregados el 28/08 --}}
                        <div class="col-md-6 col-lg-4">
                            <label class="form-label mb-0 small fw-semibold">Correo electrónico <span class="text-danger">*</span></label>
                            {{-- 16/10 (Antony): solo el usuario del correo; el dominio se elige (Gmail / Hotmail / otro). --}}
                            <div class="input-group input-group-sm correo-partes">
                                <input type="text" class="form-control campo-obligatorio @error('emailUsuario') is-invalid @enderror @error('email') is-invalid @enderror"
                                       wire:model.defer="emailUsuario" name="email_usuario" autocomplete="off" placeholder="usuario" maxlength="100">
                                <span class="input-group-text">@</span>
                                <select class="form-select campo-obligatorio @error('emailDominio') is-invalid @enderror" wire:model.live="emailDominio" name="email_dominio" style="max-width: 150px;">
                                    <option value="">— dominio —</option>
                                    @foreach(\App\Livewire\Clients\Create::EMAIL_DOMINIOS as $valor => $etiqueta)
                                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                                @if($emailDominio === 'otro')
                                    <input type="text" class="form-control campo-obligatorio @error('emailDominioOtro') is-invalid @enderror"
                                           wire:model.defer="emailDominioOtro" name="email_dominio_otro" autocomplete="off" placeholder="dominio.com" maxlength="100">
                                @endif
                            </div>
                            @error('emailUsuario') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('emailDominio') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('emailDominioOtro') <div class="text-danger small">{{ $message }}</div> @enderror
                            @error('email') <div class="text-danger small">{{ $message }}</div> @enderror
                        </div>
                        @unless($tipo_documento === 'RUC')
                        <div class="col-md-3 col-lg-4">
                            <label class="form-label mb-0 small fw-semibold">Ocupación <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('ocupacion') is-invalid @enderror" wire:model.defer="ocupacion">
                                @foreach(\App\Livewire\Clients\Create::ocupacionesPara($ocupacion) as $valor => $etiqueta)
                                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3 col-lg-4">
                            <label class="form-label mb-0 small fw-semibold">Estado civil <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('estado_civil') is-invalid @enderror" wire:model.defer="estado_civil">
                                <option value="">— Seleccione —</option>
                                @foreach(\App\Livewire\Clients\Create::estadosCivilesPara($estado_civil) as $valor => $etiqueta)
                                    <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                @endforeach
                            </select>
                            @error('estado_civil') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        @endunless
                    </div>

                    {{-- ════════ Representante legal (solo empresa RUC) ════════
                         Sus datos personales son los que el contrato a.4 exige
                         del GERENTE: van a empresa_representantes (vigente) y
                         el wizard de contrato los precarga solo. --}}
                    @if($tipo_documento === 'RUC')
                        <hr class="my-2" style="border-color:#e8e2d5;">
                        <h6 class="mb-1" style="color:red;">Representante legal (Gerente General)</h6>
                        <div class="row g-2">
                            <div class="col-md-4 col-lg-3">
                                <label class="form-label mb-0 small fw-semibold">Documento *</label>
                                <div class="input-group input-group-sm">
                                    <select class="form-select form-select-sm campo-obligatorio" style="max-width:4.8rem;"
                                            wire:model.live="representante.tipo_documento">
                                        <option value="DNI">DNI</option>
                                        <option value="CE">CE</option>
                                    </select>
                                    <input type="text" class="form-control form-control-sm campo-obligatorio @error('representante.dni') is-invalid @enderror"
                                           wire:model.blur="representante.dni">
                                    <button type="button" class="btn btn-danger" wire:click="consultarDocRepresentante"
                                            wire:loading.attr="disabled" wire:target="consultarDocRepresentante"
                                            title="Consultar: hereda de la ficha si está registrado; si no, RENIEC/Migraciones">
                                        <span wire:loading.remove wire:target="consultarDocRepresentante"><i class="ti ti-search"></i></span>
                                        <span wire:loading wire:target="consultarDocRepresentante" class="small">…</span>
                                    </button>
                                </div>
                                @error('representante.dni') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-8 col-lg-5">
                                <label class="form-label mb-0 small fw-semibold">Nombre completo *</label>
                                <input type="text" class="form-control form-control-sm campo-obligatorio @error('representante.nombre') is-invalid @enderror @if(in_array('nombre', $autoRep)) campo-api @endif"
                                       wire:model.blur="representante.nombre">
                                @error('representante.nombre') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-6 col-md-4 col-lg-2">
                                <label class="form-label mb-0 small fw-semibold">Sexo *</label>
                                <select class="form-select form-select-sm campo-obligatorio @error('representante.sexo') is-invalid @enderror @if(in_array('sexo', $autoRep)) campo-api @endif" wire:model.defer="representante.sexo">
                                    <option value="">— Seleccione —</option>
                                    <option value="M">Masculino</option>
                                    <option value="F">Femenino</option>
                                </select>
                                @error('representante.sexo') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-sm-6 col-md-4 col-lg-2">
                                <label class="form-label mb-0 small fw-semibold">Nacionalidad *</label>
                                <select class="form-select form-select-sm campo-obligatorio @error('representante.nacionalidad') is-invalid @enderror @if(in_array('nacionalidad', $autoRep)) campo-api @endif" wire:model.defer="representante.nacionalidad">
                                    <option value="">— Seleccione —</option>
                                    @foreach(\App\Support\Documentos\Nacionalidades::OPCIONES as $opcion)
                                        <option value="{{ $opcion }}">{{ $opcion }}</option>
                                    @endforeach
                                </select>
                                @error('representante.nacionalidad') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-4 col-lg-3">
                                <label class="form-label mb-0 small fw-semibold">Ocupación *</label>
                                <select class="form-select form-select-sm campo-obligatorio @if(in_array('ocupacion', $autoRep)) campo-api @endif" wire:model.defer="representante.ocupacion">
                                    @foreach(\App\Livewire\Clients\Create::OCUPACIONES as $valor => $etiqueta)
                                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 col-lg-3">
                                <label class="form-label mb-0 small fw-semibold">Estado civil *</label>
                                <select class="form-select form-select-sm campo-obligatorio @error('representante.estado_civil') is-invalid @enderror @if(in_array('estado_civil', $autoRep)) campo-api @endif" wire:model.defer="representante.estado_civil">
                                    <option value="">— Seleccione —</option>
                                    @foreach(\App\Livewire\Clients\Create::ESTADOS_CIVILES as $valor => $etiqueta)
                                        <option value="{{ $valor }}">{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                                @error('representante.estado_civil') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label class="form-label mb-0 small fw-semibold">Domicilio <span class="text-muted">(si difiere del de la empresa)</span></label>
                                <input type="text" class="form-control form-control-sm @error('representante.domicilio') is-invalid @enderror" wire:model.defer="representante.domicilio"
                                       placeholder="Dirección; se usa la de la empresa si queda vacía">
                                @error('representante.domicilio') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            {{-- 06/11 (Trello, tarjeta 6): el ubigeo del domicilio se elige, como el de la empresa. --}}
                            @include('livewire.clients.partials._ubigeo-cascada', ['prop' => 'representante', 'datos' => $representante, 'col' => 'col-sm-6 col-md-4', 'amarillo' => '', 'obligatorio' => false])
                        </div>
                    @endif

                    <hr class="my-2" style="border-color:#e8e2d5;">

                    {{-- ════════ Dirección Principal ════════ --}}
                    <h6 class="mb-1" style="color:red;">Dirección Principal</h6>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label mb-0 small fw-semibold">Dirección <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm campo-obligatorio @error('direccion') is-invalid @enderror @if(in_array('direccion', $autoCliente)) campo-api @endif"
                                   wire:model.defer="direccion" name="direccion" autocomplete="street-address" placeholder="Av. Arequipa Nro. 3400">
                            @error('direccion') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        {{-- Ubigeo: arma el domicilio legal de la cláusula PRIMERO
                             (la provincia gobierna la frase registral, ver DomicilioLegal).
                             Los tres son select2 con búsqueda; el wire:key fuerza nodo
                             nuevo cuando cambia la cascada para que select2 se reinicie
                             limpio tras el morph de Livewire. --}}
                        <div class="col-6 col-md-3" wire:key="ubigeo-dep">
                            <label class="form-label mb-0 small fw-semibold">Departamento <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('departamento') is-invalid @enderror @if(in_array('departamento', $autoCliente ?? [])) campo-api @endif"
                                    wire:model.live="departamento">
                                @foreach(\App\Support\Ubigeo::conHistorico(\App\Support\Ubigeo::departamentos(), $departamento) as $dep)
                                    <option value="{{ $dep }}">{{ $dep }}</option>
                                @endforeach
                            </select>
                            @error('departamento') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-3" wire:key="ubigeo-prov-{{ md5((string) $departamento) }}">
                            <label class="form-label mb-0 small fw-semibold">Provincia <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('provincia') is-invalid @enderror @if(in_array('provincia', $autoCliente ?? [])) campo-api @endif"
                                    wire:model.live="provincia">
                                @foreach(\App\Support\Ubigeo::conHistorico(\App\Support\Ubigeo::provinciasDe($departamento), $provincia) as $prov)
                                    <option value="{{ $prov }}">{{ $prov }}</option>
                                @endforeach
                            </select>
                            @error('provincia') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-3" wire:key="ubigeo-dist-{{ md5($departamento.'|'.$provincia) }}">
                            <label class="form-label mb-0 small fw-semibold">Distrito <span class="text-danger">*</span></label>
                            {{-- tags: permite texto libre (historial migrado / casos borde) --}}
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('distrito') is-invalid @enderror @if(in_array('distrito', $autoCliente ?? [])) campo-api @endif"
                                    wire:model="distrito" data-placeholder="Busca o escribe...">
                                <option value=""></option>
                                @foreach(\App\Support\Ubigeo::conHistorico(\App\Support\Ubigeo::distritosDe($departamento, $provincia), $distrito) as $d)
                                    <option value="{{ $d }}">{{ $d }}</option>
                                @endforeach
                            </select>
                            @error('distrito') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-0 small fw-semibold">Giro <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm campo-obligatorio @error('giro') is-invalid @enderror"
                                   wire:model.defer="giro" name="giro" autocomplete="on" placeholder="Giro del negocio">
                            @error('giro') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-0 small fw-semibold">T. Crédito <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm select2-tags campo-obligatorio @error('zona') is-invalid @enderror" wire:model.defer="zona" data-placeholder="— Seleccione —">
                                <option value="">— Seleccione —</option>
                                @foreach(\App\Support\TiposCredito::paraValor($zona) as $opcion)
                                    <option value="{{ $opcion }}">{{ $opcion }}</option>
                                @endforeach
                            </select>
                            @error('zona') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>

                        <div class="col-md-3">
                            <label class="form-label mb-0 small fw-semibold">Capital</label>
                            <input type="number" step="0.01" min="0" class="form-control form-control-sm"
                                   style="background-color:#fff9db;"
                                   wire:model.live="capital" name="capital" autocomplete="off" placeholder="0.00">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label mb-0 small fw-semibold">Crédito ({{ \App\Models\Client::LINEA_CREDITO_PCT }}% del capital)</label>
                            <input type="text" class="form-control form-control-sm bg-light" readonly tabindex="-1"
                                   value="{{ is_numeric($capital) ? number_format((float) $capital * (\App\Models\Client::LINEA_CREDITO_PCT / 100), 2) : '' }}">
                        </div>

                        <div class="col-6 col-md-3">
                            <label class="form-label mb-0 small fw-semibold">Celular / Whatsapp <span class="text-danger">*</span></label>
                            <input type="text" class="form-control form-control-sm campo-obligatorio @error('celular1') is-invalid @enderror"
                                   wire:model.defer="celular1" name="celular1" autocomplete="tel" placeholder="999-999-999">
                            @error('celular1') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                        <div class="col-6 col-md-3">
                            <label class="form-label mb-0 small fw-semibold">Celular Secundario</label>
                            <input type="text" class="form-control form-control-sm"
                                   wire:model.defer="celular2" name="celular2" autocomplete="tel" placeholder="999-999-999">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label mb-0 small fw-semibold">Ejecutivo / Asesor <span class="text-danger">*</span></label>
                            <select class="form-select form-select-sm campo-obligatorio @error('asesor_id') is-invalid @enderror" wire:model.defer="asesor_id">
                                <option value="">— Seleccione —</option>
                                @foreach($asesores as $a)
                                    <option value="{{ $a->id }}">{{ $a->name }}</option>
                                @endforeach
                            </select>
                            @error('asesor_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    {{-- Acciones paso 1 --}}
                    <div class="d-flex flex-wrap gap-2 justify-content-center mt-3">
                        <button type="button" class="btn btn-sm btn-dark" wire:click="siguientePaso">
                            Continuar <i class="ti ti-arrow-right"></i>
                        </button>
                        <button type="button" class="btn btn-sm btn-secondary" wire:click="clean">
                            <i class="ti ti-eraser"></i> Limpiar
                        </button>
                        <a href="{{ route('clients.index') }}" class="btn btn-sm btn-danger">
                            <i class="ti ti-x"></i> Cancelar
                        </a>
                    </div>
                </div>

                {{-- ══════════════════════════════════════════════════════ --}}
                {{-- PASO 2 · Vehículos (varios, opcional)                  --}}
                {{-- ══════════════════════════════════════════════════════ --}}
                <div @if($paso !== 2) style="display:none;" @endif>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <div>
                            <h6 class="mb-0" style="color:red;">
                                Vehículos <span class="text-muted small fw-normal">({{ $pideVehiculo ? 'lo pide este tipo de crédito' : 'opcional' }} · puedes registrar varios)</span>
                            </h6>
                            <div class="small text-muted">
                                Cliente: <b>{{ trim($apellido_pat.' '.$apellido_mat.' '.$nombre) }}</b> · Doc. {{ $documento }}
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-success" wire:click="agregarVehiculo">
                            <i class="ti ti-plus"></i> Agregar vehículo
                        </button>
                    </div>

                    @if($vehMsg)
                        @php
                            $vcls = match($vehMsgType) { 'ok' => 'alert-success', 'warn' => 'alert-warning', default => 'alert-danger' };
                            $vico = match($vehMsgType) { 'ok' => 'ti-circle-check', 'warn' => 'ti-alert-triangle', default => 'ti-alert-circle' };
                        @endphp
                        <div class="alert {{ $vcls }} py-2 mb-2 d-flex align-items-center gap-2">
                            <i class="ti {{ $vico }} f-s-16"></i>
                            <span class="small">{{ $vehMsg }}</span>
                        </div>
                    @endif

                    @forelse($vehiculos as $i => $v)
                        <div class="border rounded p-2 mb-2" wire:key="veh-{{ $i }}" style="background:#fcfcfa;">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-dark">Vehículo {{ $i + 1 }}</span>
                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-2"
                                        wire:click="quitarVehiculo({{ $i }})" title="Quitar este vehículo">
                                    <i class="ti ti-trash"></i>
                                </button>
                            </div>
                            <div class="row g-2">
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Placa</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control form-control-sm text-uppercase @error('vehiculos.'.$i.'.placa') is-invalid @enderror"
                                               wire:model.defer="vehiculos.{{ $i }}.placa" maxlength="10" placeholder="ABC-123">
                                        <button type="button" class="btn btn-danger"
                                                wire:click="consultarPlaca({{ $i }})"
                                                wire:loading.attr="disabled" wire:target="consultarPlaca({{ $i }})"
                                                title="Buscar datos de la placa">
                                            <span wire:loading.remove wire:target="consultarPlaca({{ $i }})"><i class="ti ti-search"></i></span>
                                            <span wire:loading wire:target="consultarPlaca({{ $i }})" class="small">…</span>
                                        </button>
                                    </div>
                                    @error('vehiculos.'.$i.'.placa')
                                        <div class="text-danger small mt-1">
                                            {{ $message }}
                                            {{-- 30/10 (Antony): enlace a la ficha del cliente que ya tiene la placa. --}}
                                            @if($registrada = $placaRegistrada[$i] ?? null)
                                                <a href="{{ $registrada['url'] }}" target="_blank" rel="noopener" class="fw-semibold text-nowrap">
                                                    <i class="ti ti-external-link"></i> Ver cliente
                                                </a>
                                            @endif
                                        </div>
                                    @enderror
                                </div>
                                {{-- 28/10 (Antony): igual que al agregar un vehículo desde la ficha (pestaña Vehículos): todo
                                     obligatorio, en amarillo lo que la consulta de placa no rellena y en rojo lo que sí. --}}
                                @php
                                    $api = $autoVehiculo[$i] ?? [];
                                    $err = fn (string $campo) => $errors->has("vehiculos.{$i}.{$campo}") ? 'is-invalid' : '';
                                    $deApi = fn (string $campo) => in_array($campo, $api, true) ? 'campo-api' : '';
                                @endphp
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Marca <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm {{ $err('marca') }} {{ $deApi('marca') }}" wire:model.defer="vehiculos.{{ $i }}.marca" placeholder="Toyota">
                                    @error('vehiculos.'.$i.'.marca') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Modelo <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm {{ $err('modelo') }} {{ $deApi('modelo') }}" wire:model.defer="vehiculos.{{ $i }}.modelo" placeholder="Hiace">
                                    @error('vehiculos.'.$i.'.modelo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Valor del vehículo (S/) <span class="text-danger">*</span></label>
                                    <input type="number" step="0.01" min="0"
                                           class="form-control form-control-sm campo-obligatorio {{ $err('valor') }}"
                                           wire:model.defer="vehiculos.{{ $i }}.valor" placeholder="0.00">
                                    @error('vehiculos.'.$i.'.valor') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">N° de Motor <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm text-uppercase {{ $err('nro_motor') }} {{ $deApi('nro_motor') }}" wire:model.defer="vehiculos.{{ $i }}.nro_motor">
                                    @error('vehiculos.'.$i.'.nro_motor') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">N° de Serie <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm text-uppercase {{ $err('nro_serie') }} {{ $deApi('nro_serie') }}" wire:model.defer="vehiculos.{{ $i }}.nro_serie">
                                    @error('vehiculos.'.$i.'.nro_serie') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Categoría <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm select2-tags campo-obligatorio {{ $err('categoria') }} {{ $deApi('categoria') }}" wire:model.defer="vehiculos.{{ $i }}.categoria"
                                            data-placeholder="— Seleccione —">
                                        <option value=""></option>
                                        @foreach(\App\Support\VehiculoCatalogos::paraValor('categoria', $v['categoria'] ?? null) as $opcion)
                                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                                        @endforeach
                                    </select>
                                    @error('vehiculos.'.$i.'.categoria') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Año de Modelo <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control form-control-sm campo-obligatorio {{ $err('anio_modelo') }} {{ $deApi('anio_modelo') }}" wire:model.defer="vehiculos.{{ $i }}.anio_modelo" placeholder="2018">
                                    @error('vehiculos.'.$i.'.anio_modelo') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>

                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Carrocería <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm select2-tags campo-obligatorio {{ $err('carroceria') }} {{ $deApi('carroceria') }}" wire:model.defer="vehiculos.{{ $i }}.carroceria"
                                            data-placeholder="— Seleccione —">
                                        <option value=""></option>
                                        @foreach(\App\Support\VehiculoCatalogos::paraValor('carroceria', $v['carroceria'] ?? null) as $opcion)
                                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                                        @endforeach
                                    </select>
                                    @error('vehiculos.'.$i.'.carroceria') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Color <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm select2-tags campo-obligatorio {{ $err('color') }} {{ $deApi('color') }}" wire:model.defer="vehiculos.{{ $i }}.color"
                                            data-placeholder="— Seleccione —">
                                        <option value=""></option>
                                        @foreach(\App\Support\VehiculoCatalogos::paraValor('color', $v['color'] ?? null) as $opcion)
                                            <option value="{{ $opcion }}">{{ $opcion }}</option>
                                        @endforeach
                                    </select>
                                    @error('vehiculos.'.$i.'.color') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-sm-6 col-md-4 col-lg-3">
                                    <label class="form-label mb-0 small fw-semibold">Combustible <span class="text-danger">*</span></label>
                                    <select class="form-select form-select-sm select2-tags campo-obligatorio {{ $err('combustible') }} {{ $deApi('combustible') }}" wire:model.defer="vehiculos.{{ $i }}.combustible"
                                            data-placeholder="— Seleccione —">
                                        <option value=""></option>
                                        @foreach(\App\Support\VehiculoCatalogos::paraValor('combustible', $v['combustible'] ?? null) as $comb)
                                            <option value="{{ $comb }}">{{ $comb }}</option>
                                        @endforeach
                                    </select>
                                    @error('vehiculos.'.$i.'.combustible') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <small class="text-muted"><i class="ti ti-info-circle"></i> Todos los campos son obligatorios; en amarillo los que la consulta de placa no rellena y van a mano.</small>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="text-center text-muted py-4 border rounded" style="border-style:dashed !important;">
                            <i class="ti ti-car f-s-32 d-block mb-2"></i>
                            <div class="small">
                                Este cliente aún no tiene vehículos registrados.<br>
                                Puedes <b>agregar uno o varios</b>, o guardar el cliente sin vehículos.
                            </div>
                        </div>
                    @endforelse

                    {{-- Acciones paso 2 --}}
                    <div class="d-flex flex-wrap gap-2 justify-content-center mt-3">
                        <button type="button" class="btn btn-sm btn-secondary" wire:click="pasoAnterior">
                            <i class="ti ti-arrow-left"></i> Atrás
                        </button>
                        <button type="submit" class="btn btn-sm btn-dark" wire:loading.attr="disabled" wire:target="save">
                            <i class="ti ti-device-floppy"></i>
                            <span wire:loading.remove wire:target="save">Guardar cliente{{ count($vehiculos) > 0 ? ' y '.count($vehiculos).' vehículo'.(count($vehiculos) > 1 ? 's' : '') : '' }}</span>
                            <span wire:loading wire:target="save">Guardando…</span>
                        </button>
                        <a href="{{ route('clients.index') }}" class="btn btn-sm btn-danger">
                            <i class="ti ti-x"></i> Cancelar
                        </a>
                    </div>
                </div>

            </div>
        </div>
    </form>
</div>
