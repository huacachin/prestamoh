@props([
    'etiqueta' => 'BUSCAR X',
    // valor => texto de cada opción
    'opciones' => [],
    // prefijo de los id de las opciones (único en la pantalla)
    'id' => 'buscar-por',
])
{{-- «Buscar por»: las opciones (radios) y, debajo, la caja de texto, que va en el slot. El wire:model
     que reciba la pieza, con sus modificadores, pasa a cada opción. --}}
<div {{ $attributes->whereDoesntStartWith('wire:model')->class(['filtros-campo', 'filtros-campo-busqueda']) }}
     role="group" aria-label="{{ $etiqueta }}">
    <span class="filtros-etiqueta">{{ $etiqueta }}</span>
    <div class="filtros-opciones">
        @foreach($opciones as $valor => $texto)
            <div class="form-check">
                <input class="form-check-input" type="radio" value="{{ $valor }}" id="{{ $id }}-{{ $valor }}"
                       {{ $attributes->whereStartsWith('wire:model') }}>
                <label class="form-check-label" for="{{ $id }}-{{ $valor }}">{{ $texto }}</label>
            </div>
        @endforeach
    </div>
    {{ $slot }}
</div>
