<?php

namespace Tests\Feature;

use App\Livewire\Audit\Index as AuditIndex;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * 25/09/2026: mismo patrón que el listado de clientes aplicado al visor de
 * Auditoría: el paginador va arriba y abajo de la tabla, y al cambiar de
 * página se vuelve al inicio de la lista (data-lista), no de la página entera.
 * El visor no duplica tabla/tarjetas, así que no lleva $movil.
 */
class PaginacionAuditTest extends TestCase
{
    use RefreshDatabase;

    /** El componente pagina de a 30 (Index::render). */
    private const POR_PAGINA = 30;

    private function mundo(int $registros): void
    {
        $user = User::factory()->create(['username' => 'audit-tester']);
        $this->actingAs($user);
        Activity::query()->delete(); // el alta del usuario ya deja su registro automático

        foreach (range(1, $registros) as $n) {
            Audit::log("Creó el registro de prueba #{$n}");
        }
    }

    public function test_con_mas_de_una_pagina_el_paginador_va_arriba_y_abajo_y_vuelve_al_inicio_de_la_lista(): void
    {
        $this->mundo(self::POR_PAGINA + 1);

        $comp = Livewire::test(AuditIndex::class);
        $html = $comp->html();

        $this->assertSame(2, substr_count($html, 'lw-pager-list'), 'un paginador arriba y otro abajo');
        // Las comillas del atributo x-on:click salen como entidades HTML.
        $this->assertStringContainsString('closest(&#039;[data-lista]&#039;)', $html, 'los clics del paginador vuelven al inicio de la lista, no de la página');
        $this->assertStringContainsString('<div data-lista>', $html);
        $this->assertStringNotContainsString('closest(&#039;body&#039;)', $html);

        // Los 31 se crean en el mismo segundo y latest() no desempata por id,
        // así que solo se comprueba el tamaño de cada página, no qué fila cae.
        $this->assertCount(self::POR_PAGINA, $comp->viewData('logs'));
        $comp->call('gotoPage', 2);
        $this->assertCount(1, $comp->viewData('logs'));
        $this->assertSame(2, substr_count($comp->html(), 'lw-pager-list'), 'en la página 2 siguen los dos paginadores');
    }

    /**
     * 02/10 (Antony): "debe ser responsive, se junta todo el texto". Las
     * columnas cortas no parten el texto. 11/12 (responsive): ya sin ancho
     * mínimo fijo; Usuario y Descripción envuelven entre palabras (celda-texto)
     * para que la tabla entre a 1280, y en el celular va en tarjetas.
     */
    public function test_las_columnas_cortas_no_parten_el_texto_y_usuario_y_descripcion_envuelven(): void
    {
        $this->mundo(1);

        $html = Livewire::test(AuditIndex::class)->html();

        $this->assertStringContainsString('<div class="table-responsive tableFixHead">', $html);
        $this->assertStringContainsString('<table class="table table-bordered table-striped table-hover table-sm tabla-tarjetas">', $html);
        $this->assertStringNotContainsString('min-width:1100px', $html);
        // Fecha, Rol, Acción, Módulo y Registro van en una línea; Usuario y Descripción son las que parten.
        $cuerpo = explode('<tbody>', $html)[1];
        $this->assertGreaterThanOrEqual(5, substr_count($cuerpo, 'class="text-nowrap"') + substr_count($cuerpo, 'class="text-center text-nowrap"'));
        $this->assertStringContainsString('<td class="celda-texto celda-ancha" data-label="Usuario">', $cuerpo);
        $this->assertStringContainsString('<td class="celda-texto celda-titulo">', $cuerpo);
    }

    /**
     * 02/10 (Antony): "esa paginación tampoco es responsive". En celular
     * (< 576 px) va una lista compacta —primera, vecinas de la actual y
     * última— y la tira completa queda para pantallas anchas.
     */
    public function test_en_celular_el_paginador_es_compacto_y_en_ancho_va_la_tira_completa(): void
    {
        $this->mundo(self::POR_PAGINA + 1);
        $html = Livewire::test(AuditIndex::class)->html();
        $this->assertStringContainsString('<ul class="lw-pager-compact d-flex d-sm-none">', $html);
        $this->assertStringContainsString('<ul class="lw-pager-list d-none d-sm-flex">', $html);

        // Página 4 de 113: ‹ 1 … 3 4 5 … 113 ›
        $pag = new LengthAwarePaginator(range(1, 30), 3390, 30, 4);
        $vista = $pag->links('livewire::bootstrap')->toHtml();
        preg_match('/<ul class="lw-pager-compact[^>]*>(.*?)<\/ul>/s', $vista, $m);
        preg_match_all('/<(?:button|span)[^>]*class="lw-page[^"]*"[^>]*>(.*?)<\/(?:button|span)>/s', $m[1], $p);
        $pastillas = array_map(fn ($x) => trim(strip_tags($x)), $p[1]);
        $this->assertSame(['', '1', '…', '3', '4', '5', '…', '113', ''], $pastillas, 'flechas vacías (icono), páginas y puntos');
        $this->assertStringContainsString('<span class="lw-page is-active">4</span>', $m[1]);
    }

    public function test_con_una_sola_pagina_no_hay_paginador_arriba_ni_abajo(): void
    {
        $this->mundo(2);

        $html = Livewire::test(AuditIndex::class)->html();
        $this->assertSame(0, substr_count($html, 'lw-pager-list'));
        $this->assertStringContainsString('<div data-lista>', $html, 'el envoltorio existe aunque no haya paginador');
    }
}
