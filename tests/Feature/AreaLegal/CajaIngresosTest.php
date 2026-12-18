<?php

namespace Tests\Feature\AreaLegal;

use App\Livewire\AreaLegal\Ingresos;
use App\Models\AreaLegalMovimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Área Legal · Ingreso (18/12/2026, Antony: «esa es la caja»): lo cobrado en el mes por la caja propia
 * del área. Las constituciones registradas en Documentos → SIGM salen pendientes y se cobran poniendo
 * solo el monto —que decide la persona— y la forma de pago; los datos del cliente se jalan del sistema.
 */
class CajaIngresosTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 10:00:00');
        $this->usuario = $this->usuarioCon('legal.ingresos');
        $this->actingAs($this->usuario);
    }

    public function test_la_pantalla_lista_lo_cobrado_en_el_mes_con_su_total_por_forma_de_pago(): void
    {
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-11-03', 'descripcion' => 'Trámite municipal', 'ingreso' => 400]);
        AreaLegalMovimiento::factory()->constitucion(300)->create(['fecha' => '2026-11-04', 'forma_pago' => 'Cta. BCP']);
        AreaLegalMovimiento::factory()->gasto(3000)->create(['fecha' => '2026-11-30', 'descripcion' => 'Sueldo de noviembre']);
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-10-30', 'descripcion' => 'Asesoría de octubre', 'ingreso' => 999]);

        $this->get(route('legal.ingresos', ['anio' => 2026, 'mes' => 11]))
            ->assertOk()
            ->assertSee('Trámite municipal')
            ->assertSee(AreaLegalMovimiento::DESCRIPCION_CONSTITUCION)
            ->assertDontSee('Sueldo de noviembre')
            ->assertDontSee('Asesoría de octubre');

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Ingresos::class)
            ->assertViewHas('total', 700.0)
            ->assertViewHas('porFormaDePago', ['Cta. BCP' => 300.0, 'Efectivo' => 400.0]);
    }

    public function test_registrar_un_ingreso_deja_el_renglon_con_quien_lo_anoto_en_el_mes_de_su_fecha(): void
    {
        Livewire::test(Ingresos::class)
            ->call('nuevo')
            ->assertSet('formularioAbierto', true)
            ->assertSet('fecha', '2026-11-20')
            ->set('fecha', '2026-10-28')
            ->set('descripcion', 'Trámite de regularización de taxi')
            ->set('placa', 'leg333')
            ->set('clienteNombre', 'Pérez Prueba Juan')
            ->set('ingreso', '150')
            ->set('formaPago', 'Efectivo')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('formularioAbierto', false)
            // El renglón es de octubre: la pantalla pasa a ese mes para dejarlo a la vista.
            ->assertSet('mes', '10')
            ->assertSee('Trámite de regularización de taxi');

        $this->assertDatabaseHas('area_legal_movimientos', [
            'descripcion' => 'Trámite de regularización de taxi', 'fecha' => '2026-10-28', 'periodo' => '2026-10-01',
            'tipo' => 'varios', 'placa' => 'LEG333', 'ingreso' => 150, 'forma_pago' => 'Efectivo', 'egreso_sigm' => 0,
            'usuario' => $this->usuario->username, 'registrado_por' => $this->usuario->id, 'origen' => 'manual',
        ]);
    }

    public function test_un_cobro_pide_su_forma_de_pago_y_un_renglon_pide_algun_monto(): void
    {
        Livewire::test(Ingresos::class)
            ->call('nuevo')
            ->set('descripcion', 'Asesoría')
            ->set('ingreso', '100')
            ->call('guardar')
            ->assertHasErrors('formaPago')
            ->set('ingreso', '')
            ->call('guardar')
            ->assertHasErrors('ingreso')
            ->set('descripcion', '')
            ->set('ingreso', '100')
            ->set('formaPago', 'Yape')
            ->call('guardar')
            ->assertHasErrors(['descripcion', 'formaPago']);

        $this->assertDatabaseCount('area_legal_movimientos', 0);
    }

    public function test_el_buscador_jala_del_sistema_los_datos_del_prestamo_sin_tocarlo(): void
    {
        $credito = $this->prestamo('9921', 'LEG-111');
        $this->constitucionEnElSigm($credito, '2026-000111');
        $antes = [$credito->fresh()->getAttributes(), $credito->client->fresh()->getAttributes()];

        foreach (['quispe rosa', 'leg111', '9921', (string) $credito->id] as $texto) {
            $pantalla = Livewire::test(Ingresos::class)->call('nuevo')->set('textoCliente', $texto)->call('buscarClientes');
            $this->assertSame([$credito->id], array_column($pantalla->get('opcionesCliente'), 'credito'), "buscar «{$texto}»");
        }

        $pantalla->call('elegirPrestamo', $credito->id)
            ->assertSet('creditoId', $credito->id)
            ->assertSet('clienteId', $credito->client_id)
            ->assertSet('expediente', '9921')
            ->assertSet('codigo', (string) $credito->id)
            ->assertSet('clienteNombre', 'QUISPE MAMANI ROSA LINDA')
            ->assertSet('placa', 'LEG-111')
            ->assertSet('montoPrestamo', '5000.00')
            ->assertSet('sigmConstitucion', '2026-000111')
            ->assertSet('opcionesCliente', []);

        $pantalla->set('textoCliente', 'nadie con este nombre')->call('buscarClientes')->assertSee('Sin coincidencias');
        $this->assertSame($antes, [$credito->fresh()->getAttributes(), $credito->client->fresh()->getAttributes()]);
    }

    public function test_la_constitucion_registrada_en_el_sigm_sale_pendiente_y_se_cobra_con_el_monto_que_decide_la_persona(): void
    {
        $credito = $this->prestamo('9921', 'LEG111');
        $aviso = $this->constitucionEnElSigm($credito, '2026-000111', '2026-11-02');
        $this->constitucionEnElSigm($this->prestamo('9922', 'LEG222'), '2026-800001', '2026-10-15');

        $pantalla = Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Ingresos::class)
            ->assertSee('Constituciones SIGM por cobrar en Noviembre 2026 (1)')
            ->assertSee('2026-000111')
            ->assertDontSee('2026-800001');

        // Sin monto, o con un cobro sin forma de pago, no se registra nada.
        $pantalla->call('cobrarConstitucion', $aviso->id, '', 'Efectivo')->call('cobrarConstitucion', $aviso->id, '300', '');
        $this->assertDatabaseCount('area_legal_movimientos', 0);

        $pantalla->call('cobrarConstitucion', $aviso->id, '300', 'Cta. BCP')
            ->assertDontSee('Constituciones SIGM por cobrar');

        $this->assertDatabaseHas('area_legal_movimientos', [
            'tipo' => 'constitucion', 'fecha' => '2026-11-02', 'periodo' => '2026-11-01',
            'descripcion' => AreaLegalMovimiento::DESCRIPCION_CONSTITUCION, 'sigm_constitucion' => '2026-000111',
            'client_id' => $credito->client_id, 'credit_id' => $credito->id, 'expediente' => '9921', 'codigo' => (string) $credito->id,
            'cliente_nombre' => 'QUISPE MAMANI ROSA LINDA', 'placa' => 'LEG111', 'monto_prestamo' => 5000,
            'ingreso' => 300, 'forma_pago' => 'Cta. BCP', 'egreso_sigm' => 4, 'sigm_aviso_id' => $aviso->id,
            'usuario' => $this->usuario->username, 'origen' => 'sigm',
        ]);

        // Cobrarla otra vez no duplica el renglón.
        $pantalla->call('cobrarConstitucion', $aviso->id, '300', 'Cta. BCP');
        $this->assertDatabaseCount('area_legal_movimientos', 1);
    }

    public function test_una_constitucion_escrita_a_mano_con_su_formulario_deja_de_salir_pendiente(): void
    {
        $aviso = $this->constitucionEnElSigm($this->prestamo(), '2026-000111', '2026-11-02');

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Ingresos::class)
            ->call('nuevo', 'constitucion')
            ->assertSet('descripcion', AreaLegalMovimiento::DESCRIPCION_CONSTITUCION)
            ->assertSet('egresoSigm', '4.00')
            ->set('fecha', '2026-11-02')
            ->set('sigmConstitucion', '2026-000111')
            ->set('ingreso', '400')
            ->set('formaPago', 'Efectivo')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertDontSee('Constituciones SIGM por cobrar');

        $this->assertSame($aviso->id, AreaLegalMovimiento::sole()->sigm_aviso_id);
    }

    public function test_sin_el_permiso_de_ingreso_no_se_registra_no_se_cobra_ni_se_elimina(): void
    {
        $renglon = AreaLegalMovimiento::factory()->create(['fecha' => '2026-11-03']);
        $aviso = $this->constitucionEnElSigm($this->prestamo());
        $this->actingAs($this->usuarioCon('legal.egresos'));

        $this->get(route('legal.ingresos'))->assertForbidden();
        Livewire::test(Ingresos::class)->call('nuevo')->assertForbidden();
        Livewire::test(Ingresos::class)->call('editar', $renglon->id)->assertForbidden();
        Livewire::test(Ingresos::class)->set('descripcion', 'Asesoría')->set('fecha', '2026-11-03')->set('ingreso', '10')->set('formaPago', 'Efectivo')->call('guardar')->assertForbidden();
        Livewire::test(Ingresos::class)->call('eliminar', $renglon->id)->assertForbidden();
        Livewire::test(Ingresos::class)->call('cobrarConstitucion', $aviso->id, '400', 'Efectivo')->assertForbidden();

        $this->assertSame([$renglon->id], AreaLegalMovimiento::pluck('id')->all());
    }
}
