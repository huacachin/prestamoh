@props([
    'etiqueta' => null,
    // valor => texto de cada opción
    'opciones' => [],
    // prefijo de los id de las opciones (único en la pantalla)
    'id' => 'opcion',
])
{{-- Un campo de opciones excluyentes (Estado: Todos | Activos | Inactivos…): el rótulo arriba y las
     pastillas del alto de una caja. El wire:model que reciba la pieza pasa a cada opción. --}}
<div {{ $attributes->whereDoesntStartWith('wire:model')->class(['filtros-campo', 'filtros-campo-opciones']) }}
     role="group" @if($etiqueta) aria-label="{{ $etiqueta }}" @endif>
    @if($etiqueta)
        <span class="filtros-etiqueta">{{ $etiqueta }}</span>
    @endif
    <x-filtros.pastillas :opciones="$opciones" :id="$id" :attributes="$attributes->whereStartsWith('wire:model')" />
</div>
