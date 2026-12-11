<?php

namespace Tests\Feature;

use App\Livewire\Reports\CashGeneral2;
use App\Models\CashOpening;
use App\Models\Client;
use App\Models\Credit;
use App\Models\Expense;
use App\Models\Headquarter;
use App\Models\Income;
use App\Models\Payment;
use App\Models\User;
use App\Services\CajaDailyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * La columna SALDO del reporte de Caja General 2 arrastra el día anterior, y
 * el TOTAL de la fila de cada día es ACUMULADO, no el ingreso suelto.
 *
 * El legacy (sistema/reporte2a.php) imprime en esa celda $totalImporte0 —el
 * saldo de ayer más los ingresos de hoy— y en la de al lado $totgdescuento,
 * que es exactamente lo que el SALDO resta (líneas 265, 277 y 281). Por eso
 * allí se cumple TOTAL − EGRESO = SALDO en todos los renglones.
 *
 * Nosotros publicábamos solo los ingresos del día, así que la resta cuadraba
 * el día 1 y ninguno más: eso es lo que Antony vio el 18/09 como "no está
 * sumando el saldo del día con el del día anterior".
 */
class CajaGeneral2SaldoTest extends TestCase
{
    use RefreshDatabase;

    private function mundo(): void
    {
        $user = User::factory()->create(['username' => 'caja-g2']);
        $this->actingAs($user);

        // Apertura del mes: el saldo que viene del mes anterior.
        CashOpening::create(['fecha' => '2026-08-01', 'saldo_inicial' => 1000]);

        // Día 1: ingresa 500, sale 200  → saldo 1300
        // Día 2: ingresa 300, sale 100  → saldo 1500
        // Día 3: ingresa   0, sale 400  → saldo 1100
        foreach ([['2026-08-01', 500], ['2026-08-02', 300]] as [$fecha, $monto]) {
            Income::create([
                // El reporte solo mira la caja operativa (caja 1) y los
                // modos Otros/Fijos: sin eso la fila no entra.
                'date' => $fecha, 'total' => $monto, 'reason' => 'OTROS',
                'detail' => 'prueba', 'asesor' => '', 'user_id' => $user->id,
                'caja' => 1, 'modo' => 'Otros',
            ]);
        }
        foreach ([['2026-08-01', 200], ['2026-08-02', 100], ['2026-08-03', 400]] as [$fecha, $monto]) {
            Expense::create([
                'date' => $fecha, 'total' => $monto, 'reason' => 'OTROS',
                'detail' => 'prueba', 'user_id' => $user->id,
                'caja' => 1, 'modo' => 'Otros',
            ]);
        }
    }

    /**
     * Cobros de un crédito de prueba en una fecha.
     *
     * @param  array<string, float>  $montos  importe por tipo de pago (CAPITAL, INTERES, MORA, EXCEDENTE)
     */
    private function cobrar(string $fecha, array $montos): void
    {
        $sede = Headquarter::firstOrCreate(['name' => 'Sede Caja 2 cobros'], ['status' => 'active']);
        $client = Client::firstOrCreate(['documento' => '49000004'], [
            'expediente' => '9996', 'nombre' => 'CAJA', 'apellido_pat' => 'DOS',
            'tipo_documento' => 'DNI', 'sexo' => 'M', 'headquarter_id' => $sede->id, 'status' => 'active',
        ]);
        $credit = Credit::firstOrCreate(['client_id' => $client->id], [
            'fecha_prestamo' => '2026-06-01', 'importe' => 1000, 'cuotas' => 4, 'tipo_planilla' => 1,
            'interes' => 10, 'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $sede->id,
        ]);
        foreach ($montos as $tipo => $monto) {
            Payment::create([
                'credit_id' => $credit->id, 'fecha' => $fecha, 'tipo' => $tipo, 'documento' => $tipo,
                'monto' => $monto, 'detalle' => 'Pago : X Cuota: 1/4', 'user_id' => auth()->id(), 'headquarter_id' => $sede->id,
            ]);
        }
    }

    /** @return list<array{date:string,total_ingreso:float,total_egreso:float,saldo:float}> */
    private function dias(): array
    {
        // month/year son propiedades #[Url]; mount() no las recibe por
        // parámetro, así que se fijan sobre el componente ya montado.
        $datos = Livewire::test(CashGeneral2::class)
            ->set('month', 8)
            ->set('year', 2026)
            ->viewData('report');

        return $datos['days'];
    }

    public function test_el_saldo_de_cada_dia_arrastra_el_del_dia_anterior(): void
    {
        $this->travelTo('2026-09-18');
        $this->mundo();

        $dias = $this->dias();

        $this->assertCount(3, $dias, 'deben salir los tres días con movimiento');
        $this->assertSame(
            ['2026-08-01' => 1300.0, '2026-08-02' => 1500.0, '2026-08-03' => 1100.0],
            array_combine(array_column($dias, 'date'), array_map(fn ($d) => round($d['saldo'], 2), $dias))
        );
    }

    /**
     * La invariante del legacy, que es lo que se ve en pantalla: en CADA
     * renglón, TOTAL menos EGRESO tiene que dar el SALDO. Antes solo cuadraba
     * el primer día y la diferencia era justo el saldo del día anterior.
     */
    public function test_en_cada_dia_el_total_menos_el_egreso_da_el_saldo(): void
    {
        $this->travelTo('2026-09-18');
        $this->mundo();

        foreach ($this->dias() as $d) {
            $this->assertEqualsWithDelta(
                $d['saldo'], $d['total_ingreso'] - $d['total_egreso'], 0.001,
                "el {$d['date']}: TOTAL ({$d['total_ingreso']}) − EGRESO ({$d['total_egreso']}) ".
                "debe dar el SALDO ({$d['saldo']})"
            );
        }
    }

    /** Y el TOTAL es, explícitamente, el saldo de ayer más lo que entró hoy. */
    public function test_el_total_del_dia_es_el_saldo_de_ayer_mas_los_ingresos_de_hoy(): void
    {
        $this->travelTo('2026-09-18');
        $this->mundo();

        $dias = $this->dias();
        $ingresosDelDia = ['2026-08-01' => 1500.0, '2026-08-02' => 300.0, '2026-08-03' => 0.0];

        $saldoAyer = 0.0;
        foreach ($dias as $d) {
            $this->assertEqualsWithDelta(
                $saldoAyer + $ingresosDelDia[$d['date']], $d['total_ingreso'], 0.001,
                "el {$d['date']}: el TOTAL debe ser el saldo de ayer más los ingresos del día"
            );
            $saldoAyer = $d['saldo'];
        }
    }

    /**
     * 04/12/2026 (Antony: "no cuadra con Caja General 1 y parece que no se está sumando el excedente"): el
     * ingreso por créditos del día lleva también el excedente de redondeo de la cuota, y es el mismo total
     * del día de Caja General 1 (capital + interés + excedente + mora).
     */
    public function test_el_ingreso_por_creditos_suma_el_excedente_y_cuadra_con_caja_general_1(): void
    {
        $this->travelTo('2026-09-18');
        $sede = Headquarter::create(['name' => 'Sede Caja 2', 'status' => 'active']);
        $this->actingAs(User::factory()->create(['username' => 'caja-g2-exc', 'headquarter_id' => $sede->id]));
        $client = Client::create([
            'expediente' => '9997', 'nombre' => 'CAJA', 'apellido_pat' => 'DOS',
            'tipo_documento' => 'DNI', 'documento' => '49000003', 'sexo' => 'M',
            'headquarter_id' => $sede->id, 'status' => 'active',
        ]);
        $credit = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-07-01',
            'importe' => 1000, 'cuotas' => 4, 'tipo_planilla' => 1, 'interes' => 10,
            'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $sede->id,
        ]);
        foreach ([['CAPITAL', 100], ['INTERES', 20], ['EXCEDENTE', 0.38], ['MORA', 5]] as [$tipo, $monto]) {
            Payment::create([
                'credit_id' => $credit->id, 'fecha' => '2026-08-15', 'tipo' => $tipo,
                'documento' => $tipo, 'monto' => $monto, 'detalle' => 'Pago : X Cuota: 1/4',
                'user_id' => auth()->id(), 'headquarter_id' => $sede->id,
            ]);
        }

        $dia = collect($this->dias())->firstWhere('date', '2026-08-15');
        $porCreditos = collect($dia['items'])->first(fn (array $item): bool => $item['detalle'] === 'CREDITO' && $item['ingreso'] > 0);

        $this->assertEqualsWithDelta(125.38, $porCreditos['ingreso'], 0.001, 'capital + interés + excedente + mora');

        $totalCaja1 = collect(app(CajaDailyService::class)->ingresosPorDia(2026, 8, null, '2026-08-31')['2026-08-15'])
            ->sum(fn (array $ingreso): float => $ingreso['total'] + $ingreso['excedente'] + $ingreso['mora']);
        $this->assertEqualsWithDelta($totalCaja1, $porCreditos['ingreso'], 0.001, 'el mismo total del día de Caja General 1');
    }

    /**
     * 11/12/2026 (Antony: "que el usuario sepa que está jalando esa info del mes anterior"): la fila de
     * apertura nombra el mes del que viene el saldo y lleva a Caja General 2 de ese mes.
     */
    public function test_la_apertura_dice_de_que_mes_viene_el_saldo_y_enlaza_a_ese_mes(): void
    {
        $this->mundo();

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('SALDO FINAL DE JULIO 2026 (total general de Caja 2 de ese mes)')
            ->assertDontSee('SALDO MES ANTERIOR')
            ->assertSeeHtml('href="'.e(route('reports.cash-general-2', ['mes' => 7, 'anio' => 2026])).'"')
            ->assertSee('ver julio');
    }

    public function test_la_apertura_de_enero_viene_de_diciembre_del_anio_anterior(): void
    {
        $this->actingAs(User::factory()->create(['username' => 'caja-g2-enero']));
        CashOpening::create(['fecha' => '2026-01-02', 'saldo_inicial' => 1000]);

        Livewire::test(CashGeneral2::class)->set('month', 1)->set('year', 2026)
            ->assertSee('SALDO FINAL DE DICIEMBRE 2025')
            ->assertSeeHtml('href="'.e(route('reports.cash-general-2', ['mes' => 12, 'anio' => 2025])).'"');
    }

    /** El total general de un mes cerrado es definitivo: es la apertura del mes siguiente. */
    public function test_el_total_general_de_un_mes_cerrado_avisa_que_pasa_como_apertura_del_mes_siguiente(): void
    {
        $this->travelTo('2026-09-10');
        $this->mundo();

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('Este saldo pasa como apertura de septiembre 2026.')
            ->assertDontSee('Al cerrar el mes')
            ->assertDontSee('xcedente');   // sin cobros de excedente, ni en las filas ni bajo el total
    }

    /** Con el mes en curso (también su último día) el total todavía se mueve. */
    public function test_con_el_mes_en_curso_el_aviso_dice_que_pasara_al_cerrar_el_mes(): void
    {
        $this->travelTo('2026-08-31');
        $this->mundo();

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('Al cerrar el mes, este saldo pasa como apertura de septiembre 2026.');
    }

    /**
     * 11/12/2026 (Antony: "¿dónde hace referencia a ese 1.07 que se está sumando?"): el excedente va dentro
     * de la fila CREDITO del día; la fila lo anota y el total general dice cuánto pasa al mes siguiente.
     */
    public function test_la_fila_del_dia_anota_su_excedente_y_el_total_general_dice_cuanto_pasa_al_mes_siguiente(): void
    {
        $this->travelTo('2026-09-10');
        $this->mundo();
        $this->cobrar('2026-08-02', ['CAPITAL' => 100, 'INTERES' => 20, 'EXCEDENTE' => 0.38]);
        $this->cobrar('2026-08-03', ['CAPITAL' => 50]);

        $html = Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('CREDITO (incluye excedente 0.38)')
            ->assertSee('Excedente que pasa a septiembre 2026: 0.38 (de agosto 2026).')
            ->html();

        $this->assertSame(1, substr_count($html, 'incluye excedente'), 'solo el día que lo tuvo; ni el día sin excedente ni la apertura');
    }

    /** El saldo que abre el mes ya trae el excedente de los meses anteriores: se nombra y se suma al que sigue. */
    public function test_el_excedente_de_meses_anteriores_se_nombra_en_la_apertura_y_se_suma_al_que_pasa(): void
    {
        $this->travelTo('2026-09-10');
        $this->mundo();
        $this->cobrar('2026-07-20', ['CAPITAL' => 100, 'EXCEDENTE' => 1.07]);
        $this->cobrar('2026-08-02', ['CAPITAL' => 100, 'EXCEDENTE' => 0.38]);

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('SALDO FINAL DE JULIO 2026 (total general de Caja 2 de ese mes; incluye excedente 1.07)')
            ->assertSee('Excedente que pasa a septiembre 2026: 1.45 (0.38 de agosto 2026 + 1.07 de meses anteriores).');
    }

    public function test_sin_excedente_en_el_mes_pasa_solo_el_de_los_meses_anteriores(): void
    {
        $this->travelTo('2026-09-10');
        $this->mundo();
        $this->cobrar('2026-07-20', ['CAPITAL' => 100, 'EXCEDENTE' => 1.07]);

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('Excedente que pasa a septiembre 2026: 1.07 (de meses anteriores).');
    }

    public function test_con_el_mes_en_curso_el_excedente_se_anuncia_hasta_hoy(): void
    {
        $this->travelTo('2026-08-20');
        $this->mundo();
        $this->cobrar('2026-08-02', ['CAPITAL' => 100, 'EXCEDENTE' => 0.38]);

        Livewire::test(CashGeneral2::class)->set('month', 8)->set('year', 2026)
            ->assertSee('Excedente que pasará a septiembre 2026, hasta hoy: 0.38 (de agosto 2026).');
    }

    public function test_el_excel_lleva_los_mismos_textos_que_la_pantalla_sin_el_enlace(): void
    {
        $this->travelTo('2026-09-10');
        $this->mundo();
        $this->cobrar('2026-07-20', ['CAPITAL' => 100, 'EXCEDENTE' => 1.07]);
        $this->cobrar('2026-08-02', ['CAPITAL' => 100, 'EXCEDENTE' => 0.38]);
        auth()->user()->givePermissionTo(Permission::findOrCreate('reportes.caja-general-2', 'web'));

        $excel = $this->get(route('exports.reports.cash-general-2', ['month' => 8, 'year' => 2026]))->assertOk()->getContent();

        $this->assertStringContainsString('SALDO FINAL DE JULIO 2026 (total general de Caja 2 de ese mes; incluye excedente 1.07)', $excel);
        $this->assertStringContainsString('CREDITO (incluye excedente 0.38)', $excel);
        $this->assertStringContainsString('<i>Este saldo pasa como apertura de septiembre 2026.</i>', $excel);
        $this->assertStringContainsString('<i>Excedente que pasa a septiembre 2026: 1.45 (0.38 de agosto 2026 + 1.07 de meses anteriores).</i>', $excel);
        $this->assertStringNotContainsString('ver julio', $excel, 'el enlace es solo de la pantalla');
    }
}
