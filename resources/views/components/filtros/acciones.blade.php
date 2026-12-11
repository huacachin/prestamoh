@props([
    // Sin lado: el botón del filtro (Buscar), que va pegado a los campos.
    // 'derecha': los que actúan sobre la tabla (Excel, imprimir, recorrer, «Agregar Nuevo»), al otro extremo.
    'lado' => null,
])
{{-- Los botones de la barra de filtros. En el celular todos se acomodan juntos y los que llevan texto
     se reparten el ancho. --}}
<div {{ $attributes->class(['filtros-acciones', 'filtros-acciones-derecha' => $lado === 'derecha']) }}>
    {{ $slot }}
</div>
