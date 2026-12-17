<?php

namespace Tests\Feature;

use App\Livewire\Clients\Documentos;
use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\DocumentoCliente;
use App\Models\Headquarter;
use App\Models\User;
use App\Models\Vehiculo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El wizard por DECISIONES (28/08): "Agregar segundo vehículo", el toggle de
 * bien futuro por vehículo, garantía y destino — y el modelo se resuelve
 * solo (Guía simple §5). El asesor ya no necesita saber que "dos vehículos"
 * se llamaba "a.1.2".
 *
 * Las combinaciones que NO existen en las maestras se corrigen a la más
 * cercana en vez de dejar al asesor trabado: custodia fuerza un bien
 * presente y depósito propio; sin GPS no tiene bienes futuros; el tercero
 * solo donde el catálogo tiene modelo (con GPS y un deudor, cualquier
 * combinación de bienes desde el 18/11; con dos deudores o sin GPS, solo UN
 * bien presente); y en el mixto el vehículo 1 es siempre el futuro.
 */
class ContratoDecisionesTest extends TestCase
{
    use RefreshDatabase;

    private Headquarter $sede;

    private Client $client;

    private Vehiculo $v1;

    private Vehiculo $v2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sede = Headquarter::create(['name' => 'Sede Dec', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['username' => 'decisiones', 'headquarter_id' => $this->sede->id]));

        $this->client = Client::create([
            'expediente' => '9800', 'nombre' => 'JUAN', 'apellido_pat' => 'DECIDE', 'apellido_mat' => 'BIEN',
            'tipo_documento' => 'DNI', 'documento' => '47200001', 'sexo' => 'M',
            'nacionalidad' => 'PERUANO', 'ocupacion' => 'transportista', 'estado_civil' => 'soltero',
            'email' => 'juan.decide@example.com',
            'direccion' => 'AV. UNO', 'distrito' => 'ATE', 'provincia' => 'LIMA', 'departamento' => 'LIMA',
            'headquarter_id' => $this->sede->id, 'status' => 'active',
        ]);

        $credit = Credit::create([
            'client_id' => $this->client->id, 'fecha_prestamo' => '2026-08-25',
            'importe' => 5000, 'cuotas' => 2, 'tipo_planilla' => 1, 'interes' => 10,
            'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $this->sede->id,
        ]);
        foreach ([1, 2] as $i) {
            CreditInstallment::create([
                'credit_id' => $credit->id, 'num_cuota' => $i,
                'fecha_vencimiento' => Carbon::parse('2026-09-01')->addWeeks($i - 1),
                'importe_cuota' => 2500, 'importe_interes' => 100, 'importe_excedente' => 0,
                'importe_aplicado' => 0, 'interes_aplicado' => 0, 'excedente_aplicado' => 0,
                'importe_mora' => 0, 'mora_interes' => 0, 'pagado' => false,
            ]);
        }

        $this->v1 = Vehiculo::create(['client_id' => $this->client->id, 'placa' => 'DEC111', 'marca' => 'TOYOTA', 'modelo' => 'HIACE', 'valor' => 15000]);
        $this->v2 = Vehiculo::create(['client_id' => $this->client->id, 'placa' => 'DEC222', 'marca' => 'NISSAN', 'modelo' => 'URVAN', 'valor' => 12000]);
    }

    /** El modal abierto y con lo que ahora se elige a mano (Trello #146): con GPS y a la cuenta del deudor. */
    private function wizard(): Testable
    {
        return $this->modalRecienAbierto()
            ->set('garantiaContrato', 'gps')
            ->set('destinoContrato', 'propio');
    }

    private function modalRecienAbierto(): Testable
    {
        return Livewire::test(Documentos::class, ['id' => $this->client->id])
            ->call('abrirModalContrato');
    }

    public function test_agregar_y_quitar_el_segundo_vehiculo_resuelve_el_modelo(): void
    {
        $comp = $this->wizard();
        $this->assertSame('a1', $comp->get('modeloContrato'));
        $this->assertCount(1, $comp->get('contratoVehiculos'));

        $comp->call('agregarVehiculoContrato');
        $this->assertSame('a12', $comp->get('modeloContrato'), 'dos presentes = a.1.2, sin elegir nada');
        $this->assertCount(2, $comp->get('contratoVehiculos'));

        $comp->call('quitarVehiculoContrato', 1);
        $this->assertSame('a1', $comp->get('modeloContrato'));
        $this->assertCount(1, $comp->get('contratoVehiculos'));
    }

    public function test_no_se_puede_pasar_de_dos_vehiculos(): void
    {
        $comp = $this->wizard()
            ->call('agregarVehiculoContrato')
            ->call('agregarVehiculoContrato');

        $this->assertCount(2, $comp->get('contratoVehiculos'), 'las maestras admiten máximo dos');
    }

    public function test_el_toggle_de_bien_futuro_resuelve_los_modelos_de_preconstitucion(): void
    {
        $comp = $this->wizard()
            ->set('contratoVehiculos.0.es_futuro', true);
        $this->assertSame('a14', $comp->get('modeloContrato'), 'un futuro = a.1.4');

        $comp->call('agregarVehiculoContrato')
            ->set('contratoVehiculos.1.es_futuro', true);
        $this->assertSame('a13', $comp->get('modeloContrato'), 'dos futuros = a.1.3');
    }

    public function test_en_el_mixto_el_vehiculo_futuro_pasa_a_ser_el_primero(): void
    {
        // El asesor marca como futuro el SEGUNDO: la maestra a.1.5 exige que
        // el vehículo 1 sea el futuro, así que los slots se reordenan.
        $comp = $this->wizard()
            ->set('contratoVehiculos.0.vehiculo_id', $this->v1->id)
            ->call('agregarVehiculoContrato')
            ->set('contratoVehiculos.1.vehiculo_id', $this->v2->id)
            ->set('contratoVehiculos.1.es_futuro', true);

        $this->assertSame('a15', $comp->get('modeloContrato'));
        $slots = $comp->get('contratoVehiculos');
        $this->assertSame($this->v2->id, (int) $slots[0]['vehiculo_id'], 'el futuro quedó como vehículo 1');
        $this->assertTrue((bool) $slots[0]['es_futuro']);
        $this->assertFalse((bool) $slots[1]['es_futuro']);
    }

    public function test_custodia_fuerza_un_bien_presente_y_deposito_propio(): void
    {
        $comp = $this->wizard()
            ->call('agregarVehiculoContrato')
            ->set('contratoVehiculos.0.es_futuro', true)
            ->set('destinoContrato', 'tercero')
            ->set('garantiaContrato', 'custodia');

        $this->assertSame('a16', $comp->get('modeloContrato'), 'c.1: custodia deudor');
        $this->assertCount(1, $comp->get('contratoVehiculos'));
        $this->assertSame('propio', $comp->get('destinoContrato'));
        $this->assertFalse((bool) $comp->get('contratoVehiculos')[0]['es_futuro']);
    }

    public function test_sin_gps_apaga_los_bienes_futuros(): void
    {
        $comp = $this->wizard()
            ->set('contratoVehiculos.0.es_futuro', true)
            ->set('garantiaContrato', 'sin_gps');

        $this->assertSame('b1', $comp->get('modeloContrato'), 'no existe bien futuro sin GPS');
        $this->assertFalse((bool) $comp->get('contratoVehiculos')[0]['es_futuro']);
    }

    /**
     * Trello #140 (18/11): con GPS y un deudor el depósito a tercero ya no se
     * pierde al agregar el segundo vehículo ni al marcar un bien futuro.
     */
    public function test_el_deposito_a_tercero_se_mantiene_con_dos_vehiculos_y_con_bienes_futuros(): void
    {
        $comp = $this->wizard()
            ->set('destinoContrato', 'tercero');
        $this->assertSame('a11', $comp->get('modeloContrato'));

        $comp->call('agregarVehiculoContrato');
        $this->assertSame('tercero', $comp->get('destinoContrato'));
        $this->assertSame('a121', $comp->get('modeloContrato'), 'dos presentes a tercero = a.1.2.1');

        $comp->set('contratoVehiculos.0.es_futuro', true);
        $this->assertSame('a151', $comp->get('modeloContrato'), 'futuro y presente a tercero = a.1.5.1');

        $comp->set('contratoVehiculos.1.es_futuro', true);
        $this->assertSame('a131', $comp->get('modeloContrato'), 'dos futuros a tercero = a.1.3.1');

        $comp->call('quitarVehiculoContrato', 1);
        $this->assertSame('a141', $comp->get('modeloContrato'), 'un futuro a tercero = a.1.4.1');
        $this->assertSame('tercero', $comp->get('destinoContrato'));
    }

    public function test_la_deudora_resuelve_el_tercero_de_la_serie_a2(): void
    {
        $this->client->update(['sexo' => 'F']);

        $comp = $this->wizard()
            ->set('destinoContrato', 'tercero')
            ->call('agregarVehiculoContrato');
        $this->assertSame('a221', $comp->get('modeloContrato'));

        $comp->set('contratoVehiculos.0.es_futuro', true);
        $this->assertSame('a251', $comp->get('modeloContrato'));
    }

    /** Donde el área no tiene maestra, el destino se corrige solo, como antes. */
    public function test_el_tercero_vuelve_a_propio_sin_gps_con_dos_vehiculos(): void
    {
        $comp = $this->wizard()
            ->set('garantiaContrato', 'sin_gps')
            ->set('destinoContrato', 'tercero');
        $this->assertSame('b11', $comp->get('modeloContrato'));

        $comp->call('agregarVehiculoContrato');
        $this->assertSame('propio', $comp->get('destinoContrato'));
        $this->assertSame('b12', $comp->get('modeloContrato'));
    }

    public function test_el_tercero_vuelve_a_propio_con_codeudor_y_dos_vehiculos(): void
    {
        $codeudor = Client::create([
            'expediente' => '9802', 'nombre' => 'ANA', 'apellido_pat' => 'CODEUDORA', 'apellido_mat' => 'Y',
            'tipo_documento' => 'DNI', 'documento' => '47200003', 'sexo' => 'F',
            'headquarter_id' => $this->sede->id, 'status' => 'active',
        ]);

        $comp = $this->wizard()
            ->call('seleccionarCodeudorContrato', $codeudor->id)
            ->set('destinoContrato', 'tercero');
        $this->assertSame('a31', $comp->get('modeloContrato'));

        $comp->call('agregarVehiculoContrato');
        $this->assertSame('propio', $comp->get('destinoContrato'));
        $this->assertSame('a32', $comp->get('modeloContrato'));
    }

    public function test_la_deudora_resuelve_la_serie_a2(): void
    {
        $this->client->update(['sexo' => 'F']);

        $comp = $this->wizard();
        $this->assertSame('a2', $comp->get('modeloContrato'));

        $comp->call('agregarVehiculoContrato');
        $this->assertSame('a22', $comp->get('modeloContrato'));
    }

    public function test_con_codeudor_resuelve_la_serie_a3_y_al_quitarlo_vuelve(): void
    {
        $codeudor = Client::create([
            'expediente' => '9801', 'nombre' => 'MARIA', 'apellido_pat' => 'CODEUDORA', 'apellido_mat' => 'X',
            'tipo_documento' => 'DNI', 'documento' => '47200002', 'sexo' => 'F',
            'headquarter_id' => $this->sede->id, 'status' => 'active',
        ]);

        $comp = $this->wizard()
            ->call('seleccionarCodeudorContrato', $codeudor->id);
        $this->assertSame('a3', $comp->get('modeloContrato'));

        $comp->call('quitarCodeudorContrato');
        $this->assertSame('a1', $comp->get('modeloContrato'));
    }

    // ── Trello #146 (Área Legal, 16/12): garantía y destino ya no vienen puestos ──

    public function test_garantia_y_destino_abren_en_blanco_y_sin_modelo(): void
    {
        $comp = $this->modalRecienAbierto();

        $this->assertSame('', $comp->get('garantiaContrato'));
        $this->assertSame('', $comp->get('destinoContrato'));
        $this->assertSame('', $comp->get('modeloContrato'));
        $comp->assertSeeHtml('<option value="">— Selecciona la garantía —</option>')
            ->assertSeeHtml('<option value="">— Selecciona el destino —</option>')
            ->assertSeeHtml('<option value="tercero">Cuenta de un tercero</option>')
            ->assertSee('Elige la garantía y el destino del depósito para armar el contrato.')
            ->assertDontSee('no corresponde a ningún modelo')
            ->assertDontSee('2 · Crédito y vehículo(s)');
    }

    public function test_el_modelo_se_resuelve_recien_cuando_estan_elegidos_la_garantia_y_el_destino(): void
    {
        $comp = $this->modalRecienAbierto()
            ->set('garantiaContrato', 'gps');
        $this->assertSame('', $comp->get('modeloContrato'), 'falta el destino');
        $comp->assertSee('Elige el destino del depósito para armar el contrato.');

        $comp->set('destinoContrato', 'propio');

        $this->assertSame('a1', $comp->get('modeloContrato'));
        $comp->assertSee('2 · Crédito y vehículo(s)');
    }

    public function test_la_garantia_en_blanco_no_se_toma_por_sin_gps(): void
    {
        $comp = $this->modalRecienAbierto()
            ->set('destinoContrato', 'propio');

        $this->assertSame('', $comp->get('modeloContrato'), 'sin garantía elegida no es el b.1 (sin GPS)');
        $comp->assertSee('Elige la garantía para armar el contrato.');
    }

    public function test_sin_elegir_garantia_y_destino_el_contrato_no_se_emite(): void
    {
        $comp = $this->modalRecienAbierto()
            ->set('contratoVehiculos.0.vehiculo_id', $this->v1->id)
            ->set('bancoDesembolso', 'bcp');

        $comp->call('generarContrato');

        $comp->assertHasErrors(['modeloContrato' => 'required'])
            ->assertSee('Elige la garantía y el destino del depósito.');
        $this->assertDatabaseMissing(DocumentoCliente::class, ['client_id' => $this->client->id, 'tipo' => 'contrato']);
    }

    /** En custodia el destino lo pone el sistema (solo existe al deudor): al salir de ella se vuelve a elegir. */
    public function test_al_salir_de_la_custodia_el_destino_vuelve_a_quedar_en_blanco(): void
    {
        $comp = $this->modalRecienAbierto()
            ->set('garantiaContrato', 'custodia');
        $this->assertSame('propio', $comp->get('destinoContrato'));
        $this->assertSame('a16', $comp->get('modeloContrato'));

        $comp->set('garantiaContrato', 'gps');

        $this->assertSame('', $comp->get('destinoContrato'));
        $this->assertSame('', $comp->get('modeloContrato'));
    }
}
