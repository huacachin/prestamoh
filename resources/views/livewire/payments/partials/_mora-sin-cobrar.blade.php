{{-- La mora acumulada SIN COBRAR de una celda de la columna "Mora": la de una cuota que se pagó con atraso
     sin cobrarle esa mora (días de atraso × tarifa, menos lo que sí pagó). En rojo, como siempre, pero con el
     rótulo "acum." (04/12/2026, Antony, 28945: "no sale la mora acumulada" — salía en rojo y solo el tooltip
     decía "Mora exonerada"; es la misma que la pantalla de cobro llama "Mora Acumulada"). La que sí se cobró
     va en ámbar (_mora-pagada). Compartido por /credits/{id}/schedule y /payments/create.
     Recibe: $monto y $dias (días de atraso; 0 = no se muestran).
     «- D. n» va junto (text-nowrap): en las tarjetas del celular, si no cabe, baja entero después de «acum.». --}}
<span class="text-danger mora-sin-cobrar" data-bs-toggle="tooltip" title="Mora acumulada sin cobrar: la cuota se pagó con atraso y esta mora no se cobró" style="cursor:help;">{{ number_format($monto, 2) }} acum.@if($dias > 0) <span class="text-nowrap">- D. {{ $dias }}</span>@endif</span>
