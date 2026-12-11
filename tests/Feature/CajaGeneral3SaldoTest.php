<?php

namespace Tests\Feature;

use App\Livewire\Reports\CashGeneral3;
use App\Models\Client;
use App\Models\Credit;
use App\Models\Expense;
use App\Models\Headquarter;
use App\Models\Income;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Caja General 3: mismo defecto y mismo arreglo que Caja General 2 (18/09).
 * El legacy (sistema/reporte2a3.php:249 y :253) imprime en el TOTAL del día
 * $totalImporte0 —el saldo de ayer más los ingresos de hoy—, así que allí
 * TOTAL − EGRESO = SALDO en todos los renglones; nosotros publicábamos solo
 * los ingresos del día y la resta cuadraba únicamente el día 1.
 */
class CajaGeneral3SaldoTest extends TestCase
{
    use RefreshDatabase;

    private function mundo(): void
    {
        $user = User::factory()->create(['username' => 'caja-g3']);
        $this->actingAs($user);

        // Caja 3 no lee apertura de mes: arranca en 0.
        // Día 1: ingresa 1500, sale 200 → saldo 1300
        // Día 2: ingresa  300, sale 100 → saldo 1500
        // Día 3: ingresa    0, sale 400 → saldo 1100
        foreach ([['2026-08-01', 1500], ['2026-08-02', 300]] as [$fecha, $monto]) {
            Income::create([
                'date' => $fecha, 'total' => $monto, 'reason' => 'OTROS',
                'detail' => 'prueba', 'asesor' => '', 'user_id' => $user->id,
                'caja' => 3, 'modo' => 'Otros',
            ]);
        }
        foreach ([['2026-08-01', 200], ['2026-08-02', 100], ['2026-08-03', 400]] as [$fecha, $monto]) {
            Expense::create([
                'date' => $fecha, 'total' => $monto, 'reason' => 'OTROS',
                'detail' => 'prueba', 'user_id' => $user->id,
                'caja' => 3, 'modo' => 'Otros',
            ]);
        }
    }

    /** @return list<array{date:string,total_ingreso:float,total_egreso:float,saldo:float,utilidad_dia:float}> */
    private function dias(): array
    {
        // month/year son propiedades #[Url]; mount() no las recibe por
        // parámetro, así que se fijan sobre el componente ya montado.
        $datos = Livewire::test(CashGeneral3::class)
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
     * 11/12/2026 (Antony): el saldo es acumulado; cada día lleva además su utilidad sola, lo que entró
     * menos lo que salió ese día (puede ser negativa).
     */
    public function test_cada_dia_lleva_su_utilidad_sin_acumular(): void
    {
        $this->travelTo('2026-09-18');
        $this->mundo();

        $dias = $this->dias();

        $this->assertSame(
            ['2026-08-01' => 1300.0, '2026-08-02' => 200.0, '2026-08-03' => -400.0],
            array_combine(array_column($dias, 'date'), array_map(fn ($d) => round($d['utilidad_dia'], 2), $dias))
        );

        $pantalla = Livewire::test(CashGeneral3::class)->set('month', 8)->set('year', 2026)->html();
        $this->assertSame(3, substr_count($pantalla, 'DEL DÍA</span>'), 'una fila de utilidad por día');
        $this->assertStringContainsString('-400.00', $pantalla);

        auth()->user()->givePermissionTo(Permission::findOrCreate('reportes.caja-general-3', 'web'));
        $excel = $this->get(route('exports.reports.cash-general-3', ['month' => 8, 'year' => 2026]))->assertOk()->getContent();
        $this->assertSame(3, substr_count($excel, 'DEL DÍA</font>'), 'una fila de utilidad por día');
        $this->assertStringContainsString('>-400.00<', $excel);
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
     * 04/12/2026: el resumen del Excel no tenía la fila "MORA ACUMULADA" que sí tiene la pantalla, y su
     * subtotal de interés y mora no la contaba (el Total General sí).
     */
    public function test_el_resumen_del_excel_lleva_la_mora_acumulada_como_la_pantalla(): void
    {
        $this->travelTo('2026-09-18');
        $sede = Headquarter::create(['name' => 'Sede Caja 3', 'status' => 'active']);
        $user = User::factory()->create(['username' => 'caja-g3-excel', 'headquarter_id' => $sede->id]);
        $user->givePermissionTo(Permission::findOrCreate('reportes.caja-general-3', 'web'));
        $this->actingAs($user);
        $client = Client::create([
            'expediente' => '9993', 'nombre' => 'CAJA', 'apellido_pat' => 'TRES',
            'tipo_documento' => 'DNI', 'documento' => '49000005', 'sexo' => 'M',
            'headquarter_id' => $sede->id, 'status' => 'active',
        ]);
        $credit = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-07-01',
            'importe' => 1000, 'cuotas' => 4, 'tipo_planilla' => 1, 'interes' => 10,
            'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => $sede->id,
        ]);
        foreach ([['INTERES', 'INTERES', 20], ['MORA', 'MORA', 5], ['MORA', 'MORA ACUM.', 3]] as [$tipo, $documento, $monto]) {
            Payment::create([
                'credit_id' => $credit->id, 'fecha' => '2026-08-15', 'tipo' => $tipo,
                'documento' => $documento, 'monto' => $monto, 'detalle' => 'Pago : X Cuota: 1/4',
                'user_id' => $user->id, 'headquarter_id' => $sede->id,
            ]);
        }

        $excel = $this->get(route('exports.reports.cash-general-3', ['month' => 8, 'year' => 2026]))->assertOk()->getContent();

        $this->assertSame(2, substr_count($excel, 'MORA ACUMULADA'), 'la fila del día y la del resumen');
        $this->assertStringContainsString('<font color="#b8860b">3.00</font>', $excel);
        // Interés 20 + mora 5 + mora acumulada 3: el subtotal del grupo ya la cuenta, como el Total General.
        $this->assertStringContainsString('rowspan="4">28.00</td>', $excel);
    }
}
