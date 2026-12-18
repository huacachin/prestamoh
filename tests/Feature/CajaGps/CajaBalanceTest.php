<?php

namespace Tests\Feature\CajaGps;

use App\Livewire\CajaGps\Apertura;
use App\Models\CajaGpsArqueo;
use App\Models\CajaGpsCuentaPorCobrar;
use App\Models\CajaGpsEntrega;
use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\AreaLegal\ConDatosDelSistema;
use Tests\TestCase;

/**
 * GPS · Apertura de Caja (18/12/2026): el balance del año de la caja propia del GPS, como la hoja
 * «Balance» del Excel que se llevaba a mano. Por mes, lo cobrado y lo gastado en Ruhavik (con las
 * penalidades) y en recargas de SIM; debajo, el arqueo de caja chica, las entregas de efectivo —que
 * dan el saldo disponible— y las cuentas por cobrar.
 */
class CajaBalanceTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00');
        $this->usuario = $this->usuarioCon('gps.apertura');
        $this->actingAs($this->usuario);
    }

    /**
     * Noviembre: cobra 560, gasta 166 en Ruhavik (con 30 de penalidad) y 15 en recargas; diciembre:
     * cobra 160 y recarga 5. Y un renglón y una recarga de 2025 que no cuentan.
     */
    private function movimientosDeDosMeses(): void
    {
        CajaGpsMovimiento::factory()->create(['fecha' => '2026-11-02', 'placa' => 'GPS111']);
        CajaGpsMovimiento::factory()->equipo(400, 50)->create(['fecha' => '2026-11-03', 'placa' => 'GPS222']);
        CajaGpsMovimiento::factory()->gasto(86)->create(['fecha' => '2026-11-04']);
        CajaGpsMovimiento::factory()->gasto(0)->create(['fecha' => '2026-11-05', 'egreso_penalidad' => 30]);
        CajaGpsMovimiento::factory()->create(['fecha' => '2026-12-10', 'placa' => 'GPS333']);
        CajaGpsMovimiento::factory()->create(['fecha' => '2025-12-10', 'ingreso' => 999]);

        $equipo = CajaGpsEquipo::factory()->create(['placa' => 'GPS111']);
        $otro = CajaGpsEquipo::factory()->finDeMes()->create(['placa' => 'GPS222']);
        // Sus recargas no salen de esta caja: no entran al balance.
        $ajeno = CajaGpsEquipo::factory()->fueraDeLaCaja()->create(['placa' => 'GPS444']);
        foreach ([[$equipo, '2026-11-01', 5], [$otro, '2026-11-01', 10], [$ajeno, '2026-11-01', 5], [$equipo, '2026-12-01', 5], [$equipo, '2025-12-01', 5]] as [$deQuien, $periodo, $monto]) {
            CajaGpsRecarga::create(['equipo_id' => $deQuien->id, 'periodo' => $periodo, 'monto' => $monto]);
        }
    }

    public function test_el_balance_suma_cada_mes_del_anio_lo_cobrado_y_lo_gastado_en_ruhavik_y_en_recargas(): void
    {
        $this->movimientosDeDosMeses();

        $pantalla = Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertViewHas('totales', ['ingreso' => 720.0, 'ruhavik' => 166.0, 'recarga' => 20.0, 'total' => 534.0]);

        $meses = collect($pantalla->viewData('meses'))->keyBy('mes');
        $this->assertCount(12, $meses);
        $this->assertSame(
            ['mes' => 11, 'nombre' => 'Noviembre', 'ingreso' => 560.0, 'ruhavik' => 166.0, 'recarga' => 15.0, 'total' => 379.0, 'renglones' => 4],
            $meses[11],
        );
        $this->assertSame([160.0, 0.0, 5.0, 155.0], array_values(array_intersect_key($meses[12], array_flip(['ingreso', 'ruhavik', 'recarga', 'total']))));
        $this->assertSame([0.0, 0.0, 0.0, 0.0], array_values(array_intersect_key($meses[1], array_flip(['ingreso', 'ruhavik', 'recarga', 'total']))));

        $this->get(route('gps.apertura', ['anio' => 2026]))
            ->assertOk()
            ->assertSee('GPS · BALANCE DE CAJA')
            ->assertSee('379.00')
            ->assertSee('534.00');
    }

    public function test_el_arqueo_compara_la_caja_chica_con_la_utilidad_y_las_entregas_dan_el_saldo_disponible(): void
    {
        $this->movimientosDeDosMeses();
        CajaGpsCuentaPorCobrar::factory()->create(['anio' => 2026, 'monto' => 40]);
        CajaGpsCuentaPorCobrar::factory()->create(['anio' => 2025, 'monto' => 999]);
        CajaGpsEntrega::create(['anio' => 2026, 'fecha' => '2026-06-01', 'entregado_a' => 'Luis Q.', 'monto' => 300]);
        CajaGpsEntrega::create(['anio' => 2025, 'fecha' => '2025-06-01', 'entregado_a' => 'Luis Q.', 'monto' => 999]);

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertSet('arqueoFecha', '2026-12-18')
            ->set('arqueoFecha', '2026-12-14')
            ->set('efectivo', '450.40')
            ->set('yape', '43.52')
            ->call('guardarArqueo')
            ->assertHasNoErrors()
            // Caja chica = efectivo + Yape + por cobrar del año; utilidad del año = 720 − 166 − 20 = 534.
            ->assertViewHas('porCobrar', 40.0)
            ->assertViewHas('cajaChica', 533.92)
            ->assertViewHas('diferencia', -0.08)
            // Lo entregado en el año se resta de la caja chica.
            ->assertViewHas('entregado', 300.0)
            ->assertViewHas('saldoDisponible', 233.92);

        $this->assertDatabaseHas('caja_gps_arqueos', [
            'anio' => 2026, 'fecha' => '2026-12-14', 'efectivo' => 450.40, 'yape' => 43.52, 'actualizado_por' => $this->usuario->id,
        ]);

        // Guardarlo otra vez lo actualiza: un arqueo por año.
        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->assertSet('efectivo', '450.40')
            ->set('efectivo', '500')
            ->call('guardarArqueo');
        $this->assertSame([500.0], CajaGpsArqueo::pluck('efectivo')->map(fn ($monto): float => (float) $monto)->all());

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)->set('arqueoFecha', '14/12/2026')->call('guardarArqueo')->assertHasErrors('arqueoFecha');
    }

    public function test_las_entregas_de_efectivo_y_las_cuentas_por_cobrar_se_agregan_y_se_quitan_dentro_de_su_anio(): void
    {
        $entregaDeOtroAnio = CajaGpsEntrega::create(['anio' => 2025, 'fecha' => '2025-06-01', 'entregado_a' => 'Entrega del año pasado', 'monto' => 999]);
        $cuentaDeOtroAnio = CajaGpsCuentaPorCobrar::factory()->create(['anio' => 2025, 'descripcion' => 'Cuenta del año pasado']);

        $pantalla = Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->set('entregaMonto', '300')
            ->call('agregarEntrega')
            ->assertHasErrors(['entregaFecha', 'entregaA'])
            ->set('entregaFecha', '2026-06-01')
            ->set('entregaA', 'Luis Q.')
            ->call('agregarEntrega')
            ->assertHasNoErrors()
            ->assertSet('entregaA', '')
            ->assertDontSee('Entrega del año pasado')
            ->assertViewHas('entregado', 300.0)
            ->set('cuentaResponsable', 'Ana P.')
            ->set('cuentaMonto', '40')
            ->call('agregarCuenta')
            ->assertHasErrors('cuentaDescripcion')
            ->set('cuentaDescripcion', 'Faltante de caja de agosto')
            ->set('cuentaFechaMovimiento', '2026-08-04')
            ->call('agregarCuenta')
            ->assertHasNoErrors()
            ->assertSee('Faltante de caja de agosto')
            ->assertDontSee('Cuenta del año pasado')
            ->assertViewHas('porCobrar', 40.0);

        $entrega = CajaGpsEntrega::where('anio', 2026)->sole();
        $this->assertSame(['2026-06-01', 'Luis Q.', 300.0, $this->usuario->id], [$entrega->fecha->toDateString(), $entrega->entregado_a, (float) $entrega->monto, $entrega->registrado_por]);
        $cuenta = CajaGpsCuentaPorCobrar::where('anio', 2026)->sole();
        $this->assertSame(['Ana P.', '2026-08-04', 40.0, $this->usuario->id], [$cuenta->responsable, $cuenta->fecha_movimiento->toDateString(), (float) $cuenta->monto, $cuenta->registrado_por]);

        // Desde 2026 no se pueden quitar las de 2025.
        $pantalla->call('eliminarEntrega', $entregaDeOtroAnio->id)->assertNotFound();
        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)->call('eliminarCuenta', $cuentaDeOtroAnio->id)->assertNotFound();
        $this->assertModelExists($entregaDeOtroAnio);
        $this->assertModelExists($cuentaDeOtroAnio);

        Livewire::withQueryParams(['anio' => 2026])->test(Apertura::class)
            ->call('eliminarEntrega', $entrega->id)
            ->call('eliminarCuenta', $cuenta->id)
            ->assertViewHas('entregado', 0.0)
            ->assertViewHas('porCobrar', 0.0);
        $this->assertModelMissing($entrega);
        $this->assertModelMissing($cuenta);
    }

    public function test_sin_el_permiso_de_apertura_no_se_toca_el_arqueo_las_entregas_ni_las_cuentas(): void
    {
        $cuenta = CajaGpsCuentaPorCobrar::factory()->create(['anio' => 2026]);
        $entrega = CajaGpsEntrega::create(['anio' => 2026, 'fecha' => '2026-06-01', 'entregado_a' => 'Luis Q.', 'monto' => 300]);
        $this->actingAs($this->usuarioCon('gps.ingresos', 'gps.egresos', 'legal.apertura'));

        $this->get(route('gps.apertura'))->assertForbidden();
        Livewire::test(Apertura::class)->set('arqueoFecha', '2026-12-14')->set('efectivo', '100')->call('guardarArqueo')->assertForbidden();
        Livewire::test(Apertura::class)->set('entregaFecha', '2026-12-14')->set('entregaA', 'Luis Q.')->set('entregaMonto', '10')->call('agregarEntrega')->assertForbidden();
        Livewire::test(Apertura::class)->call('eliminarEntrega', $entrega->id)->assertForbidden();
        Livewire::test(Apertura::class)->set('cuentaResponsable', 'Ana P.')->set('cuentaDescripcion', 'Error')->set('cuentaMonto', '10')->call('agregarCuenta')->assertForbidden();
        Livewire::test(Apertura::class)->call('eliminarCuenta', $cuenta->id)->assertForbidden();

        $this->assertDatabaseCount('caja_gps_arqueos', 0);
        $this->assertSame([$cuenta->id], CajaGpsCuentaPorCobrar::pluck('id')->all());
        $this->assertSame([$entrega->id], CajaGpsEntrega::pluck('id')->all());
    }

    public function test_el_excel_del_mes_trae_los_renglones_las_recargas_y_la_utilidad(): void
    {
        $this->movimientosDeDosMeses();

        $respuesta = $this->get(route('gps.excel', ['anio' => 2026, 'mes' => 11]))->assertOk()
            ->assertDownload('gps-2026-11.xlsx');
        $filas = IOFactory::load($respuesta->getFile()->getPathname())->getActiveSheet()->toArray(null, true, false);
        $porRotulo = fn (string $rotulo): array => array_values(array_filter($filas, fn (array $fila): bool => $fila[0] === $rotulo));

        $this->assertSame('BALANCE DE GPS - MES DE NOVIEMBRE 2026', $filas[0][0]);
        // Dos «Total»: el de los renglones (ingreso, Ruhavik, Penalidad) y el de las recargas que salen de la caja.
        $totales = $porRotulo('Total');
        $this->assertSame([560.0, 136.0, 30.0], [(float) $totales[0][9], (float) $totales[0][11], (float) $totales[0][12]]);
        $this->assertSame(15.0, (float) $totales[1][9]);
        $this->assertSame(['GPS111', 'GPS222'], array_values(array_filter(array_column(array_slice($filas, array_search(['RECARGAS DE SIM'], array_map(fn (array $fila): array => array_values(array_filter($fila)), $filas), true)), 3), fn ($placa): bool => is_string($placa) && str_starts_with($placa, 'GPS'))));
        $this->assertSame([560.0, 181.0, 379.0], [
            (float) $porRotulo('Total ingreso')[0][9], (float) $porRotulo('Total egreso')[0][9], (float) $porRotulo('Utilidad')[0][9],
        ]);
    }

    public function test_el_excel_lo_baja_quien_tiene_alguna_de_las_tres_pantallas_y_pide_un_mes_valido(): void
    {
        $this->get(route('gps.excel', ['anio' => 2026, 'mes' => 13]))->assertSessionHasErrors('mes');
        $this->get(route('gps.excel'))->assertSessionHasErrors(['anio', 'mes']);

        foreach (['gps.ingresos', 'gps.egresos'] as $permiso) {
            $this->actingAs($this->usuarioCon($permiso))->get(route('gps.excel', ['anio' => 2026, 'mes' => 11]))->assertOk();
        }
        // Las pantallas del Área Legal no bajan el Excel del GPS.
        $this->actingAs($this->usuarioCon('legal.ingresos', 'legal.egresos', 'legal.apertura'))
            ->get(route('gps.excel', ['anio' => 2026, 'mes' => 11]))->assertForbidden();
    }
}
