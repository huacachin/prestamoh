{{-- Botón «Ver» de un modelo de documento (18/12/2026, Antony: «un botón que levante los modelos con un
     visualizador, pero solo lectura»): le pide al visor de la página (documentacion._visor-modelo) que abra
     ese modelo. Va dentro de un x-data. Recibe: $nombre (lo que dice el título del visor) y $direccion. --}}
<x-boton color="outline-primary" icono="eye" class="doc-ver-modelo"
         title="Ver el modelo {{ $nombre }}" aria-label="Ver el modelo {{ $nombre }}"
         data-bs-toggle="modal" data-bs-target="#doc-visor-modelo"
         x-on:click="$dispatch('doc-ver-modelo', { nombre: {{ \Illuminate\Support\Js::from($nombre) }}, direccion: {{ \Illuminate\Support\Js::from($direccion) }} })">Ver</x-boton>
