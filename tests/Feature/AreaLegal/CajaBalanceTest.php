<?php

namespace Tests\Feature\AreaLegal;

use App\Livewire\AreaLegal\Apertura;
use App\Models\AreaLegalArqueo;
use App\Models\AreaLegalCuentaPorCobrar;
use App\Models\AreaLegalMovimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Área Legal · Apertura de Caja (18/12/2026, Antony: «que sea balance»): el balance del año de la caja
 * propia del área —por mes, lo cobrado, lo gastado y la diferencia, más el monto de los préstamos
 * garantizados y cancelados—, el arqueo de caja chica y las cuentas por cobrar. Y el Excel del mes.
 */
class CajaBalanceTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00');
        $this->usuario = $this->usuarioCon('legal.apertura');
        $this->actingAs($this->usuario);
    }

    /** Noviembre: cobra 500 y gasta 3,008; diciembre: cobra 400 y gasta 4. Y un renglón de 2025 que no cuenta. */
    private function movimientosDeDosMeses(): void
    {
        AreaLegalMovimiento::factory()->constitucion(400, 10000)->create(['fecha' => '2026-11-02']);
        AreaLegalMovimiento::factory()->cancelacion(30000)->create(['fecha' => '2026-11-03']);
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-11-05', 'ingreso' => 100]);
        AreaLegalMovimiento::factory()->gasto(3000)->create(['fecha' => '2026-11-30']);
        AreaLegalMovimiento::factory()->constitucion(400, 6500)->create(['fecha' => '2026-12-10']);
        AreaLegalMovimiento::factory()->create(['fecha' => '2025-12-10', 'ingreso' => 999]);
    }

    public function test_el_balance_suma_cada_mes_del_anio_lo_cobrado_lo_gastado_y_los_prestamos_garantizados_y_cancelados(): void
    {
        $this->movimientosDeDosMeses();

        $pantalla = Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertViewHas('totales', ['ingreso' => 900.0, 'egreso' => 3012.0, 'total' => -2112.0, 'garantias' => 16500.0, 'cancelados' => 30000.0]);

        $meses = collect($pantalla->viewData('meses'))->keyBy('mes');
        $this->assertCount(12, $meses);
        $this->assertSame(
            ['mes' => 11, 'nombre' => 'Noviembre', 'ingreso' => 500.0, 'egreso' => 3008.0, 'total' => -2508.0, 'garantias' => 10000.0, 'cancelados' => 30000.0, 'renglones' => 4],
            $meses[11],
        );
        $this->assertSame([400.0, 4.0, 396.0, 6500.0, 0.0], array_values(array_intersect_key($meses[12], array_flip(['ingreso', 'egreso', 'total', 'garantias', 'cancelados']))));
        $this->assertSame([0.0, 0.0, 0], [$meses[1]['ingreso'], $meses[1]['egreso'], $meses[1]['renglones']]);

        $this->get(route('legal.apertura', ['anio' => 2026]))
            ->assertOk()
            ->assertSee('ÁREA LEGAL · BALANCE DE CAJA')
            ->assertSee('-2,508.00')
            ->assertSee('16,500.00');
    }

    public function test_el_arqueo_compara_la_caja_chica_con_la_utilidad_acumulada_del_anio(): void
    {
        $this->movimientosDeDosMeses();
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-01-10', 'ingreso' => 3000]);
        AreaLegalCuentaPorCobrar::factory()->create(['anio' => 2026, 'monto' => 72.52]);
        AreaLegalCuentaPorCobrar::factory()->create(['anio' => 2025, 'monto' => 999]);

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertSet('arqueoFecha', '2026-12-18')
            ->set('arqueoFecha', '2026-12-14')
            ->set('efectivo', '800.40')
            ->set('yape', '30')
            ->set('pendienteEntregar', '14.92')
            ->call('guardarArqueo')
            ->assertHasNoErrors()
            // Caja chica = efectivo + Yape + por cobrar del año; utilidad del año = 3,900 − 3,012 = 888.
            ->assertViewHas('porCobrar', 72.52)
            ->assertViewHas('cajaChica', 902.92)
            ->assertViewHas('diferencia', 14.92);

        $this->assertDatabaseHas('area_legal_arqueos', [
            'anio' => 2026, 'fecha' => '2026-12-14', 'efectivo' => 800.40, 'yape' => 30, 'pendiente_entregar' => 14.92,
            'actualizado_por' => $this->usuario->id,
        ]);

        // Guardarlo otra vez lo actualiza: un arqueo por año.
        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertSet('efectivo', '800.40')
            ->set('efectivo', '900')
            ->call('guardarArqueo');
        $this->assertSame([900.0], AreaLegalArqueo::pluck('efectivo')->map(fn ($monto): float => (float) $monto)->all());

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)->set('arqueoFecha', '14/12/2026')->call('guardarArqueo')->assertHasErrors('arqueoFecha');
    }

    public function test_las_cuentas_por_cobrar_se_agregan_y_se_quitan_dentro_de_su_anio(): void
    {
        $deOtroAnio = AreaLegalCuentaPorCobrar::factory()->create(['anio' => 2025, 'descripcion' => 'Cuenta del año pasado']);

        $pantalla = Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->set('cuentaResponsable', 'Ana P.')
            ->set('cuentaMonto', '400')
            ->call('agregarCuenta')
            ->assertHasErrors('cuentaDescripcion')
            ->set('cuentaDescripcion', 'Faltante de caja de agosto')
            ->set('cuentaFechaMovimiento', '2026-08-04')
            ->set('cuentaFechaPago', '2026-12-31')
            ->call('agregarCuenta')
            ->assertHasNoErrors()
            ->assertSet('cuentaDescripcion', '')
            ->assertSee('Faltante de caja de agosto')
            ->assertDontSee('Cuenta del año pasado')
            ->assertViewHas('porCobrar', 400.0);

        $cuenta = AreaLegalCuentaPorCobrar::where('anio', 2026)->sole();
        $this->assertSame(['Ana P.', '2026-08-04', '2026-12-31', 400.0, $this->usuario->id], [
            $cuenta->responsable, $cuenta->fecha_movimiento->toDateString(), $cuenta->fecha_pago->toDateString(), (float) $cuenta->monto, $cuenta->registrado_por,
        ]);

        // Desde 2026 no se puede quitar la de 2025.
        $pantalla->call('eliminarCuenta', $deOtroAnio->id)->assertNotFound();
        $this->assertModelExists($deOtroAnio);

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)->call('eliminarCuenta', $cuenta->id)->assertViewHas('porCobrar', 0.0);
        $this->assertModelMissing($cuenta);
    }

    public function test_sin_el_permiso_de_apertura_no_se_toca_el_arqueo_ni_las_cuentas(): void
    {
        $cuenta = AreaLegalCuentaPorCobrar::factory()->create(['anio' => 2026]);
        $this->actingAs($this->usuarioCon('legal.ingresos', 'legal.egresos'));

        $this->get(route('legal.apertura'))->assertForbidden();
        Livewire::test(Apertura::class)->set('arqueoFecha', '2026-12-14')->set('efectivo', '100')->call('guardarArqueo')->assertForbidden();
        Livewire::test(Apertura::class)->set('cuentaResponsable', 'Ana P.')->set('cuentaDescripcion', 'Error')->set('cuentaMonto', '10')->call('agregarCuenta')->assertForbidden();
        Livewire::test(Apertura::class)->call('eliminarCuenta', $cuenta->id)->assertForbidden();

        $this->assertDatabaseCount('area_legal_arqueos', 0);
        $this->assertSame([$cuenta->id], AreaLegalCuentaPorCobrar::pluck('id')->all());
    }

    public function test_el_excel_del_mes_trae_los_tres_bloques_con_sus_totales_y_la_utilidad(): void
    {
        $this->movimientosDeDosMeses();

        $respuesta = $this->get(route('legal.excel', ['anio' => 2026, 'mes' => 11]))->assertOk()
            ->assertDownload('area-legal-2026-11.xlsx');
        $filas = IOFactory::load($respuesta->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
        $porRotulo = fn (string $rotulo): array => array_values(array_filter($filas, fn (array $fila): bool => $fila[0] === $rotulo));

        $this->assertSame('BALANCE DEL ÁREA LEGAL - MES DE NOVIEMBRE 2026', $filas[0][0]);
        // Un «Total» por bloque (varios, constituciones, cancelaciones): préstamo, ingreso y egreso SIGM / Notaría / Otros.
        $this->assertSame(
            [[0, 100, 0, 0, 3000], [10000, 400, 4, 0, 0], [30000, 0, 4, 0, 0]],
            array_map(fn (array $fila): array => [(int) $fila[10], (int) $fila[11], (int) $fila[13], (int) $fila[14], (int) $fila[15]], $porRotulo('Total')),
        );
        $this->assertSame([500.0, 3008.0, -2508.0], [
            (float) $porRotulo('Total ingreso')[0][11], (float) $porRotulo('Total egreso')[0][11], (float) $porRotulo('Utilidad')[0][11],
        ]);
    }

    public function test_el_excel_lo_baja_quien_tiene_alguna_de_las_tres_pantallas_y_pide_un_mes_valido(): void
    {
        $this->get(route('legal.excel', ['anio' => 2026, 'mes' => 13]))->assertSessionHasErrors('mes');
        $this->get(route('legal.excel'))->assertSessionHasErrors(['anio', 'mes']);

        foreach (['legal.ingresos', 'legal.egresos'] as $permiso) {
            $this->actingAs($this->usuarioCon($permiso))->get(route('legal.excel', ['anio' => 2026, 'mes' => 11]))->assertOk();
        }
        $this->actingAs(User::factory()->create(['username' => 'legal-sin-pantallas']))
            ->get(route('legal.excel', ['anio' => 2026, 'mes' => 11]))->assertForbidden();
    }
}
