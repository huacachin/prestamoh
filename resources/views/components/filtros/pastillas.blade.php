@props([
    // valor => texto de cada opción
    'opciones' => [],
    // prefijo de los id de las opciones (único en la pantalla)
    'id' => 'opcion',
])
{{-- Un grupo de opciones excluyentes como pastillas. Siguen siendo radios (teclado y lectores de
     pantalla los usan igual): el wire:model que reciba la pieza, con sus modificadores, pasa a cada
     uno. Lo usan <x-filtros.buscar-por> y <x-filtros.opciones>. --}}
<div {{ $attributes->whereDoesntStartWith('wire:model')->class('filtros-opciones') }}>
    @foreach($opciones as $valor => $texto)
        <label class="filtros-opcion">
            <input type="radio" value="{{ $valor }}" id="{{ $id }}-{{ $valor }}"
                   {{ $attributes->whereStartsWith('wire:model') }}>
            <span>{{ $texto }}</span>
        </label>
    @endforeach
</div>
