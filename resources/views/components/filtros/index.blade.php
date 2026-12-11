{{-- Barra de filtros común (diseño robusto, piloto del 11/12/2026). La pantalla solo dice QUÉ campos y
     botones lleva; cuánto mide cada uno y cómo se acomodan lo decide esta pieza según el espacio que
     hay de verdad (estilos y anchos por tipo de campo: public/assets/scss/app/_piezas.scss). Dentro van:
       <x-filtros.buscar-por>  las opciones «buscar por» con su caja de texto
       <x-filtros.campo>       un campo con su rótulo; tipo: fecha | corto | medio | largo
       <x-filtros.acciones>    los botones (<x-boton accion="buscar|nuevo|excel|imprimir|limpiar">)
     Aquí dentro no se escriben col-md-N ni anchos en px. --}}
<div {{ $attributes->class('filtros') }}>
    {{ $slot }}
</div>
