{{-- Barra de filtros común (diseño robusto, desde el 11/12/2026). La pantalla solo dice QUÉ campos y
     botones lleva; cuánto mide cada uno, cómo se acomodan y cómo se ven lo decide esta pieza según el
     espacio que hay de verdad (medidas y colores: public/assets/scss/app/_piezas.scss). Dentro van:
       <x-filtros.buscar-por>  las opciones «buscar por» (pastillas) con su caja de texto
       <x-filtros.busqueda>    una caja de texto libre con lupa y ✕, sin opciones
       <x-filtros.rango>       dos fechas en un bloque: slots «desde» y «hasta»
       <x-filtros.opciones>    opciones excluyentes como pastillas (Estado: Todos | Activos…)
       <x-filtros.campo>       un campo con su rótulo (lista, fecha suelta, número…);
                               tipo: fecha | corto | medio | largo | casilla
       <x-filtros.nota>        una nota corta de texto dentro de la barra
       <x-filtros.acciones>    el botón del filtro (Buscar); con lado="derecha", los que actúan sobre
                               la tabla (Excel, imprimir, recorrer, «Agregar Nuevo»)
     Los botones son <x-boton accion="buscar|nuevo|excel|imprimir|limpiar">. Aquí dentro no se escriben
     col-md-N, anchos en px ni estilos en línea. --}}
<div {{ $attributes->class('filtros') }}>
    <div class="filtros-fila">
        {{ $slot }}
    </div>
</div>
