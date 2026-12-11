@props([
    'etiqueta' => 'Buscar',
    // id de la caja: así tocar el rótulo lleva a ella
    'para' => null,
    // corto | medio | largo: cuánto sitio pide (por defecto largo, que además crece)
    'tipo' => 'largo',
])
{{-- Una búsqueda de texto libre sin opciones: el rótulo y la caja (en el slot, con su wire:model y un
     placeholder) con su lupa y su ✕. Si la pantalla busca «por» algo, es <x-filtros.buscar-por>. --}}
<div {{ $attributes->class(['filtros-campo', "filtros-campo-{$tipo}"]) }}>
    <label class="filtros-etiqueta" @if($para) for="{{ $para }}" @endif>{{ $etiqueta }}</label>
    <x-filtros.caja-busqueda>{{ $slot }}</x-filtros.caja-busqueda>
</div>
