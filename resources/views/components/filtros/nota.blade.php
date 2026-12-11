{{-- Una nota corta dentro de la barra de filtros (un aviso, una leyenda): no es campo ni botón.
     Va a la altura de las cajas, con la letra de los rótulos; en la barra angosta ocupa su fila. --}}
<span {{ $attributes->class('filtros-nota') }}>{{ $slot }}</span>
