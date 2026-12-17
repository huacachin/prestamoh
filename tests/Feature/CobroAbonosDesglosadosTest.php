<?php

namespace Tests\Feature;

use App\Livewire\Payments\Create;
use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\MassDeletion;
use App\Models\User;
use App\Services\Printing\TicketPrinter;
use App\Support\AbonosPorCuota;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 17/10/2026 (Antony, crédito 28808): la cuota 21 llevaba tres abonos de
 * S/ 100 y el cronograma del crédito los desglosaba (21.1, 21.2, 21.3), pero
 * la tabla de la pantalla de cobro solo decía "300 pagado, Amortizada". Ahora
 * la pantalla de cobro pinta el mismo desglose, con la misma clase compartida
 * (App\Support\AbonosPorCuota): un renglón por abono con capital, interés,
 * monto, el saldo que iba quedando, fecha+hora y su recibo. También cubre el
 * "saldo de una cuota + amortiza la siguiente" (un cobro que toca dos cuotas).
 */
class CobroAbonosDesglosadosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('headquarters')->insertOrIgnore([
            'id' => 1, 'name' => 'Principal', 'empresa' => 'Huacachin', 'status' => 'active', 'sort_order' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs(User::factory()->create(['username' => 'cobro-abonos', 'headquarter_id' => 1]));
    }

    /** Semanal de 48 cuotas de 425 (312.50 + 112.50), como el 28808, con las N primeras pagadas. */
    private function credito(int $pagadas, int $cuotas = 48): Credit
    {
        $client = Client::create(['nombre' => 'Cliente Abonos', 'headquarter_id' => 1, 'status' => 'active']);
        $credit = Credit::create([
            // Importe e interés coherentes con las cuotas (48 → 15000 + 5400): la pantalla de cobro
            // cuadra la última cuota contra el total del crédito y con cifras sueltas la deformaría.
            'client_id' => $client->id, 'fecha_prestamo' => '2026-01-30', 'importe' => 312.50 * $cuotas, 'cuotas' => $cuotas,
            'tipo_planilla' => 1, 'interes' => 36, 'interes_total' => 112.50 * $cuotas, 'situacion' => 'Activo', 'estado' => 1, 'headquarter_id' => 1,
        ]);
        for ($n = 1; $n <= $cuotas; $n++) {
            $pagada = $n <= $pagadas;
            CreditInstallment::create([
                'credit_id' => $credit->id, 'num_cuota' => $n,
                'fecha_vencimiento' => Carbon::parse('2026-02-06')->addWeeks($n - 1)->format('Y-m-d'),
                'importe_cuota' => 312.50, 'importe_interes' => 112.50, 'importe_excedente' => 0,
                'importe_aplicado' => $pagada ? 312.50 : 0, 'interes_aplicado' => $pagada ? 112.50 : 0, 'excedente_aplicado' => 0,
                'importe_mora' => 0, 'mora_interes' => 0, 'pagado' => $pagada,
                'fecha_pago' => $pagada ? Carbon::parse('2026-02-06')->addWeeks($n - 1)->format('Y-m-d') : null,
            ]);
        }

        return $credit->refresh();
    }

    private function pago(Credit $c, string $tipo, float $monto, ?int $insId, string $detalle, string $fecha, string $hora): int
    {
        return DB::table('payments')->insertGetId([
            'credit_id' => $c->id, 'installment_id' => $insId, 'modo' => 'CREDITO', 'tipo' => $tipo, 'documento' => $tipo,
            'fecha' => $fecha.' 00:00:00', 'hora' => $hora, 'monto' => $monto, 'detalle' => $detalle, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function lote(Credit $c, float $monto, string $fecha, string $hora, array $pagos): int
    {
        $md = DB::table('mass_deletions')->insertGetId([
            'credit_id' => $c->id, 'amount' => $monto, 'date' => $fecha, 'time' => $hora, 'user' => 'Licet', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($pagos as [$insId, $payId, $tipo, $importe]) {
            DB::table('mass_deletion_details')->insert([
                'mass_deletion_id' => $md, 'installment_id' => $insId, 'payment_id' => $payId, 'amount' => $importe,
                'fecha' => $fecha, 'tipo' => $tipo, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $md;
    }

    public function test_la_cuota_amortizada_en_tres_abonos_se_desglosa_en_la_pantalla_de_cobro(): void
    {
        $c = $this->credito(pagadas: 20);
        $c21 = CreditInstallment::where('credit_id', $c->id)->where('num_cuota', 21)->first();
        // Interés primero: 100 de interés; luego 12.50 de interés + 87.50 de capital; luego 100 de capital.
        $c21->update(['importe_aplicado' => 187.50, 'interes_aplicado' => 112.50]);
        $p1 = $this->pago($c, 'INTERES', 100, $c21->id, 'Pago : X Interes:  21/48 Dias : 108', '2026-10-12', '10:23:58');
        $p2i = $this->pago($c, 'INTERES', 12.50, $c21->id, 'Pago : X Interes:  21/48 Dias : 110', '2026-10-14', '07:36:40');
        $p2c = $this->pago($c, 'CAPITAL', 87.50, $c21->id, 'Pago : X Cuota:  21/48', '2026-10-14', '07:36:40');
        $p3 = $this->pago($c, 'CAPITAL', 100, $c21->id, 'Pago : X Cuota:  21/48', '2026-10-15', '09:56:44');
        $md1 = $this->lote($c, 100, '2026-10-12', '10:23:58', [[$c21->id, $p1, 'I', 100]]);
        $md2 = $this->lote($c, 100, '2026-10-14', '07:36:40', [[$c21->id, $p2c, 'C', 87.50], [$c21->id, $p2i, 'I', 12.50]]);
        $md3 = $this->lote($c, 100, '2026-10-15', '09:56:44', [[$c21->id, $p3, 'C', 100]]);

        $comp = Livewire::test(Create::class, ['creditId' => $c->id]);
        $abonos = $comp->viewData('abonos');

        $this->assertSame([$c21->id], array_keys($abonos), 'solo la cuota 21 lleva desglose');
        $this->assertSame([100.0, 100.0, 100.0], array_column($abonos[$c21->id], 'monto'));
        $this->assertSame([0.0, 87.5, 100.0], array_column($abonos[$c21->id], 'cap'));
        $this->assertSame([100.0, 12.5, 0.0], array_column($abonos[$c21->id], 'int'));
        $this->assertSame([325.0, 225.0, 125.0], array_column($abonos[$c21->id], 'saldo'), 'el saldo que iba quedando');
        $this->assertSame([$md1, $md2, $md3], array_column($abonos[$c21->id], 'lote'));
        $this->assertSame([true, true, true], array_column($abonos[$c21->id], 'tarde'), 'los tres abonos fueron después del vencimiento (26/06)');

        $html = $comp->html();
        $this->assertSame(3, substr_count($html, 'class="fila-abono"'));
        $this->assertStringContainsString('>21.1</td>', $html);
        $this->assertStringContainsString('>21.3</td>', $html);
        $this->assertStringContainsString('<small>10:23:58</small>', $html);
        $this->assertStringContainsString('12/10/2026', $html);
        $this->assertStringContainsString('Amortizada', $html);
        $this->assertStringContainsString('3 abonos', $html);
        // 23/10 (Antony): el clic en "3 abonos" abre el modal con crédito, cliente y la lista del title.
        $this->assertSame(1, preg_match('/x-on:click="\$dispatch\(\'ver-abonos\', JSON\.parse\(\'([^\']+)\'\)\)"/', $html, $m));
        $this->assertSame([
            'credito' => $c->id, 'cliente' => 'Cliente Abonos', 'cuota' => 21,
            'abonos' => ['12/10/2026 · S/ 100.00', '14/10/2026 · S/ 100.00', '15/10/2026 · S/ 100.00'],
        ], json_decode(json_decode('"'.$m[1].'"'), true), 'lo que recibe el modal: crédito, cliente, cuota y la lista del title');
        $this->assertStringContainsString('id="abonosModal"', $html);
        $this->assertStringContainsString('x-on:click="copiar()"', $html, 'con su botón de copiar');
        $this->assertStringContainsString('<div class="fw-semibold">Amortizó:</div>', $html, 'la lista va bajo "Amortizó:"');
        $this->assertStringContainsString("x-data=\"Object.assign(modalFlotante('abonos'), abonosModal())\"", $html, 'ventana movible');
        // La cuota en juego no se pliega (no lleva abono-pagada); cada abono fue un cobro de una sola cuota: sin nota.
        $this->assertStringNotContainsString('class="fila-abono abono-pagada"', $html);
        $this->assertStringNotContainsString('Cobro #', $html);
        $this->assertStringContainsString('Ver abonos de cuotas pagadas', $html);
        // Recibos: uno por abono en el desglose y NINGUNO repetido en la fila de la cuota (17/10, Antony).
        $this->assertSame(3, substr_count($html, 'title="Ver recibo" onclick="abrirRecibo('));
        $this->assertStringContainsString('/recibo/'.$md1, (string) $abonos[$c21->id][0]['recibo']);
        $this->assertStringContainsString('/recibo/'.$md3, (string) $abonos[$c21->id][2]['recibo']);
    }

    public function test_un_cobro_que_cierra_una_cuota_y_amortiza_la_siguiente_se_ve_en_las_dos(): void
    {
        $c = $this->credito(pagadas: 13);
        $c14 = CreditInstallment::where('credit_id', $c->id)->where('num_cuota', 14)->first();
        $c15 = CreditInstallment::where('credit_id', $c->id)->where('num_cuota', 15)->first();
        $c14->update(['importe_aplicado' => 312.50, 'interes_aplicado' => 112.50, 'pagado' => true, 'fecha_pago' => '2026-05-26']);
        $c15->update(['importe_aplicado' => 50]);
        // 18/05: cobro de 450 = cuota 13 completa (fuera de este test) + 25 a la 14. Sin installment_id, como los legacy.
        $a = $this->pago($c, 'CAPITAL', 25, null, 'Pago : X Cuota:  14/48', '2026-05-18', '09:54:09');
        // 26/05: cobro de 450 = resto de la 14 (287.50 + 112.50) + 50 a la 15.
        $b1 = $this->pago($c, 'CAPITAL', 287.50, null, 'Pago : X Cuota:  14/48', '2026-05-26', '08:27:10');
        $b2 = $this->pago($c, 'INTERES', 112.50, null, 'Pago : X Interes:  14/48', '2026-05-26', '08:27:10');
        $b3 = $this->pago($c, 'CAPITAL', 50, null, 'Pago : X Cuota:  15/48', '2026-05-26', '08:27:10');
        $md = $this->lote($c, 450, '2026-05-26', '08:27:10', [[$c14->id, $b1, 'C', 287.50], [$c14->id, $b2, 'I', 112.50], [$c15->id, $b3, 'C', 50]]);

        $abonos = AbonosPorCuota::porCredito($c);

        // La 14 se pagó en dos abonos (25 y 400) y se desglosa; la 15, amortizada con uno solo, NO:
        // su recibo va en su propia fila ("si es un solo abono, debe ir en la misma cuota").
        $this->assertSame([$c14->id], array_keys($abonos));
        $this->assertSame([25.0, 400.0], array_column($abonos[$c14->id], 'monto'));
        $this->assertSame([400.0, 0.0], array_column($abonos[$c14->id], 'saldo'));
        $this->assertSame([null, $md], array_column($abonos[$c14->id], 'lote'));

        $html = Livewire::test(Create::class, ['creditId' => $c->id])->html();
        $this->assertSame(2, substr_count($html, 'class="fila-abono'));
        $this->assertStringContainsString('>14.1</td>', $html);
        $this->assertStringContainsString('>14.2</td>', $html);
        $this->assertStringNotContainsString('>15.1</td>', $html);
        // La propia fila explica el cobro partido.
        $this->assertStringContainsString("Cobro #{$md} de S/ 450.00 · además cuota 15 (S/ 50.00)", $html);
        // Recibos: el del abono 14.2 en el desglose y el de la 15 (un solo pago) en la fila de la cuota; la 14 no lo repite.
        $this->assertSame(2, substr_count($html, 'title="Ver recibo" onclick="abrirRecibo('));
        // Plegado por defecto: los abonos de la 14 (pagada) llevan abono-pagada y el contenedor
        // historial-plegado los oculta. Un solo interruptor Alpine.
        $this->assertSame(2, substr_count($html, 'class="fila-abono abono-pagada"'));
        $this->assertStringContainsString('class="table-responsive tableFixHead historial-plegado overflow-auto"', $html);
        $this->assertStringContainsString('x-data="{ verTodo: false }"', $html);
        $this->assertStringContainsString('#tabla-cronograma.historial-plegado tr.abono-pagada { display: none; }', $this->estilosDeLasVistas('cobranza'));
        $this->assertStringContainsString('Ver abonos de cuotas pagadas', $html);
        $this->assertStringContainsString('2 abonos', $html);
        $this->assertStringNotContainsString('1 abono', $html);
        $this->assertStringNotContainsString('wire:click="abrir', $html);
        $this->assertStringNotContainsString('table-striped table-hover', $html);
        $this->assertStringContainsString('tr.fila-par > * { background-color: #d0cdcd;', $this->estilosDeLasVistas('cobranza'));
    }

    public function test_dos_cobros_reales_sobre_la_misma_cuota_salen_desglosados_con_su_propio_recibo(): void
    {
        $c = $this->credito(pagadas: 0, cuotas: 2);
        CreditInstallment::where('credit_id', $c->id)->update(['fecha_vencimiento' => now()->subDays(10)->format('Y-m-d')]);
        $c1 = CreditInstallment::where('credit_id', $c->id)->where('num_cuota', 1)->first();

        // Dos cobros de 100 por la pantalla (interés primero), con un segundo de diferencia:
        // dos cobros en el mismo segundo se fundirían en un solo abono.
        Livewire::test(Create::class, ['creditId' => $c->id])->set('monto', 100)->call('pagar');
        $this->travel(1)->seconds();
        Livewire::test(Create::class, ['creditId' => $c->id])->set('monto', 100)->call('pagar');

        $lotes = DB::table('mass_deletions')->where('credit_id', $c->id)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(2, $lotes);

        $comp = Livewire::test(Create::class, ['creditId' => $c->id]);
        $abonos = $comp->viewData('abonos')[$c1->id];

        $this->assertSame([100.0, 100.0], array_column($abonos, 'monto'));
        $this->assertSame([325.0, 225.0], array_column($abonos, 'saldo'));
        $this->assertSame($lotes, array_column($abonos, 'lote'), 'cada abono enlaza con el lote que creó su cobro (crédito + fecha + hora)');
        $this->assertSame([false, false], array_column($abonos, 'segun_caja'), 'los cobros nuevos escriben caja = aplicación');

        $html = $comp->html();
        $this->assertSame(2, substr_count($html, 'class="fila-abono"'));
        $this->assertStringContainsString('>1.1</td>', $html);
        $this->assertStringContainsString('>1.2</td>', $html);
        $this->assertStringContainsString('Amortizada', $html);
        $this->assertSame(2, substr_count($html, 'title="Ver recibo" onclick="abrirRecibo('), 'un recibo por abono y ninguno en la fila de la cuota');

        // Y cada recibo, reimpreso después, dice el saldo que quedó TRAS su abono (17/10, Antony):
        // 325 tras el primero y 225 tras el segundo; el saldo del crédito también va descontando.
        $tickets = array_map(fn ($id) => app(TicketPrinter::class)->paymentTicketData(MassDeletion::find($id)), $lotes);
        $this->assertSame([325.0, 225.0], array_map(fn ($t) => $t['detalle_cuotas'][0]['saldo'], $tickets));
        $this->assertSame([true, true], array_map(fn ($t) => $t['detalle_cuotas'][0]['parcial'], $tickets));
        $this->assertSame([750.0, 650.0], array_map(fn ($t) => $t['saldo'], $tickets), '850 en total: 750 tras el primero, 650 tras el segundo');
    }

    public function test_sin_pagos_parciales_la_tabla_no_cambia(): void
    {
        $c = $this->credito(pagadas: 2, cuotas: 4);
        foreach ([1, 2] as $n) {
            $ins = CreditInstallment::where('credit_id', $c->id)->where('num_cuota', $n)->first();
            $this->pago($c, 'CAPITAL', 312.50, $ins->id, "Pago : X Cuota:  {$n}/4", '2026-02-0'.(5 + $n), '09:00:00');
            $this->pago($c, 'INTERES', 112.50, $ins->id, "Pago : X Interes:  {$n}/4", '2026-02-0'.(5 + $n), '09:00:00');
        }

        $comp = Livewire::test(Create::class, ['creditId' => $c->id]);
        $this->assertSame([], $comp->viewData('abonos'));
        $this->assertStringNotContainsString('class="fila-abono"', $comp->html());
        $this->assertStringNotContainsString('Desglosar abonos', $comp->html());
    }
}
