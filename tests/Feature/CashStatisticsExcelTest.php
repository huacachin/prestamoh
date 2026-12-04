<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Excel del Reporte Estadístico de Caja — equivalente del legacy
 * caja-estadisticae1.php: espejo de /reports/cash-statistics.
 */
class CashStatisticsExcelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 05/09: el Excel se homologa a la pantalla — fuera los cuadros de
     * DETALLES y de distribución de utilidad (los del mes y los del
     * acumulado). Quedan las tres tablas que se usan.
     */
    public function test_el_excel_descarga_con_sus_tres_tablas(): void
    {
        $tester = User::factory()->create(['username' => 'tester']);
        $tester->givePermissionTo(Permission::findOrCreate('reportes.caja-estadistica', 'web'));
        $this->actingAs($tester);

        $respuesta = $this->get(route('exports.reports.cash-statistics', [
            'month' => 7, 'year' => 2026,
        ]));

        $respuesta->assertOk();
        $respuesta->assertHeader('Content-Disposition',
            'attachment; filename="Reporte Estadistico De Caja.xls"');

        // Las tres tablas del reporte, igual que la pantalla.
        $respuesta->assertSee('REPORTE ESTADISTICO DE CAJA', false);
        $respuesta->assertSee('Capital T.', false);
        $respuesta->assertSee('Utilidad Caja 3', false);
        $respuesta->assertSee('RESUMEN MENSUAL', false);
        $respuesta->assertSee('RESUMEN ANUAL', false);
        // Y ya no los cuadros retirados.
        $respuesta->assertDontSee('DETALLES', false);
        $respuesta->assertDontSee('Provisiones', false);

        // Detalles visuales homologados con la pantalla (14/08):
        // domingos con la celda Fecha pintada (julio 2026 tiene 4: días
        // 5/12/19/26) y la fila Promedio con fondo gris.
        $html = $respuesta->getContent();
        $this->assertSame(4, substr_count($html, '#ffe5e5'),
            'Los domingos deben pintar SOLO su celda Fecha');
        // 04/12: 23 celdas desde que existe la columna Excedente.
        $this->assertSame(23, substr_count($html, '#f0f0f0'),
            'La fila Promedio debe pintar sus 23 celdas de gris');
        $respuesta->assertSee('Promedio', false);

        // 26/09: las filas Total van en celeste #CEE7FF celda por celda, como el
        // Excel legacy (caja-estadisticae2.php): 3 tablas × 23 celdas (22 del legacy + Excedente).
        $this->assertGreaterThanOrEqual(69, substr_count($html, 'bgcolor="#CEE7FF"'), 'las filas Total deben ir en celeste');
        // Cabecera multinivel en las 3 tablas grandes (diaria, mensual, anual).
        $this->assertSame(3, substr_count($html, '>CREDITO<'));
    }
}
