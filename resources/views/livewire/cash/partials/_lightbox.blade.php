{{--
    Visor de imágenes reutilizable (vouchers y adjuntos de caja, adjuntos y fotos
    GPS del cliente, capturas de auditoría).

    Espera que un x-data ANCESTRO defina:
      - open   (bool)            : si el visor está abierto
      - idx    (int)             : índice de la imagen actual
      - items  (array)           : [{ url, name }, ...]
      - close(), next(), prev()  : controles
      - manageUrl (string, opc.) : si está presente, muestra el botón "Gestionar adjuntos"

    10/10/2026 (Antony): en escritorio (≥ 768 px) es una VENTANA FLOTANTE sin
    fondo oscuro: la página sigue viva debajo, se arrastra solo desde la
    cabecera y se redimensiona por la esquina. En celular sigue a pantalla
    completa. Los atajos (Esc / ← / →) viven AQUÍ, no en el ancestro
    (duplicarlos haría saltar dos fotos por pulsación); las flechas no actúan
    mientras se escribe en un campo.

    12/10/2026 (Antony, "las imágenes se ven pequeñas"): la ventana abre al
    TAMAÑO REAL de la foto (tope 85 % de la pantalla) y la foto tiene zoom:
    botones − / % / + / Ajustar, rueda del mouse sobre la foto (acerca donde
    está el cursor), doble clic (ajustada ↔ 100 %), arrastre cuando no cabe,
    pellizco en el celular y teclas + − 0 1. Maximizar / Restaurar en la
    cabecera (también con doble clic en ella). JS: assets/js/ventanas-flotantes.js.
--}}
<div x-data="visorFlotante" x-show="open" x-cloak x-transition.opacity
     class="huac-lb" :class="{ 'huac-lb--flotante': flotante }"
     @click.self="flotante || close()"
     @keydown.escape.window="open && close()"
     @keydown.arrow-right.window="open && !escribiendo($event) && next()"
     @keydown.arrow-left.window="open && !escribiendo($event) && prev()"
     @keydown.window="tecla($event)">
    <div class="huac-lb__ventana" x-ref="ventana" tabindex="-1" @click.stop>
        <div class="huac-lb__cabecera"
             @pointerdown="iniciarArrastre($event)" @pointermove="arrastrar($event)"
             @pointerup="soltar($event)" @pointercancel="soltar($event)"
             @dblclick="maximizar()">
            <span class="huac-lb__titulo" x-text="items[idx]?.name" :title="items[idx]?.name"></span>
            <span class="huac-lb__counter" x-show="items.length > 1"
                  x-text="(idx + 1) + ' / ' + items.length"></span>
            {{-- Zoom de la foto --}}
            <button type="button" class="huac-lb__btn" @click.stop="alejar()" title="Alejar (−)">
                <i class="ti ti-zoom-out"></i>
            </button>
            <button type="button" class="huac-lb__btn huac-lb__zoom" @click.stop="real()" title="Tamaño real, 100 % (1)" x-text="porcentaje()"></button>
            <button type="button" class="huac-lb__btn" @click.stop="acercar()" title="Acercar (+)">
                <i class="ti ti-zoom-in"></i>
            </button>
            <button type="button" class="huac-lb__btn" @click.stop="ajustar()" title="Ajustar a la ventana (0)">
                <i class="ti ti-aspect-ratio"></i>
            </button>
            <button type="button" class="huac-lb__btn" x-show="flotante" @click.stop="maximizar()"
                    :title="previa ? 'Restaurar tamaño' : 'Maximizar ventana'">
                <i class="ti" :class="previa ? 'ti-minimize' : 'ti-maximize'"></i>
            </button>
            <button type="button" class="huac-lb__btn" x-show="items.length > 1" @click.stop="prev()" title="Anterior (←)">
                <i class="ti ti-chevron-left"></i>
            </button>
            <button type="button" class="huac-lb__btn" x-show="items.length > 1" @click.stop="next()" title="Siguiente (→)">
                <i class="ti ti-chevron-right"></i>
            </button>
            <template x-if="typeof manageUrl !== 'undefined' && manageUrl">
                <a :href="manageUrl" class="huac-lb__btn huac-lb__manage" title="Gestionar adjuntos">
                    <i class="ti ti-settings"></i>
                </a>
            </template>
            <button type="button" class="huac-lb__btn huac-lb__close" @click.stop="close()" title="Cerrar (Esc)">
                <i class="ti ti-x"></i>
            </button>
        </div>
        {{-- La foto se mueve con transform (translate + scale): rueda, doble clic, arrastre y pellizco. --}}
        <div class="huac-lb__cuerpo" x-ref="cuerpo" :class="{ 'huac-lb__cuerpo--mover': desplazable }"
             @wheel.prevent="rueda($event)" @dblclick="dobleClic($event)"
             @pointerdown="tocar($event)" @pointermove="moverFoto($event)"
             @pointerup="soltarFoto($event)" @pointercancel="soltarFoto($event)">
            <img :src="items[idx]?.url" :alt="items[idx]?.name" class="huac-lb__img" draggable="false"
                 x-ref="foto" @load="alCargar($event)">
        </div>
        {{-- Tirador visible de la esquina (el redimensionado es el nativo de CSS) --}}
        <span class="huac-lb__grip" x-show="flotante" aria-hidden="true"></span>
    </div>
</div>

{{-- Los estilos de esta vista están en public/assets/scss/app/vistas/_caja.scss --}}
