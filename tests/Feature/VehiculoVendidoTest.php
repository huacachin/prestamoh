<?php

namespace Tests\Feature;

use App\Livewire\Clients\Vehiculos;
use App\Models\Client;
use App\Models\Credit;
use App\Models\User;
use App\Models\Vehiculo;
use App\Support\PlacaRegistrada;
use App\Support\RutaExpediente;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Vehículo vendido (04/12/2026, Antony, cliente 1270: vendió su Hiace A3Y709 y el comprador quiere un préstamo
 * con el mismo auto). Cualquiera que edite la ficha lo marca como vendido, con el día de la venta y sin datos
 * del comprador. Queda en la ficha del vendedor como historial, ya no se usa en sus préstamos y la placa queda
 * libre para la ficha del comprador. No se puede si el cliente (o un copropietario del vehículo) tiene un
 * préstamo activo.
 */
class VehiculoVendidoTest extends TestCase
{
    use RefreshDatabase;

    private Client $vendedor;

    private Vehiculo $hiace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-04 10:00:00');
        $this->actingAs(User::factory()->create(['username' => 'editor-venta']));

        $this->vendedor = $this->cliente('1208', 'CESAR', '41000001');
        $this->hiace = $this->vehiculo($this->vendedor, 'A3Y709');
    }

    private function cliente(string $expediente, string $nombre, string $documento): Client
    {
        return Client::create([
            'expediente' => $expediente, 'nombre' => $nombre, 'apellido_pat' => 'CHAGUA', 'apellido_mat' => 'CHAVEZ',
            'tipo_documento' => 'DNI', 'documento' => $documento, 'sexo' => 'M', 'status' => 'active',
        ]);
    }

    private function vehiculo(Client $client, string $placa): Vehiculo
    {
        return Vehiculo::create([
            'client_id' => $client->id, 'placa' => $placa, 'marca' => 'Toyota', 'modelo' => 'Hiace', 'nro_motor' => 'M'.$placa,
            'nro_serie' => 'S'.$placa, 'categoria' => 'M2', 'anio_modelo' => '2010', 'carroceria' => 'Minibús', 'color' => 'Blanco',
            'combustible' => 'Diesel', 'valor' => 15000,
        ]);
    }

    private function credito(Client $client, string $situacion): Credit
    {
        return Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-11-01', 'importe' => 4000, 'cuotas' => 4,
            'tipo_planilla' => 1, 'interes' => 10, 'situacion' => $situacion, 'estado' => 1,
        ]);
    }

    private function venderHiace(string $fecha = '2026-12-03')
    {
        return Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])
            ->call('abrirVenta', $this->hiace->id)
            ->assertSet('fechaVenta', '2026-12-04')
            ->set('fechaVenta', $fecha)
            ->call('confirmarVenta');
    }

    public function test_marcar_como_vendido_libera_la_placa_para_la_ficha_del_comprador(): void
    {
        $this->credito($this->vendedor, 'Cancelado');
        $comprador = $this->cliente('1500', 'MARIO', '41000002');

        // Antes de venderla, el comprador no la puede registrar.
        $this->assertNotNull(PlacaRegistrada::buscar('A3Y-709'));

        $this->venderHiace()->assertHasNoErrors()->assertNotDispatched('errorAlert')
            ->assertSee('marcado como vendido')
            ->assertSee('Vendido el 03/12/2026');

        $this->hiace->refresh();
        $this->assertSame(['vendido', '2026-12-03'], [$this->hiace->estado, $this->hiace->vendido_el->toDateString()]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Marcó como vendido el vehículo A3Y709 (vendido el 03/12/2026)']);

        // La placa queda libre y el comprador la registra en su ficha.
        $this->assertNull(PlacaRegistrada::buscar('A3Y709'));
        Livewire::test(Vehiculos::class, ['id' => $comprador->id])
            ->call('nuevo')
            ->set('placa', 'A3Y709')->set('marca', 'Toyota')->set('modelo', 'Hiace')->set('nro_motor', 'M1')->set('nro_serie', 'S1')
            ->set('categoria', 'M2')->set('anio_modelo', '2010')->set('carroceria', 'Minibús')->set('color', 'Blanco')
            ->set('combustible', 'Diesel')->set('valor', 15000)
            ->call('guardar')
            ->assertHasNoErrors();
        $this->assertSame(1, Vehiculo::where('client_id', $comprador->id)->where('placa', 'A3Y709')->count());
    }

    public function test_el_vendido_ya_no_se_usa_en_los_prestamos_del_vendedor(): void
    {
        $this->venderHiace()->assertHasNoErrors();

        // Ni en la ruta del expediente ni para prendarlo a un préstamo, editarlo o abrir sus copropietarios.
        $this->assertSame([], RutaExpediente::vehiculosDelPrestamo($this->vendedor->id, null)['vehiculos']);
        Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])->call('prendar', $this->hiace->id)->assertNotFound();
        Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])->call('editar', $this->hiace->id)->assertNotFound();

        // En la pestaña: en gris, con "Deshacer venta" y sin "Vendido" ni "Usar en el préstamo".
        $html = Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])->html();
        $this->assertStringContainsString('vehiculo-vendido', $html);
        $this->assertStringContainsString('deshacerVenta('.$this->hiace->id.')', $html);
        $this->assertStringNotContainsString('abrirVenta('.$this->hiace->id.')', $html);
        $this->assertStringNotContainsString('prendar('.$this->hiace->id.')', $html);
    }

    public function test_no_se_puede_vender_si_el_cliente_o_un_copropietario_tiene_un_prestamo_activo(): void
    {
        $activo = $this->credito($this->vendedor, 'Activo');
        $this->venderHiace()->assertDispatched('errorAlert', ['message' => "No se puede marcar como vendido: el cliente tiene el préstamo #{$activo->id} activo."]);
        $this->assertSame('activo', $this->hiace->fresh()->estado);

        $activo->update(['situacion' => 'Cancelado']);
        $copropietario = $this->cliente('1501', 'ROSA', '41000003');
        $this->hiace->copropietarios()->attach($copropietario->id, ['rol' => 'copropietario']);
        $suyo = $this->credito($copropietario, 'Activo');
        $this->venderHiace()->assertDispatched('errorAlert', ['message' => "No se puede marcar como vendido: el copropietario {$copropietario->fullName()} tiene el préstamo #{$suyo->id} activo."]);
        $this->assertSame('activo', $this->hiace->fresh()->estado);
    }

    public function test_el_dia_de_la_venta_no_puede_ser_futuro(): void
    {
        $this->venderHiace('2026-12-05')->assertHasErrors(['fechaVenta' => 'before_or_equal']);
        $this->assertSame('activo', $this->hiace->fresh()->estado);
    }

    public function test_deshacer_la_venta_solo_si_la_placa_no_se_registro_en_otra_ficha(): void
    {
        $this->venderHiace()->assertHasNoErrors();
        $comprador = $this->cliente('1500', 'MARIO', '41000002');
        $suya = $this->vehiculo($comprador, 'A3Y709');

        Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])
            ->call('deshacerVenta', $this->hiace->id)
            ->assertDispatched('errorAlert', ['message' => 'No se puede deshacer: la placa A3Y709 ya está registrada en el cliente '.$comprador->fullName().'.']);
        $this->assertSame('vendido', $this->hiace->fresh()->estado);

        $suya->delete();
        Livewire::test(Vehiculos::class, ['id' => $this->vendedor->id])
            ->call('deshacerVenta', $this->hiace->id)
            ->assertNotDispatched('errorAlert');
        $this->hiace->refresh();
        $this->assertSame(['activo', null], [$this->hiace->estado, $this->hiace->vendido_el]);
        $this->assertDatabaseHas('activity_log', ['description' => 'Deshizo la venta del vehículo A3Y709']);
    }
}
