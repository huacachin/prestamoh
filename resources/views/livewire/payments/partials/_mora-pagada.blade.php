{{-- La mora PAGADA de una celda de la columna "Mora": la normal en negro y, aparte, la ACUMULADA en ámbar
     (04/12/2026, Antony: en el cronograma no se distinguía una de otra; solo se sabía por el botón ámbar del
     recibo). La acumulada es la mora de una cuota ya pagada, que se cobró después y aparte; va DENTRO de la
     pagada, no se suma. Compartido por /credits/{id}/schedule y /payments/create: la celda de cada cuota, la
     fila de la mora sin cuota asignada y la de Totales.
     Recibe: $pagada (toda la mora pagada de la celda), $acumulada (su parte acumulada, App\Support\MoraPagada::acumulada)
     y $detalle (tooltip HTML de la pagada, o null si no lleva). --}}
@php
    $moraAcumulada = round(min((float) $pagada, (float) $acumulada), 2);
    $moraNormal = round((float) $pagada - $moraAcumulada, 2);
@endphp
@if($moraNormal > 0)
    @if($detalle)
        <span data-bs-toggle="tooltip" data-bs-html="true" title="{{ $detalle }}" style="cursor:help;">{{ number_format($moraNormal, 2) }}</span>
    @else
        {{ number_format($moraNormal, 2) }}
    @endif
@endif
@if($moraAcumulada > 0)
    @if($moraNormal > 0)<br>@endif
    <span class="mora-acumulada" data-bs-toggle="tooltip" title="Mora acumulada: mora de una cuota ya pagada, cobrada aparte" style="cursor:help; color:#b8860b;">{{ number_format($moraAcumulada, 2) }} acum.</span>
@endif
