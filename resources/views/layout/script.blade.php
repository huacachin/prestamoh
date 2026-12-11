
<!-- latest jquery-->
<!-- TODO: optimizar esto, datepicker no debería ir con jquery -->
@if (true)
    <script src="{{ asset('assets/js/jquery-3.6.3.min.js') }}"></script>
@endif

<!-- jQuery UI (datepicker, igual al legacy) -->
<script src="{{ asset('assets/vendor/jquery-ui/jquery-ui.js') }}"></script>

<!-- select2 (desplegables con búsqueda: ubigeo de clientes) -->
<script src="{{ asset('assets/vendor/select/select2.min.js') }}"></script>

<!-- Bootstrap js-->
<script src="{{asset('assets/vendor/bootstrap/bootstrap.bundle.min.js')}}"></script>

<!-- Simple bar js-->
<script src="{{asset('assets/vendor/simplebar/simplebar.js')}}"></script>


<!-- Customizer js-->


<!-- App js-->
{{-- ?v= por fecha de modificación (como custom.js): sin esto el navegador sigue con el script.js viejo de caché. --}}
<script src="{{ asset('assets/js/script.js') }}?v={{ filemtime(public_path('assets/js/script.js')) }}"></script>


{{-- Handler global para el botón "ir al final" (componente x-scroll-bottom-btn).
     Se delega en document para que también capture botones agregados después
     (Livewire re-renders, modales, etc.). --}}
<script>
// 17/10 (Antony, Caja General 2): el ícono del botón que alterna (bajar/subir) se
// quedaba en "subir" después de volver arriba por otro camino —el botón fijo de la
// plantilla (.go-top), la rueda o un re-render de Livewire—. Ahora la dirección se
// lee de la POSICIÓN real y se re-pinta en cada scroll (de la página o del recuadro).
var estaAbajoDe = function (el, isCont) {
    if (isCont) {
        var dentroAbajo = (el.scrollTop + el.clientHeight) >= (el.scrollHeight - 8);
        // Si el recuadro no cabe en la ventana, "estar abajo" exige además que su borde
        // inferior esté a la vista: con la página arriba, el próximo clic debe BAJAR
        // aunque el scroll interno ya esté al final.
        var bordeVisible = el.getBoundingClientRect().bottom <= window.innerHeight + 8;
        if (el.scrollHeight <= el.clientHeight + 8 && bordeVisible) return false; // nada que mover
        return dentroAbajo && bordeVisible;
    }
    var doc = document.documentElement;
    if (doc.scrollHeight <= window.innerHeight + 8) return false; // la página no hace scroll
    return (window.innerHeight + window.scrollY) >= (doc.scrollHeight - 8);
};
// El ícono muestra la acción del PRÓXIMO clic.
var pintarDireccion = function (btn, dir) {
    var icon = btn.querySelector('i');
    if (icon) {
        icon.classList.toggle('ti-chevron-down', dir === 'down');
        icon.classList.toggle('ti-chevron-up', dir === 'up');
    }
    btn.setAttribute('title', dir === 'up' ? 'Volver al inicio' : 'Ir al final');
};
var sincronizando = false;
var sincronizarBotones = function () {
    if (sincronizando) return;
    sincronizando = true;
    requestAnimationFrame(function () {
        sincronizando = false;
        document.querySelectorAll('[data-scroll-sel]:not([data-scroll-dir])').forEach(function (btn) {
            var el = document.querySelector(btn.getAttribute('data-scroll-sel'));
            if (!el) return;
            pintarDireccion(btn, estaAbajoDe(el, btn.getAttribute('data-scroll-cont') === '1') ? 'up' : 'down');
        });
    });
};
// capture: true para oír también el scroll interno de los recuadros (no burbujea).
document.addEventListener('scroll', sincronizarBotones, true);
window.addEventListener('resize', sincronizarBotones);
window.addEventListener('load', sincronizarBotones);
// Livewire re-pinta el botón con su ícono por defecto: tras cada cambio del DOM se vuelve a leer.
new MutationObserver(sincronizarBotones).observe(document.documentElement, { childList: true, subtree: true });

document.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-scroll-sel]');
    if (!btn) return;
    var sel = btn.getAttribute('data-scroll-sel');
    var isCont = btn.getAttribute('data-scroll-cont') === '1';
    var el = document.querySelector(sel);
    if (!el) { console.warn('[scroll-bottom-btn] no se encontró', sel); return; }

    // 18/09: con data-scroll-dir el botón hace SIEMPRE lo mismo (bajar o
    // subir) y su ícono no cambia. Sin el atributo sigue el toggle de antes.
    // 09/10 (Antony, caja2.png en la laptop de 13"): mover solo el scroll INTERNO
    // del recuadro deja su borde inferior fuera de la ventana cuando el recuadro
    // (650 px) no cabe entero; por eso, además, se baja o sube la PÁGINA hasta
    // que el final (o el inicio) del recuadro quede a la vista.
    // 16/10 (Antony, Caja General 2 en el celular): los dos scrolls suaves A LA
    // VEZ (página y recuadro) se interrumpen entre sí en pantallas pequeñas y el
    // recuadro se quedaba a medio camino. Ahora van en SECUENCIA —primero la
    // página y, cuando termina (scrollend, o 700 ms si el navegador no lo emite),
    // el recuadro por dentro, suave— y al final se comprueba la posición y se
    // remata sin animación si algo la cortó. Si el recuadro ya cabe a la vista,
    // solo se mueve por dentro (pantallas grandes: igual que antes).
    var alTerminarElScrollDePagina = function (fn) {
        var hecho = false;
        var una = function () { if (hecho) return; hecho = true; document.removeEventListener('scrollend', una); fn(); };
        document.addEventListener('scrollend', una);
        setTimeout(una, 700);
    };
    var verFinalDelRecuadro = function () {
        // Si el recuadro ya cabe a la vista (pantalla grande), solo se mueve por dentro.
        var cabia = el.getBoundingClientRect().bottom <= window.innerHeight + 1;
        var dentro = function () {
            el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });
            setTimeout(function () {
                if (el.scrollTop < el.scrollHeight - el.clientHeight - 2) el.scrollTop = el.scrollHeight;
                if (!cabia) {
                    var fin = document.documentElement.scrollHeight - window.innerHeight;
                    if (window.scrollY < fin - 2) window.scrollTo(0, fin);
                }
            }, 900);
        };
        if (cabia) { dentro(); return; }
        // 16/10 (Antony, escritorio): la PÁGINA baja hasta el FINAL del documento, como el .abajo del legacy
        // ($('html,body').animate({ scrollTop: … })); con scrollIntoView al borde del recuadro se quedaba corta.
        alTerminarElScrollDePagina(dentro);
        window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });
    };
    var verInicioDelRecuadro = function () {
        var dentro = function () {
            el.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(function () { if (el.scrollTop > 2) el.scrollTop = 0; }, 900);
        };
        // 90 px: la cabecera fija (mismo margen que [data-lista] en app.css).
        var destino = el.getBoundingClientRect().top + window.scrollY - 90;
        if (Math.abs(destino - window.scrollY) <= 1) { dentro(); return; }
        alTerminarElScrollDePagina(dentro);
        window.scrollTo({ top: destino, behavior: 'smooth' });
    };

    var fija = btn.getAttribute('data-scroll-dir');
    if (fija === 'up' || fija === 'down') {
        if (isCont) {
            fija === 'up' ? verInicioDelRecuadro() : verFinalDelRecuadro();
        } else if (fija === 'up') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        } else {
            el.scrollIntoView({ behavior: 'smooth', block: 'end' });
        }
        return;
    }

    // Toggle: si estás arriba → baja; si estás cerca del fondo → vuelve arriba.
    // 17/10: la posición la decide estaAbajoDe —la misma que usa el sincronizador—,
    // así el ícono y la acción nunca se contradicen.
    var abajo = estaAbajoDe(el, isCont);
    if (isCont) {
        abajo ? verInicioDelRecuadro() : verFinalDelRecuadro();
    } else if (abajo) {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    } else {
        el.scrollIntoView({ behavior: 'smooth', block: 'end' });
    }
    pintarDireccion(btn, abajo ? 'down' : 'up');
    // Al terminar la animación se vuelve a leer la posición real por si algo la cortó.
    setTimeout(sincronizarBotones, 1100);
});

/* ── Drag-to-scroll: arrastrar tablas desde la CABECERA ──
   Solo el thead arrastra: en el cuerpo el click-drag es el mismo gesto
   que seleccionar texto, y ahí gana la selección nativa (no se puede
   copiar si la tabla se corre). El scroll horizontal también queda
   cubierto por la scrollbar engrosada (CSS abajo) y Shift+rueda.
   Delegado en document → funciona también con tablas que Livewire
   re-renderiza. Cancela el click si hubo arrastre real (umbral 4px)
   para no abrir links sin querer. */
(function () {
    var drag = null; // {el, startX, startLeft, moved}

    document.addEventListener('mousedown', function (e) {
        if (e.button !== 0) return; // solo botón izquierdo
        if (!e.target.closest('thead')) return; // el cuerpo selecciona texto, no arrastra
        var el = e.target.closest('.table-responsive');
        if (!el) return;
        if (el.scrollWidth <= el.clientWidth) return; // sin scroll horizontal, nada que arrastrar
        drag = { el: el, startX: e.pageX, startLeft: el.scrollLeft, moved: false };
    });

    document.addEventListener('mousemove', function (e) {
        if (!drag) return;
        var dx = e.pageX - drag.startX;
        if (Math.abs(dx) > 4) {
            drag.moved = true;
            drag.el.classList.add('is-dragging');
            document.body.style.userSelect = 'none';
        }
        drag.el.scrollLeft = drag.startLeft - dx;
    });

    function endDrag() {
        if (!drag) return;
        if (drag.moved) {
            // matar el click inmediato que dispararía un link/botón tras arrastrar
            var killer = function (ev) {
                ev.stopPropagation(); ev.preventDefault();
                document.removeEventListener('click', killer, true);
            };
            document.addEventListener('click', killer, true);
        }
        drag.el.classList.remove('is-dragging');
        document.body.style.userSelect = '';
        drag = null;
    }
    document.addEventListener('mouseup', endDrag);
    document.addEventListener('mouseleave', endDrag);

    // Cursor "grab" solo cuando la tabla realmente tiene scroll horizontal.
    document.addEventListener('mouseover', function (e) {
        var el = e.target.closest('.table-responsive');
        if (!el) return;
        el.classList.toggle('can-drag', el.scrollWidth > el.clientWidth);
    });
})();
</script>
<style>
    /* El placeholder de select2 cuando representa una opcion REAL
       ("Todo el mes", "— Seleccione —") se lee como texto normal, no como
       hint apagado. */
    .select2-selection__placeholder { color: #495057 !important; }
    .table-responsive.can-drag thead { cursor: grab; }
    .table-responsive.is-dragging thead { cursor: grabbing; }
    /* Scrollbar siempre agarrable: el scroll horizontal no depende solo
       del arrastre desde la cabecera. */
    .table-responsive::-webkit-scrollbar { height: 10px; width: 10px; }
    .table-responsive::-webkit-scrollbar-track { background: #f1f1f4; }
    .table-responsive::-webkit-scrollbar-thumb { background: #b5b5c3; border-radius: 5px; }
    .table-responsive::-webkit-scrollbar-thumb:hover { background: #8f8fa3; }
    @supports not selector(::-webkit-scrollbar) {
        .table-responsive { scrollbar-width: auto; scrollbar-color: #b5b5c3 #f1f1f4; }
    }
</style>

{{-- ── Datepicker jQuery UI en español (réplica del legacy pie.php) ── --}}
<style> .ui-datepicker { z-index: 9999 !important; } </style>
<script>
(function () {
    if (typeof jQuery === 'undefined' || !jQuery.datepicker) return;

    // Locale español (copiado literal del legacy)
    jQuery.datepicker.regional['es'] = {
        closeText: 'Cerrar', prevText: '< Ant', nextText: 'Sig >', currentText: 'Hoy',
        monthNames: ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'],
        monthNamesShort: ['Ene','Feb','Mar','Abr','May','Jun','Jul','Ago','Sep','Oct','Nov','Dic'],
        dayNames: ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'],
        dayNamesShort: ['Dom','Lun','Mar','Mié','Jue','Vie','Sáb'],
        dayNamesMin: ['D','L','M','X','J','V','S'],
        weekHeader: 'Sm', dateFormat: 'yy-mm-dd', firstDay: 1,
        isRTL: false, showMonthAfterYear: false, yearSuffix: ''
    };
    jQuery.datepicker.setDefaults(jQuery.datepicker.regional['es']);
    // El rango por defecto de jQuery UI es ±10 años (el selector de año se
    // quedaba en 2016 hacia atrás y no dejaba elegir una fecha de nacimiento).
    jQuery.datepicker.setDefaults({ yearRange: '1930:c+10' });

    // onSelect: dispara el evento input nativo para que Livewire capture el valor.
    function syncLivewire(input) {
        input.dispatchEvent(new Event('input',  { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }

    /**
     * Cierra el calendario abierto y descarta la instancia si su input ya
     * no está en el DOM.
     *
     * jQuery UI mantiene UNA instancia global ($.datepicker._curInst) ligada
     * al input que abrió el calendario. Si Livewire re-renderiza y reemplaza
     * ese input mientras el calendario está VISIBLE, la instancia queda
     * apuntando a un nodo muerto: el calendario se sigue viendo, pero sus
     * <a href="#"> ya no hacen nada — el click solo agrega "#" a la URL y la
     * fecha no cambia. Eso era el "se cuelga al tercer intento".
     */
    function sanearDatepicker() {
        if (typeof jQuery === 'undefined' || ! jQuery.datepicker) return;
        var inst = jQuery.datepicker._curInst;
        if (! inst) return;
        var vivo = inst.input && inst.input[0] && document.contains(inst.input[0]);
        try {
            jQuery.datepicker._hideDatepicker();
        } catch (e) { /* instancia ya inservible */ }
        if (! vivo) {
            jQuery.datepicker._curInst = null;
        }
    }

    function initDatepickers() {
        // Un input puede volver del morph con la clase pero sin widget:
        // se limpia para que el selector :not(.hasDatepicker) lo reinicialice.
        jQuery('.dates, .dates2, .dates3, .dates-dyn').each(function () {
            if (this.classList.contains('hasDatepicker') && ! jQuery.data(this, 'datepicker')) {
                jQuery(this).removeClass('hasDatepicker');
            }
        });

        // .dates  → libre   .dates3 → máx hoy   .dates2 → mín -2 días
        jQuery('.dates:not(.hasDatepicker)').datepicker({
            changeMonth: true, changeYear: true, dateFormat: 'yy-mm-dd',
            onSelect: function () { syncLivewire(this); }
        });
        jQuery('.dates3:not(.hasDatepicker)').datepicker({
            changeMonth: true, changeYear: true, dateFormat: 'yy-mm-dd', maxDate: 0,
            onSelect: function () { syncLivewire(this); }
        });
        jQuery('.dates2:not(.hasDatepicker)').datepicker({
            changeMonth: true, changeYear: true, dateFormat: 'yy-mm-dd', minDate: -2,
            onSelect: function () { syncLivewire(this); }
        });
        // .dates-dyn → límites dinámicos vía data-mindate / data-maxdate (formato yy-mm-dd)
        jQuery('.dates-dyn:not(.hasDatepicker)').each(function () {
            var $el = jQuery(this);
            $el.datepicker({
                changeMonth: true, changeYear: true, dateFormat: 'yy-mm-dd',
                minDate: $el.data('mindate') || null,
                maxDate: $el.data('maxdate') || null,
                onSelect: function () { syncLivewire(this); }
            });
        });
    }

    /**
     * jQuery UI abre el calendario en FOCUS. Tras elegir una fecha el input
     * conserva el foco, así que el siguiente click no dispara focus y el
     * calendario ya no abre: había que salir del campo y volver. Ese era el
     * "a la tercera ya no selecciona". Delegado en document para sobrevivir
     * los morphs de Livewire.
     */
    document.addEventListener('click', function (e) {
        var el = e.target.closest('.dates, .dates2, .dates3, .dates-dyn');
        if (! el || typeof jQuery === 'undefined' || ! jQuery.datepicker) return;
        if (! jQuery.data(el, 'datepicker')) return;
        if (jQuery('#ui-datepicker-div').is(':visible')) return; // ya abierto
        jQuery(el).datepicker('show');
    });

    /**
     * 23/10 (Antony: "la app deja de responder" en las PCs de la oficina): Livewire 4
     * dispara 'morph.updated' UNA VEZ POR CADA ELEMENTO que recorre el morph, cambie
     * o no. Las rutinas que barren todo el documento (calendarios, select2, horario
     * de eliminar) estaban enganchadas ahí y corrían miles de veces por respuesta:
     * coste cuadrático (medido: una respuesta del cobro de 3,65 s en PC lenta; un
     * mes del reporte de pagos, 45 s). Con esto corren UNA vez por respuesta, al
     * terminar el morph del componente ('morphed'), coalescidas por microtask si
     * en una respuesta se morfean varios componentes.
     */
    window.unaVezPorMorph = function (fn) {
        var pendiente = false;
        var programar = function () {
            if (pendiente) return;
            pendiente = true;
            queueMicrotask(function () { pendiente = false; fn(); });
        };
        if (window.Livewire && window.Livewire.hook) {
            window.Livewire.hook('morphed', programar);
        }
    };

    document.addEventListener('DOMContentLoaded', initDatepickers);
    // Re-init tras cada render de Livewire (inputs nuevos en el DOM): una vez por respuesta.
    document.addEventListener('livewire:navigated', initDatepickers);
    document.addEventListener('livewire:init', function () {
        if (window.Livewire && window.Livewire.hook) {
            window.unaVezPorMorph(function () {
                sanearDatepicker();
                initDatepickers();
            });
            window.Livewire.hook('commit', function (payload) {
                // respond() corre con la respuesta en mano, ANTES del morph:
                // ahí se cierra el calendario para que no quede huérfano.
                if (payload && payload.respond) {
                    payload.respond(function () {
                        sanearDatepicker();
                        initDatepickers();
                    });
                }
            });
        }
    });
})();
</script>

{{-- ── Autocompletador de correos (.correo-sugerencias) ──
     Al escribir "juan" ofrece juan@gmail.com, juan@hotmail.com…; con
     "juan@ho" filtra a hotmail. Panel flotante navegable con ↑↓/Enter,
     Esc o click afuera lo cierran. Delegado en document: sobrevive los
     morphs de Livewire sin re-init; la selección dispara input/change
     nativos para que wire:model la capture. --}}
<style>
    .correo-panel { position: absolute; z-index: 1056; background: #fff; border: 1px solid #e2e2ea;
                    border-radius: 8px; box-shadow: 0 8px 22px rgba(28, 36, 94, .14); padding: 4px; }
    .correo-opcion { display: block; width: 100%; border: 0; background: transparent; text-align: left;
                     padding: 5px 10px; border-radius: 6px; font-size: 12.5px; cursor: pointer;
                     white-space: nowrap; color: #333; }
    .correo-opcion b { color: #198754; font-weight: 600; }
    .correo-opcion:hover, .correo-opcion.activa { background: #eaf5ee; }
</style>
<script>
(function () {
    var DOMINIOS = ['gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com'];
    var panel = null, dueno = null, indice = -1, opciones = [];

    function cerrar() {
        if (panel) panel.remove();
        panel = null; dueno = null; indice = -1; opciones = [];
    }

    function sugerencias(valor) {
        valor = valor.trim();
        if (valor === '' || /\s/.test(valor)) return [];
        var at = valor.indexOf('@');
        if (at === 0) return [];
        var local = at === -1 ? valor : valor.slice(0, at);
        var resto = at === -1 ? '' : valor.slice(at + 1).toLowerCase();
        return DOMINIOS
            .filter(function (d) { return d.indexOf(resto) === 0 && d !== resto; })
            .map(function (d) { return local + '@' + d; });
    }

    function elegir(correo) {
        if (!dueno) return;
        dueno.value = correo;
        dueno.dispatchEvent(new Event('input',  { bubbles: true }));
        dueno.dispatchEvent(new Event('change', { bubbles: true }));
        var campo = dueno;
        cerrar();
        campo.focus();
    }

    function resaltar(nuevo) {
        if (!panel) return;
        var botones = panel.querySelectorAll('.correo-opcion');
        if (!botones.length) return;
        indice = (nuevo + botones.length) % botones.length;
        botones.forEach(function (b, i) { b.classList.toggle('activa', i === indice); });
    }

    function pintar(input) {
        cerrar();
        opciones = sugerencias(input.value);
        if (!opciones.length) return;
        dueno = input;
        panel = document.createElement('div');
        panel.className = 'correo-panel';
        opciones.forEach(function (correo) {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'correo-opcion';
            var at = correo.indexOf('@');
            var usuario = document.createElement('span');
            usuario.textContent = correo.slice(0, at);   // textContent: sin inyección
            var dominio = document.createElement('b');
            dominio.textContent = '@' + correo.slice(at + 1);
            b.appendChild(usuario); b.appendChild(dominio);
            b.addEventListener('mousedown', function (e) { e.preventDefault(); elegir(correo); });
            panel.appendChild(b);
        });
        var padre = input.parentElement;
        if (getComputedStyle(padre).position === 'static') padre.style.position = 'relative';
        panel.style.top = (input.offsetTop + input.offsetHeight + 2) + 'px';
        panel.style.left = input.offsetLeft + 'px';
        panel.style.minWidth = Math.min(input.offsetWidth, 320) + 'px';
        padre.appendChild(panel);
    }

    document.addEventListener('input', function (e) {
        if (e.target.matches && e.target.matches('input.correo-sugerencias')) pintar(e.target);
    });

    document.addEventListener('keydown', function (e) {
        if (!panel || e.target !== dueno) return;
        if (e.key === 'ArrowDown') { e.preventDefault(); resaltar(indice + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); resaltar(indice - 1); }
        else if (e.key === 'Enter' && indice >= 0) { e.preventDefault(); elegir(opciones[indice]); }
        else if (e.key === 'Escape' || e.key === 'Tab') { cerrar(); }
    });

    document.addEventListener('click', function (e) {
        if (panel && !panel.contains(e.target) && e.target !== dueno) cerrar();
    });

    // Si Livewire re-renderiza mientras el panel está abierto, se cierra
    // para no dejarlo huérfano apuntando a un input que ya no existe.
    document.addEventListener('livewire:init', function () {
        if (window.Livewire && window.Livewire.hook) {
            // 23/10: 'morphed' (una vez por componente), no 'morph.updated' (una vez por elemento).
            window.Livewire.hook('morphed', function () { if (panel) cerrar(); });
        }
    });
})();
</script>

{{-- ── select2 en selects .select2-simple / .select2-tags (ubigeo) ──
     Mismo esquema de re-init que el datepicker. Los wrappers llevan
     wire:key con la cascada, así el morph reemplaza el nodo entero y el
     widget viejo se va con él; aquí solo barremos contenedores huérfanos
     e inicializamos los selects nuevos. El change de select2 es jQuery,
     no nativo: se re-dispara como evento nativo para que wire:model lo
     escuche. --}}
<script>
(function () {
    if (typeof jQuery === 'undefined' || !jQuery.fn.select2) return;

    function initSelect2() {
        // contenedores huérfanos (su select original ya no está en el DOM)
        jQuery('.select2-container').each(function () {
            var prev = this.previousElementSibling;
            if (!prev || !jQuery(prev).hasClass('select2-hidden-accessible')) jQuery(this).remove();
        });

        jQuery('select.select2-simple, select.select2-tags').each(function () {
            if (jQuery(this).hasClass('select2-hidden-accessible')) return; // ya montado
            var conTexto = jQuery(this).hasClass('select2-tags');
            // select2 trata la opcion con value="" como su slot de placeholder:
            // sin uno definido la deja EN BLANCO aunque este seleccionada (el
            // "Todo el mes" del dashboard salia vacio). Si el select trae esa
            // opcion con texto, ese texto es el placeholder.
            var vacia = this.querySelector('option[value=""]');
            var hint = jQuery(this).data('placeholder')
                || (vacia && vacia.textContent.trim())
                || '';
            jQuery(this).select2({
                width: '100%',
                language: { noResults: function () { return 'Sin resultados'; } },
                tags: conTexto,                       // texto libre (historial / casos borde)
                placeholder: hint,
                // El botón de limpiar solo donde existe la opción vacía
                // (distrito); en requeridos como provincia no tiene sentido.
                allowClear: conTexto && !!this.querySelector('option[value=""]')
            }).on('select2:select select2:unselect select2:clear', function () {
                this.dispatchEvent(new Event('input',  { bubbles: true }));
                this.dispatchEvent(new Event('change', { bubbles: true }));
            }).on('select2:open', function () {
                var campo = document.querySelector('.select2-container--open .select2-search__field');
                if (!campo) return;
                // jQuery 3.6 + select2: el buscador NO recibe foco al abrir
                // (bug conocido) — sin esto, escribir de inmediato no filtra.
                campo.focus();
                // Hint en el cajón de búsqueda; .select2-sin-hint (p. ej.
                // tipo de documento) queda fuera a pedido.
                if (! jQuery(this).hasClass('select2-sin-hint')) {
                    campo.setAttribute('placeholder', 'Busca o escribe...');
                }
            });
        });

        // Si Livewire cambió el valor desde el servidor (28/10, Antony: la consulta de placa trae el
        // color y el cuadro seguía en "— Seleccione —"), select2 no se entera solo. Todos los cuadros
        // se redibujan en la vuelta siguiente, cuando wire:model ya puso el valor en la lista: antes
        // de eso la lista todavía tiene el anterior, también en los recién montados (el morph les
        // reescribe la clase, p. ej. al marcarlos como "vino de la API", y se vuelven a montar).
        // 'change.select2' solo redibuja el cuadro: no dispara el change nativo, así que no va al
        // servidor ni hace bucle.
        setTimeout(function () {
            jQuery('select.select2-simple, select.select2-tags').filter('.select2-hidden-accessible').trigger('change.select2');
        }, 0);
    }

    document.addEventListener('DOMContentLoaded', initSelect2);
    document.addEventListener('livewire:navigated', initSelect2);
    document.addEventListener('livewire:init', function () {
        if (window.Livewire && window.Livewire.hook) {
            // 23/10: una vez por respuesta, no por elemento (ver unaVezPorMorph).
            window.unaVezPorMorph(initSelect2);
        }
    });
})();
</script>

@stack('scripts')
@yield('script')

{{-- Captura de pantalla para la auditoría (08/10): html2canvas vendorizado + $captura(...) --}}
<script src="{{ asset('assets/js/html2canvas.min.js') }}"></script>
<script src="{{ asset('assets/js/auditoria-captura.js') }}?v={{ filemtime(public_path('assets/js/auditoria-captura.js')) }}"></script>

{{-- Ventanas flotantes arrastrables (10/10): `visorFlotante` (partial _lightbox) y
     `modalFlotante` (modales de Bootstrap, p. ej. la confirmación del cobro). --}}
<script src="{{ asset('assets/js/ventanas-flotantes.js') }}?v={{ filemtime(public_path('assets/js/ventanas-flotantes.js')) }}"></script>

{{-- Eliminar, anular o editar solo el mismo día para quien no es director (09/10; desde el 16/10 sin
     ventana horaria): el script deshabilita los botones en pantalla y se reevalúa solo; el servidor rechaza igual. --}}
@auth
<script>window.HorarioEliminacion = @json(\App\Support\HorarioEliminacion::paraJs());</script>
<script src="{{ asset('assets/js/horario-eliminar.js') }}?v={{ filemtime(public_path('assets/js/horario-eliminar.js')) }}"></script>
@endauth
