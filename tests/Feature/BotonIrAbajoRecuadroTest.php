<?php

namespace Tests\Feature;

use App\Livewire\Credits\Index;
use App\Models\User;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 09/10/2026 (Antony, caja2.png en la laptop de 13"): el botón "ir abajo" de
 * los recuadros con scroll propio movía solo el scroll interno; si el recuadro
 * (650 px) no cabe en la ventana, su final quedaba fuera de la vista. Ahora
 * además desplaza la página hasta el final (o el inicio) del recuadro. El
 * handler es compartido (layout/script.blade.php): vale para los 12 botones.
 */
class BotonIrAbajoRecuadroTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_handler_compartido_baja_y_sube_tambien_la_pagina_en_modo_recuadro(): void
    {
        $user = User::factory()->create(['username' => 'scroll-tester']);
        $this->seed(PermissionCatalogSeeder::class);
        $user->givePermissionTo('caja.ingresos');
        $this->actingAs($user);

        $html = $this->get(route('cash.incomes'))->assertOk()->getContent();

        // Bajar: la página hasta el FINAL del documento (como el .abajo del legacy) y, al terminar (scrollend o
        // 700 ms), el scroll interno al final, suave; con un remate sin animación si algo cortó la animación (16/10).
        $this->assertStringContainsString("window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });", $html);
        $this->assertStringContainsString("el.scrollTo({ top: el.scrollHeight, behavior: 'smooth' });", $html);
        $this->assertStringContainsString("document.addEventListener('scrollend', una);\n        setTimeout(una, 700);", $html);
        $this->assertStringContainsString('if (el.scrollTop < el.scrollHeight - el.clientHeight - 2) el.scrollTop = el.scrollHeight;', $html);
        $this->assertStringContainsString('if (window.scrollY < fin - 2) window.scrollTo(0, fin);', $html);
        // Si el recuadro ya cabe a la vista (pantalla grande), solo se mueve por dentro.
        $this->assertStringContainsString('var cabia = el.getBoundingClientRect().bottom <= window.innerHeight + 1;', $html);
        $this->assertStringContainsString('if (cabia) { dentro(); return; }', $html);
        // Subir: la página al inicio del recuadro, bajo la cabecera fija, y luego el scroll interno al inicio.
        $this->assertStringContainsString("// 90 px: la cabecera fija (mismo margen que [data-lista] en app.css).\n        var destino = el.getBoundingClientRect().top + window.scrollY - 90;", $html);
        $this->assertStringContainsString("window.scrollTo({ top: destino, behavior: 'smooth' });", $html);
        $this->assertStringContainsString("el.scrollTo({ top: 0, behavior: 'smooth' });", $html);
        // Las dos ramas del handler (dirección fija y toggle) usan esas funciones.
        $this->assertStringContainsString("fija === 'up' ? verInicioDelRecuadro() : verFinalDelRecuadro();", $html);
        $this->assertSame(2, substr_count($html, 'verFinalDelRecuadro();'), 'definición aparte: la llamada en la rama toggle');
        $this->assertStringNotContainsString("el.scrollTop = fija === 'up' ? 0 : el.scrollHeight;", $html, 'ya no mueve solo el scroll interno');
        // Y la pantalla de la captura (ingresos) sigue usando el botón en modo recuadro.
        $this->assertStringContainsString('data-scroll-sel="#incomesTable"', $html);
        $this->assertStringContainsString('data-scroll-cont="1"', $html);
    }

    /**
     * 17/10 (Antony, Caja General 2): tras bajar con el botón de la tabla, subir
     * con el botón fijo de la plantilla (.go-top) dejaba el ícono en "subir".
     * La dirección se lee ahora de la posición real y se re-pinta en cada
     * scroll (página o recuadro), al cambiar el tamaño y tras cada re-render.
     */
    public function test_el_icono_del_boton_que_alterna_sigue_la_posicion_real_del_scroll(): void
    {
        $user = User::factory()->create(['username' => 'scroll-sync']);
        $this->seed(PermissionCatalogSeeder::class);
        $user->givePermissionTo('caja.ingresos');
        $this->actingAs($user);

        $html = $this->get(route('cash.incomes'))->assertOk()->getContent();

        // Una sola fuente de verdad para la posición, compartida por el clic y el sincronizador.
        $this->assertStringContainsString('var estaAbajoDe = function (el, isCont) {', $html);
        $this->assertStringContainsString('var bordeVisible = el.getBoundingClientRect().bottom <= window.innerHeight + 8;', $html);
        $this->assertStringContainsString('return dentroAbajo && bordeVisible;', $html);
        $this->assertStringContainsString('var abajo = estaAbajoDe(el, isCont);', $html);
        $this->assertStringContainsString("pintarDireccion(btn, abajo ? 'down' : 'up');", $html);
        // Se re-pinta con el scroll de la página Y del recuadro (capture), al redimensionar y tras cada cambio del DOM.
        $this->assertStringContainsString("document.addEventListener('scroll', sincronizarBotones, true);", $html);
        $this->assertStringContainsString("window.addEventListener('resize', sincronizarBotones);", $html);
        $this->assertStringContainsString('new MutationObserver(sincronizarBotones).observe(document.documentElement, { childList: true, subtree: true });', $html);
        $this->assertStringContainsString("document.querySelectorAll('[data-scroll-sel]:not([data-scroll-dir])')", $html);
        // El botón fijo de la plantilla sigue ahí: es el que destapó el problema.
        $this->assertStringContainsString('<div class="go-top">', $html);
        // Ya no hay estado propio del clic.
        $this->assertStringNotContainsString('var nearBottom = ', $html);
        $this->assertStringNotContainsString("setDir('up');", $html);
    }

    /**
     * 18/12 (Antony, Préstamos en el celular: «al dar clic de ir abajo en la
     * flecha, no baja»): en el celular la lista va en tarjetas y el recuadro
     * de la tabla no se pinta, así que el botón apuntaba a algo que no está y
     * el clic no hacía nada. Sin recuadro a la vista, lo que se mueve —y lo
     * que decide el ícono— es la página.
     */
    public function test_sin_recuadro_a_la_vista_el_boton_mueve_la_pagina(): void
    {
        $user = User::factory()->create(['username' => 'scroll-movil']);
        $this->seed(PermissionCatalogSeeder::class);
        $user->givePermissionTo('creditos');
        $this->actingAs($user);

        // El caso que lo destapó: en el celular el botón sigue a la vista, pero su recuadro no se pinta.
        Livewire::test(Index::class)
            ->set('movil', true)
            ->assertSeeHtml('data-scroll-sel="#tabla-creditos"')
            ->assertDontSeeHtml('id="tabla-creditos"');

        $html = $this->get(route('credits.index'))->assertOk()->getContent();

        $this->assertStringContainsString('var recuadroALaVista = function (el) { return !!el && el.getClientRects().length > 0; };', $html);
        // La posición —y con ella el ícono— se lee de la página cuando el recuadro no está.
        $this->assertStringContainsString('if (isCont && recuadroALaVista(el)) {', $html);
        // El clic: sin recuadro pasa a mover la página, hasta el final del documento.
        $this->assertStringContainsString("var isCont = btn.getAttribute('data-scroll-cont') === '1' && recuadroALaVista(el);", $html);
        $this->assertSame(2, substr_count($html, 'bajarLaPagina();'), 'las dos ramas: dirección fija y toggle');
        // Ya no se rinde cuando el recuadro no existe.
        $this->assertStringNotContainsString("console.warn('[scroll-bottom-btn] no se encontró'", $html);
    }

    /**
     * 18/12 (Antony, al pedir la flecha en Seguimiento): los botones de página
     * bajaban hasta la marca #final, que queda antes del pie de página: la
     * página no llegaba al final del documento, el ícono no pasaba a «subir» y
     * el segundo clic no volvía arriba. Ahora bajan hasta el final del
     * documento, que es justo lo que el ícono mira para ofrecer «subir».
     */
    public function test_el_boton_de_pagina_baja_hasta_el_final_del_documento(): void
    {
        $user = User::factory()->create(['username' => 'scroll-pagina']);
        $this->seed(PermissionCatalogSeeder::class);
        $user->givePermissionTo('clientes');
        $this->actingAs($user);

        $html = $this->get(route('clients.seguimiento'))->assertOk()->getContent();

        // La pantalla que lo pidió lleva el botón en modo página (sin recuadro propio).
        $this->assertStringContainsString('data-scroll-cont="0"', $html);
        // Bajar es ir al final del documento, con el remate de siempre, y no a la marca.
        $this->assertStringContainsString("var bajarLaPagina = function () {\n        window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' });", $html);
        $this->assertStringNotContainsString('el.scrollIntoView(', $html);
        // «Estar abajo» en modo página es estar al final del documento: lo mismo que deja el clic.
        $this->assertStringContainsString('return (window.innerHeight + window.scrollY) >= (doc.scrollHeight - 8);', $html);
    }
}
