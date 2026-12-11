@props([
    'etiqueta' => 'Fechas',
    // id de la primera fecha: así tocar el rótulo lleva a ella
    'para' => null,
])
{{-- Un rango de fechas en un solo bloque: calendario, «desde» → «hasta». Cada fecha va en su slot
     (<x-slot:desde> y <x-slot:hasta>), con su wire:model y su clase del calendario tal como la
     necesite la pantalla, y con aria-label="Desde" / "Hasta" porque el rótulo es uno solo. --}}
<div {{ $attributes->class(['filtros-campo', 'filtros-campo-rango']) }}>
    <label class="filtros-etiqueta" @if($para) for="{{ $para }}" @endif>{{ $etiqueta }}</label>
    <div class="filtros-rango">
        <i class="ti ti-calendar" aria-hidden="true"></i>
        {{ $desde }}
        <i class="ti ti-arrow-narrow-right filtros-rango-flecha" aria-hidden="true"></i>
        {{ $hasta }}
    </div>
</div>
