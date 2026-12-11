@props([
    'etiqueta' => null,
    // fecha (una sola) | corto (mes, año, estado) | medio (asesor, usuario, sede) | largo (texto libre)
    // | casilla (una casilla de verificación con su texto, sin rótulo arriba)
    'tipo' => 'medio',
    // id del control: así tocar el rótulo lleva al campo
    'para' => null,
])
{{-- Un campo de la barra de filtros: el rótulo arriba y, en el slot, el control tal como lo necesite
     la pantalla (con su wire:model). El ancho sale del tipo, no de la vista. --}}
<div {{ $attributes->class(['filtros-campo', "filtros-campo-{$tipo}"]) }}>
    @if($etiqueta)
        <label class="filtros-etiqueta" @if($para) for="{{ $para }}" @endif>{{ $etiqueta }}</label>
    @endif
    {{ $slot }}
</div>
