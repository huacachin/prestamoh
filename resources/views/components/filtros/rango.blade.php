@props([
    'etiqueta' => 'Fechas',
    // id de la primera fecha: así tocar el rótulo lleva a ella
    'para' => null,
])
{{-- Un rango de fechas en un solo bloque: calendario, «desde» → «hasta». Cada fecha va en su slot
     (<x-slot:desde> y <x-slot:hasta>), con su wire:model y su clase del calendario tal como la
     necesite la pantalla, y con aria-label="Desde" / "Hasta" porque el rótulo es uno solo. --}}
<div {{ $attributes->class(['filtros-campo', 'filtros-campo-rango']) }}>
    {{-- «Fechas» a secas no dice nada que el bloque no diga: en la barra angosta queda solo para los
         lectores de pantalla. Un rótulo propio («Inicios») sí se queda a la vista. --}}
    <label @class(['filtros-etiqueta', 'filtros-etiqueta-obvia' => $etiqueta === 'Fechas']) @if($para) for="{{ $para }}" @endif>{{ $etiqueta }}</label>
    <div class="filtros-rango">
        <i class="ti ti-calendar" aria-hidden="true"></i>
        {{ $desde }}
        <i class="ti ti-arrow-narrow-right filtros-rango-flecha" aria-hidden="true"></i>
        {{ $hasta }}
    </div>
</div>
