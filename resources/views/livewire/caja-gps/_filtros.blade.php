{{-- Campos de la barra de filtros de Ingreso y Egreso de la caja del GPS: el mes que se mira y una búsqueda
     dentro de él. Va dentro de <x-filtros>; los botones que actúan sobre la lista los pone cada pantalla.
     Recibe $meses y $anios. --}}
<x-filtros.campo etiqueta="Mes" tipo="corto" para="gps-mes">
    <select id="gps-mes" class="form-select form-select-sm" wire:model.live="mes">
        @foreach($meses as $numero => $nombre)
            <option value="{{ $numero }}">{{ $nombre }}</option>
        @endforeach
    </select>
</x-filtros.campo>

<x-filtros.campo etiqueta="Año" tipo="corto" para="gps-anio">
    <select id="gps-anio" class="form-select form-select-sm" wire:model.live="anio">
        @foreach($anios as $opcion)
            <option value="{{ $opcion }}">{{ $opcion }}</option>
        @endforeach
    </select>
</x-filtros.campo>

<x-filtros.busqueda para="gps-buscar">
    <input type="text" id="gps-buscar" autocomplete="off" class="form-control form-control-sm"
           wire:model="buscar" placeholder="Cliente, placa o descripción">
</x-filtros.busqueda>

<x-filtros.acciones>
    <x-boton accion="buscar" type="submit" />
</x-filtros.acciones>
