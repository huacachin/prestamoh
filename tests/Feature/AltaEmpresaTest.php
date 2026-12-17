<?php

namespace Tests\Feature;

use App\Livewire\Clients\Create;
use App\Livewire\Clients\Documentos;
use App\Models\Client;
use App\Models\ClientEmpresa;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\DocumentoCliente;
use App\Models\Headquarter;
use App\Models\User;
use App\Models\Vehiculo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Alta de EMPRESA (RUC) con representante legal (28/08).
 *
 * La empresa no tiene sexo, ocupación, estado civil ni nacionalidad: esos
 * datos son del GERENTE, que es exactamente lo que el contrato a.4 exige.
 * El alta con RUC los pide en la sección "Representante legal", los guarda
 * en client_empresas + empresa_representantes (vigente) y el wizard de
 * contrato los precarga solo.
 */
class AltaEmpresaTest extends TestCase
{
    use RefreshDatabase;

    private Headquarter $sede;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sede = Headquarter::create(['name' => 'Sede Empresa', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['username' => 'alta-empresa', 'headquarter_id' => $this->sede->id]));
        DB::table('correlativos')->insertOrIgnore(['tipo' => 'Cliente', 'correl' => 9600]);
    }

    private function altaRuc(): Testable
    {
        return Livewire::test(Create::class)
            ->set('tipo_documento', 'RUC')
            ->set('documento', '20601234599')
            ->set('nombre', 'TRANSPORTES ALTA S.A.C.')
            ->set('email', 'contacto@alta.com')
            ->set('expediente', 9601)
            ->set('direccion', 'AV. SALAVERRY 2900')
            ->set('distrito', 'MAGDALENA DEL MAR')
            ->set('provincia', 'LIMA')
            ->set('departamento', 'LIMA')
            // 16/10: los campos resaltados son obligatorios (también para la empresa).
            ->set('giro', 'Transporte de carga')
            ->set('zona', 'Gar. Veh.')
            ->set('celular1', '987654321')
            ->set('asesor_id', auth()->id())
            // 25/11: sexo, nacionalidad y estado civil del representante ya no nacen puestos; se eligen.
            ->set('representante.sexo', 'M')
            ->set('representante.nacionalidad', 'PERUANO')
            ->set('representante.estado_civil', 'soltero');
    }

    public function test_el_alta_ruc_exige_al_representante_y_no_los_personales_del_cliente(): void
    {
        // Sin representante: bloquea por sus campos, no por sexo/ocupación
        // del "cliente" (que una empresa no tiene).
        $comp = $this->altaRuc()
            ->set('representante.nombre', '')
            ->set('representante.dni', '')
            ->call('siguientePaso')
            ->assertHasErrors(['representante.nombre', 'representante.dni'])
            ->assertHasNoErrors(['sexo', 'ocupacion', 'estado_civil', 'nacionalidad']);
    }

    public function test_el_alta_ruc_guarda_empresa_y_representante_vigente(): void
    {
        $this->altaRuc()
            ->set('representante.nombre', 'JACK YELTSIN BLAS SULLCA')
            ->set('representante.tipo_documento', 'DNI')
            ->set('representante.dni', '46964491')
            ->set('representante.sexo', 'M')
            ->set('representante.nacionalidad', 'PERUANO')
            ->set('representante.ocupacion', 'independiente')
            ->set('representante.estado_civil', 'soltero')
            ->call('siguientePaso')
            ->call('save')
            ->assertHasNoErrors();

        $empresa = Client::where('documento', '20601234599')->firstOrFail();

        // La empresa NO tiene datos personales.
        $this->assertNull($empresa->sexo);
        $this->assertNull($empresa->ocupacion);
        $this->assertNull($empresa->estado_civil);
        $this->assertNull($empresa->nacionalidad);

        // La ficha registral existe y el representante quedó VIGENTE.
        $ficha = ClientEmpresa::where('client_id', $empresa->id)->firstOrFail();
        $vigente = $ficha->representanteVigente;
        $this->assertNotNull($vigente);
        $this->assertSame('JACK YELTSIN BLAS SULLCA', $vigente->nombre);
        $this->assertSame('46964491', $vigente->documento);
        $this->assertSame('independiente', $vigente->ocupacion);
        // Sin domicilio propio: hereda el de la empresa (domicilio legal armado).
        $this->assertStringContainsString('PROVINCIA Y DEPARTAMENTO DE LIMA', $vigente->domicilio);
    }

    public function test_el_wizard_de_contrato_precarga_al_gerente_del_alta(): void
    {
        $this->altaRuc()
            ->set('representante.nombre', 'ROSA QUISPE MAMANI')
            ->set('representante.dni', '41752169')
            ->set('representante.sexo', 'F')
            ->set('representante.nacionalidad', 'VENEZOLANO')
            ->set('representante.ocupacion', 'independiente')
            ->set('representante.estado_civil', 'casado')
            ->call('siguientePaso')
            ->call('save')
            ->assertHasNoErrors();

        $empresa = Client::where('documento', '20601234599')->firstOrFail();

        // Crédito activo para que el modal del contrato se arme.
        $credit = Credit::create([
            'client_id' => $empresa->id, 'fecha_prestamo' => '2026-08-25',
            'importe' => 5000, 'cuotas' => 4, 'tipo_planilla' => 1, 'interes' => 10,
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
        Vehiculo::create([
            'client_id' => $empresa->id, 'placa' => 'EMP111', 'marca' => 'TOYOTA',
            'modelo' => 'HIACE', 'valor' => 15000, 'nro_serie' => 'SER-EMP111', 'nro_motor' => 'MOT-EMP111',
        ]);

        $comp = Livewire::test(Documentos::class, ['id' => $empresa->id])
            ->call('abrirModalContrato')
            ->set('destinoContrato', 'propio');

        // El gerente viene precargado del alta: NO se retipea nada.
        $g = $comp->get('gerente');
        $this->assertSame('ROSA QUISPE MAMANI', $g['nombre']);
        $this->assertSame('41752169', $g['dni']);
        $this->assertSame('F', $g['sexo']);
        $this->assertSame('VENEZOLANO', $g['nacionalidad']);
        $this->assertSame('independiente', $g['ocupacion']);
        $this->assertSame('casado', $g['estado_civil']);

        // 06/11 (Trello, tarjeta 6): empresa y gerente del alta van bloqueados y lo tecleado encima no cuenta.
        $this->assertTrue($comp->get('gerenteDeFicha'));
        $this->assertTrue($comp->get('domicilioGerenteDeFicha'), 'heredó el domicilio de la empresa');
        $html = $comp->html();
        $this->assertMatchesRegularExpression('/wire:model="empresa\.razon_social"\s+readonly/', $html);
        $this->assertMatchesRegularExpression('/wire:model\.blur="gerente\.dni"\s+readonly/', $html);
        $this->assertStringContainsString('Cambiar gerente', $html);
        $this->assertStringNotContainsString('wire:click="consultarDocGerente"', $html);

        // 13/11 (Trello #138): género, nacionalidad, ocupación y estado civil del gerente también bloqueados.
        $this->assertSame(['sexo', 'nacionalidad', 'ocupacion', 'estado_civil'], $comp->get('gerenteCamposDeFicha'));
        $this->assertMatchesRegularExpression('/wire:model\.live="gerente\.sexo"\s+disabled/', $html);
        $this->assertMatchesRegularExpression('/wire:model\.blur="gerente\.nacionalidad"\s+disabled/', $html);
        $this->assertMatchesRegularExpression('/wire:model\.blur="gerente\.ocupacion"\s+readonly/', $html);
        $this->assertMatchesRegularExpression('/wire:model\.live="gerente\.estado_civil"\s+disabled/', $html);

        $comp->set('contratoCreditoId', $credit->id)->set('modeloContrato', 'a4')
            ->set('contratoVehiculos.0.vehiculo_id', Vehiculo::where('placa', 'EMP111')->value('id'))
            ->set('bancoDesembolso', 'bcp')->set('empresa.partida', '15626194')->set('empresa.oficina_registral', 'LIMA')
            ->set('empresa.razon_social', 'OTRA EMPRESA')->set('empresa.ruc', '20999999999')
            ->set('gerente.nombre', 'OTRA PERSONA')->set('gerente.dni', '99999999')
            ->set('gerente.sexo', 'M')->set('gerente.nacionalidad', 'PERUANO')
            ->set('gerente.ocupacion', 'otra')->set('gerente.estado_civil', 'soltero')
            ->call('generarContrato')->assertDispatched('successAlert');
        $deudora = DocumentoCliente::where('client_id', $empresa->id)->where('tipo', 'contrato')->firstOrFail()->snapshot['deudores'][0];
        $this->assertSame(['20601234599', 'ROSA QUISPE MAMANI', '41752169'],
            [$deudora['ruc'], $deudora['gerente']['nombre'], $deudora['gerente']['dni']]);
        $this->assertNotSame('OTRA EMPRESA', $deudora['nombre']);
        $this->assertSame(['F', 'VENEZOLANO', 'INDEPENDIENTE', 'CASADO'], [
            $deudora['gerente']['sexo'], $deudora['gerente']['nacionalidad'], $deudora['gerente']['ocupacion'], $deudora['gerente']['estadoCivil'],
        ], 'lo tecleado encima de lo bloqueado no cuenta');
    }

    /** 13/11 (Trello #138): con RUC no aparecen los apellidos y no se guarda lo escrito antes de cambiar el tipo. */
    public function test_el_alta_ruc_no_muestra_ni_guarda_apellidos(): void
    {
        $comp = Livewire::test(Create::class)->set('tipo_documento', 'DNI');
        $this->assertStringContainsString('wire:model.defer="apellido_pat"', $comp->html());

        $comp = $this->altaRuc()->set('apellido_pat', 'QUEDO')->set('apellido_mat', 'ESCRITO');
        $this->assertStringNotContainsString('wire:model.defer="apellido_pat"', $comp->html());
        $this->assertStringNotContainsString('wire:model.defer="apellido_mat"', $comp->html());

        $comp->set('representante.nombre', 'ROSA QUISPE MAMANI')->set('representante.dni', '41752169')
            ->call('siguientePaso')->call('save')->assertHasNoErrors();
        $empresa = Client::where('documento', '20601234599')->firstOrFail();
        $this->assertSame(['', ''], [(string) $empresa->apellido_pat, (string) $empresa->apellido_mat]);
    }

    public function test_el_domicilio_del_representante_elige_su_ubigeo(): void
    {
        // 06/11 (Trello, tarjeta 6): dirección + Departamento/Provincia/Distrito de las listas.
        $comp = $this->altaRuc()
            ->set('representante.nombre', 'DAVID GALIANO GOMEZ')
            ->set('representante.dni', '43372841');
        $this->assertStringContainsString('wire:model.live="representante.departamento"', $comp->html());

        $comp->set('representante.domicilio', 'Mz. E Lt. 13 Urb. Trabajadores Had Naranjal')
            ->set('representante.provincia', 'Huaral')
            ->assertSet('representante.departamento', 'Lima')
            ->call('siguientePaso')
            ->assertHasErrors(['representante.distrito' => 'required_with']);

        $comp->set('representante.distrito', 'Chancay')->call('siguientePaso')->call('save')->assertHasNoErrors();

        $vigente = ClientEmpresa::where('client_id', Client::where('documento', '20601234599')->value('id'))->firstOrFail()->representanteVigente;
        $this->assertSame('MZ. E LT. 13 URB. TRABAJADORES HAD NARANJAL, DISTRITO DE CHANCAY, PROVINCIA DE HUARAL, DEPARTAMENTO DE LIMA', $vigente->domicilio);
    }

    /**
     * 25/11/2026 (Antony): la consulta del documento del representante ya no pone sexo ni estado civil, y
     * la nacionalidad tampoco nace puesta. Si la persona ya está registrada en el sistema, sí se copian de su ficha.
     */
    public function test_el_representante_hereda_sexo_nacionalidad_y_estado_civil_de_su_ficha_pero_no_de_la_consulta(): void
    {
        config(['services.factiliza.token' => 'token-de-prueba']);
        Http::fake(['*/dni/info/*' => Http::response(['success' => true, 'data' => [
            'nombres' => 'ROSA', 'apellido_paterno' => 'QUISPE', 'apellido_materno' => 'MAMANI', 'sexo' => 'F', 'estado_civil' => 'CASADO',
        ]])]);

        $comp = Livewire::test(Create::class)->set('tipo_documento', 'RUC');
        $this->assertSame(['', '', ''], array_values(array_intersect_key($comp->get('representante'), array_flip(['sexo', 'nacionalidad', 'estado_civil']))));

        $rep = $comp->set('representante.dni', '41752169')->call('consultarDocRepresentante')->get('representante');
        $this->assertSame(['ROSA QUISPE MAMANI', '', '', ''], [$rep['nombre'], $rep['sexo'], $rep['nacionalidad'], $rep['estado_civil']]);

        Client::create([
            'expediente' => '9650', 'nombre' => 'CARLA', 'apellido_pat' => 'ORE', 'apellido_mat' => 'BARRIENTOS',
            'tipo_documento' => 'DNI', 'documento' => '41752170', 'sexo' => 'F', 'nacionalidad' => 'VENEZOLANO',
            'estado_civil' => 'casado', 'ocupacion' => 'comerciante', 'headquarter_id' => $this->sede->id, 'status' => 'active',
        ]);
        $rep = $comp->set('representante.dni', '41752170')->call('consultarDocRepresentante')->get('representante');
        $this->assertSame(['F', 'VENEZOLANO', 'casado'], [$rep['sexo'], $rep['nacionalidad'], $rep['estado_civil']]);
    }

    public function test_el_alta_con_dni_no_pide_representante(): void
    {
        Livewire::test(Create::class)
            ->set('tipo_documento', 'DNI')
            ->set('documento', '47100001')
            ->set('nombre', 'JUAN')
            ->set('apellido_pat', 'NORMAL')
            ->set('sexo', 'M')
            ->set('nacionalidad', 'PERUANO')
            ->set('email', 'juan.normal@example.com')
            ->set('ocupacion', 'transportista')
            ->set('estado_civil', 'soltero')
            ->set('expediente', 9602)
            ->set('direccion', 'AV. UNO')
            ->set('distrito', 'ATE')
            ->set('provincia', 'LIMA')
            ->set('departamento', 'LIMA')
            ->set('fecha_nacimiento', '1990-01-15')->set('giro', 'Transporte')->set('zona', 'Gar. Veh.')->set('celular1', '987654321')->set('asesor_id', auth()->id())
            ->call('siguientePaso')
            ->assertHasNoErrors();

        $this->assertSame(0, ClientEmpresa::count());
    }
}
