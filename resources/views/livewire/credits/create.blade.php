{{-- $embebido: dentro de la pestaña Préstamos de /clients/{id}/edit se omiten
     cabecera y card, el DNI queda fijo y Cancelar cierra el formulario. --}}
<div @class(['container-fluid' => ! $embebido])>
    @unless($embebido)
    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules" style="color:red;">NUEVO PRÉSTAMO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-credit-card f-s-16"></i>
                    <a href="{{ route('credits.index') }}" class="f-s-14 d-flex gap-2">
                        <span class="d-none d-md-block">Créditos</span>
                    </a>
                </li>
                <li class="breadcrumb-item active"><span>Nuevo</span></li>
            </ul>
        </div>
    </div>
    @endunless

    <form x-on:submit.prevent="$captura('save')" data-captura>

        @if ($errors->any())
            <div class="alert alert-danger py-2 px-3 mb-2" style="font-size:12px;">
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $e) <li>{{ $e }}</li> @endforeach
                </ul>
            </div>
        @endif

        <div @class(['card shadow-sm' => ! $embebido])>
            <div @class(['card-body' => ! $embebido])>
                <div class="row g-2">

                    {{-- ─── Cliente ─── --}}
                    <div class="col-12 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">DNI</label>
                        @if($embebido)
                            <input type="text" class="form-control form-control-sm bg-light" value="{{ $codigoc }}" readonly>
                        @else
                            <input type="text" name="codigoc" autocomplete="off" class="form-control form-control-sm @error('codigoc') is-invalid @enderror @error('codigod') is-invalid @enderror"
                                   wire:model.live.debounce.500ms="codigoc"
                                   style="background-color:yellow;" maxlength="11" required>
                        @endif
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label mb-0 small fw-semibold">Nombre del Cliente</label>
                        <input type="text" class="form-control form-control-sm bg-light"
                               value="{{ $nombreb }}" readonly>
                        @if($dniMsg)
                            <span class="small {{ $dniMsgType === 'ok' ? 'text-success' : 'text-danger' }}"
                                  style="font-size:11px;">
                                <i class="ti {{ $dniMsgType === 'ok' ? 'ti-circle-check' : 'ti-alert-circle' }}"></i>
                                {{ $dniMsg }}
                            </span>
                        @endif
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Código Préstamo <span class="text-muted fw-normal">(automático)</span></label>
                        {{-- 16/10 (Antony): no se edita; lo asigna el sistema (correlativo) y en gris. --}}
                        <input type="number" name="codpre_" autocomplete="off" class="form-control form-control-sm bg-light @error('codpre_') is-invalid @enderror"
                               wire:model.defer="codpre_" readonly tabindex="-1" title="Lo asigna el sistema">
                        @error('codpre_') <div class="invalid-feedback">{{ $message }}</div> @enderror
                    </div>
                    <div class="col-6 col-md-2 d-flex flex-column d-md-block">
                        <label class="form-label mb-0 small fw-semibold">Moneda</label>
                        <input type="text" class="form-control form-control-sm bg-light mt-auto" value="Soles" readonly>
                    </div>

                    {{-- 06/11 (Antony): "no te debe permitir ir al siguiente correlativo si hay un hueco en el día".
                         Mientras quede un código liberado hoy en medio de la serie, el préstamo lo toma (el menor)
                         y aquí se dice cuál y por qué. Los eliminados en días anteriores no cuentan. --}}
                    @if($codigosLiberados !== [])
                        @php $libre = $codigosLiberados[0]; $otros = array_slice(array_column($codigosLiberados, 'id'), 1); @endphp
                        <div class="col-12">
                            <div class="rounded p-2 small" style="background:#fff8c5;">
                                <i class="ti ti-alert-triangle text-warning"></i>
                                Este préstamo toma el código <b>#{{ $libre['id'] }}</b>, que quedó libre porque hoy se eliminó ese crédito
                                <span class="text-muted">(a las {{ $libre['hora'] }} por {{ $libre['por'] }}; {{ $libre['cliente'] }}, S/ {{ number_format($libre['importe'], 2) }})</span>.
                                No se sigue con el siguiente código mientras haya un código libre del día.
                                @if($otros !== [])
                                    <span class="d-block mt-1">También quedan libres de hoy: {{ collect($otros)->map(fn ($id) => '#'.$id)->implode(', ') }}.</span>
                                @endif
                            </div>
                        </div>
                    @endif

                    {{-- ─── Capital y Periodo ─── --}}
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Capital</label>
                        <input type="number" name="impopres" autocomplete="off" class="form-control form-control-sm @error('impopres') is-invalid @enderror"
                               wire:model.live.debounce.500ms="impopres"
                               style="background-color:yellow;" min="0" step="0.01" required>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Periodo</label>
                        <input type="text" name="selecano" autocomplete="off" class="form-control form-control-sm bg-light" wire:model="selecano" readonly>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Mes</label>
                        <select class="form-select form-select-sm bg-light" wire:model="selecmes">
                            @foreach(['01'=>'Enero','02'=>'Febrero','03'=>'Marzo','04'=>'Abril','05'=>'Mayo','06'=>'Junio','07'=>'Julio','08'=>'Agosto','09'=>'Septiembre','10'=>'Octubre','11'=>'Noviembre','12'=>'Diciembre'] as $k => $v)
                                <option value="{{ $k }}">{{ $v }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Tipo</label>
                        <select class="form-select form-select-sm @error('seletipl') is-invalid @enderror"
                                wire:model.live="seletipl"
                                style="background-color:yellow;" required>
                            <option value="">Seleccione</option>
                            <option value="1">Semanal</option>
                            <option value="3">Mensual</option>
                            <option value="4">Diario</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Cuotas</label>
                        <input type="number" name="cuot" autocomplete="off" class="form-control form-control-sm @error('cuot') is-invalid @enderror"
                               wire:model.live.debounce.500ms="cuot"
                               style="background-color:yellow;" min="1" required
                               @if($seletipl === '4') readonly @endif>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Interés</label>
                        <input type="number" name="inte" autocomplete="off" class="form-control form-control-sm @error('inte') is-invalid @enderror"
                               wire:model.live.debounce.500ms="inte"
                               style="background-color:yellow;" min="0" step="0.01" required>
                    </div>

                    {{-- ─── Mora calculada y fechas ─── --}}
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Mora Capital</label>
                        <input type="text" class="form-control form-control-sm bg-light"
                               value="{{ number_format($moracc, 2) }}" readonly>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Mora Interés</label>
                        <input type="text" class="form-control form-control-sm bg-light"
                               value="{{ number_format($moraii, 2) }}" readonly>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Fecha Registro</label>
                        <input type="text" name="fechar" autocomplete="off" class="form-control form-control-sm bg-light dates" wire:model="fechar" readonly>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label mb-0 small fw-semibold">Fecha Préstamo</label>
                        <input type="text" name="fechad" autocomplete="off" class="form-control form-control-sm bg-light dates" wire:model="fechad" readonly>
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label mb-0 small fw-semibold">Asesor</label>
                        <select class="form-select form-select-sm @error('nomasesores') is-invalid @enderror"
                                wire:model="nomasesores"
                                style="background-color:yellow;" required>
                            <option value="">Seleccione</option>
                            @foreach($asesores as $a)
                                <option value="{{ $a->username }}">{{ $a->name }}</option>
                            @endforeach
                        </select>
                    </div>

                </div>

                <div class="d-flex flex-wrap gap-2 mt-3 justify-content-center">
                    <button type="submit" class="btn btn-sm btn-dark"
                            wire:loading.attr="disabled" wire:target="save">
                        <i class="ti ti-check"></i>
                        <span wire:loading.remove wire:target="save">Aceptar</span>
                        <span wire:loading wire:target="save">Guardando…</span>
                    </button>
                    @if($embebido)
                        {{-- Evento del navegador (Alpine): la pestaña lo oculta sin viaje al servidor. --}}
                        <button type="button" class="btn btn-sm btn-secondary" x-on:click="$dispatch('prestamo-cancelado')">
                            <i class="ti ti-x"></i> Cancelar
                        </button>
                    @else
                        <a href="{{ route('credits.index') }}" class="btn btn-sm btn-secondary">
                            <i class="ti ti-x"></i> Cancelar
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </form>
</div>
