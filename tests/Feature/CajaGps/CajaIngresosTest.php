<?php

namespace Tests\Feature\CajaGps;

use App\Livewire\CajaGps\Ingresos;
use App\Models\CajaGpsMovimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\AreaLegal\ConDatosDelSistema;
use Tests\TestCase;

/**
 * GPS · Ingreso (18/12/2026, Antony: «este es su Excel»): lo cobrado en el mes por la caja propia del
 * GPS —el equipo con su recarga, la recarga sola—, con su forma de pago. Los datos del cliente se
 * jalan del sistema, que solo se lee.
 */
class CajaIngresosTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 10:00:00');
        $this->usuario = $this->usuarioCon('gps.ingresos');
        $this->actingAs($this->usuario);
    }

    public function test_la_pantalla_lista_lo_cobrado_en_el_mes_con_su_total_por_forma_de_pago(): void
    {
        CajaGpsMovimiento::factory()->create(['fecha' => '2026-11-02', 'placa' => 'GPS111']);
        CajaGpsMovimiento::factory()->equipo(400, 50)->create(['fecha' => '2026-11-03', 'placa' => 'GPS222', 'forma_pago' => 'Cta. BCP']);
        CajaGpsMovimiento::factory()->gasto(86)->create(['fecha' => '2026-11-04', 'descripcion' => 'Pasaje de instalación']);
        CajaGpsMovimiento::factory()->create(['fecha' => '2026-12-01', 'placa' => 'GPS333']);

        $this->get(route('gps.ingresos', ['anio' => 2026, 'mes' => 11]))
            ->assertOk()
            ->assertSee('GPS111')
            ->assertSee('GPS222')
            ->assertDontSee('Pasaje de instalación')
            ->assertDontSee('GPS333');

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Ingresos::class)
            ->assertViewHas('total', 560.0)
            ->assertViewHas('porFormaDePago', ['Cta. BCP' => 400.0, 'Efectivo' => 160.0])
            ->set('buscar', 'gps222')
            ->assertViewHas('total', 400.0);
    }

    public function test_registrar_un_ingreso_deja_el_renglon_con_quien_lo_anoto_en_el_mes_de_su_fecha(): void
    {
        Livewire::test(Ingresos::class)
            ->call('nuevo')
            ->assertSet('formularioAbierto', true)
            ->assertSet('fecha', '2026-11-20')
            ->set('fecha', '2026-10-28')
            ->set('descripcion', 'Equipo y Recarga')
            ->set('placa', 'gps111')
            ->set('clienteNombre', 'Pérez Prueba Juan')
            ->set('ingreso', '400')
            ->set('formaPago', 'Efectivo')
            ->set('egresoRuhavik', '50')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('formularioAbierto', false)
            // El renglón es de octubre: la pantalla pasa a ese mes para dejarlo a la vista.
            ->assertSet('mes', '10')
            ->assertSee('Pérez Prueba Juan');

        $this->assertDatabaseHas('caja_gps_movimientos', [
            'descripcion' => 'Equipo y Recarga', 'fecha' => '2026-10-28', 'periodo' => '2026-10-01', 'placa' => 'GPS111',
            'ingreso' => 400, 'forma_pago' => 'Efectivo', 'egreso_ruhavik' => 50, 'egreso_penalidad' => 0,
            'usuario' => $this->usuario->username, 'registrado_por' => $this->usuario->id, 'origen' => 'manual',
        ]);
    }

    public function test_un_cobro_pide_su_forma_de_pago_y_un_renglon_pide_algun_monto(): void
    {
        Livewire::test(Ingresos::class)
            ->call('nuevo')
            ->set('descripcion', 'Recarga')
            ->set('ingreso', '160')
            ->call('guardar')
            ->assertHasErrors('formaPago')
            ->set('ingreso', '')
            ->call('guardar')
            ->assertHasErrors('ingreso')
            ->set('descripcion', '')
            ->set('ingreso', '160')
            ->set('formaPago', 'Yape')
            ->call('guardar')
            ->assertHasErrors(['descripcion', 'formaPago']);

        $this->assertDatabaseCount('caja_gps_movimientos', 0);
    }

    public function test_el_buscador_jala_del_sistema_los_datos_del_prestamo_sin_tocarlo(): void
    {
        $credito = $this->prestamo('9921', 'GPS-111');
        $antes = [$credito->fresh()->getAttributes(), $credito->client->fresh()->getAttributes()];

        foreach (['quispe rosa', 'gps111', '9921', (string) $credito->id] as $texto) {
            $pantalla = Livewire::test(Ingresos::class)->call('nuevo')->set('textoCliente', $texto)->call('buscarClientes');
            $this->assertSame([$credito->id], array_column($pantalla->get('opcionesCliente'), 'credito'), "buscar «{$texto}»");
        }

        $pantalla->call('elegirPrestamo', $credito->id)
            ->assertSet('creditoId', $credito->id)
            ->assertSet('clienteId', $credito->client_id)
            ->assertSet('expediente', '9921')
            ->assertSet('codigo', (string) $credito->id)
            ->assertSet('clienteNombre', 'QUISPE MAMANI ROSA LINDA')
            ->assertSet('placa', 'GPS-111')
            ->assertSet('montoPrestamo', '5000.00')
            ->assertSet('opcionesCliente', [])
            ->set('descripcion', 'Recarga')
            ->set('ingreso', '160')
            ->set('formaPago', 'Efectivo')
            ->call('guardar')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('caja_gps_movimientos', [
            'client_id' => $credito->client_id, 'credit_id' => $credito->id, 'expediente' => '9921', 'placa' => 'GPS-111', 'monto_prestamo' => 5000,
        ]);
        // Soltar el enlace deja lo escrito en el renglón.
        Livewire::test(Ingresos::class)->call('editar', CajaGpsMovimiento::sole()->id)->call('soltarCliente')->call('guardar');
        $this->assertSame([null, null, '9921'], [CajaGpsMovimiento::sole()->client_id, CajaGpsMovimiento::sole()->credit_id, CajaGpsMovimiento::sole()->expediente]);

        $pantalla->set('textoCliente', 'nadie con este nombre')->call('buscarClientes')->assertSet('sinCoincidencias', true);
        $this->assertSame($antes, [$credito->fresh()->getAttributes(), $credito->client->fresh()->getAttributes()]);
    }

    public function test_sin_el_permiso_de_ingreso_no_se_registra_ni_se_elimina(): void
    {
        $renglon = CajaGpsMovimiento::factory()->create(['fecha' => '2026-11-03']);
        // Ni el permiso de Egreso del GPS ni el de Ingreso del Área Legal sirven aquí.
        $this->actingAs($this->usuarioCon('gps.egresos', 'legal.ingresos'));

        $this->get(route('gps.ingresos'))->assertForbidden();
        Livewire::test(Ingresos::class)->call('nuevo')->assertForbidden();
        Livewire::test(Ingresos::class)->call('editar', $renglon->id)->assertForbidden();
        Livewire::test(Ingresos::class)->set('descripcion', 'Recarga')->set('fecha', '2026-11-03')->set('ingreso', '10')->set('formaPago', 'Efectivo')->call('guardar')->assertForbidden();
        Livewire::test(Ingresos::class)->call('eliminar', $renglon->id)->assertForbidden();

        $this->assertSame([$renglon->id], CajaGpsMovimiento::pluck('id')->all());
    }
}
