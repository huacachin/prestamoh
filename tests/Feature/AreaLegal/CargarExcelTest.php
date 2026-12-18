<?php

namespace Tests\Feature\AreaLegal;

use App\Models\AreaLegalArqueo;
use App\Models\AreaLegalCuentaPorCobrar;
use App\Models\AreaLegalMovimiento;
use App\Models\Client;
use App\Models\Credit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * 18/12/2026 (Antony): «hay que poblar el sistema con la info del Excel». El comando
 * area-legal:cargar-excel lee el libro anual que el área llevaba a mano —una hoja por mes, de un
 * bloque (enero–abril) o de tres (mayo en adelante), más la hoja Balance con el arqueo y las cuentas
 * por cobrar— y lo deja en la caja del Área Legal, sin escribir nada en el sistema de préstamos.
 */
class CargarExcelTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private string $archivo;

    private Credit $deRosa;

    private Credit $deOtro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00');
        $this->deRosa = $this->prestamo('9921', 'LEG111', 5000);
        $this->deOtro = $this->prestamo('9922', 'LEG222', 30000);
        $this->archivo = tempnam(sys_get_temp_dir(), 'caja-legal-').'.xlsx';
        $this->libro()->save($this->archivo);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        @unlink(substr($this->archivo, 0, -5));
        parent::tearDown();
    }

    /**
     * Un libro chico con la forma del real: «Enero» de un bloque (con BOL. y OTROS), «Mayo » de tres
     * bloques y con el espacio al final de su nombre, y «Balance».
     */
    private function libro(): Xlsx
    {
        $libro = new Spreadsheet;
        $dia = fn (string $fecha): float => (float) FechaExcel::PHPToExcel(Carbon::parse($fecha)->startOfDay());
        $conIngreso = [
            ['B' => 'N°', 'E' => 'FECHA', 'F' => 'USUA.', 'G' => 'PLACA', 'H' => 'DESCRIPCIÓN', 'I' => 'SIGM', 'M' => 'NOMBRE', 'N' => 'MONTO', 'O' => 'INGRESO', 'P' => 'FORMA DE PAGO', 'R' => 'EGRESO'],
        ];
        $escribir = function (string $titulo, array $filas) use ($libro): void {
            $hoja = $libro->createSheet()->setTitle($titulo);
            foreach ($filas as $numero => $celdas) {
                foreach ($celdas as $columna => $valor) {
                    $hoja->setCellValue($columna.$numero, $valor);
                }
            }
        };

        $escribir('Enero', [
            5 => $conIngreso[0],
            6 => ['I' => 'CONST.', 'J' => 'CANC.', 'K' => 'Exp.', 'L' => 'Cod.', 'R' => 'SIGM', 'S' => 'NOTARIA', 'T' => 'BOL.', 'U' => 'OTROS'],
            7 => ['B' => 1, 'E' => $dia('2026-01-05'), 'F' => 'Ana P.', 'G' => 'leg-111', 'H' => 'Const.de gar. Mob.con deposito - SIGM', 'I' => '2026-100001', 'K' => 9921, 'L' => $this->deRosa->id, 'M' => 'Quispe Mamani Rosa Linda', 'N' => 5000, 'O' => 400, 'P' => 'EFECTIVO', 'R' => 4],
            8 => ['B' => 2, 'E' => '08/01//2026', 'F' => 'Ana P.', 'G' => 'LEG222', 'H' => 'Cancelación SIGM', 'I' => '2025-000222', 'J' => '2026-100777', 'K' => 9922, 'L' => $this->deOtro->id, 'M' => 'Quispe Mamani Rosa Linda', 'N' => 30000, 'R' => 4],
            9 => ['B' => 3, 'E' => $dia('2026-01-30'), 'F' => 'Ana P.', 'H' => 'Sueldo de enero', 'S' => 35.5, 'T' => 10, 'U' => 3000],
            10 => ['B' => 4, 'F' => 'Ana P.', 'H' => 'Renglón sin fecha', 'O' => 50],
            11 => ['B' => 'Total', 'O' => 400, 'R' => 8, 'S' => 35.5, 'U' => 3010],
        ]);
        $escribir('Mayo ', [
            5 => $conIngreso[0],
            6 => ['I' => 'CONST.', 'J' => 'CANC.', 'K' => 'Exp.', 'L' => 'Cod.', 'R' => 'SIGM', 'S' => 'NOTARIA', 'T' => 'OTROS'],
            7 => ['B' => 1, 'E' => $dia('2026-04-30'), 'F' => 'Luis Q.', 'G' => 'LEG333', 'H' => 'Trámite municipal', 'K' => 9921, 'L' => 999999, 'M' => 'Quispe Mamani Rosa Linda', 'O' => 150, 'P' => 'Cta. BCP Pers', 'T' => 20],
            8 => ['B' => 'Total', 'O' => 150, 'T' => 20],
            10 => $conIngreso[0],
            11 => ['I' => 'CONST.', 'J' => 'CANC.', 'K' => 'Exp.', 'L' => 'Cod.', 'R' => 'SIGM', 'S' => 'NOTARIA', 'T' => 'OTROS'],
            // Descrita como «Trámite», pero va en el bloque de constituciones: manda el bloque.
            12 => ['B' => 1, 'E' => $dia('2026-05-06'), 'F' => 'Ana P.', 'G' => 'LEG222', 'H' => 'Trámite de garantía', 'I' => '2026-500002', 'K' => 9922, 'L' => $this->deOtro->id, 'M' => 'Quispe Mamani Rosa Linda', 'N' => 30000, 'O' => 300, 'P' => 'Cta BCP', 'R' => 4],
            13 => ['B' => 'Total', 'N' => 30000, 'O' => 300, 'R' => 4],
            15 => ['B' => 'N°', 'E' => 'FECHA', 'F' => 'USUA.', 'G' => 'PLACA', 'H' => 'DESCRIPCIÓN', 'I' => 'SIGM', 'M' => 'NOMBRE', 'N' => 'MONTO', 'O' => 'EGRESO'],
            16 => ['I' => 'CONST.', 'J' => 'CANC.', 'K' => 'Exp.', 'L' => 'Cod.', 'O' => 'SIGM'],
            17 => ['B' => 1, 'E' => $dia('2026-05-07'), 'F' => 'Ana P.', 'G' => 'LEG111', 'H' => 'Cancelación SIGM', 'I' => '2026-100001', 'J' => '2026-500900', 'K' => 9921, 'L' => $this->deRosa->id, 'M' => 'Quispe Mamani Rosa Linda', 'N' => 5000, 'O' => 4],
            18 => ['B' => 'Total', 'N' => 5000, 'O' => 4],
        ]);
        $escribir('Balance', [
            4 => ['B' => 1, 'C' => $dia('2026-01-01'), 'E' => 400, 'G' => 3053.5, 'I' => 5000, 'J' => 30000],
            // Como en el libro real: la fórmula de garantías de mayo no suma todos sus renglones.
            8 => ['B' => 5, 'C' => $dia('2026-05-01'), 'E' => 450, 'G' => 28, 'I' => 1000, 'J' => 5000],
            20 => ['B' => 'EFECTIVO', 'D' => $dia('2026-12-14'), 'E' => 800.4, 'I' => 'Pendiente entregar', 'J' => 14.92],
            21 => ['B' => 'YAPE', 'E' => 30],
            25 => ['B' => 'N°', 'C' => 'RESPONSABLE', 'D' => 'DESCRIPCIÓN', 'F' => 'FECHA MOV.', 'G' => 'FECHA PAGO', 'H' => 'MONTO'],
            26 => ['B' => 1, 'C' => 'Ana P.', 'D' => 'Faltante de caja de agosto', 'F' => $dia('2026-08-04'), 'G' => $dia('2026-12-31'), 'H' => 72.52],
            27 => ['B' => 'TOTAL', 'H' => 72.52],
        ]);
        $libro->removeSheetByIndex(0);

        return new Xlsx($libro);
    }

    public function test_carga_cada_renglon_en_el_mes_de_su_hoja_con_su_tipo_sus_montos_y_sus_enlaces(): void
    {
        $aviso = $this->constitucionEnElSigm($this->deRosa, '2026-100001', '2026-01-05');
        // El formulario del sistema no es el que anotaron en el libro: se enlaza por el préstamo.
        $avisoDelOtro = $this->constitucionEnElSigm($this->deOtro, '2026-500099', '2026-05-06');
        $rosa = User::factory()->create(['name' => 'Ana Prueba', 'username' => 'ana-legal']);

        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('Año 2026 — renglones nuevos: 6 · ya estaban: 0')
            ->expectsOutputToContain('Enlazados a su préstamo: 4 · solo al cliente: 1 · a su registro SIGM: 2')
            ->expectsOutputToContain('Cuentas por cobrar nuevas: 1 · arqueo: cargado')
            ->expectsOutputToContain('Renglón sin fecha legible («Renglón sin fecha»): no se cargó.')
            ->expectsOutputToContain('Fecha 30/04/2026 fuera del mes de su hoja')
            ->assertSuccessful();

        $renglones = AreaLegalMovimiento::query()->orderBy('periodo')->orderBy('fecha')->get();
        $resumen = fn (AreaLegalMovimiento $r): array => [
            $r->periodo->toDateString(), $r->fecha->toDateString(), $r->tipo, (float) $r->ingreso, $r->forma_pago,
            (float) $r->egreso_sigm, (float) $r->egreso_notaria, (float) $r->egreso_otros, $r->credit_id, $r->sigm_aviso_id,
        ];
        $this->assertSame([
            ['2026-01-01', '2026-01-05', 'constitucion', 400.0, 'Efectivo', 4.0, 0.0, 0.0, $this->deRosa->id, $aviso->id],
            ['2026-01-01', '2026-01-08', 'cancelacion', 0.0, null, 4.0, 0.0, 0.0, $this->deOtro->id, null],
            // En enero–abril, BOL. y OTROS se suman en Otros.
            ['2026-01-01', '2026-01-30', 'varios', 0.0, null, 0.0, 35.5, 3010.0, null, null],
            // Fecha de abril en la hoja de mayo: se queda en mayo, con su fecha tal cual.
            ['2026-05-01', '2026-04-30', 'varios', 150.0, 'Cta. BCP Pers.', 0.0, 0.0, 20.0, null, null],
            ['2026-05-01', '2026-05-06', 'constitucion', 300.0, 'Cta. BCP', 4.0, 0.0, 0.0, $this->deOtro->id, $avisoDelOtro->id],
            // En el bloque de cancelaciones, la columna del ingreso es la tasa del SIGM.
            ['2026-05-01', '2026-05-07', 'cancelacion', 0.0, null, 4.0, 0.0, 0.0, $this->deRosa->id, null],
        ], $renglones->map($resumen)->all());

        $constitucion = $renglones->first();
        $this->assertSame(
            ['LEG-111', '2026-100001', '9921', (string) $this->deRosa->id, 'Quispe Mamani Rosa Linda', 5000.0, 'Ana P.', $rosa->id, 'excel', $this->deRosa->client_id],
            [$constitucion->placa, $constitucion->sigm_constitucion, $constitucion->expediente, $constitucion->codigo, $constitucion->cliente_nombre,
                (float) $constitucion->monto_prestamo, $constitucion->usuario, $constitucion->registrado_por, $constitucion->origen, $constitucion->client_id],
        );
        // Código que no existe en el sistema: queda enlazado solo al cliente de ese expediente, con el código del libro anotado.
        $tramite = $renglones->firstWhere('descripcion', 'Trámite municipal');
        $this->assertSame([$this->deRosa->client_id, null, '999999'], [$tramite->client_id, $tramite->credit_id, $tramite->codigo]);

        $arqueo = AreaLegalArqueo::sole();
        $this->assertSame([2026, '2026-12-14', 800.4, 30.0, 14.92], [$arqueo->anio, $arqueo->fecha->toDateString(), (float) $arqueo->efectivo, (float) $arqueo->yape, (float) $arqueo->pendiente_entregar]);
        $cuenta = AreaLegalCuentaPorCobrar::sole();
        $this->assertSame([2026, 'Ana P.', 'Faltante de caja de agosto', '2026-08-04', '2026-12-31', 72.52], [
            $cuenta->anio, $cuenta->responsable, $cuenta->descripcion, $cuenta->fecha_movimiento->toDateString(), $cuenta->fecha_pago->toDateString(), (float) $cuenta->monto,
        ]);

        // Una sola fila de auditoría por toda la carga, no una por renglón.
        $this->assertSame(1, \DB::table('activity_log')->where('log_name', 'auditoria')->where('description', 'like', 'Cargó el Excel de la caja del Área Legal%')->count());
        $this->assertSame(0, \DB::table('activity_log')->where('subject_type', AreaLegalMovimiento::class)->count());
    }

    public function test_cargar_el_mismo_libro_otra_vez_no_duplica_nada_ni_pisa_el_arqueo(): void
    {
        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo])->assertSuccessful();
        AreaLegalArqueo::sole()->update(['efectivo' => 950]);
        $editado = AreaLegalMovimiento::where('descripcion', 'Sueldo de enero')->sole();
        $editado->update(['egreso_otros' => 3200]);

        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('renglones nuevos: 0 · ya estaban: 6')
            ->expectsOutputToContain('Cuentas por cobrar nuevas: 0 · arqueo: ya había uno de ese año; no se cambia')
            ->assertSuccessful();

        $this->assertDatabaseCount('area_legal_movimientos', 6);
        $this->assertDatabaseCount('area_legal_cuentas_por_cobrar', 1);
        // Lo corregido en el sistema después de la carga se respeta.
        $this->assertSame([950.0, 3200.0], [(float) AreaLegalArqueo::sole()->efectivo, (float) $editado->fresh()->egreso_otros]);
    }

    public function test_la_prueba_en_seco_coteja_con_el_balance_del_libro_y_no_guarda_nada(): void
    {
        $auditoriaAntes = \DB::table('activity_log')->count();

        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo, '--dry-run' => true])
            ->expectsOutputToContain('Prueba en seco: no se guarda nada.')
            ->expectsOutputToContain('renglones nuevos: 6')
            ->assertSuccessful();

        $this->assertDatabaseCount('area_legal_movimientos', 0);
        $this->assertDatabaseCount('area_legal_arqueos', 0);
        $this->assertDatabaseCount('area_legal_cuentas_por_cobrar', 0);
        $this->assertDatabaseCount('activity_log', $auditoriaAntes);
    }

    public function test_la_carga_no_escribe_en_el_sistema_de_prestamos(): void
    {
        $this->constitucionEnElSigm($this->deRosa, '2026-100001', '2026-01-05');
        $foto = fn (): array => [
            Client::query()->orderBy('id')->get()->map->getAttributes()->all(),
            Credit::query()->orderBy('id')->get()->map->getAttributes()->all(),
            \DB::table('sigm_avisos')->orderBy('id')->get()->all(),
            \DB::table('garantias')->orderBy('id')->get()->all(),
            \DB::table('incomes')->count(), \DB::table('expenses')->count(), \DB::table('payments')->count(),
        ];
        $antes = $foto();

        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo])->assertSuccessful();

        $this->assertEquals($antes, $foto());
    }

    public function test_un_archivo_que_no_existe_o_sin_hojas_de_mes_se_rechaza(): void
    {
        $this->artisan('area-legal:cargar-excel', ['archivo' => '/no/existe.xlsx'])
            ->expectsOutputToContain('No se encontró el archivo')
            ->assertFailed();

        $vacio = new Spreadsheet;
        $vacio->getActiveSheet()->setTitle('Resumen')->setCellValue('A1', 'nada');
        (new Xlsx($vacio))->save($this->archivo);

        $this->artisan('area-legal:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('El libro no trae ningún renglón en sus hojas mensuales.')
            ->assertFailed();
        $this->assertDatabaseCount('area_legal_movimientos', 0);
    }
}
