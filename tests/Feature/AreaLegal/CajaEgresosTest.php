<?php

namespace Tests\Feature\AreaLegal;

use App\Livewire\AreaLegal\Egresos;
use App\Livewire\AreaLegal\Ingresos;
use App\Models\AreaLegalMovimiento;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Área Legal · Egreso (18/12/2026, Antony: «esa es la caja»): lo gastado en el mes por la caja propia
 * del área en sus tres rubros —SIGM, Notaría y Otros—. La tasa del SIGM de una constitución va en el
 * mismo renglón que su cobro; la cancelación SIGM es un renglón que solo trae su tasa.
 */
class CajaEgresosTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 10:00:00');
        $this->usuario = $this->usuarioCon('legal.egresos');
        $this->actingAs($this->usuario);
    }

    public function test_la_pantalla_lista_lo_gastado_en_el_mes_con_el_total_de_cada_rubro(): void
    {
        AreaLegalMovimiento::factory()->constitucion(400)->create(['fecha' => '2026-11-02']);
        AreaLegalMovimiento::factory()->cancelacion()->create(['fecha' => '2026-11-03', 'sigm_cancelacion' => '2026-000333']);
        AreaLegalMovimiento::factory()->gasto(3000)->create(['fecha' => '2026-11-30', 'descripcion' => 'Sueldo de noviembre']);
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-11-05', 'descripcion' => 'Legalización de firmas', 'ingreso' => 80, 'egreso_notaria' => 35.5]);
        AreaLegalMovimiento::factory()->create(['fecha' => '2026-11-06', 'descripcion' => 'Asesoría sin gasto']);
        AreaLegalMovimiento::factory()->gasto(999)->create(['fecha' => '2026-12-01', 'descripcion' => 'Gasto de diciembre']);

        $this->get(route('legal.egresos', ['anio' => 2026, 'mes' => 11]))
            ->assertOk()
            ->assertSee('Sueldo de noviembre')
            ->assertSee('canc. 2026-000333')
            ->assertSee('Legalización de firmas')
            ->assertDontSee('Asesoría sin gasto')
            ->assertDontSee('Gasto de diciembre');

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)
            ->assertViewHas('totales', ['sigm' => 8.0, 'notaria' => 35.5, 'otros' => 3000.0])
            ->assertViewHas('total', 3043.5);
    }

    public function test_la_cancelacion_sigm_jala_el_prestamo_con_su_formulario_de_constitucion_y_solo_gasta_la_tasa(): void
    {
        $credito = $this->prestamo('9922', 'LEG222', 30000);
        $this->constitucionEnElSigm($credito, '2025-000222', '2025-12-10');

        Livewire::test(Egresos::class)
            ->call('nuevo', 'cancelacion')
            ->assertSet('descripcion', AreaLegalMovimiento::DESCRIPCION_CANCELACION)
            ->assertSet('egresoSigm', '4.00')
            ->call('elegirPrestamo', $credito->id)
            ->assertSet('sigmConstitucion', '2025-000222')
            ->assertSet('placa', 'LEG222')
            ->set('sigmCancelacion', '2026-000333')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSee('canc. 2026-000333');

        $this->assertDatabaseHas('area_legal_movimientos', [
            'tipo' => 'cancelacion', 'fecha' => '2026-11-20', 'periodo' => '2026-11-01', 'descripcion' => AreaLegalMovimiento::DESCRIPCION_CANCELACION,
            'sigm_constitucion' => '2025-000222', 'sigm_cancelacion' => '2026-000333', 'credit_id' => $credito->id,
            'expediente' => '9922', 'monto_prestamo' => 30000, 'ingreso' => 0, 'forma_pago' => null, 'egreso_sigm' => 4,
            // La cancelación no ocupa el registro de constitución: ese sigue libre para su cobro.
            'sigm_aviso_id' => null,
        ]);

        // Sin cobro, el renglón no sale en Ingreso.
        $this->actingAs($this->usuarioCon('legal.ingresos'));
        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Ingresos::class)->assertDontSee(AreaLegalMovimiento::DESCRIPCION_CANCELACION);
    }

    public function test_editar_un_renglon_cambia_sus_montos_y_lo_deja_en_su_mes_salvo_que_cambie_la_fecha(): void
    {
        // Como los 7 renglones del Excel con fecha de otro mes: es de la hoja de junio aunque su fecha diga mayo.
        $renglon = AreaLegalMovimiento::factory()->gasto(50)->create(['fecha' => '2026-05-30', 'periodo' => '2026-06-01', 'descripcion' => 'Copias']);

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 6])->test(Egresos::class)
            ->call('editar', $renglon->id)
            ->assertSet('editando', $renglon->id)
            ->assertSet('egresoOtros', '50.00')
            ->assertSet('fecha', '2026-05-30')
            ->set('egresoOtros', '65.50')
            ->set('egresoNotaria', '20')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('mes', '6');

        $renglon->refresh();
        $this->assertSame(['2026-06-01', 65.5, 20.0], [$renglon->periodo->toDateString(), (float) $renglon->egreso_otros, (float) $renglon->egreso_notaria]);

        Livewire::test(Egresos::class)->call('editar', $renglon->id)->set('fecha', '2026-07-02')->call('guardar')->assertSet('mes', '7');
        $this->assertSame('2026-07-01', $renglon->fresh()->periodo->toDateString());
    }

    public function test_eliminar_un_renglon_lo_quita_y_queda_en_la_auditoria(): void
    {
        $renglon = AreaLegalMovimiento::factory()->gasto(50)->create(['fecha' => '2026-11-10', 'descripcion' => 'Copias']);

        Livewire::test(Egresos::class)->call('editar', $renglon->id)->call('eliminar', $renglon->id)
            ->assertSet('formularioAbierto', false)
            ->assertDontSee('Copias');

        $this->assertModelMissing($renglon);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auditoria', 'event' => 'deleted', 'subject_type' => AreaLegalMovimiento::class,
            'subject_id' => $renglon->id, 'causer_id' => $this->usuario->id, 'module' => 'Caja Área Legal',
        ]);
    }

    public function test_sin_el_permiso_de_egreso_no_se_registra_ni_se_elimina(): void
    {
        $renglon = AreaLegalMovimiento::factory()->gasto(50)->create(['fecha' => '2026-11-10']);
        $this->actingAs($this->usuarioCon('legal.ingresos', 'legal.apertura'));

        $this->get(route('legal.egresos'))->assertForbidden();
        Livewire::test(Egresos::class)->call('nuevo', 'cancelacion')->assertForbidden();
        Livewire::test(Egresos::class)->call('editar', $renglon->id)->assertForbidden();
        Livewire::test(Egresos::class)->call('eliminar', $renglon->id)->assertForbidden();

        $this->assertModelExists($renglon);
    }
}
