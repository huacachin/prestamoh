{{-- Campos de la barra de filtros de Ingreso y Egreso del Área Legal: el mes que se mira y una búsqueda
     dentro de él. Va dentro de <x-filtros>; los botones que actúan sobre la lista los pone cada pantalla.
     Recibe $meses y $anios. --}}
<x-filtros.campo etiqueta="Mes" tipo="corto" para="legal-mes">
    <select id="legal-mes" class="form-select form-select-sm" wire:model.live="mes">
        @foreach($meses as $numero => $nombre)
            <option value="{{ $numero }}">{{ $nombre }}</option>
        @endforeach
    </select>
</x-filtros.campo>

<x-filtros.campo etiqueta="Año" tipo="corto" para="legal-anio">
    <select id="legal-anio" class="form-select form-select-sm" wire:model.live="anio">
        @foreach($anios as $opcion)
            <option value="{{ $opcion }}">{{ $opcion }}</option>
        @endforeach
    </select>
</x-filtros.campo>

<x-filtros.busqueda para="legal-buscar">
    <input type="text" id="legal-buscar" autocomplete="off" class="form-control form-control-sm"
           wire:model="buscar" placeholder="Cliente, placa, descripción o formulario">
</x-filtros.busqueda>

<x-filtros.acciones>
    <x-boton accion="buscar" type="submit" />
</x-filtros.acciones>
