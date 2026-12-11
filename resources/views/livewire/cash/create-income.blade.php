<div class="container-fluid">

    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules">INGRESO GENERALES : NUEVO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-home-dollar f-s-16"></i>
                    <a href="{{ route('cash.incomes') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Ingresos</span>
                    </a>
                </li>
                <li class="d-flex active"><span class="f-s-14">Nuevo</span></li>
            </ul>
        </div>
    </div>

    <div class="row table-section">
        <div class="col-xl-12">
            <div class="card shadow-sm" data-captura>
                <div class="card-body">

                    @if ($errors->any())
                        <div class="alert alert-danger py-2 px-3 mb-2" style="font-size:12px;">
                            <ul class="mb-0 ps-3">
                                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
                            </ul>
                        </div>
                    @endif

                    @unless($canEditDate)
                        <div class="alert alert-info py-1 px-2 mb-2" style="font-size:11px;">
                            <i class="ti ti-info-circle"></i>
                            La fecha queda fija en hoy. Solo SuperUsuario / Administrador / Director pueden modificarla.
                        </div>
                    @endunless

                    @unless($canChooseOtros)
                        <div class="alert alert-info py-1 px-2 mb-2" style="font-size:11px;">
                            <i class="ti ti-info-circle"></i>
                            Como Asesor / Cobranza solo puedes registrar ingresos tipo <strong>Fijos</strong> con motivo <strong>Diario</strong>.
                        </div>
                    @endunless

                    {{-- Paso 1: selector de Tipo de Ingreso --}}
                    <div class="row g-2 mb-2 align-items-end">
                        <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                            <label class="form-label mb-0 small fw-semibold">Tipo de Ingreso</label>
                            <select class="form-select form-select-sm @error('modo') is-invalid @enderror"
                                    wire:model.live="modo"
                                    {{ $canChooseOtros ? '' : 'disabled' }}>
                                <option value="">— Seleccione —</option>
                                <option value="Fijos">Fijos</option>
                                @if($canChooseOtros)
                                    <option value="Otros">Otros</option>
                                @endif
                            </select>
                        </div>
                    </div>

                    {{-- Paso 2: form principal (visible solo cuando hay modo elegido) --}}
                    @if($modo)
                        <hr class="my-2" style="border-color:#e8e2d5;">

                        {{-- 11/12 (responsive): celular una columna; tablet Fecha + A en una fila y Detalle + Monto
                             en otra; escritorio (≥ 1200) una sola fila como antes. La Fecha pasa de 1 a 2 columnas
                             en escritorio (en 1 se cortaba: «2026-1» a 1280) y el Detalle cede esa columna. --}}
                        <div class="row g-2">
                            <div class="col-12 col-sm-6 col-md-4 col-xl-2">
                                <label class="form-label mb-0 small fw-semibold">Fecha (*)</label>
                                <input type="text" autocomplete="off"
                                       class="form-control form-control-sm dates @error('date') is-invalid @enderror @unless($canEditDate) bg-light @endunless"
                                       wire:model.defer="date"
                                       @unless($canEditDate) readonly @endunless>
                            </div>

                            {{-- 27/11 (Antony: "que tenga la opción de poder agregar y búsquedas, lo mismo que cuando agregas un
                                 vehículo con color"): el campo A es una lista con buscador (select2, como en la ficha).
                                 En "Otros" trae los motivos ya usados y deja escribir uno nuevo, que al guardar el
                                 ingreso queda para la próxima vez; en "Fijos" son los conceptos de Configuración, que
                                 no se crean desde aquí. El wire:key cambia con el tipo para que el cuadro se rearme.
                                 Con .live, al elegir se recalcula la lista de montos previos del Monto (02/10). --}}
                            <div class="col-12 col-sm-6 col-md-8 col-xl-2" wire:key="campo-a-{{ $modo === 'Fijos' ? 'fijos' : 'otros' }}">
                                <label class="form-label mb-0 small fw-semibold">A (*)</label>
                                @if($modo === 'Fijos')
                                    <select class="form-select form-select-sm select2-simple @error('reason') is-invalid @enderror"
                                            wire:model.live="reason"
                                            {{ !$canChooseOtros ? 'disabled' : '' }}>
                                        <option value="">— Seleccione —</option>
                                        @foreach($concepts as $c)
                                            <option value="{{ $c->name }}">{{ $c->name }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <select class="form-select form-select-sm select2-tags @error('reason') is-invalid @enderror"
                                            wire:model.live="reason" name="reason"
                                            data-placeholder="Busca o escribe el motivo">
                                        <option value=""></option>
                                        @foreach($motivosOtros as $motivo)
                                            <option value="{{ $motivo }}">{{ $motivo }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>

                            {{-- Solo para conceptos con precio unitario (hoy: Sunarp) --}}
                            @if($usaCantidad)
                                <div class="col-6 col-md-2 col-xl-1">
                                    <label class="form-label mb-0 small fw-semibold">Cant.</label>
                                    <input type="number" min="1" step="1" name="cantidad" autocomplete="off"
                                           class="form-control form-control-sm"
                                           wire:model.live.debounce.400ms="cantidad">
                                </div>
                                <div class="col-6 col-md-2 col-xl-1">
                                    <label class="form-label mb-0 small fw-semibold">Precio</label>
                                    <input type="number" min="0" step="0.01" name="precio_unitario" autocomplete="off"
                                           class="form-control form-control-sm"
                                           wire:model.live.debounce.400ms="precio_unitario"
                                           placeholder="0.00">
                                </div>
                            @endif

                            <div class="col-12 col-md-{{ $usaCantidad ? 5 : 9 }} col-xl-{{ $usaCantidad ? 5 : 7 }}">
                                <label class="form-label mb-0 small fw-semibold">Detalle (*)</label>
                                {{-- .live.blur: con el detalle escrito, la lista del Monto pone primero los de ese mismo detalle (02/10) --}}
                                <input type="text" name="detail" autocomplete="on"
                                       class="form-control form-control-sm @error('detail') is-invalid @enderror"
                                       wire:model.live.blur="detail"
                                       placeholder="Descripción del ingreso"
                                       maxlength="500">
                            </div>

                            <div class="col-12 col-sm-6 col-md-3 col-xl-1">
                                <label class="form-label mb-0 small fw-semibold">Monto (*)</label>
                                {{-- Igual que egresos (02/10): texto numérico con la lista de montos usados antes
                                     para este motivo (datalist); con type=number Chrome no abre la lista. --}}
                                <input type="text" inputmode="decimal" name="total" autocomplete="off"
                                       class="form-control form-control-sm @error('total') is-invalid @enderror"
                                       wire:model.defer="total"
                                       list="montos-previos-ingreso"
                                       placeholder="0.00"
                                       style="background:yellow;"
                                       title="Montos usados antes{{ $reason !== '' ? ' para «'.$reason.'»' : '' }}: abre la lista con ▼ o empieza a escribir">
                                <datalist id="montos-previos-ingreso">
                                    @foreach($montosSugeridos as $m)
                                        <option value="{{ $m }}"></option>
                                    @endforeach
                                </datalist>
                                @if($usaCantidad && $precio_unitario > 0)
                                    <small class="text-muted" style="font-size:10px;">
                                        Auto: {{ $cantidad }} × {{ number_format((float)$precio_unitario, 2) }}. Editable.
                                    </small>
                                @endif
                            </div>


                            {{-- Adjuntos (imágenes) — drag & drop, mismo paso --}}
                            <div class="col-12 mt-2">
                                <label class="form-label mb-0 small fw-semibold">
                                    Adjuntos (imágenes) <span class="text-muted" style="font-weight:400;">— opcional, podés arrastrar varias · JPG/PNG/GIF/WebP · máx 10 MB c/u</span>
                                </label>

                                <div x-data="{
                                        drag: false,
                                        uploading: false,
                                        openPicker() { if (this.uploading) return; this.$refs.fileInput.click(); },
                                        onDrop(e) {
                                            this.drag = false;
                                            if (this.uploading) return;
                                            const incoming = Array.from(e.dataTransfer.files || []);
                                            if (!incoming.length) return;
                                            const valid = incoming.filter(f => f.type.startsWith('image/'));
                                            const skipped = incoming.length - valid.length;
                                            if (!valid.length) { avisar('Solo se aceptan imágenes (JPG, PNG, GIF, WebP).'); return; }
                                            const dt = new DataTransfer();
                                            for (const f of valid) dt.items.add(f);
                                            this.$refs.fileInput.files = dt.files;
                                            this.$refs.fileInput.dispatchEvent(new Event('change', { bubbles: true }));
                                            if (skipped > 0) avisar(skipped + ' archivo(s) ignorados (no son imágenes).');
                                        }
                                     }"
                                     x-init="
                                        Livewire.hook('commit.prepare', () => uploading = true);
                                        Livewire.hook('commit', ({ succeed, fail }) => { const done = () => uploading = false; succeed(done); fail(done); });
                                     "
                                     @dragover.prevent="drag = true"
                                     @dragenter.prevent="drag = true"
                                     @dragleave.prevent="drag = false"
                                     @drop.prevent="onDrop($event)"
                                     class="mt-1">

                                    {{-- 20/11 (Antony: "como en taxivan… así separados, no dentro"): la zona punteada queda siempre
                                         igual y es la que abre el selector; las vistas previas van debajo, fuera de ella. Soltar
                                         sigue valiendo en todo el bloque, también sobre las vistas previas: si no, el navegador
                                         abriría la imagen soltada y se perdería lo escrito en el formulario. --}}
                                    <div class="huac-drop" :class="drag ? 'huac-drop--active' : ''" @click="openPicker()">
                                        <input type="file" class="d-none" x-ref="fileInput" multiple
                                               wire:model="files"
                                               accept="image/jpeg,image/png,image/gif,image/webp">
                                        <div class="d-flex align-items-center justify-content-center gap-2 flex-wrap">
                                            <i class="ti ti-cloud-upload" style="font-size:22px; color:#9aa0aa;"></i>
                                            <span class="fw-semibold small">Arrastrá imágenes aquí</span>
                                            <span class="text-muted small">
                                                o <span class="text-primary text-decoration-underline">click para seleccionar</span>
                                            </span>
                                        </div>
                                    </div>

                                    @if(! empty($files))
                                        <div class="mt-2">
                                            <div class="small fw-semibold text-success mb-2">
                                                <i class="ti ti-circle-check"></i>
                                                {{ count($files) }} {{ count($files) === 1 ? 'imagen lista' : 'imágenes listas' }}
                                            </div>
                                            <div class="row g-2">
                                                @foreach($files as $i => $f)
                                                    <div class="col-12 col-xl-6">{{-- 26/09: vista previa al 75% del tamaño real --}}
                                                        <div class="position-relative border rounded p-1 bg-white">
                                                            @php
                                                                $tmpUrl = null;
                                                                try { $tmpUrl = $f?->temporaryUrl(); } catch (\Throwable $e) {}
                                                            @endphp
                                                            @if($tmpUrl)
                                                                <img src="{{ $tmpUrl }}" alt="Preview" class="rounded"
                                                                     style="width:auto; max-width:75%; height:auto; max-height:52vh; display:block; margin:0 auto; background:#fff;">
                                                            @else
                                                                <div class="d-flex align-items-center justify-content-center small text-muted bg-light rounded"
                                                                     style="height:160px;"><i class="ti ti-photo"></i></div>
                                                            @endif
                                                            <button type="button" class="btn btn-danger position-absolute"
                                                                    style="top:2px; right:2px; padding:0 6px; font-size:10px; line-height:18px;"
                                                                    wire:click="removeFile({{ $i }})" title="Quitar">
                                                                <i class="ti ti-x"></i>
                                                            </button>
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                </div>

                                <div wire:loading wire:target="files" class="text-muted small mt-1">
                                    <i class="ti ti-loader"></i> Cargando imágenes…
                                </div>
                                @error('files.*') <div class="text-danger small mt-1"><i class="ti ti-alert-circle"></i> {{ $message }}</div> @enderror
                            </div>

                        </div>

                        {{-- Botones + hint discreto, todo centrado --}}
                        <div class="d-flex flex-column align-items-center gap-1 mt-3">
                            <div class="d-flex gap-2 justify-content-center flex-wrap">
                                <button type="button" class="btn btn-sm btn-dark"
                                        x-on:click="$captura('save')"
                                        wire:loading.attr="disabled" wire:target="save,files">
                                    <i class="ti ti-device-floppy"></i>
                                    <span wire:loading.remove wire:target="save">Guardar</span>
                                    <span wire:loading wire:target="save">Guardando…</span>
                                </button>
                                <button type="button" class="btn btn-sm btn-secondary" wire:click="clear">
                                    <i class="ti ti-eraser"></i> Limpiar
                                </button>
                                <a href="{{ route('cash.incomes') }}" class="btn btn-sm btn-danger">
                                    <i class="ti ti-arrow-back"></i> Regresar
                                </a>
                            </div>
                            <small class="text-muted" style="font-size:11px;">
                                <i class="ti ti-info-circle"></i>
                                El ingreso y sus imágenes se guardan en un solo paso.
                            </small>
                        </div>
                    @else
                        <div class="text-center text-muted py-4">
                            <i class="ti ti-arrow-up" style="font-size:24px; opacity:.5;"></i>
                            <p class="mt-2 mb-0 small">Seleccione el Tipo de Ingreso para continuar.</p>
                        </div>
                    @endif

                </div>
            </div>
        </div>
    </div>

    <style>
        .huac-drop {
            border: 2px dashed #cfd5e0; border-radius: 10px;
            padding: 12px 16px; background: #fafbfc;
            cursor: pointer; transition: all .15s ease;
        }
        .huac-drop:hover { border-color: #6c7a91; background: #f4f6f9; }
        .huac-drop--active {
            border-color: #009BDC !important;
            background: #e8f5fc !important;
            transform: scale(1.005);
        }
    </style>

</div>
