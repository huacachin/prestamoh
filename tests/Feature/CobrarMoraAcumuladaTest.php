<?php

namespace Tests\Feature;

use App\Livewire\Clients\Prestamos;
use App\Livewire\Credits\MassDeleteEdit;
use App\Livewire\Credits\Schedule;
use App\Livewire\Credits\Show;
use App\Livewire\Payments\Create;
use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\MassDeletion;
use App\Models\Payment;
use App\Models\User;
use App\Services\Printing\TicketPrinter;
use App\Support\MoraExonerada;
use App\Support\MoraPagada;
use App\Support\RecibosCuota;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * 13/11/2026 (Antony, crédito 29440): la mora de las cuotas ya pagadas con atraso sin cobrarla
 * ("Reserva Mora") solo se cobraba al cancelar. Ahora cualquiera que cobra la cobra con el crédito
 * vigente, eligiendo las cuotas, y cada una completa.
 *
 * Semanal de cuotas de 100 + 20 (mora 0.86 por día). La 1 se pagó 2 días tarde (1.72 de mora
 * acumulada) y la 2, 5 días tarde (4.30). Hoy la 3 lleva 6 días vencida: 5.16 de mora vigente.
 */
class CobrarMoraAcumuladaTest extends TestCase
{
    use RefreshDatabase;

    private User $cajero;

    private Credit $credit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-13 10:00:00');
        DB::table('headquarters')->insertOrIgnore([
            'id' => 1, 'name' => 'Principal', 'empresa' => 'Huacachin',
            'status' => 'active', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // Sin permisos especiales: lo cobra cualquiera que cobra.
        $this->cajero = User::factory()->create(['username' => 'cajero-mora-acum', 'headquarter_id' => 1]);
        $this->actingAs($this->cajero);

        $client = Client::create(['nombre' => 'Cliente Mora Acumulada']);
        $this->credit = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-10-17', 'importe' => 600, 'cuotas' => 6,
            'tipo_planilla' => 1, 'interes' => 20, 'interes_total' => 120, 'situacion' => 'Activo', 'estado' => 1,
        ]);
        foreach (range(1, 6) as $n) {
            CreditInstallment::create([
                'credit_id' => $this->credit->id, 'num_cuota' => $n,
                'fecha_vencimiento' => now()->setDate(2026, 10, 24)->addWeeks($n - 1)->format('Y-m-d'),
                'importe_cuota' => 100, 'importe_interes' => 20,
                'importe_aplicado' => $n <= 2 ? 100 : 0, 'interes_aplicado' => $n <= 2 ? 20 : 0, 'pagado' => $n <= 2 ? 1 : 0,
            ]);
        }
        foreach (['2026-10-26', '2026-11-05'] as $fecha) {
            DB::table('payments')->insert([
                'credit_id' => $this->credit->id, 'monto' => 120, 'tipo' => 'CAPITAL', 'documento' => 'CAPITAL',
                'fecha' => $fecha, 'hora' => '10:00:00', 'headquarter_id' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function cuota(int $num): CreditInstallment
    {
        return CreditInstallment::where('credit_id', $this->credit->id)->where('num_cuota', $num)->sole();
    }

    private function cobrarMoraDeLaCuota2(): MassDeletion
    {
        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->assertSee('Cobrar mora acumulada (S/ 6.02)')
            ->call('abrirMoraAcumulada')
            ->assertSet('moraAcumFilas', [
                ['num' => 1, 'dias' => 2, 'monto' => 1.72, 'tope' => 1.80, 'valor' => '1.72', 'sel' => true],
                ['num' => 2, 'dias' => 5, 'monto' => 4.30, 'tope' => 4.30, 'valor' => '4.30', 'sel' => true],
            ])
            ->set('moraAcumFilas.0.sel', false)
            ->call('aplicarMoraAcumulada')
            ->assertSet('moraAcumCuotas', [2 => 4.30])
            ->assertSee('Se cobra la mora acumulada de la cuota 2: S/ 4.30')
            ->set('monto', 120)
            // Pagando la cuota 3, su mora vigente sí entra: el aviso de "solo mora acumulada" no aplica.
            ->assertDontSee('Sin Monto a Pagar se cobra solo la mora acumulada')
            ->call('confirmarPago')
            ->assertSet('preview.total', 129.46)
            ->assertSet('preview.mora_vigente_fuera', null)
            ->assertSee('Mora acum. cuota 2:')
            ->call('pagar')
            ->assertNotDispatched('errorAlert')
            ->assertSet('moraAcumCuotas', []);

        return MassDeletion::where('credit_id', $this->credit->id)->latest('id')->firstOrFail();
    }

    public function test_cobra_la_mora_acumulada_de_las_cuotas_elegidas_con_el_credito_vigente(): void
    {
        $cobro = $this->cobrarMoraDeLaCuota2();

        // Cuota 3 (120) + su mora vigente (5.16) + la acumulada de la 2 (4.30).
        $this->assertEqualsWithDelta(129.46, (float) $cobro->amount, 0.001);
        $this->assertSame('Activo', $this->credit->fresh()->situacion);
        $acum = Payment::where('credit_id', $this->credit->id)->where('documento', 'MORA ACUM.')->sole();
        $this->assertEqualsWithDelta(4.30, (float) $acum->monto, 0.001);
        $this->assertStringContainsString('Mora Acumulada Cuota 2 Dias : 5', $acum->detalle);

        // Queda anotada en la propia cuota 2, que sigue pagada: ya no es mora por cobrar.
        $this->assertEqualsWithDelta(4.30, (float) $this->cuota(2)->importe_mora, 0.001);
        $this->assertTrue((bool) $this->cuota(2)->pagado);
        $this->assertSame([1 => ['monto' => 1.72, 'dias' => 2]], MoraExonerada::porCuota($this->credit->fresh()));

        // El recibo la lista aparte de la mora vigente; el "Rec." de la cuota 2 no pasa a ser este cobro.
        $ticket = app(TicketPrinter::class)->paymentTicketData($cobro);
        $this->assertEqualsWithDelta(5.16, $ticket['mora'], 0.001);
        $this->assertSame(['rotulo' => 'Mora acum. cuota 2', 'monto' => 4.30], $ticket['mora_acumulada']);
        $this->assertArrayNotHasKey($this->cuota(2)->id, RecibosCuota::porCuota($this->credit));
        $this->assertDatabaseHas('activity_log', ['description' => "Cobró la mora acumulada del crédito #{$this->credit->id}: cuota 2 (5 días) S/ 4.30"]);
    }

    /** "Pagos realizados" de la ficha: la mora acumulada va en la columna Mora y la fila dice de qué cuotas es. */
    public function test_la_ficha_del_credito_muestra_la_mora_acumulada_del_cobro(): void
    {
        $this->cobrarMoraDeLaCuota2();

        $html = Livewire::test(Show::class, ['id' => $this->credit->id])->html();

        $this->assertStringContainsString('<td>3 · mora acum. 2</td>', $html);
        // Mora del cobro: 5.16 de la vigente + 4.30 de la acumulada.
        $this->assertSame(2, substr_count($html, '<td class="text-end">9.46</td>'), 'la fila del cobro y la de Totales');
    }

    /**
     * 20/11 (Antony, 29404): "he pagado una mora de 416.43, ¿dónde puedo visualizar ese pago? … no se
     * visualiza en el cronograma de cuotas". El recibo de ese cobro se abre desde la fila de su cuota.
     */
    public function test_el_cronograma_abre_el_recibo_de_la_mora_acumulada_desde_su_cuota(): void
    {
        $cobro = $this->cobrarMoraDeLaCuota2();

        $recibos = RecibosCuota::moraAcumuladaPorCuota($this->credit);
        $this->assertSame([$this->cuota(2)->id], array_keys($recibos), 'solo la cuota cuya mora acumulada se cobró');
        $this->assertCount(1, $recibos[$this->cuota(2)->id]);
        $recibo = $recibos[$this->cuota(2)->id][0];
        $this->assertSame([$cobro->id, '13/11/2026', 4.30], [$recibo['lote'], $recibo['fecha'], $recibo['monto']]);
        $this->assertStringContainsString("/recibo/{$cobro->id}?mora_acumulada={$this->cuota(2)->id}&signature=", $recibo['ver']);

        // Un solo botón, en la pantalla de cobro y en el cronograma del crédito.
        $boton = "Mora acumulada de esta cuota: S/ 4.30, cobrada el 13/11/2026 (recibo #{$cobro->id})";
        $this->assertSame(1, substr_count(Livewire::test(Create::class, ['creditId' => $this->credit->id])->html(), $boton));
        $this->assertSame(1, substr_count(Livewire::test(Schedule::class, ['id' => $this->credit->id])->html(), $boton));
    }

    /**
     * 04/12/2026 (Antony): en el cronograma la mora acumulada se distingue de la normal. Va en ámbar dentro
     * de la celda "Mora" de su cuota y en Totales, en el cronograma y en la pantalla de cobro; en el Excel
     * tiene su columna. Sigue contando dentro de la mora pagada: no se suma dos veces.
     */
    public function test_el_cronograma_distingue_la_mora_acumulada_de_la_normal(): void
    {
        $this->cobrarMoraDeLaCuota2(); // 4.30 de mora acumulada de la cuota 2 + la cuota 3 con su mora del día (5.16)

        $celdas = MoraPagada::mostradaPorCuota($this->credit);
        $this->assertSame(
            ['por_cuota' => [$this->cuota(2)->id => 4.30], 'sin_cuota' => 0.0],
            MoraPagada::acumulada($this->credit, $celdas)
        );

        $cronograma = Livewire::test(Schedule::class, ['id' => $this->credit->id]);
        $filas = collect($cronograma->viewData('rows'))->keyBy('n');
        $this->assertSame([4.30, 4.30], [$filas[2]['mora'], $filas[2]['mora_acum']], 'la mora de la cuota 2 es toda acumulada');
        $this->assertSame([5.16, 0.0], [$filas[3]['mora'], $filas[3]['mora_acum']], 'la de la cuota 3 es la normal de su cobro');
        $this->assertEqualsWithDelta(9.46, $cronograma->viewData('totals')['mora'], 0.001, 'el total de mora no cambia');
        $this->assertEqualsWithDelta(4.30, $cronograma->viewData('totals')['mora_acum'], 0.001);

        // En pantalla: la celda de la cuota 2 y la de Totales, en el cronograma y en el cobro.
        $marca = '>4.30 acum.</span>';
        $this->assertSame(2, substr_count($cronograma->html(), $marca));
        $this->assertSame(2, substr_count(Livewire::test(Create::class, ['creditId' => $this->credit->id])->html(), $marca));

        // En el Excel: columna propia, y "Mora" queda con la normal.
        $this->cajero->givePermissionTo(Permission::findOrCreate('creditos', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $excel = $this->get(route('exports.credits.schedule', $this->credit->id))->assertOk()->getContent();
        $this->assertSame(1, substr_count($excel, '>Mora Acum.</th>'));
        $this->assertStringNotContainsString('>Exce.</th>', $excel);
        // Cuota 2: mora 0.00 y mora acumulada 4.30. Bloque Total: 5.16 y 4.30.
        $this->assertMatchesRegularExpression('~>2</th>(?:\s*<th[^>]*>[^<]*</th>){4}\s*<th[^>]*>0\.00</th>\s*<th[^>]*>4\.30</th>~', $excel);
        $this->assertMatchesRegularExpression('~<th[^>]*><b>5\.16</b></th>\s*<th[^>]*><b>4\.30</b></th>~', $excel);
    }

    /**
     * 04/12/2026 (Antony, 28945: "no sale la mora acumulada"): la mora de las cuotas pagadas con atraso sin
     * cobrarla es la mora acumulada sin cobrar. Salía en rojo y solo el tooltip decía "Mora exonerada"; ahora
     * lleva el rótulo "acum." y hay una leyenda de colores bajo la tabla. Al cobrarla pasa a ámbar.
     */
    public function test_la_mora_acumulada_sin_cobrar_va_en_rojo_con_su_rotulo(): void
    {
        $enRojo = function (string $html): array {
            preg_match_all('~class="text-danger mora-sin-cobrar[ "][^>]*>(.*?)</span>~s', $html, $m);

            // Livewire mete marcas de bloque (comentarios) dentro del texto: se quitan.
            return array_map(fn (string $texto): string => trim((string) preg_replace('/\s+/', ' ', strip_tags($texto))), $m[1]);
        };

        // Cuotas 1 y 2 pagadas con 2 y 5 días de atraso sin cobrarles mora: sus celdas y la de Totales.
        $esperado = ['1.72 acum. - D. 2', '4.30 acum. - D. 5', '6.02 acum. - D. 7'];
        $cronograma = Livewire::test(Schedule::class, ['id' => $this->credit->id])->html();
        $this->assertSame($esperado, $enRojo($cronograma));
        $this->assertSame($esperado, $enRojo(Livewire::test(Create::class, ['creditId' => $this->credit->id])->html()));
        $this->assertStringContainsString('title="Mora acumulada sin cobrar: la cuota se pagó con atraso y esta mora no se cobró"', $cronograma);
        $this->assertStringNotContainsString('title="Mora exonerada"', $cronograma);
        $this->assertSame(1, substr_count($cronograma, 'mora-leyenda'), 'la leyenda de colores, una vez bajo la tabla');

        // Cobrada la de la cuota 2, esa pasa a ámbar; la de la cuota 1 sigue en rojo.
        $this->cobrarMoraDeLaCuota2();
        $despues = Livewire::test(Schedule::class, ['id' => $this->credit->id])->html();
        $this->assertSame(['1.72 acum. - D. 2', '1.72 acum. - D. 2'], $enRojo($despues));
        $this->assertSame(2, substr_count($despues, '>4.30 acum.</span>'));
    }

    /**
     * 04/12/2026 (Antony, clientes 1387 y 1450): en la ficha del cliente y en la pestaña Préstamos cada cosa
     * va en su columna. La primera "Mora A." lleva solo la mora acumulada PAGADA; la "Mora A." de título
     * rojo, después del saldo, lleva la acumulada PENDIENTE: "sí hay que quitarle el monto pagado" (primero
     * pidió el total y al verlo volvió a la pendiente). La pagada y el excedente suman en Total; lo pagado
     * en total no cambia.
     */
    public function test_la_ficha_del_cliente_lleva_columnas_de_mora_mora_acumulada_y_excedente(): void
    {
        $ficha = fn () => Livewire::test(\App\Livewire\Clients\Show::class, ['id' => $this->credit->client_id]);
        $fila = fn ($componente): array => array_intersect_key($componente->viewData('rows')[0], array_flip(['mora', 'mora_acum', 'mora_sin_cobrar', 'excedente']));

        // Cuotas 1 y 2 pagadas con atraso sin cobrarles mora: 6.02 de mora acumulada, nada pagado todavía.
        $antes = $ficha();
        $this->assertEquals(['mora' => 0.0, 'mora_acum' => 0.0, 'mora_sin_cobrar' => 6.02, 'excedente' => 0.0], $fila($antes));
        $this->assertMatchesRegularExpression('~>Mora</th>\s*<th(?![^>]*texto-rojo)[^>]*>Mora A\.</th>\s*<th[^>]*>Exce\.</th>\s*<th[^>]*>Total</th>\s*<th[^>]*>Saldo Capital</th>\s*<th[^>]*class="[^"]*texto-rojo"[^>]*>Mora A\.</th>\s*<th[^>]*>S/</th>~', $antes->html());
        $this->assertStringNotContainsString('>MAP</th>', $antes->html());
        // La "Mora A." pagada en 0.00 y la de título rojo con los 6.02, detrás del saldo: en la fila y en el Total.
        $this->assertSame(2, preg_match_all('~>0\.00</td>\s*<td[^>]*>0\.00</td>\s*<td[^>]*>[\d,.]+</td>\s*<td[^>]*>\s*[\d,.]+\s*</td>\s*<td[^>]*>6\.02</td>~', $antes->html()));

        // Cobrada la acumulada de la cuota 2 (4.30) junto con la cuota 3 y su mora del día (5.16): la pagada sube
        // a 4.30 y la de título rojo baja esos 4.30: quedan 1.72 pendientes.
        $this->cobrarMoraDeLaCuota2();
        $despues = $ficha();
        $this->assertEquals(['mora' => 5.16, 'mora_acum' => 4.30, 'mora_sin_cobrar' => 1.72, 'excedente' => 0.0], $fila($despues));
        $pagado = $despues->viewData('rows')[0];
        $this->assertEqualsWithDelta(9.46, $pagado['total_pag'] - $pagado['capital_r'] - $pagado['interes_g'], 0.001, 'Total suma la mora y la acumulada pagada, no la de título rojo');
        // El total acumulado (4.30 pagados + 1.72 pendientes) va en el tooltip de Bootstrap de la celda roja: fila y Total.
        $this->assertSame(2, preg_match_all('~data-bs-toggle="tooltip" title="Total acumulado: S/ 6\.02"[^>]*>\s*1\.72\s*</td>~', $despues->html()));

        // El excedente va en su columna: ya no engorda "Capital R." ni deja el saldo de capital por debajo.
        DB::table('payments')->insert([
            'credit_id' => $this->credit->id, 'monto' => 0.40, 'tipo' => 'EXCEDENTE', 'documento' => 'EXCEDENTE',
            'fecha' => '2026-11-13', 'hora' => '10:05:00', 'headquarter_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $conExcedente = $ficha()->viewData('rows')[0];
        $this->assertEqualsWithDelta(0.40, $conExcedente['excedente'], 0.001);
        $this->assertEqualsWithDelta($pagado['capital_r'], $conExcedente['capital_r'], 0.001);
        $this->assertEqualsWithDelta($pagado['saldo_capital'], $conExcedente['saldo_capital'], 0.001);
        $this->assertEqualsWithDelta($pagado['total_pag'] + 0.40, $conExcedente['total_pag'], 0.001);

        // La pestaña Préstamos del expediente lleva las mismas columnas, con los mismos números.
        $pestana = Livewire::test(Prestamos::class, ['id' => $this->credit->client_id]);
        $this->assertEquals(
            ['mora' => 5.16, 'mora_acum' => 4.30, 'excedente' => 0.40, 'mora_sin_cobrar' => 1.72, 'mora_acum_total' => 6.02],
            $pestana->viewData('mora')[$this->credit->id]
        );
        $this->assertMatchesRegularExpression('~>Pagado</th>.*?>Mora</th>\s*<th(?![^>]*texto-rojo)[^>]*>Mora A\.</th>\s*<th[^>]*>Exce\.</th>\s*<th[^>]*>Saldo</th>\s*<th[^>]*class="[^"]*texto-rojo"[^>]*>Mora A\.</th>~s', $pestana->html());
        $this->assertMatchesRegularExpression('~>5\.16</td>\s*<td[^>]*>4\.30</td>\s*<td[^>]*>0\.40</td>\s*<td[^>]*>[\d,.]+</td>\s*<td[^>]*data-bs-toggle="tooltip" title="Total acumulado: S/ 6\.02"[^>]*>1\.72</td>~', $pestana->html());

        // La pendiente solo se calcula en préstamos activos o cerrados después de la migración: en uno que cerró
        // el sistema anterior, la de título rojo queda en blanco…
        $this->credit->update(['situacion' => 'Cancelado', 'fecha_cancelacion' => '2026-08-15']);
        $this->assertEquals(['mora' => 5.16, 'mora_acum' => 4.30, 'mora_sin_cobrar' => 0.0, 'excedente' => 0.40], $fila($ficha()));
        $this->credit->update(['fecha_cancelacion' => '2026-11-13']);
        $this->assertEqualsWithDelta(1.72, $fila($ficha())['mora_sin_cobrar'], 0.001);
        // …y de 2 o más cuotas, como en el resumen de la ficha.
        CreditInstallment::where('credit_id', $this->credit->id)->where('num_cuota', '>', 1)->delete();
        $this->assertEqualsWithDelta(0.0, $fila($ficha())['mora_sin_cobrar'], 0.001);
    }

    /**
     * 27/11/2026 (Antony, 29397): el recibo del botón ámbar se abría entero, con las cuotas y moras que ese
     * cobro pagó, en la fila de una cuota pagada semanas antes: "es como si el pago se hubiese realizado en
     * esas fechas". Ahí sale solo la mora acumulada de esa cuota; el recibo completo sigue donde estaba.
     */
    public function test_el_boton_de_la_mora_acumulada_abre_el_recibo_con_solo_la_mora_de_esa_cuota(): void
    {
        $cobro = $this->cobrarMoraDeLaCuota2();
        $numero = str_pad((string) $cobro->id, 6, '0', STR_PAD_LEFT);
        $ver = RecibosCuota::moraAcumuladaPorCuota($this->credit)[$this->cuota(2)->id][0]['ver'];

        $this->get($ver)->assertOk()
            ->assertSeeInOrder(['RECIBO DE PAGO', "#{$numero}", 'MORA ACUMULADA', 'Mora acumulada cuota 2:', '4.30', 'TOTAL', 'S/ 4.30'])
            ->assertSee("Forma parte del recibo #{$numero} (cobro total: S/ 129.46).")
            ->assertDontSee('Cuotas:')
            ->assertDontSee('Mora:')
            ->assertDontSee('Saldo restante');

        // El recibo completo no cambia.
        $this->get(RecibosCuota::porCuota($this->credit)[$this->cuota(3)->id]['ver'])->assertOk()
            ->assertSeeInOrder(['Mora:', 'Mora acum. cuota 2:', '4.30', 'TOTAL', 'S/ 129.46', 'Saldo restante'])
            ->assertDontSee('Forma parte del recibo');

        // La cuota va dentro de la firma: cambiarla a mano no abre nada, y una cuota sin mora acumulada en ese cobro no tiene recibo.
        $this->get(str_replace("mora_acumulada={$this->cuota(2)->id}", "mora_acumulada={$this->cuota(1)->id}", $ver))->assertForbidden();
        $this->get(URL::signedRoute('recibo.publico', ['massDeletionId' => $cobro->id, 'mora_acumulada' => $this->cuota(1)->id]))->assertNotFound();
    }

    public function test_revertir_el_cobro_devuelve_la_mora_a_acumulada_sin_reabrir_la_cuota(): void
    {
        $cobro = $this->cobrarMoraDeLaCuota2();
        $this->cajero->givePermissionTo(Permission::findOrCreate('registro.eliminar-masivo.revertir', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Livewire::test(MassDeleteEdit::class, ['id' => $cobro->id])->call('reverse');

        $this->assertEqualsWithDelta(0.0, (float) $this->cuota(2)->importe_mora, 0.001);
        $this->assertTrue((bool) $this->cuota(2)->pagado);
        $this->assertFalse((bool) $this->cuota(3)->pagado);
        $this->assertSame(0, Payment::where('credit_id', $this->credit->id)->where('tipo', 'MORA')->count());
        $this->assertSame([1 => ['monto' => 1.72, 'dias' => 2], 2 => ['monto' => 4.30, 'dias' => 5]], MoraExonerada::porCuota($this->credit->fresh()));
    }

    /**
     * 13/11 (Antony): "no me deja pagar si no pongo nada en monto a pagar": vacío vale 0.
     * 20/11 (Antony, 29404): "si quiero pagar solo la mora acumulada de la cuota 1, me obliga a pagar
     * la mora de la cuota 2". Sin Monto a Pagar no se paga ninguna cuota: la vigente (5.16, cuota 3) no entra.
     */
    public function test_con_el_monto_vacio_se_cobra_solo_la_mora_acumulada_sin_la_vigente(): void
    {
        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirMoraAcumulada')
            ->call('aplicarMoraAcumulada')
            ->assertSet('moraAcumCuotas', [1 => 1.72, 2 => 4.30])
            ->assertSet('monto', null)
            ->assertSee('Sin Monto a Pagar se cobra solo la mora acumulada: la mora de la cuota 3 (S/ 5.16) no entra en este cobro')
            ->call('confirmarPago')
            ->assertHasNoErrors()
            ->assertSet('preview.total', 6.02)
            ->assertSet('preview.mora', 0.0)
            ->assertSet('preview.mora_vigente_fuera', ['cuota' => 3, 'monto' => 5.16])
            ->assertSee('Solo mora acumulada: la mora de la cuota 3 (S/ 5.16) no se cobra ahora')
            ->call('pagar')
            ->assertNotDispatched('errorAlert');

        $this->assertEqualsWithDelta(6.02, (float) MassDeletion::where('credit_id', $this->credit->id)->sole()->amount, 0.001);
        $this->assertSame(['MORA ACUM.', 'MORA ACUM.'], Payment::where('credit_id', $this->credit->id)->where('tipo', 'MORA')->pluck('documento')->all());
        $this->assertSame([], MoraExonerada::porCuota($this->credit->fresh()));
        // La cuota 3 queda como estaba: impaga y sin mora anotada (la suya se cobra al pagarla).
        $this->assertFalse((bool) $this->cuota(3)->pagado);
        $this->assertEqualsWithDelta(0.0, (float) $this->cuota(3)->importe_mora, 0.001);
        $this->assertDatabaseMissing('dias_mora', ['credit_id' => $this->credit->id]);
    }

    /** Con el campo borrado ("") y "Reserva Mora" marcada tampoco se reserva nada: no se pagó ninguna cuota. */
    public function test_solo_la_mora_acumulada_con_reserva_mora_no_reserva_la_vigente(): void
    {
        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirMoraAcumulada')
            ->call('aplicarMoraAcumulada')
            ->set('monto', '')
            ->set('ckmora', true)
            ->call('confirmarPago')
            ->assertHasNoErrors()
            ->assertSet('preview.total', 6.02)
            ->assertSet('preview.reserva_mora', false)
            ->call('pagar')
            ->assertNotDispatched('errorAlert');

        $this->assertEqualsWithDelta(6.02, (float) MassDeletion::where('credit_id', $this->credit->id)->sole()->amount, 0.001);
        $this->assertSame(['MORA ACUM.', 'MORA ACUM.'], Payment::where('credit_id', $this->credit->id)->where('tipo', 'MORA')->pluck('documento')->all());
        $this->assertSame(0, Payment::where('credit_id', $this->credit->id)->whereIn('tipo', ['CAPITAL', 'INTERES'])->where('fecha', '2026-11-13')->count());
        $this->assertFalse((bool) $this->cuota(3)->pagado);
        $this->assertDatabaseMissing('mora_acumulada', ['credit_id' => $this->credit->id]);
    }

    /** 13/11 (Antony): "el importe de la mora debería ser editable". Hasta lo que debe la cuota; el resto no se perdona. */
    public function test_el_importe_se_edita_hasta_lo_que_debe_y_el_resto_sigue_acumulado(): void
    {
        $pantalla = Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirMoraAcumulada')
            ->set('moraAcumFilas.0.sel', false)
            // Más de lo que debe la cuota 2, aunque el navegador mande otra cifra como "monto".
            ->set('moraAcumFilas.1.monto', 99)
            ->set('moraAcumFilas.1.valor', '4.31')
            ->call('aplicarMoraAcumulada')
            ->assertHasErrors(['moraAcumFilas.1.valor'])
            ->assertSee('Cuota 2: su mora acumulada es S/ 4.30, no se puede cobrar más.')
            ->assertSet('moraAcumCuotas', [])
            ->set('moraAcumFilas.1.valor', '0')
            ->call('aplicarMoraAcumulada')
            ->assertHasErrors(['moraAcumFilas.1.valor'])
            ->set('moraAcumFilas.1.valor', '3')
            ->call('aplicarMoraAcumulada')
            ->assertHasNoErrors()
            ->assertSet('moraAcumCuotas', [2 => 3.0])
            ->assertSee('Se cobra la mora acumulada de la cuota 2: S/ 3.00');

        $pantalla->set('monto', 120)->call('confirmarPago')->call('pagar')->assertNotDispatched('errorAlert');

        $this->assertEqualsWithDelta(128.16, (float) MassDeletion::where('credit_id', $this->credit->id)->sole()->amount, 0.001);
        $this->assertEqualsWithDelta(3.0, (float) $this->cuota(2)->importe_mora, 0.001);
        // De la 2 quedan 1.30 por cobrar (otro día, o al cancelar).
        $this->assertSame([1 => ['monto' => 1.72, 'dias' => 2], 2 => ['monto' => 1.30, 'dias' => 5]], MoraExonerada::porCuota($this->credit->fresh()));
        $this->assertDatabaseHas('activity_log', ['description' => "Cobró la mora acumulada del crédito #{$this->credit->id}: cuota 2 (5 días) S/ 3.00 de 4.30"]);
    }

    /** 13/11 (Antony): "si el cliente tiene 9.52, debe poder cobrar el redondeo de hasta 9.6, más de eso no". */
    public function test_se_puede_cobrar_hasta_el_redondeo_a_diez_centimos_y_no_mas(): void
    {
        $this->assertSame([9.60, 4.80, 4.30, 0.10], array_map(Create::topeMoraAcumulada(...), [9.52, 4.76, 4.30, 0.01]));

        $pantalla = Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirMoraAcumulada')
            ->set('moraAcumFilas.1.sel', false)
            ->set('moraAcumFilas.0.valor', '1.81')
            ->call('aplicarMoraAcumulada')
            ->assertHasErrors(['moraAcumFilas.0.valor'])
            ->assertSee('Cuota 1: su mora acumulada es S/ 1.72, se puede cobrar hasta S/ 1.80 con el redondeo.')
            ->set('moraAcumFilas.0.valor', '1.80')
            ->call('aplicarMoraAcumulada')
            ->assertHasNoErrors()
            ->assertSet('moraAcumCuotas', [1 => 1.80]);

        $pantalla->set('monto', 120)->call('confirmarPago')->call('pagar')->assertNotDispatched('errorAlert');

        // 120 + 5.16 de la vigente + 1.80 de la cuota 1: queda sin mora por cobrar (el 0.08 de más es el redondeo).
        $this->assertEqualsWithDelta(126.96, (float) MassDeletion::where('credit_id', $this->credit->id)->sole()->amount, 0.001);
        $this->assertSame([2 => ['monto' => 4.30, 'dias' => 5]], MoraExonerada::porCuota($this->credit->fresh()));
        $this->assertDatabaseHas('activity_log', ['description' => "Cobró la mora acumulada del crédito #{$this->credit->id}: cuota 1 (2 días) S/ 1.80 (debía 1.72, con redondeo)"]);
    }

    /**
     * 20/11 (Antony, 29404): "en el modal de Calcular pagos, en cancelación, debemos agregarle un check para
     * agregarle la suma de la mora acumulada, con la opción de poder editar la mora acumulada".
     */
    public function test_la_pestana_cancelacion_agrega_la_mora_acumulada_al_cobro(): void
    {
        $pantalla = Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirCalcularPagos')
            // Sin marcar por defecto: propone todo lo que se debe (6.02) y deja cobrar hasta el redondeo (1.80 + 4.30).
            ->assertReturned(fn ($d) => $d['mora_acumulada'] === ['debe' => 6.02, 'tope' => 6.1, 'rotulo' => 'cuotas 1 y 2', 'elegida' => null])
            ->call('aplicarCancelacion', 3, 6.02)
            ->assertReturned(true)
            ->assertSet('monto', '420.00')
            ->assertSet('cancel', false)
            ->assertSet('moraAcumCuotas', [1 => 1.72, 2 => 4.30])
            ->assertSee(['Se cobra la mora acumulada de las cuotas', ': S/ 6.02'])
            // Al reabrir la ventana, la casilla vuelve marcada con lo elegido.
            ->call('abrirCalcularPagos')
            ->assertReturned(fn ($d) => $d['mora_acumulada']['elegida'] === 6.02)
            ->call('confirmarPago')
            ->assertSet('preview.total', 431.18)
            ->call('pagar')
            ->assertNotDispatched('errorAlert');

        // 420 del cálculo (interés hasta la cuota 3) + 5.16 de la mora de la cuota 3 + 6.02 de la acumulada.
        $this->assertEqualsWithDelta(431.18, (float) MassDeletion::where('credit_id', $this->credit->id)->sole()->amount, 0.001);
        $this->assertEqualsWithDelta(6.02, (float) Payment::where('credit_id', $this->credit->id)->where('documento', 'MORA ACUM.')->sum('monto'), 0.001);
        $this->assertSame('Activo', $this->credit->fresh()->situacion);
        $this->assertEqualsWithDelta(1.72, (float) $this->cuota(1)->importe_mora, 0.001);
        $this->assertEqualsWithDelta(4.30, (float) $this->cuota(2)->importe_mora, 0.001);
    }

    /** El importe se edita: se reparte desde la cuota más antigua, hasta el redondeo de cada una y no más. */
    public function test_la_mora_acumulada_de_la_cancelacion_se_edita_y_se_reparte_desde_la_cuota_mas_antigua(): void
    {
        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            // Más de lo que se puede cobrar: avisa y no cambia nada (ni el Monto a Pagar).
            ->call('aplicarCancelacion', 3, 6.11)
            ->assertReturned(false)
            ->assertDispatched('errorAlert', ['message' => 'La mora acumulada es S/ 6.02: se puede cobrar hasta S/ 6.10 con el redondeo.'])
            ->assertSet('monto', null)
            ->assertSet('cancelHasta', null)
            ->assertSet('moraAcumCuotas', [])
            ->call('aplicarCancelacion', 3, 0)
            ->assertReturned(false)
            ->assertDispatched('errorAlert', ['message' => 'Escribe un importe de mora acumulada mayor que 0 o desmarca la casilla.'])
            ->assertSet('moraAcumCuotas', [])
            // Con el redondeo de la cuota 1 (1.72 → 1.80).
            ->call('aplicarCancelacion', 3, 6.10)
            ->assertReturned(true)
            ->assertSet('moraAcumCuotas', [1 => 1.80, 2 => 4.30])
            // Menos de lo que se debe: primero la cuota más antigua; lo demás de la 2 sigue acumulado.
            ->call('aplicarCancelacion', 3, 3)
            ->assertSet('moraAcumCuotas', [1 => 1.72, 2 => 1.28])
            ->call('aplicarCancelacion', 3, 1)
            ->assertSet('moraAcumCuotas', [1 => 1.0])
            // Casilla sin marcar: el cobro no lleva mora acumulada.
            ->call('aplicarCancelacion', 3)
            ->assertReturned(true)
            ->assertSet('monto', '420.00')
            ->assertSet('moraAcumCuotas', []);
    }

    /**
     * 21/11 (Antony, 29036): la mora del cobro también lleva su casilla editable en la pestaña. Lo que no se
     * cobra de ella no se pierde: al pagarse la cuota queda como mora acumulada, y se cobra después.
     */
    public function test_la_mora_del_cobro_que_no_se_cobra_en_la_cancelacion_queda_como_mora_acumulada(): void
    {
        $debe = fn () => round(array_sum(array_column(MoraExonerada::porCuota($this->credit->fresh()), 'monto')), 2);
        $this->assertSame(6.02, $debe());

        // Sin marcar (Reserva Mora): la cuota 3 se paga sin su mora de 5.16, que pasa a deberse como acumulada.
        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('aplicarCancelacion', 3, null, false)
            ->call('confirmarPago')
            ->assertSet('preview.total', 420.0)
            ->call('pagar')
            ->assertNotDispatched('errorAlert');

        $this->assertSame(0, Payment::where('credit_id', $this->credit->id)->where('tipo', 'MORA')->count());
        $this->assertSame(11.18, $debe());
    }

    public function test_con_el_importe_de_la_mora_rebajado_la_diferencia_queda_como_mora_acumulada(): void
    {
        $this->cajero->givePermissionTo(Permission::findOrCreate('pagos.mora-manual', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('aplicarCancelacion', 3, null, true, 2)
            ->call('confirmarPago')
            ->assertSet('preview.total', 422.0)
            ->call('pagar')
            ->assertNotDispatched('errorAlert');

        // De los 5.16 de la cuota 3 se cobraron 2.00: los otros 3.16 se suman a los 6.02 que ya se debían.
        $this->assertEqualsWithDelta(2.00, (float) Payment::where('credit_id', $this->credit->id)->where('tipo', 'MORA')->sum('monto'), 0.001);
        $this->assertSame(9.18, round(array_sum(array_column(MoraExonerada::porCuota($this->credit->fresh()), 'monto')), 2));
    }

    /** Mensual de una cuota (sin la fórmula por cuota): la misma casilla junto a lo de cancelar hoy. */
    public function test_la_cancelacion_de_un_mensual_de_una_cuota_tambien_agrega_la_mora_acumulada(): void
    {
        $client = Client::create(['nombre' => 'Cliente Mensual Mora Acumulada']);
        $mensual = Credit::create([
            'client_id' => $client->id, 'fecha_prestamo' => '2026-09-14', 'importe' => 3000, 'cuotas' => 1,
            'tipo_planilla' => 3, 'interes' => 5, 'interes_total' => 150, 'situacion' => 'Activo', 'estado' => 1,
        ]);
        CreditInstallment::create([
            'credit_id' => $mensual->id, 'num_cuota' => 1, 'fecha_vencimiento' => '2026-10-14',
            'importe_cuota' => 3000, 'importe_interes' => 150, 'interes_aplicado' => 150, 'pagado' => 0,
        ]);
        // El interés se pagó 10 días tarde sin cobrar la mora: 10 × 5.25 (5% de 3,150 entre 30) = 52.50.
        DB::table('payments')->insert([
            'credit_id' => $mensual->id, 'monto' => 150, 'tipo' => 'INTERES', 'documento' => 'INTERES',
            'fecha' => '2026-10-24', 'hora' => '10:00:00', 'headquarter_id' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Livewire::test(Create::class, ['creditId' => $mensual->id])
            ->call('abrirCalcularPagos')
            ->assertReturned(fn ($d) => $d['cancelacion'] === null && $d['cancelacion_al_dia'] !== null
                && $d['mora_acumulada'] === ['debe' => 52.5, 'tope' => 52.5, 'rotulo' => 'cuota 1', 'elegida' => null])
            ->call('aplicarMontoDeCancelacion', 52.51)
            ->assertReturned(false)
            ->assertDispatched('errorAlert', ['message' => 'La mora acumulada es S/ 52.50: no se puede cobrar más.'])
            ->assertSet('montoDeCancelacion', false)
            ->call('aplicarMontoDeCancelacion', 40)
            ->assertReturned(true)
            ->assertSet('montoDeCancelacion', true)
            ->assertSet('moraAcumCuotas', [1 => 40.0])
            ->call('aplicarMontoDeCancelacion')
            ->assertSet('moraAcumCuotas', []);
    }

    public function test_si_otra_caja_ya_la_cobro_no_se_vuelve_a_cobrar(): void
    {
        $pantalla = Livewire::test(Create::class, ['creditId' => $this->credit->id])
            ->call('abrirMoraAcumulada')
            ->call('aplicarMoraAcumulada');
        $this->cuota(2)->update(['importe_mora' => 4.30]);

        $pantalla->set('monto', 120)
            ->call('confirmarPago')
            ->assertDispatched('errorAlert', ['message' => 'La mora acumulada elegida ya no está pendiente (¿se cobró en otra caja?). Revisa y vuelve a elegirla.'])
            ->assertSet('moraAcumCuotas', [])
            ->assertSet('preview', []);
        $this->assertSame(0, MassDeletion::count());
    }

    public function test_las_cuotas_elegidas_no_se_pueden_cambiar_desde_el_navegador(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Create::class, ['creditId' => $this->credit->id])->set('moraAcumCuotas', [3 => 5.16]);
    }
}
