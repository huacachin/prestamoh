{{-- Los botones de la barra de filtros: juntos, en una fila que envuelve sola; en el celular los que
     llevan texto se reparten el ancho. --}}
<div {{ $attributes->class('filtros-acciones') }}>
    {{ $slot }}
</div>
