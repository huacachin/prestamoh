<?php

namespace Tests\Feature;

use App\Livewire\Reports\CashGeneral3;
use App\Livewire\Reports\CashStatistics;
use App\Models\Client;
use App\Models\Credit;
use App\Models\Headquarter;
use App\Models\Payment;
use App\Models\User;
use App\Services\CajaDailyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * 04/12/2026 (Antony): el excedente de redondeo de la cuota cuenta como utilidad. Lo llevan Caja General 3
 * (fila propia y resumen del mes) y la estadística de caja (columna propia, sumada al Total y a la utilidad),
 * a la vez, porque la "Utilidad Caja 3" de la estadística tiene que seguir dando lo mismo que Caja General 3.
 * El Excel de Ingresos lleva su línea, como la pantalla.
 */
class ExcedenteComoUtilidadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-05 10:00:00');

        $sede = Headquarter::create(['name' => 'Sede Excedente', 'status' => 'active']);
        $user = User::factory()->create(['username' => 'excedente-tester', 'headquarter_id' => $sede->id]);
        foreach (['caja.ingresos', 'caja.editar-historico', 'reportes.caja-general-3', 'reportes.caja-estadistica'] as $permiso) {
            $user->givePermissionTo(Permission::findOrCreate($permiso, 'web'));
        }
        $this->actingAs($user);

        $client = Client::create([
            'expediente' => '9994', 'nombre' => 'EXCE', 'apellido_pat' => 'DENTE',
            'tipo_documento' => 'DNI', 'documento' => '49000004', 'sexo' => 'M',
            'headquarter_id' => $sede->id, 'status' => 'active',
        ]);
        $credit = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-08-01',
            'importe' => 1000, 'cuotas' => 4, 'tipo_planilla' => 1, 'interes' => 10,
            'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $sede->id,
        ]);

        // 15/09: una cuota con su excedente y su mora. 16/09: solo interés, sin excedente.
        $cobros = [
            ['2026-09-15', 'CAPITAL', 100], ['2026-09-15', 'INTERES', 20], ['2026-09-15', 'MORA', 5], ['2026-09-15', 'EXCEDENTE', 0.38],
            ['2026-09-16', 'INTERES', 10],
        ];
        foreach ($cobros as [$fecha, $tipo, $monto]) {
            Payment::create([
                'credit_id' => $credit->id, 'fecha' => $fecha, 'tipo' => $tipo,
                'documento' => $tipo, 'monto' => $monto, 'detalle' => 'Pago : X Cuota: 1/4',
                'user_id' => $user->id, 'headquarter_id' => $sede->id,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function cajaGeneral3(): array
    {
        return Livewire::test(CashGeneral3::class)->set('month', 9)->set('year', 2026)->viewData('report');
    }

    public function test_caja_general_3_lleva_el_excedente_en_su_fila_del_dia_y_en_el_resumen_del_mes(): void
    {
        $reporte = $this->cajaGeneral3();
        $dias = collect($reporte['days'])->keyBy('date');

        // 11/12/2026 (Antony): el excedente va en segundo lugar, después del interés.
        $this->assertSame(
            ['INTERES' => 20.0, 'EXCEDENTE' => 0.38, 'MORA' => 5.0],
            collect($dias['2026-09-15']['items'])->mapWithKeys(fn (array $item): array => [$item['detalle'] => round($item['ingreso'], 2)])->all()
        );
        $this->assertEqualsWithDelta(25.38, $dias['2026-09-15']['saldo'], 0.001, 'el saldo del día cuenta el excedente');

        // El día sin excedente no lleva la fila.
        $this->assertSame(['INTERES', 'MORA'], array_column($dias['2026-09-16']['items'], 'detalle'));

        $this->assertEqualsWithDelta(0.38, $reporte['total_excedente'], 0.001);
        $this->assertEqualsWithDelta(35.38, $reporte['total_resumen'], 0.001, 'interés 30 + mora 5 + excedente 0.38');
        $this->assertEqualsWithDelta(35.38, $reporte['balance_general'], 0.001);

        // El resumen del mes, en el mismo orden.
        $pantalla = Livewire::test(CashGeneral3::class)->set('month', 9)->set('year', 2026)->html();
        $this->assertMatchesRegularExpression('#<strong>INTERES</strong>.*<strong>EXCEDENTE</strong>.*<strong>MORA</strong>.*<strong>MORA ACUMULADA</strong>#s', $pantalla);
    }

    public function test_la_estadistica_muestra_el_excedente_y_lo_cuenta_en_el_total_y_en_la_utilidad(): void
    {
        $estadistica = Livewire::test(CashStatistics::class)->set('month', 9)->set('year', 2026);

        $dia = collect($estadistica->viewData('rows'))->firstWhere('fecha', '2026-09-15');
        $this->assertEqualsWithDelta(0.38, $dia['excedente'], 0.001);
        $this->assertEqualsWithDelta(25.38, $dia['total_credito'], 0.001, 'interés 20 + mora 5 + excedente 0.38');
        $this->assertEqualsWithDelta(25.38, $dia['utilidad_caja3'], 0.001);

        // Capital2 + Total de la estadística es todo lo que entró ese día según Caja General 1.
        $totalCaja1 = collect(app(CajaDailyService::class)->ingresosPorDia(2026, 9, null, '2026-09-30')['2026-09-15'])
            ->sum(fn (array $ingreso): float => $ingreso['total'] + $ingreso['excedente'] + $ingreso['mora']);
        $this->assertEqualsWithDelta($totalCaja1, $dia['capital_cobrado'] + $dia['total_credito'], 0.001);

        $this->assertEqualsWithDelta(0.38, $estadistica->viewData('totals')['excedente'], 0.001);

        $mes = collect($estadistica->viewData('monthRowsData'))->firstWhere('idmes', 9);
        $this->assertEqualsWithDelta(0.38, $mes['excedente'], 0.001);
        $this->assertEqualsWithDelta(35.38, $mes['total'], 0.001);
        // La "Utilidad Caja 3" del mes sigue dando lo mismo que Caja General 3.
        $this->assertEqualsWithDelta($this->cajaGeneral3()['balance_general'], $mes['utilidad2'], 0.001);

        // 11/12/2026 (Antony): y la de cada día, lo mismo que la fila «UTILIDAD DEL DÍA» de Caja General 3.
        $utilidadPorDia = collect($this->cajaGeneral3()['days'])->pluck('utilidad_dia', 'date');
        $this->assertEqualsWithDelta(25.38, $utilidadPorDia['2026-09-15'], 0.001);
        $this->assertEqualsWithDelta(10.0, $utilidadPorDia['2026-09-16'], 0.001, 'solo lo del día: el saldo acumulado va en 35.38');
        foreach ($utilidadPorDia as $fecha => $utilidad) {
            $this->assertEqualsWithDelta(collect($estadistica->viewData('rows'))->firstWhere('fecha', $fecha)['utilidad_caja3'], $utilidad, 0.001, "el {$fecha}");
        }

        $anio = collect($estadistica->viewData('yearRowsData'))->firstWhere('idano', 2026);
        $this->assertEqualsWithDelta(0.38, $anio['excedente'], 0.001);
        $this->assertEqualsWithDelta(35.38, $anio['total'], 0.001);

        $this->assertSame(3, substr_count($estadistica->html(), '>Exce.</th>'), 'la columna va en las tres tablas');
    }

    public function test_los_excel_de_caja_general_3_y_de_la_estadistica_llevan_el_excedente(): void
    {
        $caja3 = $this->get(route('exports.reports.cash-general-3', ['month' => 9, 'year' => 2026]))->assertOk()->getContent();
        $this->assertSame(2, substr_count($caja3, 'EXCEDENTE'), 'la fila del día y la del resumen');
        $this->assertMatchesRegularExpression('#<b>INTERES</b>.*<b>EXCEDENTE</b>.*<b>MORA</b>.*<b>MORA ACUMULADA</b>#s', $caja3, 'el resumen, en el orden de la pantalla');
        $this->assertStringContainsString('>0.38<', $caja3);
        $this->assertStringContainsString('>35.38<', $caja3);

        $estadistica = $this->get(route('exports.reports.cash-statistics', ['month' => 9, 'year' => 2026]))->assertOk()->getContent();
        $this->assertSame(3, substr_count($estadistica, '>Exce.</th>'));
        $this->assertStringContainsString('>0.38<', $estadistica);
        $this->assertStringContainsString('>25.38<', $estadistica);
    }

    public function test_el_excel_de_ingresos_lleva_la_linea_de_excedente_solo_si_hubo(): void
    {
        $conExcedente = $this->get(route('exports.incomes', ['fei' => '2026-09-15', 'fef' => '2026-09-15']))->assertOk()->getContent();
        $this->assertStringContainsString('<b>Excedente</b>', $conExcedente);
        $this->assertStringContainsString('<b>0.38</b>', $conExcedente);
        $this->assertStringContainsString('<b>125.38</b>', $conExcedente);

        $this->get(route('exports.incomes', ['fei' => '2026-09-16', 'fef' => '2026-09-16']))
            ->assertOk()
            ->assertDontSee('<b>Excedente</b>', false);
    }
}
