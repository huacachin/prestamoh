{{-- Formulario de un renglón de la caja del Área Legal: el mismo en Ingreso y en Egreso, porque un
     renglón puede traer lo cobrado y, a la vez, egresos en los tres rubros (como la fila del Excel).
     Los datos del cliente se jalan del sistema con el buscador y quedan escritos en el renglón, donde
     se pueden corregir. Recibe: $tipos, $formasDePago y $descripciones. --}}
<form wire:submit.prevent="guardar" class="border rounded p-3 mb-3" id="legal-formulario">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <h6 class="mb-0 fw-bold">{{ $editando ? 'Editar renglón' : 'Nuevo renglón' }}</h6>
        <button type="button" class="btn-close" aria-label="Cerrar" wire:click="cerrarFormulario"></button>
    </div>

    @if ($errors->any())
        <div class="alert alert-danger py-2 px-3 mb-2 letra-12">
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error) <li>{{ $error }}</li> @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-2">
        <div class="col-6 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-fecha">Fecha</label>
            <input type="text" id="legal-f-fecha" autocomplete="off" class="form-control form-control-sm dates @error('fecha') is-invalid @enderror" wire:model="fecha">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label mb-1 letra-12" for="legal-f-tipo">Tipo</label>
            <select id="legal-f-tipo" class="form-select form-select-sm" wire:model.live="tipo">
                @foreach($tipos as $clave => $nombre)
                    <option value="{{ $clave }}">{{ $nombre }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-12 col-md-7">
            <label class="form-label mb-1 letra-12" for="legal-f-descripcion">Descripción</label>
            <input type="text" id="legal-f-descripcion" autocomplete="off" list="legal-descripciones" maxlength="255"
                   class="form-control form-control-sm @error('descripcion') is-invalid @enderror" wire:model="descripcion">
            <datalist id="legal-descripciones">
                @foreach($descripciones as $descripcion)
                    <option value="{{ $descripcion }}"></option>
                @endforeach
            </datalist>
        </div>
    </div>

    <div class="row g-2 mt-1">
        <div class="col-12 col-md-5">
            <label class="form-label mb-1 letra-12" for="legal-f-cliente">Jalar datos del cliente (opcional)</label>
            <div class="input-group input-group-sm">
                <input type="text" id="legal-f-cliente" autocomplete="off" class="form-control"
                       placeholder="Nombre, placa, expediente o código del préstamo"
                       wire:model="textoCliente" wire:keydown.enter.prevent="buscarClientes">
                <button type="button" class="btn btn-outline-primary" wire:click="buscarClientes">
                    <i class="ti ti-search" aria-hidden="true"></i> Buscar
                </button>
            </div>
            @if($opcionesCliente)
                <div class="list-group mt-1">
                    @foreach($opcionesCliente as $opcion)
                        <button type="button" class="list-group-item list-group-item-action py-1 px-2" wire:key="opcion-{{ $opcion['credito'] ?? 'c'.$opcion['cliente'] }}"
                                @if($opcion['credito']) wire:click="elegirPrestamo({{ $opcion['credito'] }})" @else wire:click="elegirCliente({{ $opcion['cliente'] }})" @endif>
                            <span class="fw-bold letra-12">{{ $opcion['titulo'] }}</span>
                            <span class="d-block text-muted letra-11">{{ $opcion['detalle'] }}</span>
                        </button>
                    @endforeach
                </div>
            @elseif($sinCoincidencias)
                <div class="text-muted letra-12 mt-1">Sin coincidencias. Puedes escribir los datos a mano.</div>
            @endif
            @if($clienteId)
                <div class="letra-12 mt-1">
                    <i class="ti ti-link text-success" aria-hidden="true"></i>
                    Enlazado {{ $creditoId ? 'al préstamo '.$creditoId : 'al cliente' }} del sistema
                    <button type="button" class="btn btn-link btn-sm p-0 align-baseline" wire:click="soltarCliente">quitar enlace</button>
                </div>
            @endif
        </div>
        <div class="col-12 col-md-7">
            <label class="form-label mb-1 letra-12" for="legal-f-nombre">Nombre</label>
            <input type="text" id="legal-f-nombre" autocomplete="off" maxlength="160" class="form-control form-control-sm @error('clienteNombre') is-invalid @enderror" wire:model="clienteNombre">
        </div>
    </div>

    <div class="row g-2 mt-1">
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-expediente">Exp.</label>
            <input type="text" id="legal-f-expediente" autocomplete="off" maxlength="20" class="form-control form-control-sm" wire:model="expediente">
        </div>
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-codigo">Cód.</label>
            <input type="text" id="legal-f-codigo" autocomplete="off" maxlength="20" class="form-control form-control-sm" wire:model="codigo">
        </div>
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-placa">Placa</label>
            <input type="text" id="legal-f-placa" autocomplete="off" maxlength="40" class="form-control form-control-sm text-uppercase" wire:model="placa">
        </div>
        <div class="col-12 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-prestamo">Préstamo S/</label>
            <input type="number" step="0.01" min="0" id="legal-f-prestamo" autocomplete="off" class="form-control form-control-sm text-end @error('montoPrestamo') is-invalid @enderror" wire:model="montoPrestamo">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-const">Form. constitución</label>
            <input type="text" id="legal-f-const" autocomplete="off" maxlength="40" class="form-control form-control-sm" wire:model="sigmConstitucion">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label mb-1 letra-12" for="legal-f-canc">Form. cancelación</label>
            <input type="text" id="legal-f-canc" autocomplete="off" maxlength="40" class="form-control form-control-sm" wire:model="sigmCancelacion">
        </div>
    </div>

    <div class="row g-2 mt-1">
        <div class="col-6 col-md-2">
            <label class="form-label mb-1 letra-12 fw-bold" for="legal-f-ingreso">Ingreso S/</label>
            <input type="number" step="0.01" min="0" id="legal-f-ingreso" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end @error('ingreso') is-invalid @enderror" wire:model="ingreso">
        </div>
        <div class="col-6 col-md-3">
            <label class="form-label mb-1 letra-12" for="legal-f-forma">Forma de pago</label>
            <select id="legal-f-forma" class="form-select form-select-sm @error('formaPago') is-invalid @enderror" wire:model="formaPago">
                <option value="">—</option>
                @foreach($formasDePago as $forma)
                    <option value="{{ $forma }}">{{ $forma }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12 fw-bold" for="legal-f-sigm">Egreso SIGM</label>
            <input type="number" step="0.01" min="0" id="legal-f-sigm" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end @error('egresoSigm') is-invalid @enderror" wire:model="egresoSigm">
        </div>
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12 fw-bold" for="legal-f-notaria">Notaría</label>
            <input type="number" step="0.01" min="0" id="legal-f-notaria" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end @error('egresoNotaria') is-invalid @enderror" wire:model="egresoNotaria">
        </div>
        <div class="col-4 col-md-2">
            <label class="form-label mb-1 letra-12 fw-bold" for="legal-f-otros">Otros</label>
            <input type="number" step="0.01" min="0" id="legal-f-otros" autocomplete="off" placeholder="0.00" class="form-control form-control-sm text-end @error('egresoOtros') is-invalid @enderror" wire:model="egresoOtros">
        </div>
    </div>

    <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="submit" class="btn btn-sm btn-primary">
            <i class="ti ti-device-floppy f-s-12" aria-hidden="true"></i> Guardar
        </button>
        <button type="button" class="btn btn-sm btn-secondary" wire:click="cerrarFormulario">Cancelar</button>
        @if($editando)
            <button type="button" class="btn btn-sm btn-outline-danger ms-auto" wire:click="eliminar({{ $editando }})"
                    data-confirmar="¿Eliminar este renglón? Se quita de Ingreso y de Egreso, y no se puede deshacer.">
                <i class="ti ti-trash" aria-hidden="true"></i> Eliminar
            </button>
        @endif
    </div>
</form>
