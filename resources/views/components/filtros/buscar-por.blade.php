@props([
    'etiqueta' => 'Buscar por',
    // valor => texto de cada opción
    'opciones' => [],
    // prefijo de los id de las opciones (único en la pantalla)
    'id' => 'buscar-por',
])
{{-- «Buscar por»: las opciones como pastillas junto al rótulo (el wire:model que reciba la pieza, con
     sus modificadores, pasa a cada una) y, debajo, la caja de texto, que va en el slot con su lupa y
     su ✕ (la caja necesita un placeholder). --}}
<div {{ $attributes->whereDoesntStartWith('wire:model')->class(['filtros-campo', 'filtros-campo-busqueda']) }}
     role="group" aria-label="{{ $etiqueta }}">
    <div class="filtros-cabecera">
        <span class="filtros-etiqueta">{{ $etiqueta }}</span>
        <x-filtros.pastillas :opciones="$opciones" :id="$id" :attributes="$attributes->whereStartsWith('wire:model')" />
    </div>
    <x-filtros.caja-busqueda>{{ $slot }}</x-filtros.caja-busqueda>
</div>
