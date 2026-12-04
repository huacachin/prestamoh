<?php

namespace Tests\Feature;

use App\Livewire\Reports\Cancelled;
use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\Headquarter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * 04/12/2026 (Antony: "hay que separarlo nomás"): en el Resumen de Cancelados el excedente de redondeo de la
 * cuota va en su propia columna. El reporte hereda la regla del sistema anterior —mora es todo lo pagado por
 * encima de capital e interés— y por eso el excedente salía dentro de "Mora": el 29406, sin un día de atraso,
 * mostraba "Mora 1.60". La base de la utilidad sigue siendo la misma: interés + mora + excedente.
 */
class CanceladosExcedenteAparteTest extends TestCase
{
    use RefreshDatabase;

    private Headquarter $sede;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-30 10:00:00');
        $this->sede = Headquarter::create(['name' => 'Sede Cancelados', 'status' => 'active']);
        $user = User::factory()->create(['username' => 'cancelados-tester', 'headquarter_id' => $this->sede->id]);
        $user->givePermissionTo(Permission::findOrCreate('reportes.cancelados', 'web'));
        $this->actingAs($user);
    }

    /**
     * Crédito semanal de 1,000 al 10 % en 4 cuotas de 250 + 25 + 0.10 de excedente, cancelado el 20/11/2026
     * con todo pagado, más la mora indicada.
     */
    private function creditoCancelado(string $expediente, float $mora): Credit
    {
        $client = Client::create([
            'expediente' => $expediente, 'nombre' => 'CLIENTE', 'apellido_pat' => 'CANCELADO', 'apellido_mat' => $expediente,
            'tipo_documento' => 'DNI', 'documento' => '4500'.$expediente, 'sexo' => 'M',
            'headquarter_id' => $this->sede->id, 'status' => 'active',
        ]);
        $credit = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-10-20', 'fecha_vencimiento' => '2026-11-17', 'fecha_cancelacion' => '2026-11-20',
            'importe' => 1000, 'cuotas' => 4, 'tipo_planilla' => 1, 'interes' => 10, 'interes_total' => 100,
            'situacion' => 'Cancelado', 'estado' => 1, 'headquarter_id' => $this->sede->id,
        ]);
        foreach (range(1, 4) as $n) {
            CreditInstallment::create([
                'credit_id' => $credit->id, 'num_cuota' => $n, 'fecha_vencimiento' => now()->setDate(2026, 10, 27)->addWeeks($n - 1)->format('Y-m-d'),
                'importe_cuota' => 250, 'importe_interes' => 25, 'importe_excedente' => 0.10, 'pagado' => 1,
                'importe_aplicado' => 250, 'interes_aplicado' => 25, 'excedente_aplicado' => 0.10,
            ]);
        }
        $cobros = [['CAPITAL', 1000], ['INTERES', 100], ['EXCEDENTE', 0.40]];
        if ($mora > 0) {
            $cobros[] = ['MORA', $mora];
        }
        foreach ($cobros as [$tipo, $monto]) {
            DB::table('payments')->insert([
                'credit_id' => $credit->id, 'modo' => 'CREDITO', 'tipo' => $tipo, 'documento' => $tipo,
                'fecha' => '2026-11-20', 'hora' => '10:00:00', 'monto' => $monto, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $credit;
    }

    public function test_el_excedente_sale_en_su_columna_y_no_dentro_de_la_mora(): void
    {
        $conMora = $this->creditoCancelado('9061', 5);
        $sinMora = $this->creditoCancelado('9062', 0);

        $reporte = Livewire::test(Cancelled::class)->set('selemes', '11')->set('selecano', '2026');
        $filas = collect($reporte->viewData('rows'))->keyBy('codigo');

        // El que pagó mora: la mora es la mora, y el excedente va aparte.
        $this->assertSame(
            [1000.0, 0.0, 100.0, 5.0, 0.4, 1100.0],
            [$filas[$conMora->id]['r_capital'], round($filas[$conMora->id]['capital_neto'], 2), (float) $filas[$conMora->id]['interes_s'], $filas[$conMora->id]['mora'], $filas[$conMora->id]['excedente'], round($filas[$conMora->id]['total'], 2)]
        );
        // El que nunca se atrasó ya no muestra "mora": solo su excedente.
        $this->assertSame([0.0, 0.4], [$filas[$sinMora->id]['mora'], $filas[$sinMora->id]['excedente']]);

        $totales = $reporte->viewData('totals');
        $this->assertEqualsWithDelta(5.00, $totales['cancemora'], 0.001);
        $this->assertEqualsWithDelta(0.80, $totales['canceexce'], 0.001);
        // La base de la utilidad no cambia: interés 200 + mora 5 + excedente 0.80 (antes los 0.80 iban dentro de la mora).
        $this->assertEqualsWithDelta(205.80, $totales['distribution_base'], 0.001);

        $reporte->assertSeeHtml('<th>Excedente</th>');
    }

    public function test_el_excel_lleva_la_columna_de_excedente(): void
    {
        $this->creditoCancelado('9063', 5);

        $excel = $this->get(route('exports.reports.cancelled', ['selemes' => '11', 'selecano' => '2026']))->assertOk()->getContent();

        // Mora, Excedente y Total de la fila, en ese orden; y en el pie, mora 5.00, excedente 0.40 y la base 105.40.
        $this->assertMatchesRegularExpression('~>Mora</th>\s*<th[^>]*>Excedente</th>~', $excel);
        $this->assertMatchesRegularExpression('~<td[^>]*>5</td>\s*<td[^>]*>0\.4</td>\s*<td[^>]*>1100\.00</td>~', $excel);
        $this->assertMatchesRegularExpression('~>5\.00</td>\s*<td[^>]*>0\.40</td>~', $excel);
        $this->assertStringContainsString('>105.40</td>', $excel);
    }
}
