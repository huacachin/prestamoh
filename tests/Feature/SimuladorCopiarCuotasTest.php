<?php

namespace Tests\Feature;

use App\Livewire\Reports\Simulator;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 10/10/2026 (Antony): en el simulador, el Detalle de Pago se abre en
 * VENTANITAS movibles, varias a la vez (una por mes) para comparar sin perder
 * la anterior; y debajo de cada columna (mensual, semanal, diario) un botón
 * que copia al portapapeles "24 Cuotas semanales de 379.20", con la cuota
 * redondeada hacia arriba a 0.10 (379.18 → 379.20), como la cuota uniforme
 * del cronograma real.
 */
class SimuladorCopiarCuotasTest extends TestCase
{
    use RefreshDatabase;

    private function html(): string
    {
        $this->actingAs(User::factory()->create(['username' => 'sim-tester']));

        return Livewire::test(Simulator::class)
            ->set('nombre', 'Prueba')->set('capital', 10000)->set('interes', 10)
            ->call('simulate')
            ->assertDispatched('simulacion-nueva')
            ->html();
    }

    public function test_los_detalles_son_ventanitas_movibles_y_se_abren_varias_a_la_vez(): void
    {
        $html = $this->html();

        // Cada "Pagar" abre una ventana (no reemplaza la anterior); las ventanas salen de un x-for.
        $this->assertSame(60, substr_count($html, '@click.prevent="abrir('));
        $this->assertStringNotContainsString('openDetalle(', $html);
        $this->assertStringContainsString('<template x-for="v in ventanas" :key="v.id">', $html);
        $this->assertStringContainsString('x-data="ventanaLibre({ x: v.x, y: v.y, w: 440 })" class="card shadow sim-ventana"', $html);
        $this->assertStringContainsString('x-on:pointerdown="iniciarArrastre($event)" x-on:pointermove="arrastrar($event)"', $html, 'se arrastra desde la cabecera');
        $this->assertStringContainsString(':style="{ zIndex: v.z }" x-on:pointerdown="alFrente(v)"', $html, 'la que se toca pasa al frente');
        // 04/12/2026 (Antony): el título destaca el capital simulado y el plazo, en vez de "Detalle de Pago".
        $this->assertStringContainsString('Capital <span style="font-size:15px;">S/ <span x-text="fmt(v.capital)"></span></span> · <span x-text="v.meses"></span>', $html);
        $this->assertStringNotContainsString('Detalle de Pago', $html);
        $this->assertStringContainsString('x-on:click.prevent="cerrar(v.id)"', $html);
        $this->assertStringContainsString('x-on:keydown.escape.window="cerrarUltima()"', $html);
        $this->assertStringContainsString('x-on:simulacion-nueva.window="cerrarTodas()"', $html, 'Procesar cierra las de la simulación anterior');
        $this->assertStringContainsString('Cerrar ventanas (<span x-text="ventanas.length"></span>)', $html);
        $this->assertStringContainsString('.sim-ventana { position: fixed; width: 440px;', $this->estilosDeLasVistas('reportes'));
        $this->assertStringNotContainsString('background:rgba(0,0,0,.5)', $html, 'sin fondo oscuro: la tabla sigue viva');
        $this->assertStringContainsString("window.Alpine.data('ventanaLibre', ventanaLibre)", file_get_contents(public_path('assets/js/ventanas-flotantes.js')));
    }

    public function test_cada_ventana_lleva_un_boton_copiar_por_columna_con_el_texto_y_el_redondeo(): void
    {
        $html = $this->html();

        $this->assertSame(3, substr_count($html, 'class="btn btn-xs btn-outline-primary copiar-cuotas relleno-2-8 letra-10"'));
        foreach (['mensual', 'semanal', 'diario'] as $tipo) {
            $this->assertStringContainsString("x-on:click=\"copiar(v, '{$tipo}')\"", $html);
        }
        $this->assertStringContainsString("x-text=\"copiado === v.id + ':semanal' ? 'Copiado' : 'Copiar'\"", $html);

        // El x-data llega entero al navegador (sin comillas dobles adentro) con la cascada, el redondeo y las palabras.
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        libxml_clear_errors();
        $xp = new DOMXPath($dom);
        $raiz = $xp->query('//div[contains(@class, "container-fluid") and @x-data]')->item(0);
        $this->assertNotNull($raiz);
        $xdata = $raiz->getAttribute('x-data');
        $this->assertStringContainsString('const ya = this.ventanas.find(v => v.meses === meses);', $xdata, 'el mismo mes no se duplica: viene al frente');
        $this->assertStringContainsString('x: 90 + k * 30, y: 90 + k * 30, z: ++this.topZ', $xdata, 'en cascada');
        $this->assertStringContainsString("'mensual' : 'mensuales'", $xdata);
        $this->assertStringContainsString("'semanal' : 'semanales'", $xdata);
        $this->assertStringContainsString("'diaria' : 'diarias'", $xdata);
        // 04/12/2026 (Antony): el texto copiado es para WhatsApp: el capital en negrita (*…*) y las cuotas en la línea
        // de abajo: "*Capital S/ 10,000.00*" ↵ "24 Cuotas semanales de S/ 516.70".
        $this->assertStringContainsString("return '*Capital S/ ' + this.fmt(v.capital) + '*\\n' + n + ' ' + (n === 1 ? 'Cuota' : 'Cuotas') + ' ' + adj + ' de S/ ' + this.fmt(c);", $xdata);
        $this->assertStringContainsString("const c = tipo === 'mensual' ? v.monto : (tipo === 'semanal' ? v.semanal : v.diario);", $xdata, 'copia las mismas cuotas que se ven');
        $this->assertStringContainsString('navigator.clipboard.writeText(t)', $xdata);
        $this->assertStringNotContainsString('"', $xdata);
    }

    /**
     * 04/12/2026 (Antony: con 10,000 al 4 % en 6 meses el simulador decía 12,400.20 y al cajero le salía 12,400.32):
     * la ventanita calculaba la cuota semanal como la mensual entre 4 (516.675, que se veía 516.68: x 24 = 12,400.32).
     * Ahora usa la semanal real (la de la tabla y la del préstamo: 516.70) y la diaria con el redondeo que ya copiaba
     * (la mensual entre 24, hacia arriba a 0.10: 86.20); cada total es la cuota por el número de cuotas.
     */
    public function test_la_ventanita_usa_las_cuotas_reales_y_cada_total_es_la_cuota_por_las_cuotas(): void
    {
        $this->actingAs(User::factory()->create(['username' => 'sim-cajero']));
        $simulador = Livewire::test(Simulator::class)->set('capital', 10000)->set('interes', 4)->call('simulate');

        $this->assertSame(
            ['pagar' => 2066.7, 'mora' => 5.51, 'semanal' => 516.7, 'diario' => 86.2],
            $simulador->viewData('mensual')[6]
        );
        $this->assertSame(516.7, $simulador->viewData('semanal')[6]['pagar'], 'la misma semanal de la tabla');

        $html = $simulador->html();
        $this->assertStringContainsString('@click.prevent="abrir(2066.7, 6, 516.7, 86.2, 10000)"', $html, 'con el capital simulado');
        $this->assertStringContainsString('<b x-text="fmt(v.semanal)"></b>', $html);
        $this->assertStringContainsString('<b x-text="fmt(v.semanal*(4*v.meses))"></b>', $html);
        $this->assertStringContainsString('<b x-text="fmt(v.diario*(4*v.meses*6))"></b>', $html);
        $this->assertStringNotContainsString('v.monto/4', $html);
    }
}
